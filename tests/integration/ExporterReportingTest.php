<?php
/**
 * Exporter reporting and job metadata.
 *
 * @package Aouwal_Static_Export
 */

namespace Aouwal\Tests\Integration;

use AOUWAL_Exporter;
use AOUWAL_Image_Optimizer;

/**
 * Covers counts, status, health, download URLs and recorded results.
 */
class ExporterReportingTest extends IntegrationTestCase {

	/**
	 * Counts group the queue by status.
	 *
	 * @return void
	 */
	public function test_counts() {
		$id = str_repeat( 'a', 20 );
		$this->make_job( $id, AOUWAL_Exporter::PHASE_DONE );
		$this->add_item( $id, home_url( '/one/' ), 'done' );
		$this->add_item( $id, home_url( '/two/' ), 'done' );
		$this->add_item( $id, home_url( '/three/' ), 'skipped' );
		$this->add_item( $id, home_url( '/four/' ), 'error' );
		$this->add_item( $id, home_url( '/five/' ), 'pending' );

		$counts = ( new AOUWAL_Exporter() )->counts( $id );

		$this->assertSame( 2, (int) $counts['done'] );
		$this->assertSame( 1, (int) $counts['skipped'] );
		$this->assertSame( 1, (int) $counts['error'] );
		$this->assertSame( 1, (int) $counts['pending'] );
		$this->assertSame( 5, (int) $counts['total'] );
	}

	/**
	 * Status reports the newest job, or an empty shape.
	 *
	 * @return void
	 */
	public function test_status() {
		$exporter = new AOUWAL_Exporter();

		$empty = $exporter->status();
		$this->assertSame( '', $empty['job_id'] );
		$this->assertFalse( $empty['running'] );
		$this->assertSame( 0, (int) $empty['counts']['total'] );

		$id = str_repeat( 'b', 20 );
		$this->make_job( $id, AOUWAL_Exporter::PHASE_DONE );
		$this->add_item( $id, home_url( '/' ), 'done' );

		$state = $exporter->status();
		$this->assertSame( $id, $state['job_id'] );
		$this->assertSame( AOUWAL_Exporter::PHASE_DONE, $state['phase'] );
		$this->assertFalse( $state['running'] );
		$this->assertSame( 1, (int) $state['counts']['done'] );
	}

	/**
	 * The download URL carries the job and a nonce.
	 *
	 * @return void
	 */
	public function test_download_url() {
		$id  = str_repeat( 'c', 20 );
		$job = $this->make_job( $id, AOUWAL_Exporter::PHASE_DONE );
		file_put_contents( $job['zip_path'], 'zip' );

		$url = ( new AOUWAL_Exporter() )->get_download_url( $id );

		$this->assertStringContainsString( 'action=aouwal_download', $url );
		$this->assertStringContainsString( 'job_id=' . $id, $url );
		$this->assertStringContainsString( '_wpnonce=', $url );
		$this->assertFileExists( $job['zip_path'] );
	}

	/**
	 * Health groups failures by reason and keeps the origin.
	 *
	 * @return void
	 */
	public function test_health() {
		global $wpdb;

		$id = str_repeat( 'd', 20 );
		$this->make_job( $id, AOUWAL_Exporter::PHASE_DONE );
		$this->add_item( $id, home_url( '/missing/' ), 'error' );
		$this->add_item( $id, home_url( '/asset.png/' ), 'error' );

		$table = $wpdb->prefix . 'aouwal_job_items';
		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery,WordPress.DB.DirectDatabaseQuery.NoCaching -- Test fixture on the plugin table.
		$wpdb->update(
			$table,
			array(
				'http_status' => 404,
				'message'     => 'Not found',
				'attempts'    => 2,
				'origin_url'  => home_url( '/parent/' ),
			),
			array(
				'job_id'     => $id,
				'source_url' => home_url( '/missing/' ),
			)
		);

		$health = ( new AOUWAL_Exporter() )->health( $id );

		$this->assertSame( 2, (int) $health['summary']['failed'] );
		$this->assertSame( 1, (int) $health['reasons']['HTTP 404'] );
		$this->assertCount( 2, $health['failed'] );
		$this->assertSame( home_url( '/missing/' ), $health['failed'][0]['url'] );
		$this->assertSame( 2, $health['failed'][0]['attempts'] );
		$this->assertSame( home_url( '/parent/' ), $health['failed'][0]['origin'] );
	}

	/**
	 * Deploy, verify and audit results are stored on the job.
	 *
	 * @return void
	 */
	public function test_record_results() {
		$id = str_repeat( 'e', 20 );
		$this->make_job( $id, AOUWAL_Exporter::PHASE_DONE );

		$exporter = new AOUWAL_Exporter();
		$exporter->record_deploy( $id, array( array( 'target' => 'github', 'ok' => true ) ) );
		$exporter->record_verify( $id, array( 'ok' => true, 'pages' => 3 ) );
		$exporter->record_audit( $id, array( 'ok' => false, 'issues' => array() ) );

		$job = $exporter->get_job( $id );

		$this->assertSame( 'github', $job['deploy'][0]['target'] );
		$this->assertTrue( $job['verify']['ok'] );
		$this->assertSame( 3, $job['verify']['pages'] );
		$this->assertFalse( $job['audit']['ok'] );
	}

	/**
	 * Batch stat deltas merge into a job array and the option cache helper
	 * clears only the requested option when it is not autoloaded.
	 *
	 * @return void
	 */
	public function test_batch_stats_and_option_cache_helpers() {
		$exporter = new AOUWAL_Exporter();
		$job      = array( 'stats' => array( 'html_in' => 5 ) );

		$job = $this->call(
			$exporter,
			'apply_writer_stats',
			array(
				$job,
				array(
					'html_in'    => 7,
					'html_out'   => 3,
					'gzip_files' => 1,
					'gzip_bytes' => 20,
				),
			)
		);
		$this->assertSame( 12, $job['stats']['html_in'] );
		$this->assertSame( 3, $job['stats']['html_out'] );

		// An empty delta leaves the job untouched.
		$this->assertSame( $job, $this->call( $exporter, 'apply_writer_stats', array( $job, array() ) ) );

		$job = $this->call(
			$exporter,
			'apply_image_stats',
			array(
				$job,
				array(
					'converted' => 2,
					'skipped'   => 1,
					'bytes_in'  => 300,
					'bytes_out' => 100,
					'reasons'   => array( 'webp' => 1 ),
					'budget'    => true,
				),
			)
		);
		$this->assertSame( 2, $job['stats']['images_converted'] );
		$this->assertSame( 1, $job['stats']['images_budget'] );
		$this->assertSame( 1, $job['stats']['images_reasons']['webp'] );

		$this->call( $exporter, 'reset_batch_stats' );
		$this->assertSame( 0, AOUWAL_Image_Optimizer::stats()['converted'] );

		update_option( 'aouwal_jobs', array( 'kept' => 1 ), false );
		wp_cache_set( 'alloptions', array( 'blogname' => 'Test' ), 'options' );
		wp_cache_set( 'aouwal_jobs', array( 'kept' => 1 ), 'options' );
		$this->call( $exporter, 'forget_option_cache', array( 'aouwal_jobs' ) );
		$this->assertFalse( wp_cache_get( 'aouwal_jobs', 'options' ) );
		$this->assertIsArray( wp_cache_get( 'alloptions', 'options' ) );
	}
}
