<?php
/**
 * Outbound endpoint validation, redirects and transport pinning.
 *
 * @package Aouwal_Static_Export
 */

namespace Aouwal\Tests\Integration;

use AOUWAL_Network;
use AOUWAL_REST_Target;
use AOUWAL_Webhooks;
use WP_Error;

/**
 * Covers the safety gate shared by REST targets and webhooks.
 */
class OutboundTargetsTest extends IntegrationTestCase {

	/**
	 * Captured requests.
	 *
	 * @var array
	 */
	protected $requests = array();

	/**
	 * The transport filter added by this test, if any.
	 *
	 * @var callable|null
	 */
	protected $transport_filter = null;

	/**
	 * Register the HTTP mock and force the streams transport.
	 *
	 * @return void
	 */
	public function set_up() {
		parent::set_up();

		$this->requests = array();
		add_filter( 'pre_http_request', array( $this, 'mock_http' ), 10, 3 );
	}

	/**
	 * Remove the mock and only the transport filter this test installed.
	 *
	 * @return void
	 */
	public function tear_down() {
		remove_filter( 'pre_http_request', array( $this, 'mock_http' ), 10 );
		if ( null !== $this->transport_filter ) {
			remove_filter( 'http_api_transports', $this->transport_filter );
			$this->transport_filter = null;
		}
		parent::tear_down();
	}

	/**
	 * Capture the request and answer with the configured status.
	 *
	 * @param false|array|WP_Error $preempt Preempt.
	 * @param array                $args    Args.
	 * @param string               $url     URL.
	 * @return array
	 */
	public function mock_http( $preempt, $args, $url ) {
		$this->requests[] = array(
			'url'  => $url,
			'args' => $args,
		);

		return array(
			'headers'  => array( 'location' => 'http://169.254.169.254/latest/meta-data/' ),
			'body'     => '',
			'response' => array(
				'code'    => 302,
				'message' => 'Found',
			),
			'cookies'  => array(),
		);
	}

	/**
	 * Force WordPress to pick the streams transport.
	 *
	 * The filter is deprecated from WordPress 6.4, so the expected deprecation
	 * is registered only there; on older versions it is a normal filter and no
	 * notice is raised.
	 *
	 * @return void
	 */
	protected function force_streams() {
		if ( version_compare( (string) get_bloginfo( 'version' ), '6.4', '>=' ) ) {
			$this->setExpectedDeprecated( 'http_api_transports' );
		}

		if ( null === $this->transport_filter ) {
			$this->transport_filter = static function () {
				return array( 'streams' );
			};
			add_filter( 'http_api_transports', $this->transport_filter );
		}
	}

	/**
	 * Call a protected static method.
	 *
	 * @param string $class  Class.
	 * @param string $method Method.
	 * @param array  $args   Args.
	 * @return mixed
	 */
	protected function static_call( $class, $method, array $args ) {
		$reflection = new \ReflectionMethod( $class, $method );
		$reflection->setAccessible( true );
		return $reflection->invokeArgs( null, $args );
	}

	/**
	 * REST URLs must be HTTPS unless loopback, and never carry credentials.
	 *
	 * @return void
	 */
	public function test_rest_url_rules() {
		$this->assertTrue( AOUWAL_REST_Target::url_allowed( 'http://localhost/hook' ) );
		$this->assertTrue( AOUWAL_REST_Target::url_allowed( 'https://127.0.0.1/hook' ) );

		$this->assertFalse( AOUWAL_REST_Target::url_allowed( 'http://example.com/hook' ) );
		$this->assertFalse( AOUWAL_REST_Target::url_allowed( 'https://user:pass@example.com/hook' ) );
		$this->assertFalse( AOUWAL_REST_Target::url_allowed( 'ftp://example.com/hook' ) );
		$this->assertFalse( AOUWAL_REST_Target::url_allowed( 'not a url' ) );
		$this->assertFalse( AOUWAL_REST_Target::url_allowed( 'https://10.1.2.3/hook' ) );
	}

	/**
	 * A private address is accepted only when the target opts in.
	 *
	 * @return void
	 */
	public function test_rest_private_opt_in() {
		update_option(
			'aouwal_deploy',
			array(
				'rest_enabled' => 1,
				'rest_url'     => 'https://10.1.2.3/hook',
				'rest_private' => 1,
			)
		);

		$this->assertTrue( AOUWAL_REST_Target::url_allowed( 'https://10.1.2.3/hook' ) );
		$this->assertTrue( AOUWAL_REST_Target::configured() );
	}

