<?php
/**
 * Sweep engine and compatibility facade.
 *
 * @package WP-Sweep
 */

declare(strict_types=1);

namespace LesterChan\WPSweep;

use LesterChan\WPSweep\Operations\Operation;
use LogicException;



/**
 * Counts, describes and deletes the rubbish WordPress leaves behind.
 *
 * Everything the plugin knows how to clean up is described once, in
 * get_sweeps(). Each operation counts, previews and removes its own items. The
 * REST routes, the WP-CLI command and the admin screen are all thin callers of
 * those three.
 */
class Sweep {
	use Queries;

	/**
	 * The capability required to count, inspect or run a sweep.
	 *
	 * Not manage_options: since 1.1.3 this has been activate_plugins, because
	 * update_plugins returns false when DISALLOW_FILE_MODS is set and that took
	 * the screen away from the very administrators who needed it. The settings
	 * screen is a separate surface and takes manage_options, per the standard.
	 *
	 * @var string
	 */
	const CAPABILITY = 'activate_plugins';

	/**
	 * How many items a details list shows unless wp_sweep_limit_details says otherwise.
	 *
	 * The whole sample is held in memory and written into the page, which is why
	 * there is a limit at all.
	 *
	 * @var int
	 */
	const DEFAULT_LIMIT_DETAILS = 500;

	/**
	 * The LIKE pattern matching WordPress's oEmbed response caches.
	 *
	 * Two things were wrong with the `%_oembed_%` it replaces, and escaping the
	 * underscores only fixes one of them.
	 *
	 * In a LIKE pattern `_` matches any single character, and
	 * `$wpdb->prepare()` escapes quotes and backslashes but has no opinion about
	 * wildcards -- so the pattern really meant "contains oembed with at least
	 * one character either side", and `xoembedy` matched. The transient sweep
	 * next door had this right (`%\_transient\_%`), which is what makes it an
	 * oversight rather than a decision.
	 *
	 * Escaping alone still leaves it a *contains* match, though, and
	 * `plugin_oembed_settings` contains `_oembed_` quite literally. Core writes
	 * these caches as `_oembed_{hash}` and `_oembed_time_{hash}` -- always that
	 * prefix -- so the pattern is anchored at the start. A key belonging to
	 * somebody else that merely mentions the word is no longer this sweep's
	 * business, which it never should have been.
	 *
	 * @var string
	 */
	const OEMBED_LIKE = '\_oembed\_%';

	/**
	 * Cached operation instances.
	 *
	 * @var Operation[]
	 */
	private $operations = array();

	/**
	 * Sweep names, populated on first use after plugin bootstrap.
	 *
	 * @var string[]|null
	 */
	private $operation_names;

	/**
	 * Look up an operation without loading translations during plugin bootstrap.
	 *
	 * @param string $name Sweep name.
	 * @return Operation|null Registered operation, or null.
	 * @throws \LogicException If a registered operation has an invalid class.
	 */
	private function operation( $name ) {
		if ( null === $this->operation_names ) {
			$this->operation_names = $this->get_sweep_names();
		}

		if ( ! in_array( $name, $this->operation_names, true ) ) {
			return null;
		}

		if ( ! isset( $this->operations[ $name ] ) ) {
			$class = __NAMESPACE__ . '\\Operations\\' . str_replace( ' ', '', ucwords( str_replace( '_', ' ', $name ) ) );
			if ( ! is_subclass_of( $class, Operation::class ) ) {
				throw new \LogicException( 'Invalid sweep operation class.' );
			}
			$this->operations[ $name ] = new $class();
		}

		return $this->operations[ $name ];
	}

	/**
	 * The capability required for a given context.
	 *
	 * @param string $context What the capability is being checked for.
	 * @return string The required capability.
	 */
	public static function capability( $context = 'sweep' ) {
		/**
		 * Filters the capability required to reach a WP-Sweep screen.
		 *
		 * The same filter gates the AJAX and REST surfaces, through their own
		 * contexts.
		 *
		 * @since 2.0.0
		 *
		 * @param string $capability The required capability.
		 * @param string $context    What the capability is being checked for.
		 */
		return (string) apply_filters( 'wp_sweep_capability', self::CAPABILITY, $context );
	}


