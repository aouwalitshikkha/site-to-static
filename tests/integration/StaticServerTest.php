<?php
/**
 * Static mode validators and path policy.
 *
 * @package Aouwal_Static_Export
 */

namespace Aouwal\Tests\Integration;

use AOUWAL_Exporter;
use AOUWAL_Static_Server;

/**
 * Covers ETag derivation, conditional answers, gzip variants and TTL.
 */
class StaticServerTest extends IntegrationTestCase {

	/**
	 * Reset the fake request.
	 *
	 * @return void
	 */
	public function tear_down() {
		unset( $_SERVER['HTTP_IF_NONE_MATCH'], $_SERVER['HTTP_IF_MODIFIED_SINCE'], $_SERVER['HTTP_ACCEPT_ENCODING'], $_SERVER['HTTP_X_AOUWAL_CRAWL'], $_SERVER['HTTP_RANGE'] );
		$_GET = array();
		parent::tear_down();
	}

	/**
	 * Call a protected static method.
	 *
	 * @param string $method Method.
	 * @param array  $args   Args.
	 * @return mixed
	 */
	protected function static_call( $method, array $args = array() ) {
		return $this->call( new AOUWAL_Static_Server(), $method, $args );
	}

	/**
	 * Same size and mtime with different bytes produce different ETags.
	 *
	 * @return void
	 */
	public function test_etag_tracks_bytes() {
		$dir = get_temp_dir() . 'aouwal-etag-' . wp_generate_password( 6, false, false );
		$this->dirs[] = $dir;
		wp_mkdir_p( $dir );

		$a = $dir . '/a.html';
		$b = $dir . '/b.html';
		file_put_contents( $a, 'AAAA' );
		file_put_contents( $b, 'BBBB' );
		$stamp = time() - 10;
		touch( $a, $stamp );
		touch( $b, $stamp );
		clearstatcache();

		$etag_a = $this->static_call( 'etag', array( $a, '' ) );
		$etag_b = $this->static_call( 'etag', array( $b, '' ) );

		$this->assertNotSame( $etag_a, $etag_b );
		$this->assertStringStartsWith( '"', $etag_a );

		$missing = $this->static_call( 'etag', array( $dir . '/missing.html', '' ) );
		$this->assertSame( '', $missing );
	}

	/**
	 * Conditional request matching.
	 *
	 * @return void
	 */
	public function test_request_not_modified() {
		$modified = time() - 60;
		$etag     = '"abc"';

		$_SERVER['HTTP_IF_NONE_MATCH'] = '"abc"';
		$this->assertTrue( $this->static_call( 'request_not_modified', array( $etag, $modified ) ) );

		$_SERVER['HTTP_IF_NONE_MATCH'] = 'W/"abc"';
		$this->assertTrue( $this->static_call( 'request_not_modified', array( $etag, $modified ) ) );

		$_SERVER['HTTP_IF_NONE_MATCH'] = '"other"';
		$this->assertFalse( $this->static_call( 'request_not_modified', array( $etag, $modified ) ) );

		$_SERVER['HTTP_IF_NONE_MATCH'] = '*';
		$this->assertTrue( $this->static_call( 'request_not_modified', array( $etag, $modified ) ) );

		unset( $_SERVER['HTTP_IF_NONE_MATCH'] );
		$_SERVER['HTTP_IF_MODIFIED_SINCE'] = gmdate( 'D, d M Y H:i:s', $modified ) . ' GMT';
		$this->assertTrue( $this->static_call( 'request_not_modified', array( $etag, $modified ) ) );

		$_SERVER['HTTP_IF_MODIFIED_SINCE'] = 'not a date';
		$this->assertFalse( $this->static_call( 'request_not_modified', array( $etag, $modified ) ) );

		// No validator means no 304, even with a matching date.
		$this->assertFalse( $this->static_call( 'request_not_modified', array( '', $modified ) ) );
	}

