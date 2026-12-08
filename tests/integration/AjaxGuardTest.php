<?php
/**
 * AJAX nonce and capability guards.
 *
 * @package Aouwal_Static_Export
 */

namespace Aouwal\Tests\Integration;

use AOUWAL_Admin;
use AOUWAL_Admin_Operations;
use WPDieException;

/**
 * Dispatches the real wp_ajax_ hooks and checks the guards.
 */
class AjaxGuardTest extends IntegrationTestCase {

	/**
	 * Register the admin AJAX hooks for this test.
	 *
	 * WP_UnitTestCase restores the hook registry after every test, so the
	 * hooks must be added again in each set_up().
	 *
	 * @return void
	 */
	public function set_up() {
		parent::set_up();

		// admin-ajax.php defines DOING_AJAX; the test process must mirror it so
		// check_ajax_referer() goes through wp_die() instead of die('-1'), and
		// the AJAX die handler must throw so the test can inspect the response.
		add_filter( 'wp_doing_ajax', '__return_true' );
		add_filter( 'wp_die_ajax_handler', array( $this, 'ajax_die_handler' ) );

		if ( ! class_exists( '\AOUWAL_Admin' ) ) {
			require_once AOUWAL_PLUGIN_DIR . 'admin/class-admin.php';
		}
		if ( ! class_exists( '\AOUWAL_Admin_Operations' ) ) {
			require_once AOUWAL_PLUGIN_DIR . 'admin/class-admin-operations.php';
		}
		new AOUWAL_Admin();
		AOUWAL_Admin_Operations::init();
	}

	/**
	 * Reset the request and user.
	 *
	 * @return void
	 */
	public function tear_down() {
		remove_filter( 'wp_doing_ajax', '__return_true' );
		remove_filter( 'wp_die_ajax_handler', array( $this, 'ajax_die_handler' ) );
		$_REQUEST = array();
		wp_set_current_user( 0 );
		parent::tear_down();
	}

	/**
	 * Route the AJAX die handler to the throwing test handler.
	 *
	 * @return callable
	 */
	public function ajax_die_handler() {
		return array( $this, 'wp_die_handler' );
	}

	/**
	 * Build an administrator or a subscriber.
	 *
	 * @param string $role Role.
	 * @return int
	 */
	protected function user( $role ) {
		return (int) self::factory()->user->create( array( 'role' => $role ) );
	}

	/**
	 * Dispatch an AJAX action and capture its output.
	 *
	 * @param string $action Action suffix.
	 * @return array{0:WPDieException|null,1:string}
	 */
	protected function dispatch( $action ) {
		ob_start();
		$thrown = null;
		try {
			do_action( 'wp_ajax_' . $action );
		} catch ( WPDieException $e ) {
			$thrown = $e;
		}
		$output = (string) ob_get_clean();

		return array( $thrown, $output );
	}

	/**
	 * A missing nonce is refused.
	 *
	 * @return void
	 */
	public function test_status_requires_nonce() {
		wp_set_current_user( $this->user( 'administrator' ) );
		$_REQUEST = array();

		list( $thrown, $output ) = $this->dispatch( 'aouwal_status' );

		$this->assertInstanceOf( WPDieException::class, $thrown );
		$this->assertSame( 403, $thrown->getCode() );
		$this->assertSame( '-1', $thrown->getMessage() );
		$this->assertSame( '', $output );
	}

	/**
	 * A subscriber with a valid nonce is refused by the capability check.
	 *
	 * @return void
	 */
	public function test_status_requires_capability() {
		wp_set_current_user( $this->user( 'subscriber' ) );
		$_REQUEST = array( 'nonce' => wp_create_nonce( 'aouwal_ajax' ) );

		list( $thrown, $output ) = $this->dispatch( 'aouwal_status' );

		$this->assertInstanceOf( WPDieException::class, $thrown );
		$data = json_decode( $output, true );
		$this->assertIsArray( $data );
		$this->assertFalse( $data['success'] );
		$this->assertSame( 'Permission denied.', $data['data']['message'] );
	}

	/**
	 * An administrator with a valid nonce gets the status payload.
	 *
	 * @return void
	 */
	public function test_status_works_for_admin() {
		wp_set_current_user( $this->user( 'administrator' ) );
		$_REQUEST = array( 'nonce' => wp_create_nonce( 'aouwal_ajax' ) );

		list( $thrown, $output ) = $this->dispatch( 'aouwal_status' );

		$this->assertInstanceOf( WPDieException::class, $thrown );
		$data = json_decode( $output, true );
		$this->assertIsArray( $data );
		$this->assertTrue( $data['success'] );
		$this->assertArrayHasKey( 'phase', $data['data'] );
	}

