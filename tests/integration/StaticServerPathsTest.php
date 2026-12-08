<?php
/**
 * Static mode request path mapping.
 *
 * @package Aouwal_Static_Export
 */

namespace Aouwal\Tests\Integration;

use AOUWAL_Static_Server;

/**
 * Covers request_relative_path() containment rules.
 */
class StaticServerPathsTest extends IntegrationTestCase {

	/**
	 * Restore the request URI.
	 *
	 * @return void
	 */
	public function tear_down() {
		$_SERVER['REQUEST_URI'] = '/';
		parent::tear_down();
	}

	/**
	 * Request paths and their mapped local file.
	 *
	 * @return array<string,array{0:string,1:string}>
	 */
	public function path_provider() {
		return array(
			'home'           => array( '/', 'index.html' ),
			'pretty page'    => array( '/about/', 'about/index.html' ),
			'flat file'      => array( '/file.txt', 'file.txt' ),
			'nested file'    => array( '/assets/app.css', 'assets/app.css' ),
			'parent segment' => array( '/../wp-config.php', '' ),
			'encoded parent' => array( '/%2e%2e/wp-config.php', '' ),
			'mixed parent'   => array( '/safe/../secret', '' ),
			'backslash'      => array( '/foo\\bar', 'foobar' ),
			'nul byte'       => array( "/foo\0bar", 'foo_bar' ),
		);
	}

	/**
	 * Map a request path.
	 *
	 * @dataProvider path_provider
	 *
	 * @param string $uri      Request URI.
	 * @param string $expected Expected local path.
	 * @return void
	 */
	public function test_request_relative_path( $uri, $expected ) {
		$_SERVER['REQUEST_URI'] = $uri;

		$this->assertSame( $expected, $this->call( new AOUWAL_Static_Server(), 'request_relative_path' ) );
	}
}
