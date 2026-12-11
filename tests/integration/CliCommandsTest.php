<?php
/**
 * CLI inspection, deployment and maintenance commands.
 *
 * @package Aouwal_Static_Export
 */

namespace Aouwal\Tests\Integration;

use AOUWAL_Exporter;
use ReflectionProperty;
use RuntimeException;

/**
 * Runs the real command methods against stored job fixtures.
 */
class CliCommandsTest extends IntegrationTestCase {

	/**
	 * CLI instance.
	 *
	 * @var \AOUWAL_CLI
	 */
	protected $cli;

	/**
	 * Load WP-CLI stubs and the command.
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

		\WP_CLI::reset();
		$this->cli = new \AOUWAL_CLI();
	}

	/**
	 * Reset the recorded output.
	 *
	 * @return void
	 */
	public function tear_down() {
		\WP_CLI::reset();
		parent::tear_down();
	}

	/**
	 * Run a command and return the halt code.
	 *
	 * @param callable $callback Callback.
	 * @return int 0 when the command did not halt.
	 */
	protected function halt_code( callable $callback ) {
		try {
			$callback();
		} catch ( RuntimeException $e ) {
			return (int) $e->getCode();
		}
		return 0;
	}

	/**
	 * Set the protected JSON mode flag.
	 *
	 * @param bool $json Whether JSON mode is on.
	 * @return void
	 */
	protected function set_json( $json ) {
		$property = new ReflectionProperty( \AOUWAL_CLI::class, 'json' );
		$property->setAccessible( true );
		$property->setValue( $this->cli, (bool) $json );
	}

	/**
	 * line() and warning() use WP_CLI in human mode.
	 *
	 * @return void
	 */
	public function test_output_helpers() {
		$this->call( $this->cli, 'line', array( 'A line' ) );
		$this->call( $this->cli, 'warning', array( 'Careful' ) );
		$this->call( $this->cli, 'emit_error', array( 'Boom', 2 ) );

		$this->assertSame( array( 'A line' ), \WP_CLI::$messages );
		$this->assertSame( array( 'Careful' ), \WP_CLI::$warnings );
		$this->assertSame( array(), \WP_CLI::$errors, 'emit_error is a no-op outside JSON mode.' );

		$this->set_json( true );
		$this->call( $this->cli, 'line', array( 'Quiet line' ) );
		$this->call( $this->cli, 'warning', array( 'Quiet warning' ) );
		$this->assertSame( array( 'A line' ), \WP_CLI::$messages, 'JSON mode writes logs to STDERR.' );
		$this->assertSame( array( 'Careful' ), \WP_CLI::$warnings );
	}

	/**
	 * fail() stops with the requested code.
	 *
	 * @return void
	 */
	public function test_fail() {
		$this->assertSame( 2, $this->halt_code( fn() => $this->call( $this->cli, 'fail', array( 'Bad flag', 2 ) ) ) );
		$this->assertSame( 1, $this->halt_code( fn() => $this->call( $this->cli, 'fail', array( 'Bad item', 1 ) ) ) );
	}

	/**
	 * summary() builds the machine-readable payload.
	 *
	 * @return void
	 */
	public function test_summary() {
		$dir          = trailingslashit( get_temp_dir() ) . 'aouwal-cli-summary-' . wp_generate_password( 8, false );
		wp_mkdir_p( $dir );
		$this->dirs[] = $dir;

		$zip = $dir . '/summary.zip';
		file_put_contents( $zip, 'zipbytes' );

		$job = array(
			'id'       => str_repeat( 'a', 20 ),
			'mode'     => 'changed',
			'reused'   => true,
			'started'  => '2026-01-01 00:00:00',
			'finished' => '2026-01-01 00:00:30',
			'stats'    => array( 'html_in' => 2 ),
		);

		$summary = $this->call( $this->cli, 'summary', array( $job, array( 'counts' => array( 'done' => 3 ) ), '/tmp/out', $zip ) );

		$this->assertSame( $job['id'], $summary['job_id'] );
		$this->assertSame( 'changed', $summary['mode'] );
		$this->assertTrue( $summary['reused'] );
		$this->assertSame( array( 'done' => 3 ), $summary['counts'] );
		$this->assertSame( 30, $summary['duration'] );
		$this->assertSame( 8, $summary['bytes'] );
		$this->assertSame( array( 'html_in' => 2 ), $summary['stats'] );
		$this->assertSame( array(), $summary['deploy'] );
	}

