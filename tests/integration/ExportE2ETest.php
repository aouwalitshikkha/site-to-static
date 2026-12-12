<?php
/**
 * End-to-end export: full, then unchanged changed-only run.
 *
 * @package Aouwal_Static_Export
 */

namespace Aouwal\Tests\Integration;

use AOUWAL_Exporter;
use AOUWAL_Export_State;
use WP_Error;

/**
 * Runs the real start, batch and finalize pipeline with mocked HTTP pages.
 */
class ExportE2ETest extends IntegrationTestCase {

	/**
	 * Requested URLs.
	 *
	 * @var string[]
	 */
	protected $requests = array();

	/**
	 * Mock every page request and register the filter.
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
				'generate_robots'     => 1,
				'generate_llms'       => 1,
				'generate_headers'    => 0,
				'generate_htaccess'   => 0,
				'retry_count'         => 0,
			)
		);

		add_filter( 'pre_http_request', array( $this, 'mock_http' ), 10, 3 );
	}

	/**
	 * Remove the filter.
	 *
	 * @return void
	 */
	public function tear_down() {
		remove_filter( 'pre_http_request', array( $this, 'mock_http' ), 10 );
		parent::tear_down();
	}

	/**
	 * Return HTML for every page request.
	 *
	 * @param false|array|WP_Error $preempt Preempt.
	 * @param array                $args    Args.
	 * @param string               $url     URL.
	 * @return array
	 */
	public function mock_http( $preempt, $args, $url ) {
		$this->requests[] = $url;

		return array(
			'headers'  => array( 'content-type' => 'text/html; charset=UTF-8' ),
			'body'     => '<html><head><title>Mock page</title></head><body><p>Hello export</p></body></html>',
			'response' => array(
				'code'    => 200,
				'message' => 'OK',
			),
			'cookies'  => array(),
		);
	}

	/**
	 * Run a complete export and return the job row.
	 *
	 * @param string $mode full or changed.
	 * @return array
	 */
	protected function export( $mode ) {
		$settings              = (array) get_option( 'aouwal_settings', array() );
		$settings['export_mode'] = $mode;
		update_option( 'aouwal_settings', $settings );

		$ex    = new AOUWAL_Exporter();
		$start = $ex->start();
		$this->assertNotWPError( $start, is_wp_error( $start ) ? $start->get_error_message() : '' );

		$id    = (string) $start['job_id'];
		$guard = 0;

		do {
			$batch = $ex->process_batch( $id, 20 );
			$this->assertNotWPError( $batch, is_wp_error( $batch ) ? $batch->get_error_message() : '' );
			++$guard;
		} while ( empty( $batch['done'] ) && empty( $batch['paused'] ) && empty( $batch['cancelled'] ) && $guard < 50 );

		$this->assertTrue( ! empty( $batch['done'] ), 'The crawl did not finish: ' . wp_json_encode( $batch ) );

		$guard = 0;
		do {
			$fin = $ex->finalize( $id );
			$this->assertNotWPError( $fin, is_wp_error( $fin ) ? $fin->get_error_message() : '' );
			++$guard;
		} while ( is_array( $fin ) && empty( $fin['done'] ) && $guard < 20 );

		$this->assertTrue( ! empty( $fin['done'] ), 'Finalize did not finish: ' . wp_json_encode( $fin ) );

		return $ex->get_job( $id );
	}

	/**
	 * Full export creates a ZIP and pages, and a second unchanged run is
	 * changed-only and still ends with a complete export.
	 *
	 * @return void
	 */
	public function test_full_then_changed_only() {
		self::factory()->post->create( array( 'post_title' => 'First post', 'post_status' => 'publish' ) );

		$full = $this->export( 'full' );

		$this->assertSame( AOUWAL_Exporter::PHASE_DONE, $full['phase'] );
		$this->assertFileExists( $full['zip_path'] );
		$this->assertFileExists( $full['output_dir'] . '/index.html' );
		$this->assertFileExists( $full['output_dir'] . '/sitemap.xml' );
		$this->assertFileExists( $full['output_dir'] . '/robots.txt' );
		$this->assertFileExists( $full['output_dir'] . '/llms.txt' );

		$baseline = AOUWAL_Export_State::baseline();
		$this->assertIsArray( $baseline );
		$this->assertSame( $full['id'], $baseline['job_id'] );

		$first_requests = count( $this->requests );
		$this->assertGreaterThan( 0, $first_requests );

		$changed = $this->export( 'changed' );

		$this->assertSame( AOUWAL_Exporter::PHASE_DONE, $changed['phase'] );
		$this->assertFileExists( $changed['zip_path'] );
		$this->assertFileExists( $changed['output_dir'] . '/index.html' );

		$this->assertSame( $changed['id'], AOUWAL_Export_State::baseline()['job_id'] );

		$counts = ( new AOUWAL_Exporter() )->counts( $changed['id'] );
		$this->assertSame( 0, (int) $counts['error'] );
		$this->assertGreaterThan( 0, (int) $counts['skipped'] );
	}

	/**
	 * A custom post type is discovered and written at its permalink.
	 *
	 * @return void
	 */
	public function test_custom_post_type() {
		register_post_type(
			'book',
			array(
				'public'   => true,
				'label'    => 'Books',
				'rewrite'  => array( 'slug' => 'books' ),
				'supports' => array( 'title', 'editor' ),
			)
		);
		flush_rewrite_rules();

		self::factory()->post->create(
			array(
				'post_type'   => 'book',
				'post_title'  => 'A Book',
				'post_name'   => 'a-book',
				'post_status' => 'publish',
			)
		);

		$settings               = (array) get_option( 'aouwal_settings', array() );
		$settings['post_types'] = array( 'book' );
		update_option( 'aouwal_settings', $settings );

		$job = $this->export( 'full' );

		$this->assertSame( AOUWAL_Exporter::PHASE_DONE, $job['phase'] );
		$this->assertFileExists( $job['output_dir'] . '/books/a-book/index.html' );
	}

	/**
	 * Plain permalinks still export the home page and a ZIP.
	 *
	 * @return void
	 */
	public function test_plain_permalinks() {
		$this->set_permalink_structure( '' );
		self::factory()->post->create( array( 'post_title' => 'Plain post', 'post_status' => 'publish' ) );

		$job = $this->export( 'full' );

		$this->assertSame( AOUWAL_Exporter::PHASE_DONE, $job['phase'] );
		$this->assertFileExists( $job['zip_path'] );
		$this->assertFileExists( $job['output_dir'] . '/index.html' );
	}
}
