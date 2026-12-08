<?php
/**
 * Large-site stress export. Run by the scheduled workflow, not the default suite.
 *
 * @package Aouwal_Static_Export
 */

namespace Aouwal\Tests\Stress;

use Aouwal\Tests\Integration\IntegrationTestCase;
use AOUWAL_Exporter;
use WP_Error;

/**
 * Exports a synthetic site and records time and memory.
 */
class LargeSiteTest extends IntegrationTestCase {

	/**
	 * Number of posts to create.
	 */
	const POSTS = 200;

	/**
	 * Requested URLs.
	 *
	 * @var int
	 */
	protected $requests = 0;

	/**
	 * Deterministic permalinks and settings.
	 *
	 * @return void
	 */
	public function set_up() {
		parent::set_up();

		set_time_limit( 0 );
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
				'generate_robots'     => 1,
				'generate_llms'       => 1,
				'generate_headers'    => 0,
				'generate_htaccess'   => 0,
				'minify_html'         => 1,
				'retry_count'         => 0,
				'batch_size'          => 50,
			)
		);

		add_filter( 'pre_http_request', array( $this, 'mock_http' ), 10, 3 );
	}

	/**
	 * Remove the mock.
	 *
	 * @return void
	 */
	public function tear_down() {
		remove_filter( 'pre_http_request', array( $this, 'mock_http' ), 10 );
		parent::tear_down();
	}

	/**
	 * Return a small HTML page for every request.
	 *
	 * @param false|array|WP_Error $preempt Preempt.
	 * @param array                $args    Args.
	 * @param string               $url     URL.
	 * @return array
	 */
	public function mock_http( $preempt, $args, $url ) {
		++$this->requests;

		return array(
			'headers'  => array( 'content-type' => 'text/html; charset=UTF-8' ),
			'body'     => '<html><head><title>Stress page</title></head><body><p>Stress content for ' . esc_html( $url ) . '</p></body></html>',
			'response' => array(
				'code'    => 200,
				'message' => 'OK',
			),
			'cookies'  => array(),
		);
	}

	/**
	 * Export the synthetic site and print the metrics.
	 *
	 * @return void
	 */
	public function test_large_site_export() {
		for ( $i = 1; $i <= self::POSTS; $i++ ) {
			self::factory()->post->create(
				array(
					'post_title'  => 'Stress post ' . $i,
					'post_status' => 'publish',
				)
			);
		}

		$started = microtime( true );
		$memory  = memory_get_usage( true );

		$ex    = new AOUWAL_Exporter();
		$start = $ex->start();
		$this->assertNotWPError( $start );

		$id    = (string) $start['job_id'];
		$batch = array();
		$guard = 0;

		do {
			$batch = $ex->process_batch( $id, 50 );
			$this->assertNotWPError( $batch );
			++$guard;
		} while ( empty( $batch['done'] ) && $guard < 200 );

		$this->assertTrue( ! empty( $batch['done'] ), 'Crawl did not finish.' );

		$fin   = array();
		$guard = 0;
		do {
			$fin = $ex->finalize( $id );
			$this->assertNotWPError( $fin );
			++$guard;
		} while ( is_array( $fin ) && empty( $fin['done'] ) && $guard < 50 );

		$this->assertTrue( ! empty( $fin['done'] ), 'Finalize did not finish.' );

		$job    = $ex->get_job( $id );
		$counts = $ex->counts( $id );

		$elapsed = round( microtime( true ) - $started, 2 );
		$peak    = round( memory_get_peak_usage( true ) / MB_IN_BYTES, 1 );
		$base    = round( ( memory_get_peak_usage( true ) - $memory ) / MB_IN_BYTES, 1 );
		$zip     = is_file( $job['zip_path'] ) ? filesize( $job['zip_path'] ) : 0;

		fwrite(
			STDERR,
			sprintf(
				"stress: posts=%d requests=%d done=%d errors=%d elapsed=%ss peak=%sMB growth=%sMB zip=%sKB\n",
				self::POSTS,
				$this->requests,
				(int) $counts['done'],
				(int) $counts['error'],
				$elapsed,
				$peak,
				$base,
				round( $zip / 1024 )
			)
		);

		$this->assertSame( AOUWAL_Exporter::PHASE_DONE, $job['phase'] );
		$this->assertSame( 0, (int) $counts['error'] );
		$this->assertGreaterThanOrEqual( self::POSTS, (int) $counts['done'] );
		$this->assertFileExists( $job['zip_path'] );
		$this->assertFileExists( $job['output_dir'] . '/index.html' );
		$this->assertFileExists( $job['output_dir'] . '/sitemap.xml' );
	}
}