	/**
	 * validate_target() rejects unsafe and ambiguous paths.
	 *
	 * @return void
	 */
	public function test_validate_target() {
		$ok = $this->call( $this->cli, 'validate_target', array( trailingslashit( get_temp_dir() ) . 'aouwal-target-ok', false, false ) );
		$this->assertIsString( $ok );
		$this->assertStringEndsWith( 'aouwal-target-ok', $ok );

		$cases = array(
			array( '', false, 'aouwal_path_empty' ),
			array( '/tmp/../etc', false, 'aouwal_path_traversal' ),
			array( untrailingslashit( ABSPATH ), false, 'aouwal_path_root' ),
			array( untrailingslashit( WP_CONTENT_DIR ), false, 'aouwal_path_root' ),
			array( trailingslashit( get_temp_dir() ) . 'aouwal-target.txt', true, 'aouwal_zip_extension' ),
		);

		foreach ( $cases as $case ) {
			$result = $this->call( $this->cli, 'validate_target', array( $case[0], $case[1], false ) );
			$this->assertWPError( $result, $case[0] );
			$this->assertSame( $case[2], $result->get_error_code(), $case[0] );
		}
	}

	/**
	 * validate_target() checks existing files and folders.
	 *
	 * @return void
	 */
	public function test_validate_existing_targets() {
		$base = trailingslashit( get_temp_dir() ) . 'aouwal-validate-' . wp_generate_password( 6, false );
		wp_mkdir_p( $base );
		$this->dirs[] = $base;

		$file = $base . '/afile.txt';
		file_put_contents( $file, 'x' );
		$result = $this->call( $this->cli, 'validate_target', array( $file, false, false ) );
		$this->assertWPError( $result );
		$this->assertSame( 'aouwal_output_file', $result->get_error_code() );

		$full = $base . '/full';
		wp_mkdir_p( $full );
		file_put_contents( $full . '/keep.txt', 'x' );
		$result = $this->call( $this->cli, 'validate_target', array( $full, false, false ) );
		$this->assertWPError( $result );
		$this->assertSame( 'aouwal_output_exists', $result->get_error_code() );
		$this->assertIsString( $this->call( $this->cli, 'validate_target', array( $full, false, true ) ) );

		$empty = $base . '/empty';
		wp_mkdir_p( $empty );
		$this->assertSame( wp_normalize_path( $empty ), $this->call( $this->cli, 'validate_target', array( $empty, false, false ) ) );

		$zip = $base . '/out.zip';
		file_put_contents( $zip, 'x' );
		$result = $this->call( $this->cli, 'validate_target', array( $zip, true, false ) );
		$this->assertWPError( $result );
		$this->assertSame( 'aouwal_zip_exists', $result->get_error_code() );
		$this->assertSame( wp_normalize_path( $zip ), $this->call( $this->cli, 'validate_target', array( $zip, true, true ) ) );

		$zipdir = $base . '/folder.zip';
		wp_mkdir_p( $zipdir );
		$result = $this->call( $this->cli, 'validate_target', array( $zipdir, true, false ) );
		$this->assertWPError( $result );
		$this->assertSame( 'aouwal_zip_dir', $result->get_error_code() );
	}

	/**
	 * publish() copies the export and refuses overlapping paths.
	 *
	 * @return void
	 */
	public function test_publish() {
		$id  = str_repeat( 'b', 20 );
		$job = $this->make_job( $id, AOUWAL_Exporter::PHASE_DONE );
		file_put_contents( $job['zip_path'], 'zip' );

		$base = trailingslashit( get_temp_dir() ) . 'aouwal-publish-' . wp_generate_password( 6, false );
		wp_mkdir_p( $base );
		$this->dirs[] = $base;

		$result = $this->call( $this->cli, 'publish', array( $job, $base . '/out', $base . '/copy.zip', false ) );
		$this->assertIsArray( $result, is_wp_error( $result ) ? $result->get_error_message() : '' );
		$this->assertFileExists( $base . '/out/index.html' );
		$this->assertFileExists( $base . '/copy.zip' );

		$overlap = $this->call( $this->cli, 'publish', array( $job, $job['output_dir'] . '/inside', '', false ) );
		$this->assertWPError( $overlap );
		$this->assertSame( 'aouwal_publish_overlap', $overlap->get_error_code() );

		$exists = $this->call( $this->cli, 'publish', array( $job, $base . '/out', '', false ) );
		$this->assertWPError( $exists );
		$this->assertSame( 'aouwal_publish_exists', $exists->get_error_code() );

		$missing = $this->call( $this->cli, 'publish', array( array( 'output_dir' => $base . '/nope' ), '', '', false ) );
		$this->assertWPError( $missing );
		$this->assertSame( 'aouwal_publish_source', $missing->get_error_code() );
	}

