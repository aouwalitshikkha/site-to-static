<?php
/**
 * The admin AJAX export loop.
 *
 * @package Aouwal_Static_Export
 */

namespace Aouwal\Tests\Integration;

use AOUWAL_Admin;
use AOUWAL_Exporter;
use WPDieException;
use WP_Error;

/**
 * Dispatches the real start, batch and finalize AJAX actions as an admin.
 */
class AdminExportFlowTest extends IntegrationTestCase {

	/**
	 * Register the AJAX hooks and the HTTP mock.
	 *
	 * @return void
	 */
	public function set_up() {
		parent::set_up();

		$this->set_permalink_structure( '/%postname%/' );

		update_option(
			'aouwal_settings',
			array(
				'post_types'          => array( 'post' ),
				'include_taxonomies'  => 0,
				'include_authors'     => 0,
				'include_dates'       => 0,
				'include_feeds'       => 0,
				'include_attachments' => 0,
				'page_404'            => 'builtin',
				'search_engine'       => 'none',
				'generate_sitemap'    => 1,
				'generate_robots'     => 0,
				'generate_llms'       => 0,
				'generate_headers'    => 0,
				'generate_htaccess'   => 0,
				'retry_count'         => 0,
			)
		);

		add_filter( 'wp_doing_ajax', '__return_true' );
		add_filter( 'wp_die_ajax_handler', array( $this, 'ajax_die_handler' ) );
		add_filter( 'pre_http_request', array( $this, 'mock_http' ), 10, 3 );

		if ( ! class_exists( '\AOUWAL_Admin' ) ) {
			require_once AOUWAL_PLUGIN_DIR . 'admin/class-admin.php';
		}
		new AOUWAL_Admin();
	}

	/**
	 * Remove the filters.
	 *
	 * @return void
	 */
	public function tear_down() {
		remove_filter( 'wp_doing_ajax', '__return_true' );
		remove_filter( 'wp_die_ajax_handler', array( $this, 'ajax_die_handler' ) );
		remove_filter( 'pre_http_request', array( $this, 'mock_http' ), 10 );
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
	 * Return an HTML page for every crawl request.
	 *
	 * @param false|array|WP_Error $preempt Preempt.
	 * @param array                $args    Args.
	 * @param string               $url     URL.
	 * @return array
	 */
	public function mock_http( $preempt, $args, $url ) {
		return array(
			'headers'  => array( 'content-type' => 'text/html; charset=UTF-8' ),
			'body'     => '<html><head><title>Mock</title></head><body><p>Exported</p></body></html>',
			'response' => array(
				'code'    => 200,
				'message' => 'OK',
			),
			'cookies'  => array(),
		);
	}

	/**
	 * Dispatch an AJAX action and decode the JSON response.
	 *
	 * @param string $action Action suffix.
	 * @return array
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

		$this->assertInstanceOf( WPDieException::class, $thrown, $action . ' did not finish.' );
		$data = json_decode( $output, true );
		$this->assertIsArray( $data, $action . ': ' . $output );
		return $data;
	}

	/**
	 * Start, batch and finalize through AJAX to a finished export.
	 *
	 * @return void
	 */
	public function test_ajax_export_loop() {
		self::factory()->post->create(
			array(
				'post_title'  => 'AJAX post',
				'post_status' => 'publish',
			)
		);

		wp_set_current_user( (int) self::factory()->user->create( array( 'role' => 'administrator' ) ) );
		$nonce = wp_create_nonce( 'aouwal_ajax' );

		$_REQUEST = array( 'nonce' => $nonce );
		$start    = $this->dispatch( 'aouwal_start' );
		$this->assertTrue( $start['success'], wp_json_encode( $start ) );
		$job_id = (string) $start['data']['job_id'];
		$this->assertSame( 20, strlen( $job_id ) );

		$guard  = 0;
		$batch  = array();
		do {
			$_REQUEST = array(
				'nonce'  => $nonce,
				'job_id' => $job_id,
				'batch'  => 20,
			);
			$batch = $this->dispatch( 'aouwal_batch' );
			$this->assertTrue( $batch['success'], wp_json_encode( $batch ) );
			++$guard;
		} while ( empty( $batch['data']['done'] ) && $guard < 20 );

		$this->assertTrue( ! empty( $batch['data']['done'] ), wp_json_encode( $batch ) );

		$guard = 0;
		$fin   = array();
		do {
			$_REQUEST = array(
				'nonce'  => $nonce,
				'job_id' => $job_id,
			);
			$fin = $this->dispatch( 'aouwal_finalize' );
			$this->assertTrue( $fin['success'], wp_json_encode( $fin ) );
			++$guard;
		} while ( empty( $fin['data']['done'] ) && $guard < 10 );

		$this->assertTrue( ! empty( $fin['data']['done'] ), wp_json_encode( $fin ) );
		$this->assertArrayHasKey( 'zip', $fin['data'] );

		$job = ( new AOUWAL_Exporter() )->get_job( $job_id );
		$this->assertSame( AOUWAL_Exporter::PHASE_DONE, $job['phase'] );
		$this->assertFileExists( $job['zip_path'] );
	}
}