	/**
	 * Starting an export requires the capability and does not create a job.
	 *
	 * @return void
	 */
	public function test_start_requires_capability() {
		wp_set_current_user( $this->user( 'subscriber' ) );
		$_REQUEST = array( 'nonce' => wp_create_nonce( 'aouwal_ajax' ) );

		list( $thrown, $output ) = $this->dispatch( 'aouwal_start' );

		$this->assertInstanceOf( WPDieException::class, $thrown );
		$data = json_decode( $output, true );
		$this->assertFalse( $data['success'] );
		$this->assertSame( array(), (array) get_option( 'aouwal_jobs', array() ) );
	}

	/**
	 * Deleting an export requires the capability.
	 *
	 * @return void
	 */
	public function test_delete_export_requires_capability() {
		$id = str_repeat( '7', 20 );
		$this->make_job( $id, 'done' );

		wp_set_current_user( $this->user( 'subscriber' ) );
		$_REQUEST = array(
			'nonce'  => wp_create_nonce( 'aouwal_ajax' ),
			'job_id' => $id,
		);

		list( $thrown, $output ) = $this->dispatch( 'aouwal_delete_export' );

		$this->assertInstanceOf( WPDieException::class, $thrown );
		$data = json_decode( $output, true );
		$this->assertFalse( $data['success'] );
		$this->assertNotNull( ( new \AOUWAL_Exporter() )->get_job( $id ) );
	}

	/**
	 * Every registered AJAX action refuses a missing nonce.
	 *
	 * @return void
	 */
	public function test_every_ajax_action_requires_nonce() {
		$actions = $this->registered_actions();
		$this->assertNotEmpty( $actions );

		wp_set_current_user( $this->user( 'administrator' ) );

		foreach ( $actions as $action ) {
			$_REQUEST = array();

			list( $thrown, $output ) = $this->dispatch( $action );

			$this->assertInstanceOf( WPDieException::class, $thrown, $action );
			$this->assertSame( 403, $thrown->getCode(), $action );
			$this->assertSame( '', $output, $action );
		}
	}

	/**
	 * Every registered AJAX action refuses a subscriber with a valid nonce.
	 *
	 * @return void
	 */
	public function test_every_ajax_action_requires_capability() {
		$actions = $this->registered_actions();
		$this->assertNotEmpty( $actions );

		wp_set_current_user( $this->user( 'subscriber' ) );

		foreach ( $actions as $action ) {
			$_REQUEST = array( 'nonce' => wp_create_nonce( 'aouwal_ajax' ) );

			list( $thrown, $output ) = $this->dispatch( $action );

			$this->assertInstanceOf( WPDieException::class, $thrown, $action );
			$data = json_decode( $output, true );
			$this->assertIsArray( $data, $action . ': ' . $output );
			$this->assertFalse( $data['success'], $action );
			$this->assertArrayHasKey( 'message', $data['data'], $action );
			$this->assertMatchesRegularExpression( '/permission/i', (string) $data['data']['message'], $action );
		}
	}

	/**
	 * Every REST route refuses a logged-out visitor and a subscriber.
	 *
	 * @return void
	 */
	public function test_rest_routes_require_capability() {
		$server = rest_get_server();
		$routes = $server->get_routes( \AOUWAL_REST_API::NS );

		$this->assertNotEmpty( $routes );

		$request = new \WP_REST_Request( 'GET', '/' . \AOUWAL_REST_API::NS . '/status' );
		$checked = 0;

		foreach ( $routes as $handlers ) {
			foreach ( (array) $handlers as $handler ) {
				if ( empty( $handler['permission_callback'] ) ) {
					continue;
				}
				++$checked;

				wp_set_current_user( 0 );
				$this->assertFalse( (bool) call_user_func( $handler['permission_callback'], $request ) );

				wp_set_current_user( $this->user( 'subscriber' ) );
				$this->assertFalse( (bool) call_user_func( $handler['permission_callback'], $request ) );

				wp_set_current_user( $this->user( 'administrator' ) );
				$this->assertTrue( (bool) call_user_func( $handler['permission_callback'], $request ) );
			}
		}

		$this->assertGreaterThan( 0, $checked );
	}

	/**
	 * Registered plugin AJAX action suffixes.
	 *
	 * @return string[]
	 */
	protected function registered_actions() {
		$actions = array();
		foreach ( array_keys( (array) $GLOBALS['wp_filter'] ) as $hook ) {
			if ( 0 === strpos( (string) $hook, 'wp_ajax_aouwal_' ) ) {
				$actions[] = substr( (string) $hook, strlen( 'wp_ajax_' ) );
			}
		}
		sort( $actions );
		return $actions;
	}
}
