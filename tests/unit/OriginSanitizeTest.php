<?php
/**
 * Crawl origin normalization.
 *
 * @package Aouwal_Static_Export
 */

namespace Aouwal\Tests\Unit;

use AOUWAL_Network;
use Brain\Monkey;
use Brain\Monkey\Functions;
use PHPUnit\Framework\TestCase;

/**
 * Covers sanitize_origin().
 */
class OriginSanitizeTest extends TestCase {

	/**
	 * Set up Brain Monkey and the two WordPress functions used here.
	 *
	 * @return void
	 */
	protected function setUp(): void {
		parent::setUp();
		Monkey\setUp();

		Functions\when( 'wp_parse_url' )->alias(
			static function ( $url, $component = -1 ) {
				return parse_url( $url, $component );
			}
		);
		Functions\when( 'untrailingslashit' )->alias(
			static function ( $value ) {
				return rtrim( (string) $value, '/\\' );
			}
		);
	}

	/**
	 * Tear down Brain Monkey.
	 *
	 * @return void
	 */
	protected function tearDown(): void {
		Monkey\tearDown();
		parent::tearDown();
	}

	/**
	 * Values and their normalized form.
	 *
	 * @return array<string,array{0:string,1:string}>
	 */
	public function origin_provider() {
		return array(
			'plain https'        => array( 'https://example.com', 'https://example.com' ),
			'trailing slash'     => array( 'https://example.com/', 'https://example.com' ),
			'port and path'      => array( 'https://Example.com:8443/sub/', 'https://example.com:8443/sub' ),
			'http'               => array( 'http://example.com/base', 'http://example.com/base' ),
			'whitespace'         => array( '  https://example.com  ', 'https://example.com' ),
			'empty'              => array( '', '' ),
			'no scheme'          => array( 'example.com', '' ),
			'ftp'                => array( 'ftp://example.com', '' ),
			'credentials'        => array( 'https://user:pass@example.com', '' ),
			'query'              => array( 'https://example.com/?a=1', '' ),
			'fragment'           => array( 'https://example.com/#x', '' ),
			'nothing after colon' => array( 'https://', '' ),
		);
	}

	/**
	 * Normalize an origin.
	 *
	 * @dataProvider origin_provider
	 *
	 * @param string $value    Raw value.
	 * @param string $expected Expected result.
	 * @return void
	 */
	public function test_sanitize_origin( $value, $expected ) {
		$this->assertSame( $expected, AOUWAL_Network::sanitize_origin( $value ) );
	}
}
