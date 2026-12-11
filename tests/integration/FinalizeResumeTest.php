<?php
/**
 * Finalize across several steps.
 *
 * @package Aouwal_Static_Export
 */

namespace Aouwal\Tests\Integration;

use AOUWAL_Exporter;

/**
 * Covers the resumable finalize stages and the final packaging call.
 */
class FinalizeResumeTest extends IntegrationTestCase {

	/**
	 * The chunk filter added by this test.
	 *
	 * @var callable|null
	 */
	protected $chunk_filter = null;

	/**
	 * Deterministic output settings.
	 *
	 * @return void
	 */
	public function set_up() {
		parent::set_up();

		update_option(
			'aouwal_settings',
			array(
				'page_404'          => 'builtin',
				'generate_sitemap'  => 1,
				'generate_robots'   => 1,
				'generate_llms'     => 1,
				'generate_headers'  => 0,
				'generate_htaccess' => 0,
			)
		);

		$this->chunk_filter = static function () {
			return 1;
		};

		add_filter( 'aouwal_zip_chunk_limit', $this->chunk_filter );
	}

	/**
	 * Remove only the filter this test installed.
	 *
	 * @return void
	 */
	public function tear_down() {
		if ( null !== $this->chunk_filter ) {
			remove_filter( 'aouwal_zip_chunk_limit', $this->chunk_filter );
			$this->chunk_filter = null;
		}
		parent::tear_down();
	}

	/**
	 * Each stage is persisted, and a later finalize() call finishes the job.
	 *
	 * @return void
	 */
	public function test_finalize_resumes_across_requests() {
		$id  = str_repeat( 'd', 20 );
		$job = $this->make_job( $id, AOUWAL_Exporter::PHASE_CRAWL );
		$this->add_item( $id, home_url( '/' ), 'done' );

		$exporter = new AOUWAL_Exporter();

		$writer = new \ReflectionProperty( 'AOUWAL_Exporter', 'writer' );
		$writer->setAccessible( true );
		$writer->getValue( $exporter )->set_output_dir( $job['output_dir'] );

		// Simulate a request that already entered finalize and stopped after the
		// first stage. The next request must resume from the stored stage.
		$job['phase']    = AOUWAL_Exporter::PHASE_FINALIZE;
		$job['finalize'] = array(
			'started' => true,
			'stage'   => 'redirects',
		);
		$this->call( $exporter, 'save_job', array( $job ) );

		$steps  = 0;
		$result = array();
		do {
			$current = $exporter->get_job( $id );
			$this->assertSame( AOUWAL_Exporter::PHASE_FINALIZE, $current['phase'] );

			$result = $this->call( $exporter, 'finalize_step', array( $id, $current ) );
			$this->assertNotWPError( $result, is_wp_error( $result ) ? $result->get_error_message() : '' );

			++$steps;
		} while ( is_array( $result ) && ! empty( $result['continue'] ) && $steps < 30 );

		$this->assertGreaterThan( 3, $steps, 'Finalize did not advance through several steps.' );

		// A fresh call resumes from the stored state and finishes the job.
		$done = $exporter->finalize( $id );
		$this->assertNotWPError( $done );
		$this->assertTrue( ! empty( $done['done'] ), 'Finalize did not finish: ' . wp_json_encode( $done ) );

		$job = $exporter->get_job( $id );
		$this->assertSame( AOUWAL_Exporter::PHASE_DONE, $job['phase'] );
		$this->assertFileExists( $job['zip_path'] );
		$this->assertFileExists( $job['output_dir'] . '/index.html' );
		$this->assertArrayHasKey( 'zip', $done );
	}
}
