<?php
/** Shared database queries and protection rules for sweep operations.
 *
 * @package WP-Sweep
 */

declare(strict_types=1);

namespace LesterChan\WPSweep;

use stdClass;


trait Queries {
	/**
	 * Run one of this plugin's own statements against the database.
	 *
	 * Every database call the plugin makes goes through here, which is the one
	 * place to look when you want to know what it touches.
	 *
	 * WP-Sweep exists to find rows that no WordPress API can see -- meta whose
	 * object was deleted, terms attached to nothing, relationships pointing at
	 * posts that are gone. There is no cached equivalent of any of it, and a
	 * cached count would be wrong the moment anything else on the site wrote,
	 * which is why phpcs.xml excuses WordPress.DB.DirectDatabaseQuery inside
	 * includes/ across the whole collection.
	 *
	 * Values are bound by the caller, which is where the literal SQL lives, so
	 * $sql arrives here already through $wpdb->prepare() whenever it carries
	 * anything a filter or a request could have influenced. That half is not
	 * excused anywhere: interpolating into SQL stays an error.
	 *
	 * @param string $method One of get_var, get_col, get_results or query.
	 * @param string $sql    The statement to run.
	 * @return mixed Whatever $wpdb's method returns.
	 */
	protected function db( $method, $sql ) {
		global $wpdb;

		return $wpdb->$method( $sql );
	}

	/**
	 * Every table in the database.
	 *
	 * @return array<mixed> Table names.
	 */
	protected function tables() {
		global $wpdb;

		/*
		 * Scoped to this install's prefix. A bare SHOW TABLES is every table in
		 * the *schema*, and sharing one database between several WordPress
		 * installs -- or between WordPress and something else entirely -- is an
		 * ordinary hosting arrangement rather than an exotic one. So the details
		 * route published every co-tenant's table names and prefixes to anyone
		 * who could reach it, and running the sweep issued OPTIMIZE TABLE
		 * against installs the administrator here does not administer: a full
		 * rebuild on InnoDB, a write lock on MyISAM.
		 *
		 * esc_like() because a prefix may legitimately contain an underscore --
		 * the default one does -- and an unescaped underscore is a single
		 * character wildcard, which is how this would have gone on matching a
		 * neighbour's tables.
		 */
		$like = $wpdb->esc_like( $wpdb->prefix ) . '%';

		$tables = (array) $this->db( 'get_col', $wpdb->prepare( 'SHOW TABLES LIKE %s', $like ) );

		/**
		 * Filters the tables the optimize sweep operates on.
		 *
		 * The default is this install's own tables. A site with tables outside
		 * its prefix that it does want optimised adds them here -- and takes
		 * responsibility for their being its own.
		 *
		 * @since 1.2.0
		 *
		 * @param array<mixed>  $tables Table names.
		 * @param string $prefix This install's table prefix.
		 */
		return (array) apply_filters( 'wp_sweep_optimize_tables', $tables, $wpdb->prefix );
	}

	/**
	 * Delete one meta row, reaching past the API when it has to.
	 *
	 * The WordPress meta functions refuse to act on object ID 0, and orphaned
	 * meta keyed to 0 is exactly the kind this plugin exists to remove, so that
	 * one case is deleted with SQL instead.
	 *
	 * @param string $type      One of post, comment, user or term.
	 * @param int    $object_id The object the meta claims to belong to.
	 * @param string $meta_key  Meta key.
	 * @return void
	 */
	protected function delete_meta( $type, $object_id, $meta_key ) {
		global $wpdb;

		if ( 0 !== $object_id ) {
			$callbacks = array(
				'post'    => 'delete_post_meta',
				'comment' => 'delete_comment_meta',
				'user'    => 'delete_user_meta',
				'term'    => 'delete_term_meta',
			);

			call_user_func( $callbacks[ $type ], $object_id, $meta_key );

			return;
		}

		switch ( $type ) {
			case 'post':
				$this->db( 'query', $wpdb->prepare( "DELETE FROM $wpdb->postmeta WHERE post_id = %d AND meta_key = %s", $object_id, $meta_key ) );
				break;
			case 'comment':
				$this->db( 'query', $wpdb->prepare( "DELETE FROM $wpdb->commentmeta WHERE comment_id = %d AND meta_key = %s", $object_id, $meta_key ) );
				break;
			case 'user':
				$this->db( 'query', $wpdb->prepare( "DELETE FROM $wpdb->usermeta WHERE user_id = %d AND meta_key = %s", $object_id, $meta_key ) );
				break;
			case 'term':
				$this->db( 'query', $wpdb->prepare( "DELETE FROM $wpdb->termmeta WHERE term_id = %d AND meta_key = %s", $object_id, $meta_key ) );
				break;
		}
	}

