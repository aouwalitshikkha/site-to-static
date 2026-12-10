<?php
/**
 * Small filesystem and static-server bootstrap helpers.
 *
 * @package Aouwal_Static_Export
 */

namespace Aouwal\Tests\Integration;

use AOUWAL_Static_Server;
use AOUWAL_Writer;
use AOUWAL_Zip;

/**
 * Covers constructors, hooks and partial-archive cleanup.
 */
class FilesystemBootstrapTest extends IntegrationTestCase {

	/**
	 * Writer constructor and filesystem instance.
	 *
	 * @return void
	 */
	public function test_writer_bootstrap() {
		$dir = get_temp_dir() . 'aouwal-bootstrap-' . wp_generate_password( 6, false, false );
		$this->dirs[] = $dir;
		wp_mkdir_p( $dir );

		$writer = new AOUWAL_Writer( $dir );

		$this->assertSame( $dir . '/index.html', $writer->abs_path( 'index.html' ) );
		$this->assertSame( 0, $writer->get_stats()['html_in'] );
		$this->assertInstanceOf( \WP_Filesystem_Base::class, $this->call( $writer, 'filesystem' ) );
	}

	/**
	 * Zip availability and partial archive deletion.
	 *
	 * @return void
	 */
	public function test_zip_helpers() {
		$this->assertTrue( AOUWAL_Zip::available() );

		$file = get_temp_dir() . 'aouwal-partial-' . wp_generate_password( 6, false, false ) . '.zip';
		file_put_contents( $file, 'partial' );

		$zip = new AOUWAL_Zip();
		$this->call( $zip, 'delete_partial_zip', array( $file ) );

		$this->assertFileDoesNotExist( $file );
	}

	/**
	 * Static mode registers its hooks once.
	 *
	 * @return void
	 */
	public function test_static_hooks() {
		AOUWAL_Static_Server::init();

		$this->assertNotFalse( has_action( 'template_redirect', array( 'AOUWAL_Static_Server', 'maybe_serve' ) ) );
		$this->assertNotFalse( has_action( 'transition_post_status', array( 'AOUWAL_Static_Server', 'on_post_change' ) ) );
		$this->assertNotFalse( has_action( 'switch_theme', array( 'AOUWAL_Static_Server', 'on_template_change' ) ) );
	}

	/**
	 * With static mode off, maybe_serve and refresh are no-ops.
	 *
	 * @return void
	 */
	public function test_disabled_static_mode() {
		update_option( 'aouwal_settings', array( 'serve_static' => 0 ) );
		$_SERVER['REQUEST_METHOD'] = 'GET';
		$_SERVER['REQUEST_URI']    = '/';

		AOUWAL_Static_Server::maybe_serve();
		AOUWAL_Static_Server::refresh();

		$this->assertFalse( AOUWAL_Static_Server::enabled() );

		unset( $_SERVER['REQUEST_METHOD'], $_SERVER['REQUEST_URI'] );
	}

	/**
	 * With static mode on but no finished job, maybe_serve returns safely.
	 *
	 * @return void
	 */
	public function test_no_job_is_served() {
		update_option( 'aouwal_settings', array( 'serve_static' => 1 ) );
		$_SERVER['REQUEST_METHOD'] = 'GET';
		$_SERVER['REQUEST_URI']    = '/';

		AOUWAL_Static_Server::maybe_serve();

		$this->assertTrue( AOUWAL_Static_Server::enabled() );

		unset( $_SERVER['REQUEST_METHOD'], $_SERVER['REQUEST_URI'] );
	}
}
