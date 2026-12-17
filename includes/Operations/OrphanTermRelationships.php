<?php
/** Sweep operation.
 *
 * @package WP-Sweep
 */

declare(strict_types=1);

namespace LesterChan\WPSweep\Operations;

/** The orphan_term_relationships sweep. */
final class OrphanTermRelationships extends AbstractOperation {

	/** {@inheritdoc} */
	public function count() {
		global $wpdb;

		$count    = 0;
		$excluded = $this->excluded_taxonomies_for_sql();
		$count    = $this->db(
			'get_var',
			$wpdb->prepare(
				"SELECT COUNT(tr.object_id) FROM $wpdb->term_relationships AS tr INNER JOIN $wpdb->term_taxonomy AS tt ON tr.term_taxonomy_id = tt.term_taxonomy_id WHERE tt.taxonomy NOT IN (" . implode( ', ', array_fill( 0, count( $excluded ), '%s' ) ) . ") AND tr.object_id NOT IN ( SELECT ID FROM $wpdb->posts )",
				$excluded
			)
		);

		return $count;
	}

	/**
	 * Return a sample.
	 *
	 * @param int $limit Maximum number of items.
	 * @return array<mixed> Sample items.
	 */
	public function details( $limit ) {
		global $wpdb;

		$details  = array();
		$excluded = $this->excluded_taxonomies_for_sql();
		$details  = $this->db(
			'get_col',
			$wpdb->prepare(
				"SELECT tt.taxonomy FROM $wpdb->term_relationships AS tr INNER JOIN $wpdb->term_taxonomy AS tt ON tr.term_taxonomy_id = tt.term_taxonomy_id WHERE tt.taxonomy NOT IN (" . implode( ', ', array_fill( 0, count( $excluded ), '%s' ) ) . ") AND tr.object_id NOT IN ( SELECT ID FROM $wpdb->posts ) LIMIT %d",
				array_merge( $excluded, array( $limit ) )
			)
		);

		return $details;
	}

	/** {@inheritdoc} */
	public function sweep() {
		global $wpdb;

		$message  = '';
		$excluded = $this->excluded_taxonomies_for_sql();
		$query    = $this->db(
			'get_results',
			$wpdb->prepare(
				"SELECT tr.object_id, tr.term_taxonomy_id, tt.term_id, tt.taxonomy FROM $wpdb->term_relationships AS tr INNER JOIN $wpdb->term_taxonomy AS tt ON tr.term_taxonomy_id = tt.term_taxonomy_id WHERE tt.taxonomy NOT IN (" . implode( ', ', array_fill( 0, count( $excluded ), '%s' ) ) . ") AND tr.object_id NOT IN ( SELECT ID FROM $wpdb->posts )",
				$excluded
			)
		);
		if ( $query ) {
			foreach ( $query as $tax ) {
				if ( true !== wp_remove_object_terms( (int) $tax->object_id, (int) $tax->term_id, $tax->taxonomy ) ) {
					$this->db( 'query', $wpdb->prepare( "DELETE FROM $wpdb->term_relationships WHERE object_id = %d AND term_taxonomy_id = %d", (int) $tax->object_id, (int) $tax->term_taxonomy_id ) );
				}
			}

			// translators: %s is the number of orphaned term relationships.
			$message = sprintf( __( '%s Orphaned Term Relationships Processed', 'wp-sweep' ), number_format_i18n( count( $query ) ) );
		}

		return $message;
	}
}
