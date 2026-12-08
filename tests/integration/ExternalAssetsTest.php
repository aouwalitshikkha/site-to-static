<?php
/**
 * External asset allowlist and mirroring.
 *
 * @package Aouwal_Static_Export
 */

namespace Aouwal\Tests\Integration;

use AOUWAL_Asset_Processor;
use AOUWAL_Crawler;
use AOUWAL_External_Assets;
use AOUWAL_Writer;
use WP_Error;

/**
 * Covers the allowlist gate and the CSS rewrite it controls.
 */
class ExternalAssetsTest extends IntegrationTestCase {

	/**
	 * Mock response queue.
	 *
	 * @var array
	 */
	protected $queue = array();

	/**
	 * Writer root.
	 *
	 * @var string
	 */
	protected $dir = '';

	/**
	 * Build the writer and register the HTTP mock.
	 *
	 * @return void
	 */
	public function set_up() {
		parent::set_up();

		$this->dir    = get_temp_dir() . 'aouwal-external-' . wp_generate_password( 6, false, false );
		$this->dirs[] = $this->dir;
		wp_mkdir_p( $this->dir );

		add_filter( 'pre_http_request', array( $this, 'mock_http' ), 10, 3 );
	}

	/**
	 * Remove the mock.
	 *
	 * @return void
	 */
	public function tear_down() {
		remove_filter( 'pre_http_request', array( $this, 'mock_http' ), 10 );
		$this->queue = array();
		parent::tear_down();
	}

	/**
	 * Return the next queued CSS response.
	 *
	 * @param false|array|WP_Error $preempt Preempt.
	 * @param array                $args    Args.
	 * @param string               $url     URL.
	 * @return array|WP_Error
	 */
	public function mock_http( $preempt, $args, $url ) {
		if ( empty( $this->queue ) ) {
			return new WP_Error( 'aouwal_test_no_response', 'No mock for ' . $url );
		}

		$next = array_shift( $this->queue );

		return array(
			'headers'  => array( 'content-type' => isset( $next['type'] ) ? $next['type'] : 'text/css' ),
			'body'     => (string) $next['body'],
			'response' => array(
				'code'    => 200,
				'message' => 'OK',
			),
			'cookies'  => array(),
		);
	}

	/**
	 * Process a stylesheet that references one external URL.
	 *
	 * @param string $reference Absolute external URL.
	 * @return array
	 */
	protected function process( $reference ) {
		$this->queue = array(
			array( 'body' => 'body{background:url("' . $reference . '")}' ),
		);

		$processor = new AOUWAL_Asset_Processor( new AOUWAL_Writer( $this->dir ), new AOUWAL_Crawler() );

		return $processor->process( home_url( '/wp-content/themes/x/style.css' ), 'wp-content/themes/x/style.css' );
	}

	/**
	 * Mirroring must be enabled and the host allowlisted.
	 *
	 * @return void
	 */
	public function test_allowlist() {
		$this->assertFalse( AOUWAL_External_Assets::is_allowed( 'https://fonts.googleapis.com/css2?family=Inter' ) );

		update_option( 'aouwal_settings', array( 'mirror_external_assets' => 1 ) );

		$this->assertTrue( AOUWAL_External_Assets::is_allowed( 'https://fonts.googleapis.com/css2?family=Inter' ) );
		$this->assertTrue( AOUWAL_External_Assets::is_allowed( 'https://fonts.gstatic.com/s/inter/v1/font.woff2' ) );
		$this->assertTrue( AOUWAL_External_Assets::is_allowed( 'https://sub.cdn.jsdelivr.net/npm/x.js' ) );

		$this->assertFalse( AOUWAL_External_Assets::is_allowed( 'https://evil.example.net/x.png' ) );
		$this->assertFalse( AOUWAL_External_Assets::is_allowed( 'ftp://fonts.googleapis.com/x.css' ) );
		$this->assertFalse( AOUWAL_External_Assets::is_allowed( 'not a url' ) );
	}

	/**
	 * Custom hosts accept a bare host, a wildcard and a URL, and drop junk.
	 *
	 * @return void
	 */
	public function test_custom_hosts() {
		update_option(
			'aouwal_settings',
			array(
				'mirror_external_assets' => 1,
				'external_asset_hosts'   => "https://cdn.example.com/assets\n*.images.example.org\nnot a host\n",
			)
		);

		$hosts = AOUWAL_External_Assets::hosts();
		$this->assertContains( 'cdn.example.com', $hosts );
		$this->assertContains( 'images.example.org', $hosts );
		$this->assertNotContains( 'not a host', $hosts );

		$this->assertTrue( AOUWAL_External_Assets::is_allowed( 'https://cdn.example.com/a.css' ) );
		$this->assertTrue( AOUWAL_External_Assets::is_allowed( 'https://a.images.example.org/b.png' ) );
		$this->assertFalse( AOUWAL_External_Assets::is_allowed( 'https://fonts.googleapis.com/css' ) );
	}

	/**
	 * With mirroring off the URL is left in place and nothing is downloaded.
	 *
	 * @return void
	 */
	public function test_mirroring_off_keeps_url() {
		$result = $this->process( 'https://fonts.googleapis.com/css2?family=Inter' );

		$this->assertSame( array(), $result['assets'] );
		$css = (string) file_get_contents( $this->dir . '/wp-content/themes/x/style.css' );
		$this->assertStringContainsString( 'https://fonts.googleapis.com/css2?family=Inter', $css );
	}

	/**
	 * An allowlisted host is rewritten to a local mirror path.
	 *
	 * @return void
	 */
	public function test_mirroring_rewrites_allowed_host() {
		update_option( 'aouwal_settings', array( 'mirror_external_assets' => 1 ) );

		$url    = 'https://fonts.googleapis.com/css2?family=Inter';
		$result = $this->process( $url );

		$this->assertContains( $url, $result['assets'] );

		$css = (string) file_get_contents( $this->dir . '/wp-content/themes/x/style.css' );
		$this->assertStringNotContainsString( $url, $css );
		$this->assertMatchesRegularExpression( '~assets/fonts\.googleapis\.com/css2-[a-f0-9]{8}\.css~', $css );
	}

	/**
	 * A host outside the allowlist is never mirrored, even when enabled.
	 *
	 * @return void
	 */
	public function test_mirroring_skips_unknown_host() {
		update_option( 'aouwal_settings', array( 'mirror_external_assets' => 1 ) );

		$url    = 'https://evil.example.net/tracker.png';
		$result = $this->process( $url );

		$this->assertSame( array(), $result['assets'] );
		$css = (string) file_get_contents( $this->dir . '/wp-content/themes/x/style.css' );
		$this->assertStringContainsString( $url, $css );
	}
}