	/**
	 * status() reports the state of the newest export.
	 *
	 * @return void
	 */
	public function test_status() {
		$this->cli->status();
		$this->assertSame( array( 'No export has run yet.' ), \WP_CLI::$messages );

		\WP_CLI::reset();
		$id = str_repeat( 'c', 20 );
		$this->make_job( $id, AOUWAL_Exporter::PHASE_DONE, array( 'mode' => 'changed' ) );
		$this->add_item( $id, home_url( '/a/' ), 'done' );
		$this->add_item( $id, home_url( '/b/' ), 'error' );

		$this->cli->status();

		$output = implode( "\n", \WP_CLI::$messages );
		$this->assertStringContainsString( 'Job:       ' . $id, $output );
		$this->assertStringContainsString( 'Mode:      changed', $output );
		$this->assertStringContainsString( 'Phase:     done', $output );
		$this->assertStringContainsString( 'Errors:    1', $output );
		$this->assertStringContainsString( 'Reason:', $output );
	}

	/**
	 * history() prints rows for stored exports.
	 *
	 * @return void
	 */
	public function test_history() {
		$this->cli->history( array(), array() );
		$this->assertSame( array( 'No export has run yet.' ), \WP_CLI::$messages );

		\WP_CLI::reset();
		$id = str_repeat( 'd', 20 );
		$this->make_job( $id, AOUWAL_Exporter::PHASE_DONE );

		$this->cli->history( array(), array() );
		$output = implode( "\n", \WP_CLI::$messages );
		$this->assertStringContainsString( $id, $output );
		$this->assertStringContainsString( 'done', $output );
	}

	/**
	 * restore(), delete() and cancel() validate their arguments.
	 *
	 * @return void
	 */
	public function test_lifecycle_commands() {
		$this->assertSame( 1, $this->halt_code( fn() => $this->cli->restore( array(), array() ) ) );
		$this->assertSame( 1, $this->halt_code( fn() => $this->cli->delete( array(), array() ) ) );

		$id = str_repeat( 'e', 20 );
		$this->make_job( $id, AOUWAL_Exporter::PHASE_DONE );

		$this->cli->restore( array(), array( 'latest' => true ) );
		$this->assertStringContainsString( 'newest finished export is active', implode( "\n", \WP_CLI::$successes ) );

		\WP_CLI::reset();
		$this->cli->delete( array( $id ), array() );
		$this->assertNull( ( new AOUWAL_Exporter() )->get_job( $id ) );
		$this->assertStringContainsString( 'deleted', implode( "\n", \WP_CLI::$successes ) );

		$this->assertSame( 1, $this->halt_code( fn() => $this->cli->cancel() ) );
	}

	/**
	 * verify() and audit() report a finished export.
	 *
	 * @return void
	 */
	public function test_verify_and_audit() {
		$this->assertSame( 1, $this->halt_code( fn() => $this->cli->verify( array(), array() ) ) );
		$this->assertSame( 1, $this->halt_code( fn() => $this->cli->audit( array(), array() ) ) );

		$id = str_repeat( 'f', 20 );
		$this->make_job( $id, AOUWAL_Exporter::PHASE_DONE );

		\WP_CLI::$messages = array();
		$this->halt_code( fn() => $this->cli->verify( array( $id ), array() ) );
		$this->assertStringContainsString( 'pages', implode( "\n", \WP_CLI::$messages ) );

		\WP_CLI::$messages = array();
		$this->halt_code( fn() => $this->cli->audit( array( $id ), array() ) );
		$this->assertStringContainsString( 'pages', implode( "\n", \WP_CLI::$messages ) );
	}