	/**
	 * The oEmbed cache keys, with how many rows each accounts for.
	 *
	 * Shaped like orphan_meta_counts() so the same protection helpers work on
	 * it. This sweep was the one meta sweep that never consulted
	 * drop_protected_meta(), so a key a site had put on
	 * wp_sweep_postmeta_whitelist was deleted anyway -- the whitelist was read
	 * for it, since the name matches the postmeta test, and then never used.
	 *
	 * @since 1.2.0
	 *
	 * @return array<mixed> Rows carrying a meta_key and a num.
	 */
	protected function oembed_meta_counts() {
		global $wpdb;

		return (array) $this->db(
			'get_results',
			$wpdb->prepare(
				"SELECT meta_key, COUNT(meta_id) AS num FROM $wpdb->postmeta WHERE meta_key LIKE %s GROUP BY meta_key",
				Sweep::OEMBED_LIKE
			)
		);
	}

	/**
	 * How many orphaned meta rows there are, broken down by meta key.
	 *
	 * Counting per key rather than in total is what lets the protected keys be
	 * dropped in PHP, where the wildcard matching already lives, instead of
	 * being turned into a variable-length SQL clause.
	 *
	 * @param string $name Sweep name.
	 * @return array<mixed> Rows carrying a meta_key and a num.
	 */
	protected function orphan_meta_counts( $name ) {
		global $wpdb;

		switch ( $name ) {
			case 'orphan_postmeta':
				return (array) $this->db( 'get_results', "SELECT meta_key, COUNT(meta_id) AS num FROM $wpdb->postmeta WHERE post_id NOT IN ( SELECT ID FROM $wpdb->posts ) GROUP BY meta_key" );
			case 'orphan_commentmeta':
				return (array) $this->db( 'get_results', "SELECT meta_key, COUNT(meta_id) AS num FROM $wpdb->commentmeta WHERE comment_id NOT IN ( SELECT comment_ID FROM $wpdb->comments ) GROUP BY meta_key" );
			case 'orphan_usermeta':
				return (array) $this->db( 'get_results', "SELECT meta_key, COUNT(umeta_id) AS num FROM $wpdb->usermeta WHERE user_id NOT IN ( SELECT ID FROM $wpdb->users ) GROUP BY meta_key" );
			case 'orphan_termmeta':
				return (array) $this->db( 'get_results', "SELECT meta_key, COUNT(meta_id) AS num FROM $wpdb->termmeta WHERE term_id NOT IN ( SELECT term_id FROM $wpdb->terms ) GROUP BY meta_key" );
		}

		return array();
	}

