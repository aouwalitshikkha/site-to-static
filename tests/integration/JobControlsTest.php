<?php
/**
 * Pause, resume and cancel transitions.
 *
 * @package Aouwal_Static_Export
 */

namespace Aouwal\Tests\Integration;

use AOUWAL_Exporter;

/**
 * Covers the job phase state machine.
 */
class JobControlsTest extends IntegrationTestCase {

	/**
	 * Pause keeps the queue and output, resume restores crawl.
	 *
	 * @return void
	 */
	public function test_pause_and_resume() {
		$id  = str_repeat( '1', 20 );
		$job = $this->make_job( $id, AOUWAL_Exporter::PHASE_CRAWL );
		$this->add_item( $id, home_url( '/?p=1' ) );
		update_option( 'aouwal_export_lock', array( 'job_id' => $id, 'time' => time(), 'pid' => 0 ) );

		$ex  = new AOUWAL_Exporter();
		$res = $ex->pause( $id );

		$this->assertNotWPError( $res );
		$paused = $ex->get_job( $id );
		$this->assertSame( AOUWAL_Exporter::PHASE_PAUSED, $paused['phase'] );
		$this->assertSame( AOUWAL_Exporter::PHASE_CRAWL, $paused['paused_phase'] );
		$this->assertTrue( is_dir( $job['output_dir'] ) );
		$this->assertNull( $ex->lock_info() );

		$resumed = $ex->resume( $id );
		$this->assertNotWPError( $resumed );
		$fresh = $ex->get_job( $id );
		$this->assertSame( AOUWAL_Exporter::PHASE_CRAWL, $fresh['phase'] );
		$this->assertArrayNotHasKey( 'paused_phase', $fresh );
		$this->assertSame( $id, $ex->lock_info()['job_id'] );
	}

	/**
	 * Cancel removes output, queue and ZIP path, and releases the lock.
	 *
	 * @return void
	 */
	public function test_cancel_cleans_up() {
		$id  = str_repeat( '2', 20 );
		$job = $this->make_job( $id, AOUWAL_Exporter::PHASE_CRAWL );
		$this->add_item( $id, home_url( '/?p=2' ) );
		update_option( 'aouwal_export_lock', array( 'job_id' => $id, 'time' => time(), 'pid' => 0 ) );

		$ex  = new AOUWAL_Exporter();
		$res = $ex->cancel( $id );

		$this->assertNotWPError( $res );
		$cancelled = $ex->get_job( $id );
		$this->assertSame( AOUWAL_Exporter::PHASE_CANCELLED, $cancelled['phase'] );
		$this->assertSame( '', (string) $cancelled['zip_path'] );
		$this->assertFalse( is_dir( $job['output_dir'] ) );
		$this->assertNull( $ex->lock_info() );
		$this->assertSame( 0, (int) $ex->counts( $id )['pending'] );
		$this->assertNotEmpty( $cancelled['notice'] );
	}

	/**
	 * A cancelled job cannot be paused again.
	 *
	 * @return void
	 */
	public function test_pause_after_cancel_is_refused() {
		$id = str_repeat( '3', 20 );
		$this->make_job( $id, AOUWAL_Exporter::PHASE_CANCELLED );

		$ex  = new AOUWAL_Exporter();
		$res = $ex->pause( $id );

		$this->assertWPError( $res );
		$this->assertSame( 'aouwal_job_cancelled', $res->get_error_code() );
	}

	/**
	 * An active job cannot be deleted without cancelling it first.
	 *
	 * @return void
	 */
	public function test_delete_active_job_is_refused() {
		$id = str_repeat( '4', 20 );
		$this->make_job( $id, AOUWAL_Exporter::PHASE_CRAWL );

		$ex  = new AOUWAL_Exporter();
		$res = $ex->delete_job( $id, true );

		$this->assertWPError( $res );
		$this->assertSame( 'aouwal_job_active', $res->get_error_code() );
	}
}