	/**
	 * Every sweep this plugin knows how to run.
	 *
	 * The single list the REST API, the WP-CLI command, the AJAX handlers and
	 * the admin screen all work from. Each name also resolves to its operation
	 * class, so callers and implementations share one ordered list.
	 *
	 * The order matters: posts are deleted before the sweeps that hunt for the
	 * meta that deleting them just orphaned.
	 *
	 * @return array Sweep descriptors keyed by sweep name, each carrying a
	 *               translated label, the table type its percentage is measured
	 *               against, and the group it is shown under.
	 */
	public function get_sweeps() {
		return array(
			'revisions'                 => array(
				'label'       => __( 'Revisions', 'wp-sweep' ),
				'description' => __( 'Older copies of a post kept every time you saved it. The post itself is untouched.', 'wp-sweep' ),
				'type'        => 'posts',
				'group'       => 'posts',
			),
			'auto_drafts'               => array(
				'label'       => __( 'Auto Drafts', 'wp-sweep' ),
				'description' => __( 'Blank posts WordPress created when you opened the editor and never published.', 'wp-sweep' ),
				'type'        => 'posts',
				'group'       => 'posts',
			),
			'deleted_posts'             => array(
				'label'       => __( 'Deleted Posts', 'wp-sweep' ),
				'description' => __( 'Posts and pages already in the Trash. Emptying the Trash by hand does the same thing.', 'wp-sweep' ),
				'type'        => 'posts',
				'group'       => 'posts',
			),
			'unapproved_comments'       => array(
				'label'       => __( 'Unapproved Comments', 'wp-sweep' ),
				'description' => __( 'Comments still waiting in the moderation queue. Read them before you sweep.', 'wp-sweep' ),
				'type'        => 'comments',
				'group'       => 'comments',
			),
			'spam_comments'             => array(
				'label'       => __( 'Spammed Comments', 'wp-sweep' ),
				'description' => __( 'Comments already marked as spam.', 'wp-sweep' ),
				'type'        => 'comments',
				'group'       => 'comments',
			),
			'deleted_comments'          => array(
				'label'       => __( 'Deleted Comments', 'wp-sweep' ),
				'description' => __( 'Comments already in the Trash.', 'wp-sweep' ),
				'type'        => 'comments',
				'group'       => 'comments',
			),
			'transient_options'         => array(
				'label'       => __( 'Transient Options', 'wp-sweep' ),
				'description' => __( 'Expired cached values. WordPress and your plugins rebuild whatever they still need.', 'wp-sweep' ),
				'type'        => 'options',
				'group'       => 'options',
			),
			'orphan_postmeta'           => array(
				'label'       => __( 'Orphaned Post Meta', 'wp-sweep' ),
				'description' => __( 'Custom fields whose post no longer exists.', 'wp-sweep' ),
				'type'        => 'postmeta',
				'group'       => 'posts',
			),
			'orphan_commentmeta'        => array(
				'label'       => __( 'Orphaned Comment Meta', 'wp-sweep' ),
				'description' => __( 'Comment metadata whose comment no longer exists.', 'wp-sweep' ),
				'type'        => 'commentmeta',
				'group'       => 'comments',
			),
			'orphan_usermeta'           => array(
				'label'       => __( 'Orphaned User Meta', 'wp-sweep' ),
				'description' => __( 'User metadata whose user no longer exists.', 'wp-sweep' ),
				'type'        => 'usermeta',
				'group'       => 'users',
			),
			'orphan_termmeta'           => array(
				'label'       => __( 'Orphaned Term Meta', 'wp-sweep' ),
				'description' => __( 'Term metadata whose category or tag no longer exists.', 'wp-sweep' ),
				'type'        => 'termmeta',
				'group'       => 'terms',
			),
			'orphan_term_relationships' => array(
				'label'       => __( 'Orphaned Term Relationships', 'wp-sweep' ),
				'description' => __( 'Links between a category or tag and a post that is gone.', 'wp-sweep' ),
				'type'        => 'term_relationships',
				'group'       => 'terms',
			),
			'unused_terms'              => array(
				'label'       => __( 'Unused Terms', 'wp-sweep' ),
				'description' => __( 'Terms used only by drafts look unused, so check your drafts first.', 'wp-sweep' ),
				'type'        => 'terms',
				'group'       => 'terms',
			),
			'duplicated_postmeta'       => array(
				'label'       => __( 'Duplicated Post Meta', 'wp-sweep' ),
				'description' => __( 'Custom fields stored more than once on the same post. One copy is kept.', 'wp-sweep' ),
				'type'        => 'postmeta',
				'group'       => 'posts',
			),
			'duplicated_commentmeta'    => array(
				'label'       => __( 'Duplicated Comment Meta', 'wp-sweep' ),
				'description' => __( 'Comment metadata stored more than once on the same comment. One copy is kept.', 'wp-sweep' ),
				'type'        => 'commentmeta',
				'group'       => 'comments',
			),
			'duplicated_usermeta'       => array(
				'label'       => __( 'Duplicated User Meta', 'wp-sweep' ),
				'description' => __( 'User metadata stored more than once on the same user. One copy is kept.', 'wp-sweep' ),
				'type'        => 'usermeta',
				'group'       => 'users',
			),
			'duplicated_termmeta'       => array(
				'label'       => __( 'Duplicated Term Meta', 'wp-sweep' ),
				'description' => __( 'Term metadata stored more than once on the same term. One copy is kept.', 'wp-sweep' ),
				'type'        => 'termmeta',
				'group'       => 'terms',
			),
			'optimize_database'         => array(
				'label'       => __( 'Optimize Tables', 'wp-sweep' ),
				'description' => __( 'Reclaims space MySQL is still holding after deletions.', 'wp-sweep' ),
				'type'        => 'tables',
				'group'       => 'database',
			),
			'oembed_postmeta'           => array(
				'label'       => __( 'oEmbed Caches In Post Meta', 'wp-sweep' ),
				'description' => __( 'Cached copies of embedded tweets, videos and the like. They are fetched again when needed.', 'wp-sweep' ),
				'type'        => 'postmeta',
				'group'       => 'posts',
			),
		);
	}

