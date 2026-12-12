<?php
/**
 * CLI pre-flight exit codes.
 *
 * @package Aouwal_Static_Export
 */

namespace Aouwal\Tests\Integration;

/**
 * Exercises the validation paths that must exit 2 before any crawl starts.
 */
class CliExitCodesTest extends IntegrationTestCase {

	/**
	 * Load WP-CLI and the command class with a stub.
	 *
	 * @return void
	 */
	public function set_up() {
		parent::set_up();

		require_once __DIR__ . '/fixtures/wp-cli-stub.php';
		if ( ! class_exists( '\AOUWAL_CLI' ) ) {
			require_once AOUWAL_PLUGIN_DIR . 'cli/class-cli.php';
		}
	}

	/**
	 * Run a command and return the exit code it halted with.
	 *
	 * @param array $assoc_args Arguments.
	 * @return int
	 */
	protected function exit_code( array $assoc_args ) {
		$cli = new \AOUWAL_CLI();

		try {
			$cli->run( array(), $assoc_args );
		} catch ( \RuntimeException $e ) {
			return (int) $e->getCode();
		}

		$this->fail( 'The command did not halt.' );
		return 0;
	}

	/**
	 * Invalid flags and unsafe paths stop with exit code 2.
	 *
	 * @return void
	 */
	public function test_invalid_flags_exit_2() {
		$dir = get_temp_dir() . 'aouwal-cli-' . wp_generate_password( 6, false, false );
		$this->dirs[] = $dir;
		wp_mkdir_p( $dir );

		$txt = $dir . '/site.txt';
		file_put_contents( $txt, 'x' );

		$this->assertSame( 2, $this->exit_code( array( 'format' => 'xml' ) ) );
		$this->assertSame( 2, $this->exit_code( array( 'output-dir' => ABSPATH ) ) );
		$this->assertSame( 2, $this->exit_code( array( 'output-dir' => $dir . '/../escape' ) ) );
		$this->assertSame( 2, $this->exit_code( array( 'output-dir' => $txt ) ) );
		$this->assertSame( 2, $this->exit_code( array( 'zip' => $txt ) ) );
		$this->assertSame( 2, $this->exit_code( array( 'origin' => 'ftp://example.org' ) ) );
	}

	/**
	 * An existing non-empty folder or ZIP needs --force.
	 *
	 * @return void
	 */
	public function test_existing_targets_exit_2() {
		$dir = get_temp_dir() . 'aouwal-cli-exists-' . wp_generate_password( 6, false, false );
		$this->dirs[] = $dir;
		wp_mkdir_p( $dir . '/not-empty' );
		file_put_contents( $dir . '/not-empty/index.html', 'x' );
		file_put_contents( $dir . '/existing.zip', 'x' );

		$this->assertSame( 2, $this->exit_code( array( 'output-dir' => $dir . '/not-empty' ) ) );
		$this->assertSame( 2, $this->exit_code( array( 'zip' => $dir . '/existing.zip' ) ) );
	}
}