	/**
	 * A sample of the meta keys on the orphaned rows.
	 *
	 * @param string $name  Sweep name.
	 * @param int    $limit Maximum number of rows to read.
	 * @return array<mixed> Meta keys.
	 */
	protected function orphan_meta_keys( $name, $limit ) {
		global $wpdb;

		switch ( $name ) {
			case 'orphan_postmeta':
				return (array) $this->db( 'get_col', $wpdb->prepare( "SELECT meta_key FROM $wpdb->postmeta WHERE post_id NOT IN ( SELECT ID FROM $wpdb->posts ) LIMIT %d", $limit ) );
			case 'orphan_commentmeta':
				return (array) $this->db( 'get_col', $wpdb->prepare( "SELECT meta_key FROM $wpdb->commentmeta WHERE comment_id NOT IN ( SELECT comment_ID FROM $wpdb->comments ) LIMIT %d", $limit ) );
			case 'orphan_usermeta':
				return (array) $this->db( 'get_col', $wpdb->prepare( "SELECT meta_key FROM $wpdb->usermeta WHERE user_id NOT IN ( SELECT ID FROM $wpdb->users ) LIMIT %d", $limit ) );
			case 'orphan_termmeta':
				return (array) $this->db( 'get_col', $wpdb->prepare( "SELECT meta_key FROM $wpdb->termmeta WHERE term_id NOT IN ( SELECT term_id FROM $wpdb->terms ) LIMIT %d", $limit ) );
		}

		return array();
	}

	/**
	 * Every orphaned meta row, as an object id and a meta key.
	 *
	 * The id column is aliased to object_id so one loop can delete all four
	 * kinds without a switch inside it.
	 *
	 * @param string $name Sweep name.
	 * @return array<mixed> Rows carrying an object_id and a meta_key.
	 */
	protected function orphan_meta_rows( $name ) {
		global $wpdb;

		switch ( $name ) {
			case 'orphan_postmeta':
				return (array) $this->db( 'get_results', "SELECT post_id AS object_id, meta_key FROM $wpdb->postmeta WHERE post_id NOT IN ( SELECT ID FROM $wpdb->posts )" );
			case 'orphan_commentmeta':
				return (array) $this->db( 'get_results', "SELECT comment_id AS object_id, meta_key FROM $wpdb->commentmeta WHERE comment_id NOT IN ( SELECT comment_ID FROM $wpdb->comments )" );
			case 'orphan_usermeta':
				return (array) $this->db( 'get_results', "SELECT user_id AS object_id, meta_key FROM $wpdb->usermeta WHERE user_id NOT IN ( SELECT ID FROM $wpdb->users )" );
			case 'orphan_termmeta':
				return (array) $this->db( 'get_results', "SELECT term_id AS object_id, meta_key FROM $wpdb->termmeta WHERE term_id NOT IN ( SELECT term_id FROM $wpdb->terms )" );
		}

		return array();
	}

	/**
	 * How many duplicated meta rows there are, broken down by meta key.
	 *
	 * The same grouping as duplicated_meta() but none of its baggage: no
	 * GROUP_CONCAT buffer per group and no row ids shipped back to PHP, because
	 * a count needs neither. duplicated_meta() pulls every duplicate row's ids
	 * across the wire, and on a site whose postmeta has millions of duplicates
	 * that is the difference between the Sweep screen loading and timing out.
	 *
	 * @param string $name Sweep name.
	 * @return array<mixed> Rows carrying a meta_key and a num.
	 */
	protected function duplicated_meta_counts( $name ) {
		global $wpdb;

		switch ( $name ) {
			case 'duplicated_postmeta':
				return (array) $this->db( 'get_results', "SELECT meta_key, COUNT(meta_id) AS num FROM $wpdb->postmeta GROUP BY post_id, meta_key, meta_value HAVING num > 1" );
			case 'duplicated_commentmeta':
				return (array) $this->db( 'get_results', "SELECT meta_key, COUNT(meta_id) AS num FROM $wpdb->commentmeta GROUP BY comment_id, meta_key, meta_value HAVING num > 1" );
			case 'duplicated_usermeta':
				return (array) $this->db( 'get_results', "SELECT meta_key, COUNT(umeta_id) AS num FROM $wpdb->usermeta GROUP BY user_id, meta_key, meta_value HAVING num > 1" );
			case 'duplicated_termmeta':
				return (array) $this->db( 'get_results', "SELECT meta_key, COUNT(meta_id) AS num FROM $wpdb->termmeta GROUP BY term_id, meta_key, meta_value HAVING num > 1" );
		}

		return array();
	}

