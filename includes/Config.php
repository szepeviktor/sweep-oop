<?php
/** Plugin metadata.
 *
 * @package WP-Sweep
 */

declare(strict_types=1);

namespace LesterChan\WPSweep;

/** Immutable metadata set by the entry point. */
final class Config {
	/**
	 * Plugin metadata.
	 *
	 * @var array<string, string>|null
	 */
	private static ?array $values = null;

	/**
	 * Initialize the metadata once.
	 *
	 * @param array<string, string> $values Plugin metadata.
	 * @throws \LogicException If already initialized.
	 * @return void
	 */
	public static function init( array $values ): void {
		if ( null !== self::$values ) {
			throw new \LogicException( 'Plugin configuration was already initialized.' );
		}
		self::$values = $values;
	}

	/**
	 * Read plugin metadata.
	 *
	 * @param string $name Metadata key.
	 * @return string Metadata value.
	 * @throws \LogicException If metadata is unavailable.
	 */
	public static function get( string $name ): string {
		if ( null === self::$values || ! isset( self::$values[ $name ] ) ) {
			throw new \LogicException( 'Plugin configuration is unavailable.' );
		}
		return self::$values[ $name ];
	}
}
