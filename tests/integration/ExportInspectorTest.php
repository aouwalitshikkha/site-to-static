<?php
/**
 * Export inspector path containment and preview rewriting.
 *
 * @package Aouwal_Static_Export
 */

namespace Aouwal\Tests\Integration;

use AOUWAL_Exporter;
use AOUWAL_Export_Inspector;

/**
 * Ensures the preview endpoint cannot escape the export root.
 */
class ExportInspectorTest extends IntegrationTestCase {

	/**
	 * Job and export tree for the test.
	 *
	 * @var array
	 */
	protected $job = array();

	/**
	 * Outside file.
	 *
	 * @var string
	 */
	protected $outside = '';

	/**
	 * Build a finished job with a small tree.
	 *
	 * @return void
	 */
	public function set_up() {
		parent::set_up();

		$this->job = $this->make_job( str_repeat( 'e', 20 ), AOUWAL_Exporter::PHASE_DONE );
		wp_mkdir_p( $this->job['output_dir'] . '/sub' );
		file_put_contents( $this->job['output_dir'] . '/sub/app.css', 'body{}' );
		file_put_contents( $this->job['output_dir'] . '/index.html', '<html><body><a href="/sub/app.css">x</a></body></html>' );

		$this->outside = get_temp_dir() . 'aouwal-inspector-outside-' . wp_generate_password( 8, false, false );
		$this->dirs[]  = $this->outside;
		wp_mkdir_p( $this->outside );
		file_put_contents( $this->outside . '/secret.txt', 'secret' );
	}

	/**
	 * A file inside the export is returned as an absolute path.
	 *
	 * @return void
	 */
	public function test_preview_file_inside() {
		$path = AOUWAL_Export_Inspector::preview_file( $this->job['id'], 'sub/app.css' );

		$this->assertNotSame( '', $path );
		$this->assertFileExists( $path );
		$this->assertStringEndsWith( 'sub' . DIRECTORY_SEPARATOR . 'app.css', $path );
	}

	/**
	 * Traversal, absolute paths and NUL bytes are refused.
	 *
	 * @return void
	 */
	public function test_preview_file_refuses_escape() {
		$this->assertSame( '', AOUWAL_Export_Inspector::preview_file( $this->job['id'], '../secret.txt' ) );
		$this->assertSame( '', AOUWAL_Export_Inspector::preview_file( $this->job['id'], 'sub/../../secret.txt' ) );
		$this->assertSame( '', AOUWAL_Export_Inspector::preview_file( $this->job['id'], $this->outside . '/secret.txt' ) );
		$this->assertSame( '', AOUWAL_Export_Inspector::preview_file( $this->job['id'], "bad\0.txt" ) );
		$this->assertSame( '', AOUWAL_Export_Inspector::preview_file( $this->job['id'], '' ) );
	}

	/**
	 * A symlink inside the export cannot point at an outside file.
	 *
	 * @return void
	 */
	public function test_preview_file_refuses_symlink() {
		$link = $this->job['output_dir'] . '/linked.txt';
		if ( ! @symlink( $this->outside . '/secret.txt', $link ) ) {
			$this->markTestSkipped( 'The host does not allow creating symlinks.' );
		}

		$this->assertSame( '', AOUWAL_Export_Inspector::preview_file( $this->job['id'], 'linked.txt' ) );

		@unlink( $link );
	}

	/**
	 * A job that is not finished has no preview.
	 *
	 * @return void
	 */
	public function test_preview_requires_finished_job() {
		$running = $this->make_job( str_repeat( 'f', 20 ), AOUWAL_Exporter::PHASE_CRAWL );

		$this->assertSame( '', AOUWAL_Export_Inspector::preview_file( $running['id'], 'index.html' ) );
	}

	/**
	 * Preview URLs are admin-post URLs with the job and path.
	 *
	 * @return void
	 */
	public function test_preview_url() {
		$url = AOUWAL_Export_Inspector::preview_url( $this->job['id'], '/sub/app.css' );

		$this->assertStringContainsString( 'admin-post.php', $url );
		$this->assertStringContainsString( 'action=aouwal_preview', $url );
		$this->assertStringContainsString( 'job_id=' . $this->job['id'], $url );
		$this->assertStringContainsString( 'path=sub/app.css', $url );
	}

	/**
	 * Content types cover the main preview formats.
	 *
	 * @return void
	 */
	public function test_content_type() {
		$this->assertSame( 'text/html; charset=UTF-8', AOUWAL_Export_Inspector::content_type( 'a.HTML' ) );
		$this->assertSame( 'text/css; charset=UTF-8', AOUWAL_Export_Inspector::content_type( 'a.css' ) );
		$this->assertSame( 'image/webp', AOUWAL_Export_Inspector::content_type( 'a.webp' ) );
		$this->assertSame( 'application/octet-stream', AOUWAL_Export_Inspector::content_type( 'a.bin' ) );
	}
}