	/**
	 * Meta rows that appear more than once with the same key and value.
	 *
	 * Only sweep() reads this: the ids are what the delete needs, and hauling
	 * them into PHP is only worth it when they are about to be deleted. A count
	 * or a sample comes from duplicated_meta_counts() instead.
	 *
	 * @param string $name Sweep name.
	 * @return array<mixed> Rows carrying ids, object_id, meta_key and num.
	 */
	protected function duplicated_meta( $name ) {
		global $wpdb;

		switch ( $name ) {
			case 'duplicated_postmeta':
				$rows = $this->db( 'get_results', "SELECT GROUP_CONCAT(meta_id ORDER BY meta_id DESC) AS ids, post_id AS object_id, meta_key, COUNT(meta_id) AS num FROM $wpdb->postmeta GROUP BY post_id, meta_key, meta_value HAVING num > 1" );
				break;
			case 'duplicated_commentmeta':
				$rows = $this->db( 'get_results', "SELECT GROUP_CONCAT(meta_id ORDER BY meta_id DESC) AS ids, comment_id AS object_id, meta_key, COUNT(meta_id) AS num FROM $wpdb->commentmeta GROUP BY comment_id, meta_key, meta_value HAVING num > 1" );
				break;
			case 'duplicated_usermeta':
				$rows = $this->db( 'get_results', "SELECT GROUP_CONCAT(umeta_id ORDER BY umeta_id DESC) AS ids, user_id AS object_id, meta_key, COUNT(umeta_id) AS num FROM $wpdb->usermeta GROUP BY user_id, meta_key, meta_value HAVING num > 1" );
				break;
			case 'duplicated_termmeta':
				$rows = $this->db( 'get_results', "SELECT GROUP_CONCAT(meta_id ORDER BY meta_id DESC) AS ids, term_id AS object_id, meta_key, COUNT(meta_id) AS num FROM $wpdb->termmeta GROUP BY term_id, meta_key, meta_value HAVING num > 1" );
				break;
			default:
				return array();
		}

		return $this->drop_protected_meta( (array) $rows, $name );
	}

	/**
	 * Delete every copy of a duplicated meta row but the oldest.
	 *
	 * @param string   $name Sweep name.
	 * @param stdClass $meta One row from duplicated_meta().
	 * @return void
	 */
	protected function delete_duplicate_meta( $name, $meta ) {
		global $wpdb;

		$ids = array_map( 'intval', explode( ',', $meta->ids ) );

		// GROUP_CONCAT ordered them newest first, so popping the last one keeps
		// the row that was there originally.
		array_pop( $ids );

		if ( empty( $ids ) ) {
			return;
		}

		$args = array_merge( $ids, array( (int) $meta->object_id ) );

		switch ( $name ) {
			case 'duplicated_postmeta':
				$this->db( 'query', $wpdb->prepare( "DELETE FROM $wpdb->postmeta WHERE meta_id IN (" . implode( ', ', array_fill( 0, count( $ids ), '%d' ) ) . ') AND post_id = %d', $args ) );
				break;
			case 'duplicated_commentmeta':
				$this->db( 'query', $wpdb->prepare( "DELETE FROM $wpdb->commentmeta WHERE meta_id IN (" . implode( ', ', array_fill( 0, count( $ids ), '%d' ) ) . ') AND comment_id = %d', $args ) );
				break;
			case 'duplicated_usermeta':
				$this->db( 'query', $wpdb->prepare( "DELETE FROM $wpdb->usermeta WHERE umeta_id IN (" . implode( ', ', array_fill( 0, count( $ids ), '%d' ) ) . ') AND user_id = %d', $args ) );
				break;
			case 'duplicated_termmeta':
				$this->db( 'query', $wpdb->prepare( "DELETE FROM $wpdb->termmeta WHERE meta_id IN (" . implode( ', ', array_fill( 0, count( $ids ), '%d' ) ) . ') AND term_id = %d', $args ) );
				break;
		}
	}