	/**
	 * publications() and rollback() handle the empty state.
	 *
	 * @return void
	 */
	public function test_publications_and_rollback() {
		$this->cli->publications( array(), array() );
		$this->assertSame( array( 'No publications yet.' ), \WP_CLI::$messages );

		\WP_CLI::reset();
		$this->assertSame( 1, $this->halt_code( fn() => $this->cli->rollback( array(), array() ) ) );
		$this->assertSame( array( 'Use --target=github, cloudflare or netlify.' ), \WP_CLI::$errors );

		\WP_CLI::reset();
		$this->assertSame( 1, $this->halt_code( fn() => $this->cli->rollback( array(), array( 'target' => 'github' ) ) ) );
		$this->assertSame( array( 'No previous publication is available for that target.' ), \WP_CLI::$errors );
	}

	/**
	 * deploy() validates the job and the targets.
	 *
	 * @return void
	 */
	public function test_deploy() {
		$this->assertSame( 1, $this->halt_code( fn() => $this->cli->deploy( array(), array() ) ) );
		$this->assertSame( array( 'No export to deploy.' ), \WP_CLI::$errors );

		\WP_CLI::reset();
		$this->assertSame( 1, $this->halt_code( fn() => $this->cli->deploy( array(), array( 'job' => 'nope' ) ) ) );
		$this->assertSame( array( 'The job id is not valid.' ), \WP_CLI::$errors );

		\WP_CLI::reset();
		$id = str_repeat( '1', 20 );
		$this->make_job( $id, AOUWAL_Exporter::PHASE_CRAWL );
		$this->assertSame( 1, $this->halt_code( fn() => $this->cli->deploy( array(), array( 'job' => $id ) ) ) );
		$this->assertSame( array( 'Only a finished export can be deployed.' ), \WP_CLI::$errors );

		\WP_CLI::reset();
		$done = str_repeat( '2', 20 );
		$this->make_job( $done, AOUWAL_Exporter::PHASE_DONE );
		$this->assertSame( 1, $this->halt_code( fn() => $this->cli->deploy( array(), array( 'job' => $done ) ) ) );
		$this->assertStringContainsString( 'No deployment target is enabled', implode( "\n", \WP_CLI::$errors ) );

		\WP_CLI::reset();
		$this->assertSame( 2, $this->halt_code( fn() => $this->cli->deploy( array(), array( 'job' => $done, 'target' => 'github' ) ) ) );
		$this->assertStringContainsString( 'is not enabled', implode( "\n", \WP_CLI::$errors ) );
	}

	/**
	 * retry() and resume() need an export.
	 *
	 * @return void
	 */
	public function test_retry_and_resume() {
		$this->assertSame( 1, $this->halt_code( fn() => $this->cli->retry( array(), array() ) ) );
		$this->assertSame( array( 'No export to retry.' ), \WP_CLI::$errors );

		\WP_CLI::reset();
		$this->assertSame( 1, $this->halt_code( fn() => $this->cli->resume( array(), array() ) ) );
		$this->assertSame( array( 'No export to resume.' ), \WP_CLI::$errors );
	}

	/**
	 * pagefind() and compare() need a finished export.
	 *
	 * @return void
	 */
	public function test_pagefind_and_compare() {
		$this->assertSame( 1, $this->halt_code( fn() => $this->cli->pagefind( array(), array() ) ) );
		$this->assertSame( array( 'No finished export to index.' ), \WP_CLI::$errors );

		\WP_CLI::reset();
		$this->assertSame( 1, $this->halt_code( fn() => $this->cli->compare( array(), array() ) ) );
		$this->assertSame( array( 'Two finished exports are needed to compare.' ), \WP_CLI::$errors );
	}

	/**
	 * default_job_id() returns the newest finished job.
	 *
	 * @return void
	 */
	public function test_default_job_id() {
		$this->assertSame( '', $this->call( $this->cli, 'default_job_id' ) );

		$id = str_repeat( '3', 20 );
		$this->make_job( $id, AOUWAL_Exporter::PHASE_DONE );

		$this->assertSame( $id, $this->call( $this->cli, 'default_job_id' ) );
	}
}
