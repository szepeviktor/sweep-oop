<?php
/** Sweep operation.
 *
 * @package WP-Sweep
 */

declare(strict_types=1);

namespace LesterChan\WPSweep\Operations;

/** The transient_options sweep. */
final class TransientOptions extends AbstractOperation {

	/** {@inheritdoc} */
	public function count() {
		global $wpdb;

		$count = $this->db( 'get_var', $wpdb->prepare( "SELECT COUNT(option_id) FROM $wpdb->options WHERE option_name LIKE %s", '%\_transient\_%' ) );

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

		$details = $this->db( 'get_col', $wpdb->prepare( "SELECT option_name FROM $wpdb->options WHERE option_name LIKE %s LIMIT %d", '%\_transient\_%', $limit ) );

		return $details;
	}

	/** {@inheritdoc} */
	public function sweep() {
		global $wpdb;

		$message = '';
		$query   = $this->db( 'get_col', $wpdb->prepare( "SELECT option_name FROM $wpdb->options WHERE option_name LIKE %s", '%\_transient\_%' ) );
		if ( $query ) {
			foreach ( $query as $option_name ) {
				if ( strpos( $option_name, '_site_transient_' ) !== false ) {
					delete_site_transient( str_replace( '_site_transient_', '', $option_name ) );
				} else {
					delete_transient( str_replace( '_transient_', '', $option_name ) );
				}
			}

			// translators: %s is the number of transient options.
			$message = sprintf( __( '%s Transient Options Processed', 'wp-sweep' ), number_format_i18n( count( $query ) ) );
		}

		return $message;
	}
}