	/**
	 * The message a duplicated meta sweep reports.
	 *
	 * @param string $name  Sweep name.
	 * @param int    $count Number of rows processed.
	 * @return string Translated message.
	 */
	protected function duplicated_meta_message( $name, $count ) {
		$count = number_format_i18n( $count );

		switch ( $name ) {
			case 'duplicated_postmeta':
				// translators: %s is the number of duplicated post meta rows.
				return sprintf( __( '%s Duplicated Post Meta Processed', 'wp-sweep' ), $count );
			case 'duplicated_commentmeta':
				// translators: %s is the number of duplicated comment meta rows.
				return sprintf( __( '%s Duplicated Comment Meta Processed', 'wp-sweep' ), $count );
			case 'duplicated_usermeta':
				// translators: %s is the number of duplicated user meta rows.
				return sprintf( __( '%s Duplicated User Meta Processed', 'wp-sweep' ), $count );
			case 'duplicated_termmeta':
				// translators: %s is the number of duplicated term meta rows.
				return sprintf( __( '%s Duplicated Term Meta Processed', 'wp-sweep' ), $count );
		}

		return '';
	}

	/**
	 * The taxonomies the orphaned term relationships sweep leaves alone.
	 *
	 * The wp_sweep_excluded_taxonomies filter is public API, so a site is
	 * entitled to filter it down to nothing. NOT IN () is a syntax error rather
	 * than a clause that matches everything, and the empty count that produced
	 * was rendered as a blank cell. A taxonomy name can never be the empty
	 * string, so carrying one keeps the list valid and excludes nothing.
	 *
	 * The taxonomies of non-post objects are added to it, because the sweep's
	 * test for an orphan is "no row in wp_posts with this ID" — and for a
	 * taxonomy registered against users or comments, object_id is a user or a
	 * comment ID. Those numbers collide with post IDs by accident and nothing
	 * else, so every relationship whose user happened to outnumber the posts
	 * looked orphaned and was deleted. link_category is the case core ships and
	 * the reason the hardcoded exclusion above exists; this generalises it to
	 * whatever the site has registered.
	 *
	 * A taxonomy nothing has registered is still swept. Its object type is
	 * unknowable and a leftover row is exactly what the sweep is for.
	 *
	 * @return array<mixed> Taxonomy names, never empty.
	 */
	protected function excluded_taxonomies_for_sql() {
		$excluded = array_map( 'strval', (array) $this->get_excluded_taxonomies() );

		$excluded[] = '';

		return array_values( array_unique( array_merge( $excluded, $this->non_post_taxonomies() ) ) );
	}

	/**
	 * Registered taxonomies attached to something other than a post type.
	 *
	 * A taxonomy with no object type at all counts as one: nothing says its
	 * object IDs are posts either.
	 *
	 * @return array<mixed> Taxonomy names.
	 */
	protected function non_post_taxonomies() {
		$names = array();

		foreach ( get_taxonomies( array(), 'objects' ) as $taxonomy ) {
			$objects = (array) $taxonomy->object_type;

			if ( ! $objects ) {
				$names[] = $taxonomy->name;
				continue;
			}

			foreach ( $objects as $object ) {
				if ( ! post_type_exists( $object ) ) {
					$names[] = $taxonomy->name;
					break;
				}
			}
		}

		return $names;
	}

