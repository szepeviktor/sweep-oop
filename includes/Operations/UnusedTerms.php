<?php
/** Sweep operation.
 *
 * @package WP-Sweep
 */

declare(strict_types=1);

namespace LesterChan\WPSweep\Operations;

/** The unused_terms sweep. */
final class UnusedTerms extends AbstractOperation {

	/** {@inheritdoc} */
	public function count() {
		global $wpdb;

		$count = count( $this->unused_terms() );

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

		$details = array_slice( wp_list_pluck( $this->unused_terms(), 'name' ), 0, $limit );

		return $details;
	}

	/** {@inheritdoc} */
	public function sweep() {
		global $wpdb;

		$message = '';
		$query   = $this->unused_terms();
		if ( $query ) {
			$orphaned = array();
			foreach ( $query as $tax ) {
				if ( taxonomy_exists( $tax->taxonomy ) ) {
					wp_delete_term( (int) $tax->term_id, $tax->taxonomy );
				} else {
					$this->db( 'query', $wpdb->prepare( "DELETE FROM $wpdb->term_taxonomy WHERE term_taxonomy_id = %d", (int) $tax->term_taxonomy_id ) );
					$orphaned[] = (int) $tax->term_id;
				}
			}

			// A term row left behind by an invalid taxonomy has nothing
			// pointing at it any more and wp_delete_term() never saw it.
			// Only the terms this pass just orphaned: an unqualified
			// NOT IN deletes every stray wp_terms row on the site,
			// which is neither what was counted nor what was ticked.
			$orphaned = array_values( array_unique( $orphaned ) );
			if ( $orphaned ) {
				$this->db(
					'query',
					$wpdb->prepare(
						"DELETE FROM $wpdb->terms WHERE term_id IN (" . implode( ', ', array_fill( 0, count( $orphaned ), '%d' ) ) . ") AND term_id NOT IN ( SELECT term_id FROM $wpdb->term_taxonomy )",
						$orphaned
					)
				);
			}

			// translators: %s is the number of unused terms.
			$message = sprintf( __( '%s Unused Terms Processed', 'wp-sweep' ), number_format_i18n( count( $query ) ) );
		}

		return $message;
	}
}
