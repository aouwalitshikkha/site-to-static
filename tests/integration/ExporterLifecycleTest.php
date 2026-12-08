<?php
/**
 * Destructive exporter lifecycle: retry, restore, promote and cleanup.
 *
 * @package Aouwal_Static_Export
 */

namespace Aouwal\Tests\Integration;

use AOUWAL_Environment;
use AOUWAL_Exporter;

/**
 * Covers the actions that can replace or delete an export.
 */
class ExporterLifecycleTest extends IntegrationTestCase {

	/**
	 * Retry flips failed rows back to pending and restarts the crawl.
	 *
	 * @return void
	 */
	public function test_retry_failed() {
		$id  = str_repeat( '1', 20 );
		$job = $this->make_job( $id, AOUWAL_Exporter::PHASE_DONE );
		$this->add_item( $id, home_url( '/ok/' ), 'done' );
		$this->add_item( $id, home_url( '/failed/' ), 'error' );

		$exporter = new AOUWAL_Exporter();
		$result   = $exporter->retry_failed( $id );

		$this->assertIsArray( $result );
		$this->assertSame( 1, $result['retried'] );
		$this->assertSame( AOUWAL_Exporter::PHASE_CRAWL, $result['phase'] );
		$this->assertSame( 1, (int) $result['counts']['pending'] );

		$job = $exporter->get_job( $id );
		$this->assertSame( AOUWAL_Exporter::PHASE_CRAWL, $job['phase'] );
		$this->assertSame( array(), $job['notice'] );

		$exporter->release_lock( $id );
	}

	/**
	 * Retry is refused for a running job and for a job without failures.
	 *
	 * @return void
	 */
	public function test_retry_refusals() {
		$running = str_repeat( '2', 20 );
		$this->make_job( $running, AOUWAL_Exporter::PHASE_CRAWL );
		$this->add_item( $running, home_url( '/x/' ), 'error' );

		$done = str_repeat( '3', 20 );
		$this->make_job( $done, AOUWAL_Exporter::PHASE_DONE );
		$this->add_item( $done, home_url( '/ok/' ), 'done' );

		$exporter = new AOUWAL_Exporter();

		$phase = $exporter->retry_failed( $running );
		$this->assertWPError( $phase );
		$this->assertSame( 'aouwal_retry_phase', $phase->get_error_code() );

		$nothing = $exporter->retry_failed( $done );
		$this->assertWPError( $nothing );
		$this->assertSame( 'aouwal_retry_nothing', $nothing->get_error_code() );

		$missing = $exporter->retry_failed( str_repeat( '4', 20 ) );
		$this->assertWPError( $missing );
		$this->assertSame( 'aouwal_no_job', $missing->get_error_code() );
	}

	/**
	 * Restore marks a finished job active and clear_active drops it.
	 *
	 * @return void
	 */
	public function test_restore_and_clear_active() {
		$id  = str_repeat( '5', 20 );
		$job = $this->make_job( $id, AOUWAL_Exporter::PHASE_DONE );

		$restored = AOUWAL_Exporter::restore( $id );
		$this->assertIsArray( $restored );
		$this->assertTrue( $restored['active'] );
		$this->assertGreaterThan( 0, $restored['restored_at'] );

		$active = AOUWAL_Exporter::active_job();
		$this->assertIsArray( $active );
		$this->assertSame( $id, $active['id'] );

		AOUWAL_Exporter::clear_active();
		$this->assertNull( AOUWAL_Exporter::active_job() );

		// A job whose folder is gone cannot be restored.
		$missing = str_repeat( '6', 20 );
		$row     = $this->make_job( $missing, AOUWAL_Exporter::PHASE_DONE );
		$this->rm_tree( $row['output_dir'] );
		$error = AOUWAL_Exporter::restore( $missing );
		$this->assertWPError( $error );
		$this->assertSame( 'aouwal_job_missing', $error->get_error_code() );

		$not_done = str_repeat( '7', 20 );
		$this->make_job( $not_done, AOUWAL_Exporter::PHASE_CRAWL );
		$error = AOUWAL_Exporter::restore( $not_done );
		$this->assertWPError( $error );
		$this->assertSame( 'aouwal_job_not_done', $error->get_error_code() );
	}

	/**
	 * A staging build is copied, re-zipped and saved as a production job.
	 *
	 * @return void
	 */
	public function test_promote_staging_build() {
		update_option(
			'aouwal_environments',
			array(
				'enabled' => 1,
				'active'  => 'staging',
				'staging' => array(),
			)
		);

		$id  = str_repeat( '8', 20 );
		$job = $this->make_job(
			$id,
			AOUWAL_Exporter::PHASE_DONE,
			array( 'environment' => 'staging' )
		);
		file_put_contents( $job['output_dir'] . '/about.html', '<html>staging</html>' );

		$exporter = new AOUWAL_Exporter();
		$result   = $exporter->promote( $id, false );

		$this->assertIsArray( $result, is_wp_error( $result ) ? $result->get_error_message() : '' );
		$this->assertNotSame( $id, $result['job_id'] );

		$this->dirs[] = AOUWAL_Exporter::base_dir() . '/' . $result['job_id'];

		$promoted = $exporter->get_job( $result['job_id'] );
		$this->assertSame( 'production', $promoted['environment'] );
		$this->assertSame( $id, $promoted['promoted_from'] );
		$this->assertSame( AOUWAL_Exporter::PHASE_DONE, $promoted['phase'] );
		$this->assertFileExists( $promoted['output_dir'] . '/index.html' );
		$this->assertFileExists( $promoted['output_dir'] . '/about.html' );
		$this->assertFileExists( $promoted['zip_path'] );

		@unlink( $promoted['zip_path'] );
	}

	/**
	 * Promote is refused without environments and for a production build.
	 *
	 * @return void
	 */
	public function test_promote_refusals() {
		$id  = str_repeat( '9', 20 );
		$job = $this->make_job( $id, AOUWAL_Exporter::PHASE_DONE );
		$exporter = new AOUWAL_Exporter();

		$disabled = $exporter->promote( $id );
		$this->assertWPError( $disabled );
		$this->assertSame( 'aouwal_promote_disabled', $disabled->get_error_code() );

		update_option(
			'aouwal_environments',
			array(
				'enabled' => 1,
				'active'  => 'staging',
			)
		);

		$production = $exporter->promote( $id );
		$this->assertWPError( $production );
		$this->assertSame( 'aouwal_not_staging', $production->get_error_code() );
	}

	/**
	 * Delete-all keeps the active (or newest) export and removes the rest.
	 *
	 * @return void
	 */
	public function test_delete_all_except_active() {
		$old = str_repeat( 'a', 20 );
		$new = str_repeat( 'b', 20 );

		$old_job = $this->make_job( $old, AOUWAL_Exporter::PHASE_DONE );
		$new_job = $this->make_job( $new, AOUWAL_Exporter::PHASE_DONE );

		$exporter = new AOUWAL_Exporter();
		$result   = $exporter->delete_all_except_active( false );

		$this->assertSame( 1, $result['deleted'] );
		$this->assertSame( $new, $result['kept'] );
		$this->assertNull( $exporter->get_job( $old ) );
		$this->assertNotNull( $exporter->get_job( $new ) );
		$this->assertFalse( is_dir( $old_job['output_dir'] ) );
		$this->assertTrue( is_dir( $new_job['output_dir'] ) );
	}
}
