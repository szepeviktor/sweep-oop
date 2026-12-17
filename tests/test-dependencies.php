<?php
/**
 * Explicit service injection and hook registration.
 *
 * @package WP-Sweep
 */

use LesterChan\WPSweep\Admin;
use LesterChan\WPSweep\RestApi;
use LesterChan\WPSweep\Sweep;

/** Integrations receive their service and register hooks explicitly. */
class WP_Sweep_Dependencies_Test extends WP_Sweep_TestCase {
	public function test_rest_count_uses_the_supplied_service() {
		$sweep = $this->getMockBuilder( Sweep::class )->onlyMethods( array( 'count' ) )->getMock();
		$sweep->expects( $this->once() )->method( 'count' )->with( 'revisions' )->willReturn( 42 );
		$api     = new RestApi( $sweep );
		$request = new WP_REST_Request( 'GET' );
		$request->set_param( 'name', 'revisions' );

		$this->assertSame( 42, $api->count( $request )->get_data()['count'], 'The REST response must use the injected service.' );
	}

	public function test_construction_does_not_register_wordpress_hooks() {
		$sweep = new Sweep();
		$admin = new Admin( $sweep );
		$api   = new RestApi( $sweep );

		$this->assertFalse( has_action( 'admin_menu', array( $admin, 'add_page' ) ), 'Constructing Admin must not register hooks.' );
		$this->assertFalse( has_action( 'rest_api_init', array( $api, 'register_routes' ) ), 'Constructing RestApi must not register hooks.' );

		$admin->register();
		$api->register();

		$this->assertSame( 10, has_action( 'admin_menu', array( $admin, 'add_page' ) ), 'Admin registers its own callback explicitly.' );
		$this->assertSame( 10, has_action( 'rest_api_init', array( $api, 'register_routes' ) ), 'RestApi registers its own callback explicitly.' );
	}
}