	/**
	 * A non-loopback target refuses the streams transport because it cannot
	 * pin the validated IP.
	 *
	 * @return void
	 */
	public function test_rest_refuses_unpinnable_transport() {
		$this->force_streams();

		update_option(
			'aouwal_deploy',
			array(
				'rest_enabled' => 1,
				'rest_url'     => 'https://10.1.2.3/hook',
				'rest_private' => 1,
				'rest_auth'    => 'none',
				'rest_retries' => 0,
			)
		);

		$result = AOUWAL_REST_Target::test();

		$this->assertWPError( $result );
		$this->assertSame( 'aouwal_rest_pin_transport', $result->get_error_code() );
		$this->assertSame( array(), $this->requests );
	}

	/**
	 * Webhook URLs follow the same scheme and credential rules.
	 *
	 * @return void
	 */
	public function test_webhook_url_rules() {
		$this->assertTrue( (bool) $this->static_call( 'AOUWAL_Webhooks', 'url_allowed', array( 'http://localhost/hook', false ) ) );
		$this->assertTrue( (bool) $this->static_call( 'AOUWAL_Webhooks', 'url_allowed', array( 'https://10.9.9.9/hook', true ) ) );

		$this->assertFalse( (bool) $this->static_call( 'AOUWAL_Webhooks', 'url_allowed', array( 'https://10.9.9.9/hook', false ) ) );
		$this->assertFalse( (bool) $this->static_call( 'AOUWAL_Webhooks', 'url_allowed', array( 'http://example.com/hook', false ) ) );
		$this->assertFalse( (bool) $this->static_call( 'AOUWAL_Webhooks', 'url_allowed', array( 'https://u:p@example.com/hook', false ) ) );
		$this->assertFalse( (bool) $this->static_call( 'AOUWAL_Webhooks', 'url_allowed', array( 'file:///etc/passwd', true ) ) );
	}

	/**
	 * A webhook test against a private non-loopback host is refused when the
	 * transport cannot pin the address.
	 *
	 * @return void
	 */
	public function test_webhook_refuses_unpinnable_transport() {
		$this->force_streams();

		update_option(
			AOUWAL_Webhooks::OPTION,
			array(
				'ep1' => array(
					'enabled' => 1,
					'url'     => 'https://10.9.9.9/hook',
					'events'  => array( 'export.completed' ),
					'private' => 1,
					'method'  => 'POST',
					'timeout' => 5,
					'retries' => 0,
				),
			),
			false
		);

		$result = AOUWAL_Webhooks::test( 'ep1' );

		$this->assertFalse( $result['ok'] );
		$this->assertStringContainsString( 'transport that cannot pin', $result['message'] );
		$this->assertSame( array(), $this->requests );
	}

	/**
	 * Redirects are never followed, so a 302 pointing at a metadata address
	 * cannot trigger a second request.
	 *
	 * @return void
	 */
	public function test_webhook_does_not_follow_redirect() {
		update_option(
			AOUWAL_Webhooks::OPTION,
			array(
				'ep1' => array(
					'enabled' => 1,
					'url'     => 'http://localhost/hook',
					'events'  => array( 'export.completed' ),
					'private' => 0,
					'method'  => 'POST',
					'timeout' => 5,
					'retries' => 0,
				),
			),
			false
		);

		AOUWAL_Webhooks::deliver( 'ep1', 'export.completed', array( 'event' => 'export.completed' ) );

		$this->assertCount( 1, $this->requests );
		$this->assertSame( 0, (int) $this->requests[0]['args']['redirection'] );

		$all = AOUWAL_Webhooks::all();
		$this->assertSame( 302, (int) $all['ep1']['last']['code'] );
	}

	/**
	 * A public HTTPS endpoint is accepted and resolves to an address.
	 *
	 * @return void
	 */
	public function test_public_https_resolves() {
		$target = AOUWAL_Network::resolve_target( 'https://1.1.1.1/hook' );

		$this->assertIsArray( $target );
		$this->assertSame( '1.1.1.1', $target['ip'] );
		$this->assertSame( 443, $target['port'] );
		$this->assertTrue( AOUWAL_Network::is_loopback_target( array( 'ip' => '127.0.0.1' ) ) );
	}
}
