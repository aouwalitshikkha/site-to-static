<?php
/**
 * Finalize stages from 404 to ZIP.
 *
 * @package Aouwal_Static_Export
 */

namespace Aouwal\Tests\Integration;

use AOUWAL_Exporter;

/**
 * Runs the real finalize pipeline on a one-page export.
 */
class FinalizeTest extends IntegrationTestCase {

	/**
	 * A one-page job reaches done with the generated root files and a ZIP.
	 *
	 * @return void
	 */
	public function test_finalize_reaches_done() {
		update_option(
			'aouwal_settings',
			array(
				'page_404'        => 'builtin',
				'search_engine'   => 'none',
				'generate_sitemap'=> 1,
				'generate_robots' => 1,
				'generate_llms'   => 1,
				'generate_headers'=> 0,
				'generate_htaccess'=> 0,
			)
		);

		$id  = str_repeat( '9', 20 );
		$job = $this->make_job( $id, AOUWAL_Exporter::PHASE_FINALIZE );
		$this->add_item( $id, home_url( '/' ), 'done' );

		update_option( 'aouwal_export_lock', array( 'job_id' => $id, 'time' => time(), 'pid' => 0 ) );

		$ex    = new AOUWAL_Exporter();
		$res   = $ex->finalize( $id );
		$guard = 0;

		while ( is_array( $res ) && empty( $res['done'] ) && $guard < 10 ) {
			$res = $ex->finalize( $id );
			++$guard;
		}

		$this->assertNotWPError( $res, is_wp_error( $res ) ? $res->get_error_message() : '' );
		$this->assertTrue( ! empty( $res['done'] ), wp_json_encode( $res ) );

		$final = $ex->get_job( $id );
		$this->assertSame( AOUWAL_Exporter::PHASE_DONE, $final['phase'] );
		$this->assertFileExists( $job['zip_path'] );
		$this->assertFileExists( $job['output_dir'] . '/sitemap.xml' );
		$this->assertFileExists( $job['output_dir'] . '/robots.txt' );
		$this->assertFileExists( $job['output_dir'] . '/llms.txt' );
		$this->assertFileExists( $job['output_dir'] . '/404.html' );
		$this->assertFileExists( $job['output_dir'] . '/index.html' );
		$this->assertNull( $ex->lock_info() );
	}

	/**
	 * A cancelled job is never packaged.
	 *
	 * @return void
	 */
	public function test_finalize_refuses_cancelled_job() {
		$id  = str_repeat( '8', 20 );
		$job = $this->make_job( $id, AOUWAL_Exporter::PHASE_CANCELLED );

		$ex  = new AOUWAL_Exporter();
		$res = $ex->finalize( $id );

		$this->assertIsArray( $res );
		$this->assertTrue( ! empty( $res['cancelled'] ) );
		$this->assertFileDoesNotExist( $job['zip_path'] );
	}

	/**
	 * A job whose post stage completed but whose phase stayed finalize is
	 * repaired instead of being polled forever.
	 *
	 * A second finalize request reads the row before the post stage writes
	 * PHASE_DONE, then saves its own phase back. post_done stays true, so the
	 * next request used to break out of the loop without marking the job done.
	 *
	 * @return void
	 */
	public function test_finalize_repairs_completed_post_stage() {
		$id  = str_repeat( '7', 20 );
		$job = $this->make_job(
			$id,
			AOUWAL_Exporter::PHASE_FINALIZE,
			array(
				'finalize' => array(
					'stage'     => 'post',
					'started'   => true,
					'post_done' => true,
					'zip_ready' => true,
					'notices'   => array(),
					'failed'    => array(),
				),
			)
		);
		$this->add_item( $id, home_url( '/' ), 'done' );
		update_option( 'aouwal_export_lock', array( 'job_id' => $id, 'time' => time(), 'pid' => 0 ) );

		$ex  = new AOUWAL_Exporter();
		$res = $ex->finalize( $id );

		$this->assertIsArray( $res );
		$this->assertTrue( ! empty( $res['done'] ), wp_json_encode( $res ) );

		$final = $ex->get_job( $id );
		$this->assertSame( AOUWAL_Exporter::PHASE_DONE, $final['phase'] );
		$this->assertArrayHasKey( 'zip', $res );
		$this->assertNull( $ex->lock_info() );
	}
}