	/**
	 * Gzip variants follow the setting, the extension and Accept-Encoding.
	 *
	 * @return void
	 */
	public function test_compressed_variant() {
		$dir = get_temp_dir() . 'aouwal-gz-' . wp_generate_password( 6, false, false );
		$this->dirs[] = $dir;
		wp_mkdir_p( $dir );

		$css = $dir . '/style.css';
		file_put_contents( $css, 'body{}' );
		file_put_contents( $css . '.gz', gzencode( 'body{}' ) );

		$_SERVER['HTTP_ACCEPT_ENCODING'] = 'gzip';

		update_option( 'aouwal_settings', array( 'gzip_static' => 1 ) );
		$this->assertSame( $css . '.gz', $this->static_call( 'compressed_variant', array( $css ) ) );

		update_option( 'aouwal_settings', array( 'gzip_static' => 0 ) );
		$this->assertSame( '', $this->static_call( 'compressed_variant', array( $css ) ) );

		update_option( 'aouwal_settings', array( 'gzip_static' => 1 ) );
		unset( $_SERVER['HTTP_ACCEPT_ENCODING'] );
		$this->assertSame( '', $this->static_call( 'compressed_variant', array( $css ) ) );

		$_SERVER['HTTP_ACCEPT_ENCODING'] = 'br';
		$this->assertSame( '', $this->static_call( 'compressed_variant', array( $css ) ) );
	}

	/**
	 * Generated root files include child sitemaps.
	 *
	 * @return void
	 */
	public function test_generated_files() {
		$this->assertTrue( $this->static_call( 'is_generated_file', array( 'llms.txt' ) ) );
		$this->assertTrue( $this->static_call( 'is_generated_file', array( 'robots.txt' ) ) );
		$this->assertTrue( $this->static_call( 'is_generated_file', array( 'sitemap.xml' ) ) );
		$this->assertTrue( $this->static_call( 'is_generated_file', array( 'sitemap-12.xml' ) ) );
		$this->assertTrue( $this->static_call( 'is_generated_file', array( '404.html' ) ) );
		$this->assertFalse( $this->static_call( 'is_generated_file', array( 'random.txt' ) ) );
	}

	/**
	 * Purging removes the served copy, keeps the ZIP and queues a refresh.
	 *
	 * @return void
	 */
	public function test_purge_cache() {
		update_option( 'aouwal_settings', array( 'serve_static' => 1 ) );

		$id  = str_repeat( 'f', 20 );
		$job = $this->make_job( $id, AOUWAL_Exporter::PHASE_DONE );
		file_put_contents( $job['zip_path'], 'zip' );

		$this->assertTrue( AOUWAL_Static_Server::purge_cache() );
		$this->assertFalse( is_dir( $job['output_dir'] ) );
		$this->assertFileExists( $job['zip_path'] );
		$this->assertNotFalse( wp_next_scheduled( 'aouwal_refresh_static' ) );

		wp_clear_scheduled_hook( 'aouwal_refresh_static' );
	}

	/**
	 * The bypass list leaves dynamic requests to WordPress.
	 *
	 * @return void
	 */
	public function test_bypass_list() {
		$this->assertFalse( $this->static_call( 'should_bypass', array( 'index.html' ) ) );

		$_GET = array( 's' => 'query' ); // phpcs:ignore WordPress.Security.NonceVerification.Recommended -- Test fixture for the cache gate.
		$this->assertTrue( $this->static_call( 'should_bypass', array( 'index.html' ) ) );
		$_GET = array();

		$_SERVER['HTTP_X_AOUWAL_CRAWL'] = '1';
		$this->assertTrue( $this->static_call( 'should_bypass', array( 'index.html' ) ) );
		unset( $_SERVER['HTTP_X_AOUWAL_CRAWL'] );

		$_SERVER['HTTP_RANGE'] = 'bytes=0-99';
		$this->assertTrue( $this->static_call( 'should_bypass', array( 'index.html' ) ) );
		unset( $_SERVER['HTTP_RANGE'] );

		wp_set_current_user( self::factory()->user->create( array( 'role' => 'subscriber' ) ) );
		$this->assertTrue( $this->static_call( 'should_bypass', array( 'index.html' ) ) );
		wp_set_current_user( 0 );
	}

	/**
	 * A 404 request bypasses the cache except for generated root files.
	 *
	 * @return void
	 */
	public function test_bypass_generated_file_on_404() {
		$this->go_to( home_url( '/missing-page-' . wp_generate_password( 6, false, false ) . '/' ) );

		// go_to() parses the request but template loading sets the 404 flag.
		$GLOBALS['wp_query']->set_404();

		$this->assertTrue( is_404() );
		$this->assertTrue( $this->static_call( 'should_bypass', array( 'about/index.html' ) ) );
		$this->assertFalse( $this->static_call( 'should_bypass', array( 'robots.txt' ) ) );
		$this->assertFalse( $this->static_call( 'should_bypass', array( 'sitemap-2.xml' ) ) );

		$this->go_to( home_url( '/' ) );
	}