	/**
	 * Terms attached to nothing, minus the ones that must be kept.
	 *
	 * A count of zero is not on its own the question. Core's own counter,
	 * _update_post_term_count(), counts posts that are published, so a term
	 * used only by drafts, pending posts, private posts or posts in the trash
	 * has a count of zero while being very much in use — and wp_delete_term()
	 * takes its relationships with it, so those posts come back from the trash
	 * uncategorised. Requiring the relationship table to be empty too is the
	 * literal reading of "attached to nothing".
	 *
	 * The exclusions are applied here rather than in SQL because the list is
	 * filterable and can legitimately be empty, and because the terms tables
	 * are small enough that reading them costs nothing.
	 *
	 * @return array<mixed> Rows carrying a term_taxonomy_id, a term_id, a name and a taxonomy.
	 */
	protected function unused_terms() {
		global $wpdb;

		$rows = (array) $this->db( 'get_results', "SELECT tt.term_taxonomy_id, t.term_id, t.name, tt.taxonomy FROM $wpdb->terms AS t INNER JOIN $wpdb->term_taxonomy AS tt ON t.term_id = tt.term_id WHERE tt.count = 0 AND NOT EXISTS ( SELECT 1 FROM $wpdb->term_relationships AS tr WHERE tr.term_taxonomy_id = tt.term_taxonomy_id )" );

		$excluded = array_flip( array_filter( array_map( 'intval', (array) $this->get_excluded_termids() ) ) );

		if ( empty( $excluded ) ) {
			return $rows;
		}

		return array_values(
			array_filter(
				$rows,
				static function ( $row ) use ( $excluded ) {
					return ! isset( $excluded[ (int) $row->term_id ] );
				}
			)
		);
	}

	/**
	 * Taxonomies kept out of the orphaned term relationships sweep.
	 *
	 * @return array<mixed> Excluded taxonomy names.
	 */
	protected function get_excluded_taxonomies() {
		$excluded_taxonomies = array( 'link_category' );

		/**
		 * Filters the taxonomies excluded from the orphaned term relationships sweep.
		 *
		 * @since 1.0.8
		 *
		 * @param array<mixed> $excluded_taxonomies Taxonomy names.
		 */
		return apply_filters( 'wp_sweep_excluded_taxonomies', $excluded_taxonomies );
	}

	/**
	 * Term IDs kept out of the unused terms sweep.
	 *
	 * @return array<mixed> Excluded term IDs.
	 */
	protected function get_excluded_termids() {
		$excluded_termids = array_merge(
			$this->get_default_taxonomy_termids(),
			$this->get_parent_termids()
		);

		/**
		 * Filters the term IDs excluded from the unused terms sweep.
		 *
		 * @since 1.1.1
		 *
		 * @param array<mixed> $excluded_termids Term IDs.
		 */
		return apply_filters( 'wp_sweep_excluded_termids', $excluded_termids );
	}

	/**
	 * The term each taxonomy nominates as its default.
	 *
	 * A `default_<taxonomy>` option is only worth protecting if it still names a
	 * term that exists in that taxonomy. WordPress ships `default_link_category`
	 * set to 2, pointing at the "Blogroll" term that installs have not had since
	 * the Links Manager was retired in 3.5 -- so before 2.0.0 this returned 2 on
	 * essentially every site, and whatever term happened to hold ID 2 was
	 * silently excluded from the unused terms sweep forever.
	 *
	 * term_exists() checks the taxonomy as well as the ID, so an option left
	 * pointing at a term that has since moved taxonomies no longer protects an
	 * unrelated one.
	 *
	 * @return array<mixed> Default taxonomy term IDs.
	 */
	protected function get_default_taxonomy_termids() {
		$default_term_ids = array();

		foreach ( array_keys( get_taxonomies() ) as $taxonomy ) {
			// Built first rather than inline, so a scan for the plugin's own
			// option rows does not read this core one as one of them.
			$option  = 'default_' . $taxonomy;
			$term_id = (int) get_option( $option );

			if ( $term_id > 0 && null !== term_exists( $term_id, (string) $taxonomy ) ) {
				$default_term_ids[] = $term_id;
			}
		}

		return $default_term_ids;
	}

	/**
	 * Terms that are the parent of another term.
	 *
	 * @return array<mixed> Parent term IDs.
	 */
	protected function get_parent_termids() {
		global $wpdb;

		return (array) $this->db( 'get_col', "SELECT tt.parent FROM $wpdb->terms AS t INNER JOIN $wpdb->term_taxonomy AS tt ON t.term_id = tt.term_id WHERE tt.parent > 0" );
	}

