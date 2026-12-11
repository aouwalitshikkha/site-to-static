<?php
/**
 * Generic REST manifest streaming and memory refusal.
 *
 * @package Aouwal_Static_Export
 */

namespace Aouwal\Tests\Integration;

use AOUWAL_REST_Target;

/**
 * Covers the streamed JSON manifest and its budget guards.
 */
class RestManifestTest extends IntegrationTestCase {

	/**
	 * Build a small export tree.
	 *
	 * @return string
	 */
	protected function tree() {
		$dir          = get_temp_dir() . 'aouwal-rest-' . wp_generate_password( 6, false, false );
		$this->dirs[] = $dir;
		wp_mkdir_p( $dir . '/sub' );
		file_put_contents( $dir . '/index.html', '<html>home</html>' );
		file_put_contents( $dir . '/sub/app.css', 'body{}' );
		file_put_contents( $dir . '/logo.svg', '<svg/>' );

		return $dir;
	}

	/**
	 * Call a protected static method.
	 *
	 * @param string $method Method.
	 * @param array  $args   Args.
	 * @return mixed
	 */
	protected function static_call( $method, array $args ) {
		$reflection = new \ReflectionMethod( 'AOUWAL_REST_Target', $method );
		$reflection->setAccessible( true );
		return $reflection->invokeArgs( null, $args );
	}

	/**
	 * The manifest is one encoded JSON array with path, size, hash and type.
	 *
	 * @return void
	 */
	public function test_manifest_json() {
		$dir    = $this->tree();
		$result = $this->static_call( 'manifest_json', array( $dir ) );

		$this->assertIsArray( $result );
		$this->assertSame( 3, $result['count'] );

		$files = json_decode( $result['json'], true );
		$this->assertIsArray( $files );
		$this->assertCount( 3, $files );

		$by_path = array();
		foreach ( $files as $file ) {
			$by_path[ $file['path'] ] = $file;
		}

		$this->assertArrayHasKey( 'index.html', $by_path );
		$this->assertSame( filesize( $dir . '/index.html' ), $by_path['index.html']['size'] );
		$this->assertSame( 64, strlen( $by_path['index.html']['sha256'] ) );
		$this->assertSame( 'text/css', $by_path['sub/app.css']['type'] );
	}

	/**
	 * A tight budget refuses the manifest before it is built.
	 *
	 * @return void
	 */
	public function test_memory_refusal() {
		$error = $this->static_call( 'manifest_memory_error', array( 10 * MB_IN_BYTES, 1 * MB_IN_BYTES, 0 ) );
		$this->assertWPError( $error );
		$this->assertSame( 'aouwal_rest_manifest_memory', $error->get_error_code() );

		$this->assertTrue( $this->static_call( 'manifest_memory_error', array( 10 * MB_IN_BYTES, 100 * MB_IN_BYTES, 0 ) ) );
	}

	/**
	 * The unlimited-memory fallback subtracts what the request already holds.
	 *
	 * @return void
	 */
	public function test_unlimited_budget_fallback() {
		if ( (int) $this->static_call( 'memory_available', array() ) > 0 ) {
			$this->markTestSkipped( 'A real memory_limit is configured; the unlimited fallback does not run.' );
		}

		$budget = static function () {
			return 512;
		};
		add_filter( 'aouwal_manifest_unlimited_memory_budget', $budget );

		$error = $this->static_call( 'manifest_memory_error', array( 1 * MB_IN_BYTES, 0, 0 ) );

		remove_filter( 'aouwal_manifest_unlimited_memory_budget', $budget );

		$this->assertWPError( $error );
		$this->assertSame( 'aouwal_rest_manifest_memory', $error->get_error_code() );
	}
}
