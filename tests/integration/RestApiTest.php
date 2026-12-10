<?php
/**
 * REST API route registration and handlers.
 *
 * @package Aouwal_Static_Export
 */

namespace Aouwal\Tests\Integration;

use AOUWAL_Exporter;
use AOUWAL_REST_API;
use AOUWAL_Settings;
use WP_REST_Request;
use WP_REST_Response;

/**
 * Covers the read and control endpoints without starting a crawl.
 */
class RestApiTest extends IntegrationTestCase {

	/**
	 * Validate job IDs.
	 *
	 * @return void
	 */
	public function test_validate_job_id() {
		$this->assertTrue( AOUWAL_REST_API::validate_job_id( str_repeat( 'a', 20 ) ) );
		$this->assertFalse( AOUWAL_REST_API::validate_job_id( str_repeat( 'A', 20 ) ) );
		$this->assertFalse( AOUWAL_REST_API::validate_job_id( 'short' ) );
		$this->assertFalse( AOUWAL_REST_API::validate_job_id( 123 ) );
	}

	/**
	 * init hooks registration and register adds every route.
	 *
	 * @return void
	 */
	public function test_routes() {
		$this->setExpectedIncorrectUsage( 'register_rest_route' );
		AOUWAL_REST_API::init();
		$this->assertNotFalse( has_action( 'rest_api_init', array( 'AOUWAL_REST_API', 'register' ) ) );

		AOUWAL_REST_API::register();
		$routes = rest_get_server()->get_routes( AOUWAL_REST_API::NS );

		$this->assertArrayHasKey( '/' . AOUWAL_REST_API::NS . '/export', $routes );
		$this->assertArrayHasKey( '/' . AOUWAL_REST_API::NS . '/status', $routes );
		$this->assertArrayHasKey( '/' . AOUWAL_REST_API::NS . '/exports', $routes );
		$this->assertArrayHasKey( '/' . AOUWAL_REST_API::NS . '/export/(?P<id>[a-f0-9]{20})/batch', $routes );
		foreach ( array( 'pause', 'resume', 'cancel' ) as $action ) {
			$this->assertArrayHasKey( '/' . AOUWAL_REST_API::NS . '/export/(?P<id>[a-f0-9]{20})/' . $action, $routes );
		}
		$this->assertArrayHasKey( '/' . AOUWAL_REST_API::NS . '/exports/(?P<id>[a-f0-9]{20})/deploy', $routes );
		$this->assertArrayHasKey( '/' . AOUWAL_REST_API::NS . '/exports/(?P<id>[a-f0-9]{20})/rollback', $routes );
		$this->assertArrayHasKey( '/' . AOUWAL_REST_API::NS . '/verify/(?P<id>[a-f0-9]{20})', $routes );
	}

	/**
	 * Status and exports return safe summaries.
	 *
	 * @return void
	 */
	public function test_status_and_exports() {
		$status = AOUWAL_REST_API::status();
		$this->assertInstanceOf( WP_REST_Response::class, $status );
		$this->assertArrayHasKey( 'job_id', $status->get_data() );

		$one = str_repeat( 'a', 20 );
		$two = str_repeat( 'b', 20 );
		$this->make_job( $one, AOUWAL_Exporter::PHASE_DONE );
		$this->make_job( $two, AOUWAL_Exporter::PHASE_DONE );

		$request = new WP_REST_Request( 'GET', '/' . AOUWAL_REST_API::NS . '/exports' );
		$request->set_param( 'limit', 1 );
		$result = AOUWAL_REST_API::exports( $request );

		$data = $result->get_data();
		$this->assertArrayHasKey( 'exports', $data );
		$this->assertCount( 1, $data['exports'] );
		$this->assertArrayNotHasKey( 'output_dir', $data['exports'][0] );
		$this->assertArrayNotHasKey( 'zip_path', $data['exports'][0] );
	}

	/**
	 * Verify returns integrity and health for a finished job.
	 *
	 * @return void
	 */
	public function test_verify() {
		$id = str_repeat( 'c', 20 );
		$job = $this->make_job( $id, AOUWAL_Exporter::PHASE_DONE );
		file_put_contents( $job['output_dir'] . '/404.html', '<html>404</html>' );

		$request = new WP_REST_Request( 'GET', '/' . AOUWAL_REST_API::NS . '/verify/' . $id );
		$request->set_param( 'id', $id );
		$result = AOUWAL_REST_API::verify( $request );

		$data = $result->get_data();
		$this->assertSame( $id, $data['job_id'] );
		$this->assertArrayHasKey( 'integrity', $data );
		$this->assertArrayHasKey( 'health', $data );
	}

