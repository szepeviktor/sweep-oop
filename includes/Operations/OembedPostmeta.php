<?php
/** Sweep operation.
 *
 * @package WP-Sweep
 */

declare(strict_types=1);

namespace LesterChan\WPSweep\Operations;

use LesterChan\WPSweep\Sweep;

/** The oembed_postmeta sweep. */
final class OembedPostmeta extends AbstractOperation {

	/** {@inheritdoc} */
	public function count() {
		global $wpdb;

		$name  = 'oembed_postmeta';
		$count = $this->count_protected_meta( $this->oembed_meta_counts(), $name );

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

		$name    = 'oembed_postmeta';
		$details = array_slice( wp_list_pluck( $this->drop_protected_meta( $this->oembed_meta_counts(), $name ), 'meta_key' ), 0, $limit );

		return $details;
	}

	/** {@inheritdoc} */
	public function sweep() {
		global $wpdb;

		$name    = 'oembed_postmeta';
		$message = '';
		$query   = $this->drop_protected_meta(
			$this->db( 'get_results', $wpdb->prepare( "SELECT post_id AS object_id, meta_key FROM $wpdb->postmeta WHERE meta_key LIKE %s", Sweep::OEMBED_LIKE ) ),
			$name
		);
		if ( $query ) {
			foreach ( $query as $meta ) {
				$this->delete_meta( 'post', (int) $meta->object_id, $meta->meta_key );
			}

			// translators: %s is the number of oEmbed caches.
			$message = sprintf( __( '%s oEmbed Caches In Post Meta Processed', 'wp-sweep' ), number_format_i18n( count( $query ) ) );
		}

		return $message;
	}
}
