<?php
/**
 * Asset download, CSS rewrite and failure status.
 *
 * @package Aouwal_Static_Export
 */

namespace Aouwal\Tests\Integration;

use AOUWAL_Asset_Processor;
use AOUWAL_Crawler;
use AOUWAL_Writer;
use WP_Error;

/**
 * Mocks the HTTP API and runs the real asset processor.
 */
class AssetProcessorTest extends IntegrationTestCase {

	/**
	 * Queued mock responses.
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
	 * Build a writer and register the HTTP mock.
	 *
	 * @return void
	 */
	public function set_up() {
		parent::set_up();

		$this->dir    = get_temp_dir() . 'aouwal-assets-' . wp_generate_password( 6, false, false );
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
	 * Return the next queued response.
	 *
	 * @param false|array|WP_Error $preempt Preempt value.
	 * @param array                $args    Request args.
	 * @param string               $url     URL.
	 * @return array|WP_Error
	 */
	public function mock_http( $preempt, $args, $url ) {
		if ( empty( $this->queue ) ) {
			return new WP_Error( 'aouwal_test_no_response', 'No mock for ' . $url );
		}

		$next = array_shift( $this->queue );
		if ( $next instanceof WP_Error ) {
			return $next;
		}

		return array(
			'headers'  => isset( $next['headers'] ) ? $next['headers'] : array(),
			'body'     => isset( $next['body'] ) ? $next['body'] : '',
			'response' => array(
				'code'    => isset( $next['status'] ) ? (int) $next['status'] : 200,
				'message' => 'Mock',
			),
			'cookies'  => array(),
		);
	}

	/**
	 * The processor for this test.
	 *
	 * @return AOUWAL_Asset_Processor
	 */
	protected function processor() {
		return new AOUWAL_Asset_Processor( new AOUWAL_Writer( $this->dir ), new AOUWAL_Crawler() );
	}

	/**
	 * CSS url() and @import are rewritten and the targets are discovered.
	 *
	 * @return void
	 */
	public function test_css_is_rewritten() {
		$this->queue = array(
			array(
				'status'  => 200,
				'headers' => array( 'content-type' => 'text/css' ),
				'body'    => 'body{background:url("/wp-content/uploads/a.png")} @import "/wp-content/uploads/extra.css";',
			),
		);

		$result = $this->processor()->process( home_url( '/wp-content/themes/x/style.css' ), 'wp-content/themes/x/style.css' );

		$this->assertSame( 200, $result['status'] );
		$this->assertSame( '', $result['error'] );
		$this->assertFileExists( $this->dir . '/wp-content/themes/x/style.css' );

		$css = (string) file_get_contents( $this->dir . '/wp-content/themes/x/style.css' );
		$this->assertStringContainsString( 'url(../../uploads/a.png)', $css );
		$this->assertStringContainsString( '@import "../../uploads/extra.css"', $css );

		$this->assertContains( home_url( '/wp-content/uploads/a.png' ), $result['assets'] );
		$this->assertContains( home_url( '/wp-content/uploads/extra.css' ), $result['assets'] );
	}

	/**
	 * A 4xx response is a failure, not a saved error page.
	 *
	 * @return void
	 */
	public function test_http_error_is_a_failure() {
		$this->queue = array( array( 'status' => 404, 'body' => 'not found' ) );

		$result = $this->processor()->process( home_url( '/missing.png' ), 'missing.png' );

		$this->assertSame( 404, $result['status'] );
		$this->assertSame( 'HTTP 404', $result['error'] );
		$this->assertFileDoesNotExist( $this->dir . '/missing.png' );
	}

	/**
	 * A 304 is reported without writing the copied file again.
	 *
	 * @return void
	 */
	public function test_not_modified() {
		$this->queue = array( array( 'status' => 304 ) );

		$result = $this->processor()->process(
			home_url( '/asset.css' ),
			'asset.css',
			array( 'etag' => '"x"' )
		);

		$this->assertTrue( $result['not_modified'] );
		$this->assertSame( 304, $result['status'] );
		$this->assertSame( '', $result['error'] );
		$this->assertFileDoesNotExist( $this->dir . '/asset.css' );
	}

	/**
	 * A plain JavaScript file is stored unchanged.
	 *
	 * @return void
	 */
	public function test_js_is_stored() {
		$this->queue = array(
			array(
				'status'  => 200,
				'headers' => array( 'content-type' => 'application/javascript' ),
				'body'    => 'var a=1;',
			),
		);

		$result = $this->processor()->process( home_url( '/assets/app.js' ), 'assets/app.js' );

		$this->assertSame( 200, $result['status'] );
		$this->assertSame( 'var a=1;', file_get_contents( $this->dir . '/assets/app.js' ) );
	}
}
