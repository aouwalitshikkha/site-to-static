<?php
/**
 * Admin operations AJAX handlers: page list and bulk delete.
 *
 * @package Aouwal_Static_Export
 */

namespace Aouwal\Tests\Integration;

use AOUWAL_Admin_Operations;
use AOUWAL_Exporter;
use WPDieException;

/**
 * Dispatches the real wp_ajax_ hooks as an administrator.
 */
class AjaxOperationsTest extends IntegrationTestCase {

	/**
	 * Register the handlers.
	 *
	 * @return void
	 */
	public function set_up() {
		parent::set_up();

		add_filter( 'wp_doing_ajax', '__return_true' );
		add_filter( 'wp_die_ajax_handler', array( $this, 'ajax_die_handler' ) );

		if ( ! class_exists( '\AOUWAL_Admin_Operations' ) ) {
			require_once AOUWAL_PLUGIN_DIR . 'admin/class-admin-operations.php';
		}
		AOUWAL_Admin_Operations::init();
	}

	/**
	 * Reset request state.
	 *
	 * @return void
	 */
	public function tear_down() {
		remove_filter( 'wp_doing_ajax', '__return_true' );
		remove_filter( 'wp_die_ajax_handler', array( $this, 'ajax_die_handler' ) );
		$_POST    = array();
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
	 * Dispatch one action as an administrator.
	 *
	 * @param string $action Action suffix.
	 * @param array  $post   POST fields.
	 * @return array
	 */
	protected function dispatch( $action, array $post = array() ) {
		wp_set_current_user( (int) self::factory()->user->create( array( 'role' => 'administrator' ) ) );

		$_POST    = array_merge( array( 'nonce' => wp_create_nonce( 'aouwal_ajax' ) ), $post );
		$_REQUEST = $_POST;

		ob_start();
		$thrown = null;
		try {
			do_action( 'wp_ajax_' . $action );
		} catch ( WPDieException $e ) {
			$thrown = $e;
		}
		$output = (string) ob_get_clean();

		$this->assertInstanceOf( WPDieException::class, $thrown, $action . ' did not finish.' );
		$data = json_decode( $output, true );
		$this->assertIsArray( $data, $action . ': ' . $output );

		return $data;
	}

	/**
	 * The page list is served for a stored job and refused otherwise.
	 *
	 * @return void
	 */
	public function test_pages() {
		$id = str_repeat( 'a', 20 );
		$this->make_job( $id, AOUWAL_Exporter::PHASE_DONE );

		$data = $this->dispatch( 'aouwal_pages', array( 'job_id' => $id ) );
		$this->assertTrue( $data['success'] );
		$this->assertSame( array( 'index.html' ), $data['data']['pages'] );

		$data = $this->dispatch( 'aouwal_pages', array( 'job_id' => 'bad' ) );
		$this->assertFalse( $data['success'] );
		$this->assertSame( 'Export job not found.', $data['data']['message'] );

		$data = $this->dispatch( 'aouwal_pages', array( 'job_id' => str_repeat( 'b', 20 ) ) );
		$this->assertTrue( $data['success'] );
		$this->assertSame( array(), $data['data']['pages'] );
	}

	/**
	 * Deleting old exports keeps the newest finished one.
	 *
	 * @return void
	 */
	public function test_delete_old() {
		$old = str_repeat( 'c', 20 );
		$new = str_repeat( 'd', 20 );
		$this->make_job( $old, AOUWAL_Exporter::PHASE_DONE );
		$this->make_job( $new, AOUWAL_Exporter::PHASE_DONE );

		$data = $this->dispatch( 'aouwal_delete_old' );

		$this->assertTrue( $data['success'] );
		$this->assertSame( 1, (int) $data['data']['result']['deleted'] );
		$this->assertSame( $new, $data['data']['result']['kept'] );
		$this->assertStringContainsString( '1 export deleted', $data['data']['message'] );

		$exporter = new AOUWAL_Exporter();
		$this->assertNull( $exporter->get_job( $old ) );
		$this->assertNotNull( $exporter->get_job( $new ) );
	}

	/**
	 * With only one stored export the bulk delete reports zero.
	 *
	 * @return void
	 */
	public function test_delete_old_single() {
		$id = str_repeat( 'e', 20 );
		$this->make_job( $id, AOUWAL_Exporter::PHASE_DONE );

		$data = $this->dispatch( 'aouwal_delete_old' );

		$this->assertTrue( $data['success'] );
		$this->assertSame( 0, (int) $data['data']['result']['deleted'] );
		$this->assertStringContainsString( '0 exports deleted', $data['data']['message'] );
		$this->assertNotNull( ( new AOUWAL_Exporter() )->get_job( $id ) );
	}
}
