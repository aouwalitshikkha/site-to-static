<?php
/**
 * Cloudflare Pages and Netlify file scanning and configuration.
 *
 * @package Aouwal_Static_Export
 */

namespace Aouwal\Tests\Integration;

use AOUWAL_Deploy;
use AOUWAL_Network;
use AOUWAL_Writer;

/**
 * Covers the hashing and gating used by both targets.
 */
class DeployScanTest extends IntegrationTestCase {

	/**
	 * Call a protected static method.
	 *
	 * @param string $method Method.
	 * @param array  $args   Args.
	 * @return mixed
	 */
	protected function static_call( $method, array $args ) {
		$reflection = new \ReflectionMethod( 'AOUWAL_Deploy', $method );
		$reflection->setAccessible( true );
		return $reflection->invokeArgs( null, $args );
	}

	/**
	 * Build an export tree with configuration files.
	 *
	 * @return string
	 */
	protected function tree() {
		$dir          = get_temp_dir() . 'aouwal-deploy-' . wp_generate_password( 6, false, false );
		$this->dirs[] = $dir;
		wp_mkdir_p( $dir . '/sub' );
		wp_mkdir_p( $dir . '/functions' );

		file_put_contents( $dir . '/index.html', '<html>home</html>' );
		file_put_contents( $dir . '/sub/app.css', 'body{}' );
		file_put_contents( $dir . '/_headers', '/*' );
		file_put_contents( $dir . '/_redirects', '/a /b 301' );
		file_put_contents( $dir . '/_routes.json', '{}' );
		file_put_contents( $dir . '/_worker.js', 'export default {}' );
		file_put_contents( $dir . '/functions/hello.js', 'export function onRequest() {}' );

		return $dir;
	}

	/**
	 * Cloudflare hashes use base64 contents plus the lowercase extension, and
	 * configuration files are excluded from the asset manifest.
	 *
	 * @return void
	 */
	public function test_cloudflare_scan() {
		$dir = $this->tree();
		$fs  = AOUWAL_Writer::filesystem_instance();
		$out = array();
		$this->static_call( 'scan_cloudflare_files', array( $fs, $dir, '', &$out ) );

		$this->assertArrayHasKey( 'index.html', $out );
		$this->assertArrayHasKey( 'sub/app.css', $out );
		$this->assertArrayNotHasKey( '_headers', $out );
		$this->assertArrayNotHasKey( '_redirects', $out );
		$this->assertArrayNotHasKey( '_routes.json', $out );
		$this->assertArrayNotHasKey( '_worker.js', $out );
		$this->assertArrayNotHasKey( 'functions/hello.js', $out );

		$html = '<html>home</html>';
		$hash = substr( hash( 'sha256', base64_encode( $html ) . 'html' ), 0, 32 );
		$this->assertSame( $hash, $out['index.html']['hash'] );
		$this->assertSame( strlen( $html ), $out['index.html']['size'] );
		$this->assertSame( 'text/html', $out['index.html']['type'] );
	}

	/**
	 * Netlify hashes every file with SHA1 and keeps its size.
	 *
	 * @return void
	 */
	public function test_netlify_scan() {
		$dir = $this->tree();
		$fs  = AOUWAL_Writer::filesystem_instance();
		$out = array();
		$this->static_call( 'scan_netlify_files', array( $fs, $dir, '', &$out ) );

		$this->assertArrayHasKey( 'index.html', $out );
		$this->assertSame( sha1( '<html>home</html>' ), $out['index.html']['sha1'] );
		$this->assertSame( 17, $out['index.html']['size'] );
		$this->assertArrayHasKey( '_headers', $out );
	}

	/**
	 * Content types are mapped by extension.
	 *
	 * @return void
	 */
	public function test_content_type() {
		$this->assertSame( 'text/html', $this->static_call( 'content_type', array( 'a.HTML' ) ) );
		$this->assertSame( 'text/css', $this->static_call( 'content_type', array( 'a.css' ) ) );
		$this->assertSame( 'application/javascript', $this->static_call( 'content_type', array( 'a.js' ) ) );
		$this->assertSame( 'application/json', $this->static_call( 'content_type', array( 'a.json' ) ) );
		$this->assertSame( 'application/octet-stream', $this->static_call( 'content_type', array( 'a.bin' ) ) );
	}

	/**
	 * Cloudflare needs an account, a project and a token.
	 *
	 * @return void
	 */
	public function test_cloudflare_gating() {
		$this->assertFalse( AOUWAL_Deploy::cloudflare_configured() );

		update_option(
			'aouwal_deploy',
			array(
				'cloudflare_account_id' => 'acc',
				'cloudflare_project'    => 'proj',
				'cloudflare_token'      => (string) AOUWAL_Network::encrypt( 'token' ),
			)
		);
		$this->assertTrue( AOUWAL_Deploy::cloudflare_configured() );
	}

	/**
	 * Netlify needs a site and a token.
	 *
	 * @return void
	 */
	public function test_netlify_gating() {
		$this->assertFalse( AOUWAL_Deploy::netlify_configured() );

		update_option(
			'aouwal_deploy',
			array(
				'netlify_site_id' => 'site',
				'netlify_token'   => (string) AOUWAL_Network::encrypt( 'token' ),
			)
		);
		$this->assertTrue( AOUWAL_Deploy::netlify_configured() );
	}
}
