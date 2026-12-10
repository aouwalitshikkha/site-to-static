<?php
/**
 * Admin restore, verify, audit, compare and rollback actions.
 *
 * @package Aouwal_Static_Export
 */

namespace Aouwal\Tests\Integration;

use AOUWAL_Admin_Operations;
use AOUWAL_Deploy;
use AOUWAL_Exporter;
use WPDieException;

/**
 * Dispatches the operations AJAX handlers as an administrator.
 */
class AdminOperationsTest extends IntegrationTestCase {

	/**
	 * Register the handlers for each test.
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
	 * Remove the filters and request data.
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
	 * Restore marks a finished job active and the latest action clears it.
	 *
	 * @return void
	 */
	public function test_restore() {
		$job = $this->make_job( str_repeat( 'a', 20 ), AOUWAL_Exporter::PHASE_DONE );

		$restore = $this->dispatch( 'aouwal_restore', array( 'job_id' => $job['id'] ) );
		$this->assertTrue( $restore['success'] );
		$this->assertSame( $job['id'], $restore['data']['active_job'] );
		$this->assertGreaterThan( 0, $restore['data']['active_at'] );

		$latest = $this->dispatch( 'aouwal_restore', array( 'latest' => 1 ) );
		$this->assertTrue( $latest['success'] );
		$this->assertSame( '', $latest['data']['active_job'] );
		$this->assertNull( AOUWAL_Exporter::active_job() );
	}

	/**
	 * Verify records an integrity result on the job.
	 *
	 * @return void
	 */
	public function test_verify() {
		$job = $this->make_job( str_repeat( 'b', 20 ), AOUWAL_Exporter::PHASE_DONE );
		file_put_contents( $job['output_dir'] . '/404.html', '<html>404</html>' );
		$this->add_item( $job['id'], home_url( '/' ), 'done' );

		$result = $this->dispatch( 'aouwal_verify', array( 'job_id' => $job['id'] ) );

		$this->assertTrue( $result['success'] );
		$this->assertSame( $job['id'], $result['data']['job_id'] );
		$this->assertGreaterThanOrEqual( 1, $result['data']['pages'] );
		$this->assertArrayHasKey( 'issues', $result['data'] );

		$saved = ( new AOUWAL_Exporter() )->get_job( $job['id'] );
		$this->assertArrayHasKey( 'verify', $saved );
	}

	/**
	 * Audit records the health report on the job.
	 *
	 * @return void
	 */
	public function test_audit() {
		$job = $this->make_job( str_repeat( 'c', 20 ), AOUWAL_Exporter::PHASE_DONE );
		$this->add_item( $job['id'], home_url( '/' ), 'done' );

		$result = $this->dispatch( 'aouwal_audit', array( 'job_id' => $job['id'] ) );

		$this->assertTrue( $result['success'] );
		$this->assertSame( $job['id'], $result['data']['job_id'] );
		$this->assertArrayHasKey( 'by_type', $result['data'] );

		$saved = ( new AOUWAL_Exporter() )->get_job( $job['id'] );
		$this->assertArrayHasKey( 'audit', $saved );
	}

	/**
	 * Compare returns a result for two different finished jobs.
	 *
	 * @return void
	 */
	public function test_compare() {
		$one = $this->make_job( str_repeat( 'd', 20 ), AOUWAL_Exporter::PHASE_DONE );
		$two = $this->make_job( str_repeat( 'e', 20 ), AOUWAL_Exporter::PHASE_DONE );
		file_put_contents( $two['output_dir'] . '/about.html', '<html>about</html>' );

		$result = $this->dispatch( 'aouwal_compare', array( 'job_a' => $one['id'], 'job_b' => $two['id'] ) );
		$this->assertTrue( $result['success'] );

		$same = $this->dispatch( 'aouwal_compare', array( 'job_a' => $one['id'], 'job_b' => $one['id'] ) );
		$this->assertFalse( $same['success'] );
		$this->assertSame( 'Choose two different exports.', $same['data']['message'] );
	}

	/**
	 * Rollback reports the provider result instead of a fatal error.
	 *
	 * @return void
	 */
	public function test_rollback() {
		$job = $this->make_job( str_repeat( 'f', 20 ), AOUWAL_Exporter::PHASE_DONE );

		$map = AOUWAL_Deploy::record_publications(
			$job['id'],
			array(
				array(
					'ok'     => true,
					'target' => 'github',
					'commit' => 'commit-1',
					'url'    => 'https://example.test/1',
				),
			)
		);
		$this->assertArrayHasKey( 'github', $map );

		$result = $this->dispatch(
			'aouwal_deploy_rollback',
			array(
				'target'      => 'github',
				'publication' => $map['github'],
			)
		);

		$this->assertTrue( $result['success'] );
		$this->assertFalse( $result['data']['ok'] );
		$this->assertNotSame( '', $result['data']['message'] );

		$invalid = $this->dispatch(
			'aouwal_deploy_rollback',
			array(
				'target'      => 'github',
				'publication' => 'not-a-publication',
			)
		);
		$this->assertFalse( $invalid['success'] );
		$this->assertSame( 'That publication was not found.', $invalid['data']['message'] );
	}
}
