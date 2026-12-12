<?php
/**
 * CLI success and failure exit codes.
 *
 * @package Aouwal_Static_Export
 */

namespace Aouwal\Tests\Integration;

use AOUWAL_Exporter;
use AOUWAL_Network;

/**
 * Runs the real command against mocked HTTP pages.
 */
class CliLifecycleTest extends IntegrationTestCase {

	/**
	 * HTTP status for every page request.
	 *
	 * @var int
	 */
	protected $status = 200;

	/**
	 * Cancel the running job on the next request.
	 *
	 * @var bool
	 */
	protected $cancel_next = false;

	/**
	 * Load WP-CLI, the command and deterministic settings.
	 *
	 * @return void
	 */
	public function set_up() {
		parent::set_up();

		require_once __DIR__ . '/fixtures/wp-cli-stub.php';
		require_once __DIR__ . '/fixtures/wp-cli-utils-stub.php';
		if ( ! class_exists( '\AOUWAL_CLI' ) ) {
			require_once AOUWAL_PLUGIN_DIR . 'cli/class-cli.php';
		}

		$this->set_permalink_structure( '/%postname%/' );

		update_option(
			'aouwal_settings',
			array(
				'post_types'          => array(),
				'include_taxonomies'  => 0,
				'include_authors'     => 0,
				'include_dates'       => 0,
				'include_feeds'       => 0,
				'include_attachments' => 0,
				'page_404'            => 'builtin',
				'search_engine'       => 'none',
				'generate_sitemap'    => 0,
				'generate_robots'     => 0,
				'generate_llms'       => 0,
				'generate_headers'    => 0,
				'generate_htaccess'   => 0,
				'retry_count'         => 0,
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
	 * Answer every request with the configured status.
	 *
	 * @param false|array|\WP_Error $preempt Preempt.
	 * @param array                 $args    Args.
	 * @param string                $url     URL.
	 * @return array
	 */
	public function mock_http( $preempt, $args, $url ) {
		if ( $this->cancel_next ) {
			$this->cancel_next = false;
			$exporter          = new AOUWAL_Exporter();
			$state             = $exporter->status();
			if ( ! empty( $state['job_id'] ) ) {
				$exporter->cancel( (string) $state['job_id'] );
			}
		}

		return array(
			'headers'  => array( 'content-type' => 'text/html; charset=UTF-8' ),
			'body'     => 200 === $this->status ? '<html><head><title>Page</title></head><body>ok</body></html>' : 'not found',
			'response' => array(
				'code'    => (int) $this->status,
				'message' => 200 === $this->status ? 'OK' : 'Not Found',
			),
			'cookies'  => array(),
		);
	}

	/**
	 * A clean export returns without halting.
	 *
	 * @return void
	 */
	public function test_success_exit_zero() {
		$cli = new \AOUWAL_CLI();

		try {
			$cli->run( array(), array( 'batch' => 10 ) );
		} catch ( \RuntimeException $e ) {
			$this->fail( 'The CLI halted on a clean export: ' . $e->getMessage() );
		}

		$exporter = new AOUWAL_Exporter();
		$state    = $exporter->status();
		$job      = $exporter->get_job( (string) $state['job_id'] );

		$this->assertSame( AOUWAL_Exporter::PHASE_DONE, $job['phase'] );
		$this->assertSame( 0, (int) $state['counts']['error'] );
		$this->assertFileExists( $job['zip_path'] );
	}

	/**
	 * A page that cannot be fetched makes the command exit 1.
	 *
	 * @return void
	 */
	public function test_failed_export_exit_one() {
		$this->status = 404;
		$cli          = new \AOUWAL_CLI();

		try {
			$cli->run( array(), array( 'batch' => 10 ) );
		} catch ( \RuntimeException $e ) {
			$this->assertSame( 1, (int) $e->getCode() );
			return;
		}

		$this->fail( 'The CLI did not halt with exit code 1 after a failed page.' );
	}

	/**
	 * A cancel during the crawl makes the command exit 1.
	 *
	 * @return void
	 */
	public function test_cancel_exit_one() {
		$this->cancel_next = true;
		$cli               = new \AOUWAL_CLI();

		try {
			$cli->run( array(), array( 'batch' => 1 ) );
		} catch ( \RuntimeException $e ) {
			$this->assertSame( 1, (int) $e->getCode() );

			$state = ( new AOUWAL_Exporter() )->status();
			$this->assertSame( AOUWAL_Exporter::PHASE_CANCELLED, $state['phase'] );

			return;
		}

		$this->fail( 'The CLI did not halt with exit code 1 after a cancel.' );
	}

	/**
	 * A ZIP packaging failure makes the command exit 1 and clears the
	 * partial archive without deleting the exported pages.
	 *
	 * @return void
	 */
	public function test_zip_failure_exit_one() {
		$message = 'Simulated ZIP packaging failure.';
		$filter  = static function ( $forced, $source, $zip, $offset ) use ( $message ) {
			unset( $source, $zip );
			return 0 === (int) $offset ? new \WP_Error( 'aouwal_zip_test', $message ) : $forced;
		};

		add_filter( 'aouwal_zip_chunk_error', $filter, 10, 4 );
		$cli = new \AOUWAL_CLI();

		try {
			$cli->run( array(), array( 'batch' => 10 ) );
		} catch ( \RuntimeException $e ) {
			$this->assertSame( 1, (int) $e->getCode() );

			$exporter = new AOUWAL_Exporter();
			$state    = $exporter->status();
			$job      = $exporter->get_job( (string) $state['job_id'] );

			$this->assertNotSame( AOUWAL_Exporter::PHASE_DONE, $job['phase'] );
			$this->assertStringContainsString( $message, implode( "\n", (array) $job['notice'] ) );
			$this->assertFileDoesNotExist( $job['zip_path'] );
			$this->assertFileExists( $job['output_dir'] . '/index.html' );
			$this->assertSame( false, $job['finalize']['zip_ready'] );

			remove_filter( 'aouwal_zip_chunk_error', $filter, 10 );
			return;
		}

		remove_filter( 'aouwal_zip_chunk_error', $filter, 10 );
		$this->fail( 'The CLI did not halt with exit code 1 after a ZIP packaging failure.' );
	}

	/**
	 * JSON mode also exits 1 and does not print a success summary.
	 *
	 * @return void
	 */
	public function test_zip_failure_json_exit_one() {
		$filter = static function ( $forced, $source, $zip, $offset ) {
			unset( $source, $zip );
			return 0 === (int) $offset ? new \WP_Error( 'aouwal_zip_test', 'Simulated ZIP packaging failure.' ) : $forced;
		};

		add_filter( 'aouwal_zip_chunk_error', $filter, 10, 4 );
		$cli = new \AOUWAL_CLI();

		try {
			$cli->run( array(), array( 'format' => 'json' ) );
		} catch ( \RuntimeException $e ) {
			$this->assertSame( 1, (int) $e->getCode() );

			$state = ( new AOUWAL_Exporter() )->status();
			$this->assertNotSame( AOUWAL_Exporter::PHASE_DONE, $state['phase'] );

			remove_filter( 'aouwal_zip_chunk_error', $filter, 10 );
			return;
		}

		remove_filter( 'aouwal_zip_chunk_error', $filter, 10 );
		$this->fail( 'JSON mode did not halt with exit code 1 after a ZIP failure.' );
	}

	/**
	 * JSON mode keeps the same exit behavior.
	 *
	 * @return void
	 */
	public function test_json_mode_exit_zero() {
		$cli = new \AOUWAL_CLI();

		try {
			$cli->run( array(), array( 'format' => 'json' ) );
		} catch ( \RuntimeException $e ) {
			$this->fail( 'JSON mode halted on a clean export: ' . $e->getMessage() );
		}

		$this->assertTrue( true );
	}
}

