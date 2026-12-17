<?php
/** Sweep operation.
 *
 * @package WP-Sweep
 */

declare(strict_types=1);

namespace LesterChan\WPSweep\Operations;

/** The deleted_comments sweep. */
final class DeletedComments extends AbstractOperation {

	/** {@inheritdoc} */
	public function count() {
		global $wpdb;

		$count = $this->db( 'get_var', $wpdb->prepare( "SELECT COUNT(comment_ID) FROM $wpdb->comments WHERE ( comment_approved = %s OR comment_approved = %s )", 'trash', 'post-trashed' ) );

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

		$details = $this->db( 'get_col', $wpdb->prepare( "SELECT comment_author FROM $wpdb->comments WHERE ( comment_approved = %s OR comment_approved = %s ) LIMIT %d", 'trash', 'post-trashed', $limit ) );

		return $details;
	}

	/** {@inheritdoc} */
	public function sweep() {
		global $wpdb;

		$message = '';
		$query   = $this->db( 'get_col', $wpdb->prepare( "SELECT comment_ID FROM $wpdb->comments WHERE ( comment_approved = %s OR comment_approved = %s )", 'trash', 'post-trashed' ) );
		if ( $query ) {
			foreach ( $query as $id ) {
				wp_delete_comment( (int) $id, true );
			}

			// translators: %s is the number of trashed comments.
			$message = sprintf( __( '%s Trash Comments Processed', 'wp-sweep' ), number_format_i18n( count( $query ) ) );
		}

		return $message;
	}
}
