<?php
/** Sweep operation.
 *
 * @package WP-Sweep
 */

declare(strict_types=1);

namespace LesterChan\WPSweep\Operations;

/** The duplicated_commentmeta sweep. */
final class DuplicatedCommentmeta extends AbstractOperation {

	/** {@inheritdoc} */
	public function count() {
		global $wpdb;

		$name  = 'duplicated_commentmeta';
		$count = $this->count_protected_meta( $this->duplicated_meta_counts( $name ), $name );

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

		$name    = 'duplicated_commentmeta';
		$details = array_slice( wp_list_pluck( $this->drop_protected_meta( $this->duplicated_meta_counts( $name ), $name ), 'meta_key' ), 0, $limit );

		return $details;
	}

	/** {@inheritdoc} */
	public function sweep() {
		global $wpdb;

		$name    = 'duplicated_commentmeta';
		$message = '';
		$query   = $this->duplicated_meta( $name );
		if ( $query ) {
			foreach ( $query as $meta ) {
				$this->delete_duplicate_meta( $name, $meta );
			}

			$message = $this->duplicated_meta_message( $name, count( $query ) );
		}

		return $message;
	}
}