	/**
	 * The names of every sweep, in the order they must run.
	 *
	 * @return array Sweep names.
	 */
	public function get_sweep_names() {
		return array_keys( $this->get_sweeps() );
	}

	/**
	 * Whether a sweep name came from the list above.
	 *
	 * @param string $name Sweep name.
	 * @return bool Whether the name is one this plugin implements.
	 */
	public function is_sweep_name_valid( $name ) {
		return in_array( $name, $this->get_sweep_names(), true );
	}

	/**
	 * The table shorthands total_count() understands.
	 *
	 * @return array Sweep types.
	 */
	public function get_sweep_types() {
		return array(
			'posts',
			'postmeta',
			'comments',
			'commentmeta',
			'users',
			'usermeta',
			'term_relationships',
			'term_taxonomy',
			'terms',
			'termmeta',
			'options',
			'tables',
		);
	}

	/**
	 * Whether a sweep type came from the list above.
	 *
	 * @param string $type Sweep type.
	 * @return bool Whether the type is one this plugin counts.
	 */
	public function is_sweep_type_valid( $type ) {
		return in_array( $type, $this->get_sweep_types(), true );
	}

	/**
	 * The groups the admin screen files the sweeps under.
	 *
	 * @return array Translated group labels keyed by group name.
	 */
	public function get_sweep_groups() {
		return array(
			'posts'    => __( 'Post Sweep', 'wp-sweep' ),
			'comments' => __( 'Comment Sweep', 'wp-sweep' ),
			'users'    => __( 'User Sweep', 'wp-sweep' ),
			'terms'    => __( 'Term Sweep', 'wp-sweep' ),
			'options'  => __( 'Option Sweep', 'wp-sweep' ),
			'database' => __( 'Database Sweep', 'wp-sweep' ),
		);
	}

	/**
	 * The dashicon shown beside a group.
	 *
	 * A dashicon rather than an SVG of our own: core already loads the font in
	 * wp-admin, so this ships no asset at all, inherits the admin colour scheme
	 * without a stylesheet, and cannot fall foul of §11's ban on raster images.
	 * All six exist in the WordPress 6.8 floor.
	 *
	 * Kept apart from get_sweep_groups() rather than folded into it. That method
	 * returns group => label and two tests read it with array_keys(); widening
	 * the value to an array would break every `as $group => $label` loop for the
	 * sake of one more field.
	 *
	 * The icon is decoration. Every caller prints it `aria-hidden` beside the
	 * label, never instead of it -- a screen reader gets the words, and so does
	 * anyone whose browser has not loaded the font.
	 *
	 * @param string $group Group name.
	 * @return string Dashicon class suffix, or an empty string for an unknown group.
	 */
	public function get_sweep_group_icon( $group ) {
		$icons = array(
			'posts'    => 'admin-post',
			'comments' => 'admin-comments',
			'users'    => 'admin-users',
			'terms'    => 'tag',
			'options'  => 'admin-settings',
			'database' => 'database',
		);

		return isset( $icons[ $group ] ) ? $icons[ $group ] : '';
	}

	/**
	 * How many items a details list may show.
	 *
	 * @return int Maximum number of sample items.
	 */
	public function limit_details() {
		/**
		 * Filters how many items a details list may show.
		 *
		 * A filter and not a setting on purpose: one field does not earn a
		 * screen, an option row and a sanitiser. See DEFAULT_LIMIT_DETAILS.
		 *
		 * @since 2.0.0
		 *
		 * @param int $limit Maximum number of sample items.
		 */
		return max( 1, (int) apply_filters( 'wp_sweep_limit_details', self::DEFAULT_LIMIT_DETAILS ) );
	}