	/**
	 * The refresh event is created once and only when static mode is on.
	 *
	 * @return void
	 */
	public function test_schedule_refresh() {
		wp_clear_scheduled_hook( 'aouwal_refresh_static' );

		update_option( 'aouwal_settings', array( 'serve_static' => 0 ) );
		AOUWAL_Static_Server::schedule_refresh();
		$this->assertFalse( wp_next_scheduled( 'aouwal_refresh_static' ) );

		update_option( 'aouwal_settings', array( 'serve_static' => 1 ) );
		AOUWAL_Static_Server::schedule_refresh();

		$first = wp_next_scheduled( 'aouwal_refresh_static' );
		$this->assertNotFalse( $first );
		$this->assertLessThanOrEqual( time() + 10, $first );

		AOUWAL_Static_Server::schedule_refresh();
		$this->assertSame( $first, wp_next_scheduled( 'aouwal_refresh_static' ) );

		wp_clear_scheduled_hook( 'aouwal_refresh_static' );
	}

	/**
	 * A published post deletes its page, home and the posts page.
	 *
	 * @return void
	 */
	public function test_post_change_deletes_stale_pages() {
		$this->set_permalink_structure( '/%postname%/' );
		update_option( 'aouwal_settings', array( 'serve_static' => 1, 'post_types' => array( 'post' ) ) );

		$id  = str_repeat( 'a', 20 );
		$job = $this->make_job( $id, AOUWAL_Exporter::PHASE_DONE );

		$post = self::factory()->post->create_and_get(
			array(
				'post_title'  => 'Hello',
				'post_name'   => 'hello',
				'post_status' => 'publish',
			)
		);

		wp_mkdir_p( $job['output_dir'] . '/hello' );
		file_put_contents( $job['output_dir'] . '/hello/index.html', 'post' );
		file_put_contents( $job['output_dir'] . '/index.html', 'home' );

		AOUWAL_Static_Server::on_post_change( 'publish', 'publish', $post );

		$this->assertFileDoesNotExist( $job['output_dir'] . '/hello/index.html' );
		$this->assertFileDoesNotExist( $job['output_dir'] . '/index.html' );
		$this->assertNotFalse( wp_next_scheduled( 'aouwal_refresh_static' ) );

		wp_clear_scheduled_hook( 'aouwal_refresh_static' );
	}

	/**
	 * When static mode is off, a publish does not touch the export.
	 *
	 * @return void
	 */
	public function test_post_change_is_ignored_when_disabled() {
		$this->set_permalink_structure( '/%postname%/' );
		update_option( 'aouwal_settings', array( 'serve_static' => 0, 'post_types' => array( 'post' ) ) );

		$id  = str_repeat( 'b', 20 );
		$job = $this->make_job( $id, AOUWAL_Exporter::PHASE_DONE );

		$post = self::factory()->post->create_and_get(
			array(
				'post_title'  => 'Hello',
				'post_name'   => 'hello',
				'post_status' => 'publish',
			)
		);

		wp_mkdir_p( $job['output_dir'] . '/hello' );
		file_put_contents( $job['output_dir'] . '/hello/index.html', 'post' );

		AOUWAL_Static_Server::on_post_change( 'publish', 'publish', $post );

		$this->assertFileExists( $job['output_dir'] . '/hello/index.html' );
	}

	/**
	 * A template change purges the served copy and queues a rebuild.
	 *
	 * @return void
	 */
	public function test_template_change_purges() {
		update_option( 'aouwal_settings', array( 'serve_static' => 1 ) );

		$id  = str_repeat( 'c', 20 );
		$job = $this->make_job( $id, AOUWAL_Exporter::PHASE_DONE );

		AOUWAL_Static_Server::on_template_change();

		$this->assertFalse( is_dir( $job['output_dir'] ) );
		$this->assertNotFalse( wp_next_scheduled( 'aouwal_refresh_static' ) );

		wp_clear_scheduled_hook( 'aouwal_refresh_static' );
	}

	/**
	 * TTL is the configured hours in seconds, with a one-hour floor.
	 *
	 * @return void
	 */
	public function test_ttl() {
		$this->assertSame( 24 * HOUR_IN_SECONDS, AOUWAL_Static_Server::ttl() );

		update_option( 'aouwal_settings', array( 'serve_static_ttl' => 2 ) );
		$this->assertSame( 2 * HOUR_IN_SECONDS, AOUWAL_Static_Server::ttl() );
	}
}
