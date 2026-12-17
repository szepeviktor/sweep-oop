<?php
/** Sweep operation.
 *
 * @package WP-Sweep
 */

declare(strict_types=1);

namespace LesterChan\WPSweep\Operations;

/** The orphan_commentmeta sweep. */
final class OrphanCommentmeta extends AbstractOperation {

	/** {@inheritdoc} */
	public function count() {
		global $wpdb;

		$name  = 'orphan_commentmeta';
		$count = $this->count_protected_meta( $this->orphan_meta_counts( $name ), $name );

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

		$name    = 'orphan_commentmeta';
		$details = $this->drop_protected_meta( $this->orphan_meta_keys( $name, $limit ), $name );

		return $details;
	}

	/** {@inheritdoc} */
	public function sweep() {
		global $wpdb;

		$name    = 'orphan_commentmeta';
		$message = '';
		$query   = $this->drop_protected_meta( $this->orphan_meta_rows( $name ), $name );
		if ( $query ) {
			foreach ( $query as $meta ) {
				$this->delete_meta( 'comment', (int) $meta->object_id, $meta->meta_key );
			}

			// translators: %s is the number of orphaned comment meta rows.
			$message = sprintf( __( '%s Orphaned Comment Meta Processed', 'wp-sweep' ), number_format_i18n( count( $query ) ) );
		}

		return $message;
	}
}
