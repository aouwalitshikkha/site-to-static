<?php
/**
 * Generic REST endpoint validation.
 *
 * @package Aouwal_Static_Export
 */

namespace Aouwal\Tests\Unit;

use AOUWAL_REST_Target;
use Brain\Monkey;
use Brain\Monkey\Functions;
use PHPUnit\Framework\TestCase;

/**
 * Covers url_allowed() for the cases that do not need DNS.
 */
class RestUrlTest extends TestCase {

	/**
	 * Set up Brain Monkey and the URL parser.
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
	 * Endpoint values and whether they are allowed.
	 *
	 * @return array<string,array{0:string,1:bool}>
	 */
	public function url_provider() {
		return array(
			'plain http public host'   => array( 'http://example.com/hook', false ),
			'ftp scheme'               => array( 'ftp://127.0.0.1/hook', false ),
			'credentials'              => array( 'https://user:pass@127.0.0.1/hook', false ),
			'relative'                 => array( 'not a url', false ),
			'scheme relative'          => array( '//127.0.0.1/hook', false ),
			'http loopback'            => array( 'http://127.0.0.1/hook', true ),
			'http loopback with port'  => array( 'http://127.0.0.1:8080/hook', true ),
			'https loopback'           => array( 'https://127.0.0.1/hook', true ),
			'https ipv6 loopback'      => array( 'https://[::1]/hook', true ),
			'https localhost'          => array( 'https://localhost/hook', true ),
		);
	}

	/**
	 * Validate an endpoint.
	 *
	 * @dataProvider url_provider
	 *
	 * @param string $url      Endpoint.
	 * @param bool   $expected Expected result.
	 * @return void
	 */
	public function test_url_allowed( $url, $expected ) {
		$this->assertSame( $expected, AOUWAL_REST_Target::url_allowed( $url ) );
	}
}