	/**
	 * Control endpoints refuse bad jobs and invalid states.
	 *
	 * @return void
	 */
	public function test_error_paths() {
		$done = str_repeat( 'd', 20 );
		$this->make_job( $done, AOUWAL_Exporter::PHASE_DONE );
		update_option( 'aouwal_deploy', array() );

		$batch = new WP_REST_Request( 'POST', '/' . AOUWAL_REST_API::NS . '/export/' . str_repeat( 'e', 20 ) . '/batch' );
		$batch->set_param( 'id', str_repeat( 'e', 20 ) );
		$result = AOUWAL_REST_API::batch( $batch );
		$this->assertWPError( $result );
		$this->assertSame( 'aouwal_rest_job_not_found', $result->get_error_code() );

		$deploy = new WP_REST_Request( 'POST', '/' . AOUWAL_REST_API::NS . '/exports/' . $done . '/deploy' );
		$deploy->set_param( 'id', $done );
		$result = AOUWAL_REST_API::deploy( $deploy );
		$this->assertWPError( $result );
		$this->assertSame( 'aouwal_rest_no_target', $result->get_error_code() );

		$running = str_repeat( 'f', 20 );
		$this->make_job( $running, AOUWAL_Exporter::PHASE_CRAWL );
		$deploy = new WP_REST_Request( 'POST', '/' . AOUWAL_REST_API::NS . '/exports/' . $running . '/deploy' );
		$deploy->set_param( 'id', $running );
		$result = AOUWAL_REST_API::deploy( $deploy );
		$this->assertWPError( $result );
		$this->assertSame( 'aouwal_rest_job_not_finished', $result->get_error_code() );

		$rollback = new WP_REST_Request( 'POST', '/' . AOUWAL_REST_API::NS . '/exports/' . $done . '/rollback' );
		$rollback->set_param( 'target', 'github' );
		$rollback->set_param( 'publication', 'bad' );
		$result = AOUWAL_REST_API::rollback( $rollback );
		$this->assertWPError( $result );
		$this->assertSame( 'aouwal_rest_invalid_publication', $result->get_error_code() );

		$pause = new WP_REST_Request( 'POST', '/' . AOUWAL_REST_API::NS . '/export/' . $done . '/pause' );
		$pause->set_param( 'id', $done );
		$result = AOUWAL_REST_API::export_action( $pause );
		$this->assertWPError( $result );
	}

	/**
	 * start_export creates a job, honors the mode override and refuses a
	 * second concurrent run.
	 *
	 * @return void
	 */
	public function test_start_export() {
		$request = new WP_REST_Request( 'POST', '/' . AOUWAL_REST_API::NS . '/export' );
		$request->set_param( 'mode', 'changed' );

		$response = AOUWAL_REST_API::start_export( $request );

		$this->assertInstanceOf( WP_REST_Response::class, $response, is_wp_error( $response ) ? $response->get_error_message() : '' );
		$this->assertSame( 202, $response->get_status() );

		$data = $response->get_data();
		$this->assertMatchesRegularExpression( '/^[a-f0-9]{20}$/', $data['job_id'] );
		$this->assertSame( 'discover', $data['phase'] );
		$this->assertArrayHasKey( 'counts', $data );
		$this->assertStringContainsString( '/status', $data['status_url'] );
		$this->assertStringContainsString( '/' . $data['job_id'] . '/batch', $data['batch_url'] );

		$exporter = new AOUWAL_Exporter();
		$job      = $exporter->get_job( $data['job_id'] );
		$this->assertSame( 'changed', $job['mode'] );

		$second = AOUWAL_REST_API::start_export( new WP_REST_Request( 'POST', '/' . AOUWAL_REST_API::NS . '/export' ) );
		$this->assertWPError( $second );

		$exporter->cancel( $data['job_id'] );
		AOUWAL_Settings::set_runtime( array() );
	}

	/**
	 * The protected summary and error helpers have the expected shape.
	 *
	 * @return void
	 */
	public function test_summary_and_error() {
		$id = str_repeat( 'a', 20 );
		$this->make_job( $id, AOUWAL_Exporter::PHASE_DONE );

		$api = new AOUWAL_REST_API();
		$summary = $this->call( $api, 'summary', array( $id, new AOUWAL_Exporter() ) );

		$this->assertSame( $id, $summary['job_id'] );
		$this->assertSame( AOUWAL_Exporter::PHASE_DONE, $summary['phase'] );
		$this->assertArrayHasKey( 'counts', $summary );

		$error = $this->call( $api, 'error', array( 'test', 'Nope', 418 ) );
		$this->assertWPError( $error );
		$this->assertSame( 'aouwal_rest_test', $error->get_error_code() );
		$this->assertSame( 418, $error->get_error_data()['status'] );
	}
}