	/**
	 * The meta keys a site has asked never to be deleted.
	 *
	 * @param string $name Sweep name.
	 * @return array<mixed> Meta key patterns, `*` meaning any run of characters.
	 */
	protected function get_protected_meta_keys( $name ) {
		if ( strpos( $name, 'postmeta' ) !== false ) {
			/**
			 * Filters the post meta keys WP-Sweep must never delete.
			 *
			 * @since 1.2.0
			 *
			 * @param array<mixed> $meta_keys Meta keys, `*` matching any run of characters.
			 */
			return (array) apply_filters( 'wp_sweep_postmeta_whitelist', array() );
		}

		if ( strpos( $name, 'commentmeta' ) !== false ) {
			/**
			 * Filters the comment meta keys WP-Sweep must never delete.
			 *
			 * @since 1.2.0
			 *
			 * @param array<mixed> $meta_keys Meta keys, `*` matching any run of characters.
			 */
			return (array) apply_filters( 'wp_sweep_commentmeta_whitelist', array() );
		}

		if ( strpos( $name, 'usermeta' ) !== false ) {
			/**
			 * Filters the user meta keys WP-Sweep must never delete.
			 *
			 * @since 1.2.0
			 *
			 * @param array<mixed> $meta_keys Meta keys, `*` matching any run of characters.
			 */
			return (array) apply_filters( 'wp_sweep_usermeta_whitelist', array() );
		}

		if ( strpos( $name, 'termmeta' ) !== false ) {
			/**
			 * Filters the term meta keys WP-Sweep must never delete.
			 *
			 * @since 1.2.0
			 *
			 * @param array<mixed> $meta_keys Meta keys, `*` matching any run of characters.
			 */
			return (array) apply_filters( 'wp_sweep_termmeta_whitelist', array() );
		}

		return array();
	}

	/**
	 * Whether a meta key is protected from this sweep.
	 *
	 * Matching is done in PHP rather than with SQL LIKE, which treated an
	 * underscore in a pattern as a single-character wildcard. Meta keys are
	 * full of underscores, so `_my_key` protected a great deal more than it
	 * looked like it did.
	 *
	 * @param string       $meta_key Meta key.
	 * @param array<mixed> $patterns Protected patterns.
	 * @return bool Whether the key must be kept.
	 */
	protected function is_meta_key_protected( $meta_key, $patterns ) {
		foreach ( $patterns as $pattern ) {
			$pattern = (string) $pattern;

			if ( strpos( $pattern, '*' ) === false ) {
				if ( $meta_key === $pattern ) {
					return true;
				}

				continue;
			}

			$regex = '/^' . str_replace( '\*', '.*', preg_quote( $pattern, '/' ) ) . '$/';

			if ( preg_match( $regex, $meta_key ) ) {
				return true;
			}
		}

		return false;
	}

	/**
	 * Drop the protected keys from a list of rows or meta keys.
	 *
	 * Accepts either plain meta keys or rows carrying a meta_key property, so
	 * count(), details() and sweep() all filter the same way.
	 *
	 * @param array<mixed> $items Meta keys, or rows with a meta_key property.
	 * @param string       $name  Sweep name.
	 * @return array<mixed> The items that may be deleted.
	 */
	protected function drop_protected_meta( $items, $name ) {
		$protected = $this->get_protected_meta_keys( $name );

		if ( empty( $protected ) ) {
			return $items;
		}

		$kept = array();

		foreach ( $items as $item ) {
			$meta_key = is_object( $item ) && isset( $item->meta_key ) ? $item->meta_key : $item;

			if ( ! $this->is_meta_key_protected( (string) $meta_key, $protected ) ) {
				$kept[] = $item;
			}
		}

		return $kept;
	}

	/**
	 * Sum a per-key breakdown, skipping the keys a site has protected.
	 *
	 * @param array<mixed> $rows Rows carrying a meta_key and a num.
	 * @param string       $name Sweep name.
	 * @return int The number of rows that may be deleted.
	 */
	protected function count_protected_meta( $rows, $name ) {
		$count = 0;

		foreach ( $this->drop_protected_meta( $rows, $name ) as $row ) {
			$count += (int) $row->num;
		}

		return $count;
	}
}