	/**
	 * Count the total number of rows in the table a sweep is measured against.
	 *
	 * @param string $name Sweep type.
	 * @return int Number of rows in that table.
	 */
	public function total_count( $name ) {
		global $wpdb;

		$count = 0;

		switch ( $name ) {
			case 'posts':
				$count = $this->db( 'get_var', "SELECT COUNT(*) FROM $wpdb->posts" );
				break;
			case 'postmeta':
				$count = $this->db( 'get_var', "SELECT COUNT(*) FROM $wpdb->postmeta" );
				break;
			case 'comments':
				$count = $this->db( 'get_var', "SELECT COUNT(*) FROM $wpdb->comments" );
				break;
			case 'commentmeta':
				$count = $this->db( 'get_var', "SELECT COUNT(*) FROM $wpdb->commentmeta" );
				break;
			case 'users':
				$count = $this->db( 'get_var', "SELECT COUNT(*) FROM $wpdb->users" );
				break;
			case 'usermeta':
				$count = $this->db( 'get_var', "SELECT COUNT(*) FROM $wpdb->usermeta" );
				break;
			case 'term_relationships':
				$count = $this->db( 'get_var', "SELECT COUNT(*) FROM $wpdb->term_relationships" );
				break;
			case 'term_taxonomy':
				$count = $this->db( 'get_var', "SELECT COUNT(*) FROM $wpdb->term_taxonomy" );
				break;
			case 'terms':
				$count = $this->db( 'get_var', "SELECT COUNT(*) FROM $wpdb->terms" );
				break;
			case 'termmeta':
				$count = $this->db( 'get_var', "SELECT COUNT(*) FROM $wpdb->termmeta" );
				break;
			case 'options':
				$count = $this->db( 'get_var', "SELECT COUNT(*) FROM $wpdb->options" );
				break;
			case 'tables':
				$count = count( $this->tables() );
				break;
		}

		/**
		 * Filters the total number of rows a sweep's percentage is measured against.
		 *
		 * @since 1.0.4
		 *
		 * @param int    $count The row count.
		 * @param string $name  The sweep type.
		 */
		return apply_filters( 'wp_sweep_total_count', $count, $name );
	}

	/**
	 * Count the number of items belonging to a sweep.
	 *
	 * @param string $name Sweep name.
	 * @return int Number of items the sweep would remove.
	 */
	public function count( $name ) {
		$count = 0;

		$operation = $this->operation( $name );
		if ( $operation ) {
			$count = $operation->count();
		}

		/**
		 * Filters the number of items a sweep would remove.
		 *
		 * @since 1.0.4
		 *
		 * @param int    $count The item count.
		 * @param string $name  The sweep name.
		 */
		return apply_filters( 'wp_sweep_count', $count, $name );
	}

	/**
	 * Return a sample of the items a sweep would remove.
	 *
	 * The sample is capped at the details limit and the protected meta keys are
	 * dropped from it afterwards, so a site that protects a very common key
	 * sees fewer entries here than count() reports. The list is a preview; the
	 * count and the sweep itself are exact.
	 *
	 * @param string $name Sweep name.
	 * @return array Details of the items belonging to the sweep.
	 */
	public function details( $name ) {
		$details = array();
		$limit   = $this->limit_details();

		$operation = $this->operation( $name );
		if ( $operation ) {
			$details = $operation->details( $limit );
		}

		/**
		 * Filters the sample list of items shown for a sweep.
		 *
		 * @since 1.0.3
		 *
		 * @param array  $details The sample items.
		 * @param string $name    The sweep name.
		 */
		return apply_filters( 'wp_sweep_details', $details, $name );
	}

	/**
	 * Do the sweeping.
	 *
	 * @param string $name Sweep name.
	 * @return string Translated result message, or an empty string when there
	 *                was nothing to remove.
	 */
	public function sweep( $name ) {
		$message = '';

		$operation = $this->operation( $name );
		if ( $operation ) {
			$message = $operation->sweep();
		}

		/**
		 * Filters the message returned after a sweep has run.
		 *
		 * @since 1.0.4
		 *
		 * @param string $message The result message.
		 * @param string $name    The sweep name.
		 */
		return apply_filters( 'wp_sweep_sweep', $message, $name );
	}

	/**
	 * Format a number as a percentage, taking care of division by zero.
	 *
	 * Props @barisunver https://github.com/barisunver
	 *
	 * @param int $current Current number.
	 * @param int $total   Total number.
	 * @return string The number as a percentage.
	 */
	public function format_percentage( $current, $total ) {
		return ( $total > 0 ? round( ( $current / $total ) * 100, 2 ) : 0 ) . '%';
	}
}
