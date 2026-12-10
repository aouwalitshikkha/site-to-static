<?php
/**
 * Provider connection checks.
 *
 * @package Aouwal_Static_Export
 */

namespace Aouwal\Tests\Integration;

use AOUWAL_Deploy;
use AOUWAL_Network;
use WP_Error;

/**
 * Covers test_github, test_cloudflare, test_netlify and test_targets.
 */
class DeployProviderTest extends IntegrationTestCase {

	/**
	 * Routes keyed by path fragment.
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
	 * Answer the provider routes.
	 *
	 * @param false|array|WP_Error $preempt Preempt.
	 * @param array                $args    Args.
	 * @param string               $url     URL.
	 * @return array|WP_Error
	 */
	public function mock_http( $preempt, $args, $url ) {
		$path   = (string) wp_parse_url( $url, PHP_URL_PATH );
		$method = isset( $args['method'] ) ? strtoupper( (string) $args['method'] ) : 'GET';

		$routes = $this->routes;
		usort(
			$routes,
			static function ( $a, $b ) {
				return strlen( $b['path'] ) <=> strlen( $a['path'] );
			}
		);

		foreach ( $routes as $route ) {
			if ( $route['method'] === $method && false !== strpos( $path, $route['path'] ) ) {
				return array(
					'headers'  => array(),
					'body'     => wp_json_encode( $route['body'] ),
					'response' => array(
						'code'    => (int) $route['code'],
						'message' => '',
					),
					'cookies'  => array(),
				);
			}
		}

		return new WP_Error( 'aouwal_test_no_route', 'No route for ' . $method . ' ' . $path );
	}

	/**
	 * Configure GitHub.
	 *
	 * @param array $extra Extra settings.
	 * @return void
	 */
	protected function github( array $extra = array() ) {
		$token = AOUWAL_Network::encrypt( 'gh-token' );
		if ( is_wp_error( $token ) ) {
			$this->markTestSkipped( 'No crypto support.' );
		}

		update_option(
			'aouwal_deploy',
			array_merge(
				array(
					'github_enabled' => 1,
					'github_owner'   => 'owner',
					'github_repo'    => 'repo',
					'github_branch'  => 'main',
					'github_token'   => (string) $token,
				),
				$extra
			)
		);
	}

	/**
	 * GitHub checks read, branch and write access.
	 *
	 * @return void
	 */
	public function test_github() {
		$this->github();
		$this->routes = array(
			array(
				'method' => 'GET',
				'path'   => '/repos/owner/repo',
				'code'   => 200,
				'body'   => array(
					'full_name'      => 'owner/repo',
					'private'        => true,
					'default_branch' => 'main',
					'permissions'    => array( 'push' => true ),
				),
			),
			array(
				'method' => 'GET',
				'path'   => '/git/ref/heads/main',
				'code'   => 200,
				'body'   => array( 'object' => array( 'sha' => 'head1' ) ),
			),
			array(
				'method' => 'POST',
				'path'   => '/git/blobs',
				'code'   => 201,
				'body'   => array( 'sha' => 'blob1' ),
			),
		);

		$result = AOUWAL_Deploy::test_github();

		$this->assertIsArray( $result, is_wp_error( $result ) ? $result->get_error_message() : '' );
		$this->assertSame( 'owner/repo', $result['repo'] );
		$this->assertTrue( $result['branch_exists'] );
		$this->assertStringContainsString( 'Read and write access verified', $result['message'] );
	}

	/**
	 * A token that can read but not write is reported as such.
	 *
	 * @return void
	 */
	public function test_github_write_failure() {
		$this->github();
		$this->routes = array(
			array(
				'method' => 'GET',
				'path'   => '/repos/owner/repo',
				'code'   => 200,
				'body'   => array( 'full_name' => 'owner/repo', 'default_branch' => 'main' ),
			),
			array(
				'method' => 'GET',
				'path'   => '/git/ref/heads/main',
				'code'   => 404,
				'body'   => array( 'message' => 'Not Found' ),
			),
			array(
				'method' => 'POST',
				'path'   => '/git/blobs',
				'code'   => 403,
				'body'   => array( 'message' => 'Resource not accessible by integration' ),
			),
		);

		$result = AOUWAL_Deploy::test_github();

		$this->assertWPError( $result );
		$this->assertSame( 'aouwal_github_write', $result->get_error_code() );
		$this->assertStringNotContainsString( 'gh-token', $result->get_error_message() );
	}

	/**
	 * Cloudflare and Netlify read their project/site.
	 *
	 * @return void
	 */
	public function test_cloudflare_and_netlify() {
		$cf = AOUWAL_Network::encrypt( 'cf-token' );
		$nf = AOUWAL_Network::encrypt( 'nf-token' );
		if ( is_wp_error( $cf ) || is_wp_error( $nf ) ) {
			$this->markTestSkipped( 'No crypto support.' );
		}

		update_option(
			'aouwal_deploy',
			array(
				'cloudflare_enabled'    => 1,
				'cloudflare_account_id' => str_repeat( 'a', 32 ),
				'cloudflare_project'    => 'proj',
				'cloudflare_token'      => (string) $cf,
				'netlify_enabled'       => 1,
				'netlify_site_id'       => 'site1',
				'netlify_token'         => (string) $nf,
			)
		);

		$this->routes = array(
			array(
				'method' => 'GET',
				'path'   => '/pages/projects/proj',
				'code'   => 200,
				'body'   => array(
					'success' => true,
					'result'  => array(
						'name'              => 'proj',
						'production_branch' => 'main',
						'subdomain'         => 'proj.pages.dev',
					),
				),
			),
			array(
				'method' => 'GET',
				'path'   => '/sites/site1',
				'code'   => 200,
				'body'   => array(
					'name'    => 'Site One',
					'ssl_url' => 'https://site1.netlify.app',
				),
			),
		);

		$cloudflare = AOUWAL_Deploy::test_cloudflare();
		$this->assertIsArray( $cloudflare, is_wp_error( $cloudflare ) ? $cloudflare->get_error_message() : '' );
		$this->assertSame( 'proj', $cloudflare['project'] );
		$this->assertStringContainsString( 'proj.pages.dev', $cloudflare['message'] );

		$netlify = AOUWAL_Deploy::test_netlify();
		$this->assertIsArray( $netlify, is_wp_error( $netlify ) ? $netlify->get_error_message() : '' );
		$this->assertSame( 'Site One', $netlify['site'] );
		$this->assertSame( 'https://site1.netlify.app', $netlify['url'] );
	}

	/**
	 * test_targets runs enabled targets and reports one row each.
	 *
	 * @return void
	 */
	public function test_targets() {
		update_option( 'aouwal_deploy', array() );
		$this->assertSame( array(), AOUWAL_Deploy::test_targets() );

		$this->github();
		$this->routes = array(
			array(
				'method' => 'GET',
				'path'   => '/repos/owner/repo',
				'code'   => 200,
				'body'   => array( 'full_name' => 'owner/repo', 'default_branch' => 'main' ),
			),
			array(
				'method' => 'GET',
				'path'   => '/git/ref/heads/main',
				'code'   => 200,
				'body'   => array( 'object' => array( 'sha' => 'head1' ) ),
			),
			array(
				'method' => 'POST',
				'path'   => '/git/blobs',
				'code'   => 201,
				'body'   => array( 'sha' => 'blob1' ),
			),
		);

		$rows = AOUWAL_Deploy::test_targets();
		$this->assertCount( 1, $rows );
		$this->assertSame( 'github', $rows[0]['target'] );
		$this->assertTrue( $rows[0]['ok'] );
	}
}
