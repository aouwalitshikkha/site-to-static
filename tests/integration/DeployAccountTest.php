<?php
/**
 * Deployment token accessors and account discovery.
 *
 * @package Aouwal_Static_Export
 */

namespace Aouwal\Tests\Integration;

use AOUWAL_Deploy;
use AOUWAL_Network;
use WP_Error;

/**
 * Answers the account endpoints with a small router.
 */
class DeployAccountTest extends IntegrationTestCase {

	/**
	 * Routes keyed by a path fragment.
	 *
	 * @var array
	 */
	protected $routes = array();

	/**
	 * Register the HTTP mock.
	 *
	 * @return void
	 */
	public function set_up() {
		parent::set_up();
		add_filter( 'pre_http_request', array( $this, 'mock_http' ), 10, 3 );
	}

	/**
	 * Remove the mock.
	 *
	 * @return void
	 */
	public function tear_down() {
		remove_filter( 'pre_http_request', array( $this, 'mock_http' ), 10 );
		parent::tear_down();
	}

	/**
	 * Return the route for the request path.
	 *
	 * @param false|array|WP_Error $preempt Preempt.
	 * @param array                $args    Args.
	 * @param string               $url     URL.
	 * @return array|WP_Error
	 */
	public function mock_http( $preempt, $args, $url ) {
		$path = (string) wp_parse_url( $url, PHP_URL_PATH );

		foreach ( $this->routes as $fragment => $route ) {
			if ( false !== strpos( $path, $fragment ) ) {
				return array(
					'headers'  => isset( $route['headers'] ) ? $route['headers'] : array(),
					'body'     => wp_json_encode( $route['body'] ),
					'response' => array(
						'code'    => (int) $route['code'],
						'message' => '',
					),
					'cookies'  => array(),
				);
			}
		}

		return new WP_Error( 'aouwal_test_no_route', 'No route for ' . $path );
	}

	/**
	 * Tokens decrypt and report presence.
	 *
	 * @return void
	 */
	public function test_token_accessors() {
		update_option( 'aouwal_deploy', array() );
		$this->assertFalse( AOUWAL_Deploy::has_cloudflare_token() );
		$this->assertFalse( AOUWAL_Deploy::has_netlify_token() );
		$this->assertSame( '', AOUWAL_Deploy::cloudflare_token() );
		$this->assertSame( '', AOUWAL_Deploy::netlify_token() );

		$cloudflare = AOUWAL_Network::encrypt( 'cf-token' );
		$netlify    = AOUWAL_Network::encrypt( 'nf-token' );
		if ( is_wp_error( $cloudflare ) || is_wp_error( $netlify ) ) {
			$this->markTestSkipped( 'No crypto support.' );
		}

		update_option(
			'aouwal_deploy',
			array(
				'cloudflare_token' => (string) $cloudflare,
				'netlify_token'    => (string) $netlify,
			)
		);

		$this->assertTrue( AOUWAL_Deploy::has_cloudflare_token() );
		$this->assertSame( 'cf-token', AOUWAL_Deploy::cloudflare_token() );
		$this->assertTrue( AOUWAL_Deploy::has_netlify_token() );
		$this->assertSame( 'nf-token', AOUWAL_Deploy::netlify_token() );

		update_option( 'aouwal_deploy', array( 'cloudflare_token' => 'not-a-blob' ) );
		$this->assertFalse( AOUWAL_Deploy::has_cloudflare_token() );
	}

	/**
	 * GitHub account returns the login and repository list.
	 *
	 * @return void
	 */
	public function test_github_account() {
		$token = AOUWAL_Network::encrypt( 'gh-token' );
		if ( is_wp_error( $token ) ) {
			$this->markTestSkipped( 'No crypto support.' );
		}

		$this->routes = array(
			'/user/repos' => array(
				'code' => 200,
				'body' => array(
					array(
						'full_name'      => 'owner/repo',
						'private'        => true,
						'default_branch' => 'main',
						'permissions'    => array( 'push' => true ),
					),
				),
			),
			'/user'       => array(
				'code' => 200,
				'body' => array( 'login' => 'octocat' ),
			),
		);

		$result = AOUWAL_Deploy::github_account( array( 'github_token' => 'gh-token' ) );

		$this->assertIsArray( $result, is_wp_error( $result ) ? $result->get_error_message() : '' );
		$this->assertSame( 'octocat', $result['login'] );
		$this->assertCount( 1, $result['repos'] );
		$this->assertSame( 'owner/repo', $result['repos'][0]['full_name'] );
	}

	/**
	 * Cloudflare account returns the Pages projects.
	 *
	 * @return void
	 */
	public function test_cloudflare_account() {
		$token = AOUWAL_Network::encrypt( 'cf-token' );
		if ( is_wp_error( $token ) ) {
			$this->markTestSkipped( 'No crypto support.' );
		}

		$this->routes = array(
			'/pages/projects' => array(
				'code' => 200,
				'body' => array(
					'success' => true,
					'result'  => array(
						array(
							'name'              => 'site',
							'production_branch' => 'main',
							'subdomain'         => 'site.pages.dev',
							'source'            => null,
						),
					),
				),
			),
		);

		$result = AOUWAL_Deploy::cloudflare_account(
			array(
				'cloudflare_account_id' => str_repeat( 'a', 32 ),
				'cloudflare_token'      => 'cf-token',
			)
		);

		$this->assertIsArray( $result, is_wp_error( $result ) ? $result->get_error_message() : '' );
		$this->assertSame( str_repeat( 'a', 32 ), $result['account'] );
		$this->assertCount( 1, $result['projects'] );
		$this->assertSame( 'site', $result['projects'][0]['name'] );
	}

	/**
	 * Netlify account returns the sites.
	 *
	 * @return void
	 */
	public function test_netlify_account() {
		$token = AOUWAL_Network::encrypt( 'nf-token' );
		if ( is_wp_error( $token ) ) {
			$this->markTestSkipped( 'No crypto support.' );
		}

		$this->routes = array(
			'/sites' => array(
				'code' => 200,
				'body' => array(
					array(
						'id'      => 'site1',
						'name'    => 'Site One',
						'ssl_url' => 'https://site1.netlify.app',
					),
				),
			),
		);

		$result = AOUWAL_Deploy::netlify_account( array( 'netlify_token' => 'nf-token' ) );

		$this->assertIsArray( $result, is_wp_error( $result ) ? $result->get_error_message() : '' );
		$this->assertCount( 1, $result['sites'] );
		$this->assertSame( 'site1', $result['sites'][0]['id'] );
		$this->assertSame( 'Site One', $result['sites'][0]['name'] );
	}

	/**
	 * A rejected token is a WP_Error and the token never appears in it.
	 *
	 * @return void
	 */
	public function test_account_failure_does_not_leak_token() {
		$this->routes = array(
			'/user' => array(
				'code' => 401,
				'body' => array( 'message' => 'Bad credentials' ),
			),
		);

		$result = AOUWAL_Deploy::github_account( array( 'github_token' => 'super-secret' ) );

		$this->assertWPError( $result );
		$this->assertStringNotContainsString( 'super-secret', $result->get_error_message() );
		$this->assertStringContainsString( 'rejected the access token', $result->get_error_message() );
	}
}
