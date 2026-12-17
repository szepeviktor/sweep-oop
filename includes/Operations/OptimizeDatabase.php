<?php
/** Sweep operation.
 *
 * @package WP-Sweep
 */

declare(strict_types=1);

namespace LesterChan\WPSweep\Operations;

/** The optimize_database sweep. */
final class OptimizeDatabase extends AbstractOperation {

	/** {@inheritdoc} */
	public function count() {
		global $wpdb;

		$count = count( $this->tables() );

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

		$details = $this->tables();

		return $details;
	}

	/** {@inheritdoc} */
	public function sweep() {
		global $wpdb;

		$message = '';
		$query   = $this->tables();
		if ( $query ) {
			$this->db( 'query', $wpdb->prepare( 'OPTIMIZE TABLE ' . implode( ', ', array_fill( 0, count( $query ), '%i' ) ), $query ) );

			// translators: %s is the number of database tables.
			$message = sprintf( __( '%s Tables Processed', 'wp-sweep' ), number_format_i18n( count( $query ) ) );
		}

		return $message;
	}
}
