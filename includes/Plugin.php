<?php
/** Register the plugin's integrations.
 *
 * @package WP-Sweep
 */

declare(strict_types=1);

namespace LesterChan\WPSweep;

/** Plugin bootstrap. */
final class Plugin {
	/**
	 * Whether the plugin's hooks have already been registered.
	 *
	 * @var bool
	 */
	private static bool $booted = false;

	/**
	 * Start the plugin and register its integrations.
	 *
	 * @return void
	 */
	public static function boot(): void {
		if ( self::$booted ) {
			return;
		}
		self::$booted = true;

		$sweep = new Sweep();
		( new RestApi( $sweep ) )->register();
		if ( ! class_exists( \WP_List_Table::class ) ) {
			require_once ABSPATH . 'wp-admin/includes/class-wp-list-table.php';
		}
		( new Admin( $sweep ) )->register();
		self::register_command( $sweep );
	}

	/**
	 * Register the command when running under WP-CLI.
	 *
	 * @param Sweep $sweep Shared sweep service.
	 * @return void
	 */
	private static function register_command( Sweep $sweep ): void {
		if ( ! defined( 'WP_CLI' ) || ! WP_CLI ) {
			return;
		}
		\WP_CLI::add_command( 'sweep', new Command( $sweep ) );
	}
}
