<?php
/**
 * Network address resolution and transport pinning.
 *
 * @package Aouwal_Static_Export
 */

namespace Aouwal\Tests\Integration;

use AOUWAL_Network;

/**
 * Covers the SSRF pinning helpers.
 */
class NetworkTransportTest extends IntegrationTestCase {

	/**
	 * The transport filter added by this test, if any.
	 *
	 * @var callable|null
	 */
	protected $transport_filter = null;

	/**
	 * Remove only the filter this test installed.
	 *
	 * @return void
	 */
	public function tear_down() {
		if ( null !== $this->transport_filter ) {
			remove_filter( 'http_api_transports', $this->transport_filter );
			$this->transport_filter = null;
		}
		AOUWAL_Network::set_overrides( array() );
		parent::tear_down();
	}

	/**
	 * Force the streams transport for the current test.
	 *
	 * @return void
	 */
	protected function force_streams() {
		if ( version_compare( (string) get_bloginfo( 'version' ), '6.4', '>=' ) ) {
			$this->setExpectedDeprecated( 'http_api_transports' );
		}

		$this->transport_filter = static function () {
			return array( 'streams' );
		};

		add_filter( 'http_api_transports', $this->transport_filter );
	}

	/**
	 * Literal and loopback hosts resolve without DNS.
	 *
	 * @return void
	 */
	public function test_resolution() {
		$this->assertSame( array( '127.0.0.1' ), AOUWAL_Network::resolve_ips( 'http://localhost/' ) );
		$this->assertSame( array( '127.0.0.1' ), AOUWAL_Network::resolve_ips( 'http://127.0.0.1/' ) );
		$this->assertSame( array( '127.0.0.1' ), AOUWAL_Network::resolve_ips( 'http://[::1]/' ) );
		$this->assertSame( array( '8.8.8.8' ), AOUWAL_Network::resolve_ips( 'https://8.8.8.8/' ) );
		$this->assertSame( array( '2001:4860:4860::8888' ), AOUWAL_Network::resolve_ips( 'https://[2001:4860:4860::8888]/' ) );

		$this->assertSame( '8.8.8.8', AOUWAL_Network::resolve_ip( 'https://8.8.8.8/' ) );
		$this->assertSame( '', AOUWAL_Network::resolve_ip( '' ) );
	}

	/**
	 * Loopback target detection and username access.
	 *
	 * @return void
	 */
	public function test_loopback_and_user() {
		$this->assertTrue( AOUWAL_Network::is_loopback_target( array( 'ip' => '127.0.0.1' ) ) );
		$this->assertTrue( AOUWAL_Network::is_loopback_target( array( 'ip' => '::1' ) ) );
		$this->assertFalse( AOUWAL_Network::is_loopback_target( array( 'ip' => '8.8.8.8' ) ) );

		update_option( 'aouwal_settings', array( 'auth_user' => 'alice' ) );
		$this->assertSame( 'alice', AOUWAL_Network::username() );
	}

	/**
	 * Selected transport and pin capability agree.
	 *
	 * @return void
	 */
	public function test_transport_selection() {
		$args = array( 'timeout' => 5 );
		$url  = 'https://example.com/';

		$selected = AOUWAL_Network::selected_transport( $args, $url );
		$this->assertNotSame( '', $selected );
		$this->assertSame( AOUWAL_Network::transport_can_pin( $args, $url ), 'WP_Http_Curl' === $selected );

		$this->force_streams();

		$this->assertSame( 'WP_Http_Streams', AOUWAL_Network::selected_transport( $args, $url ) );
		$this->assertFalse( AOUWAL_Network::transport_can_pin( $args, $url ) );
	}

	/**
	 * pin_curl pins public targets and refuses private ones without opt-in.
	 *
	 * @return void
	 */
	public function test_pin_curl() {
		if ( ! defined( 'CURLOPT_RESOLVE' ) || ! function_exists( 'curl_setopt' ) ) {
			$this->markTestSkipped( 'cURL is not available.' );
		}

		$public = AOUWAL_Network::pin_curl( 'https://8.8.8.8/', false );
		$this->assertIsCallable( $public );

		$blocked = AOUWAL_Network::pin_curl( 'https://10.0.0.1/', false );
		$this->assertWPError( $blocked );
		$this->assertSame( 'aouwal_pin_blocked', $blocked->get_error_code() );

		$private = AOUWAL_Network::pin_curl( 'https://10.0.0.1/', true );
		$this->assertIsCallable( $private );

		$target = AOUWAL_Network::resolve_target( 'https://1.1.1.1/', false );
		$this->assertIsArray( $target );
		$callback = AOUWAL_Network::pin_curl( 'https://1.1.1.1/', false, $target );
		$this->assertIsCallable( $callback );
	}
}
