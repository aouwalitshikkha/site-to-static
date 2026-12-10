<?php
/**
 * Network settings, TLS modes and credentials.
 *
 * @package Aouwal_Static_Export
 */

namespace Aouwal\Tests\Integration;

use AOUWAL_Network;

/**
 * Covers the accessors used by the crawler and CLI overrides.
 */
class NetworkSettingsTest extends IntegrationTestCase {

	/**
	 * Clear runtime overrides.
	 *
	 * @return void
	 */
	public function tear_down() {
		AOUWAL_Network::set_overrides( array() );
		parent::tear_down();
	}

	/**
	 * Values are clamped to their supported ranges.
	 *
	 * @return void
	 */
	public function test_clamps() {
		update_option( 'aouwal_settings', array( 'request_timeout' => 999, 'request_delay' => 9999 ) );
		$this->assertSame( 120, AOUWAL_Network::timeout() );
		$this->assertSame( 3000, AOUWAL_Network::delay_ms() );

		update_option( 'aouwal_settings', array( 'request_timeout' => 0, 'request_delay' => -5 ) );
		$this->assertSame( 1, AOUWAL_Network::timeout() );
		$this->assertSame( 0, AOUWAL_Network::delay_ms() );

		update_option( 'aouwal_settings', array() );
		$this->assertSame( 60, AOUWAL_Network::timeout() );
		$this->assertSame( 0, AOUWAL_Network::delay_ms() );
	}

	/**
	 * Origins normalize to scheme://host[:port][/path].
	 *
	 * @return void
	 */
	public function test_origin() {
		$this->assertSame( 'https://example.com:8443/base', AOUWAL_Network::sanitize_origin( 'https://Example.COM:8443/base/' ) );
		$this->assertSame( 'http://example.com', AOUWAL_Network::sanitize_origin( 'http://example.com/' ) );
		$this->assertSame( '', AOUWAL_Network::sanitize_origin( 'https://user:pass@example.com' ) );
		$this->assertSame( '', AOUWAL_Network::sanitize_origin( 'https://example.com/?x=1' ) );
		$this->assertSame( '', AOUWAL_Network::sanitize_origin( 'ftp://example.com' ) );
		$this->assertSame( '', AOUWAL_Network::sanitize_origin( 'not a url' ) );

		update_option( 'aouwal_settings', array( 'crawl_origin' => 'https://Example.com:8443/base/' ) );
		$this->assertSame( 'https://example.com:8443/base', AOUWAL_Network::origin() );
		$this->assertSame( 'example.com', AOUWAL_Network::origin_host() );
	}

	/**
	 * TLS modes decide verification and the CA bundle.
	 *
	 * @return void
	 */
	public function test_tls() {
		update_option( 'aouwal_settings', array( 'tls_mode' => 'auto' ) );
		$this->assertFalse( AOUWAL_Network::verify_tls( true ) );
		$this->assertTrue( AOUWAL_Network::verify_tls( false ) );

		update_option( 'aouwal_settings', array( 'tls_mode' => 'strict' ) );
		$this->assertTrue( AOUWAL_Network::verify_tls( true ) );

		$ca_dir = get_temp_dir() . 'aouwal-ca-' . wp_generate_password( 6, false, false );
		$this->dirs[] = $ca_dir;
		wp_mkdir_p( $ca_dir );
		$ca = $ca_dir . '/bundle.pem';
		file_put_contents( $ca, 'certificate' );

		update_option( 'aouwal_settings', array( 'tls_mode' => 'ca', 'tls_ca_file' => $ca ) );
		$this->assertTrue( AOUWAL_Network::verify_tls( true ) );
		$this->assertSame( $ca, AOUWAL_Network::ca_file() );

		update_option( 'aouwal_settings', array( 'tls_mode' => 'ca', 'tls_ca_file' => $ca . '.missing' ) );
		$this->assertSame( '', AOUWAL_Network::ca_file() );

		update_option( 'aouwal_settings', array( 'tls_mode' => 'bogus' ) );
		$this->assertSame( 'auto', AOUWAL_Network::tls_mode() );
	}

	/**
	 * Credentials decrypt and report presence without exposing the password.
	 *
	 * @return void
	 */
	public function test_credentials() {
		$blob = AOUWAL_Network::encrypt( 'secret-pass' );
		if ( is_wp_error( $blob ) ) {
			$this->markTestSkipped( 'No sodium or OpenSSL support.' );
		}

		update_option(
			'aouwal_settings',
			array(
				'auth_user' => 'alice',
				'auth_pass' => (string) $blob,
			)
		);

		$this->assertTrue( AOUWAL_Network::has_password() );
		$this->assertTrue( AOUWAL_Network::has_credentials() );
		$this->assertSame(
			array(
				'user' => 'alice',
				'pass' => 'secret-pass',
			),
			AOUWAL_Network::credentials()
		);

		update_option( 'aouwal_settings', array() );
		$this->assertFalse( AOUWAL_Network::has_credentials() );
		$this->assertSame( array( 'user' => '', 'pass' => '' ), AOUWAL_Network::credentials() );
	}

	/**
	 * CLI overrides win for one request and can be cleared.
	 *
	 * @return void
	 */
	public function test_overrides() {
		update_option( 'aouwal_settings', array( 'request_timeout' => 30, 'request_delay' => 10 ) );

		AOUWAL_Network::set_overrides(
			array(
				'request_timeout' => 5,
				'request_delay'   => 250,
				'crawl_origin'    => 'https://origin.example',
			)
		);

		$this->assertSame( 5, AOUWAL_Network::timeout() );
		$this->assertSame( 250, AOUWAL_Network::delay_ms() );
		$this->assertSame( 'https://origin.example', AOUWAL_Network::origin() );

		AOUWAL_Network::set_overrides( array() );
		$this->assertSame( 30, AOUWAL_Network::timeout() );
		$this->assertSame( 10, AOUWAL_Network::delay_ms() );
	}
}
