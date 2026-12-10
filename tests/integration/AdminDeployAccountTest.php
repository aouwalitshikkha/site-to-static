<?php
/**
 * Deploy account-discovery AJAX handlers.
 *
 * @package Aouwal_Static_Export
 */

namespace Aouwal\Tests\Integration;

use AOUWAL_Admin;
use WPDieException;
use WP_Error;

/**
 * Dispatches the account endpoints as an administrator.
 */
class AdminDeployAccountTest extends IntegrationTestCase {

	/**
	 * Routes keyed by a path fragment.
	 *
	 * @var array
	 */
	protected $routes = array();

	/**
	 * Register AJAX and HTTP mocks.
	 *
	 * @return void
	 */
	public function set_up() {
		parent::set_up();

		add_filter( 'wp_doing_ajax', '__return_true' );
		add_filter( 'wp_die_ajax_handler', array( $this, 'ajax_die_handler' ) );
		add_filter( 'pre_http_request', array( $this, 'mock_http' ), 10, 3 );

		if ( ! class_exists( '\AOUWAL_Admin' ) ) {
			require_once AOUWAL_PLUGIN_DIR . 'admin/class-admin.php';
		}
		new AOUWAL_Admin();
	}

	/**
	 * Remove the mocks.
	 *
	 * @return void
	 */
	public function tear_down() {
		remove_filter( 'wp_doing_ajax', '__return_true' );
		remove_filter( 'wp_die_ajax_handler', array( $this, 'ajax_die_handler' ) );
		remove_filter( 'pre_http_request', array( $this, 'mock_http' ), 10 );
		$_POST    = array();
		$_REQUEST = array();
		wp_set_current_user( 0 );
		parent::tear_down();
	}

	/**
	 * Route the AJAX die handler to the throwing test handler.
	 *
	 * @return callable
	 */
	public function ajax_die_handler() {
		return array( $this, 'wp_die_handler' );
	}

	/**
	 * Answer the account routes.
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

		return new WP_Error( 'aouwal_test_no_route', 'No route for ' . $path );
	}

	/**
	 * Dispatch one action with deploy form values.
	 *
	 * @param string $action Action suffix.
	 * @param array  $values Deploy values.
	 * @return array
	 */
	protected function dispatch( $action, array $values ) {
		wp_set_current_user( (int) self::factory()->user->create( array( 'role' => 'administrator' ) ) );

		$form = http_build_query( array( 'aouwal_deploy' => $values ) );

		$_POST    = array(
			'nonce' => wp_create_nonce( 'aouwal_ajax' ),
			'form'  => $form,
		);
		$_REQUEST = $_POST;

		ob_start();
		$thrown = null;
		try {
			do_action( 'wp_ajax_' . $action );
		} catch ( WPDieException $e ) {
			$thrown = $e;
		}
		$output = (string) ob_get_clean();

		$this->assertInstanceOf( WPDieException::class, $thrown, $action . ' did not finish.' );
		$data = json_decode( $output, true );
		$this->assertIsArray( $data, $action . ': ' . $output );
		return $data;
	}

	/**
	 * GitHub discovery returns the login and repositories.
	 *
	 * @return void
	 */
	public function test_github_account_action() {
		$this->routes = array(
			'/user/repos' => array(
				'code' => 200,
				'body' => array(
					array(
						'full_name'      => 'owner/repo',
						'private'        => false,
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

		$result = $this->dispatch( 'aouwal_deploy_github_account', array( 'github_token' => 'gh-token' ) );

		$this->assertTrue( $result['success'] );
		$this->assertSame( 'octocat', $result['data']['login'] );
		$this->assertSame( 1, $result['data']['count'] );
		$this->assertSame( 'owner/repo', $result['data']['repos'][0]['full_name'] );
	}

	/**
	 * Cloudflare discovery returns the Pages projects.
	 *
	 * @return void
	 */
	public function test_cloudflare_account_action() {
		$this->routes = array(
			'/pages/projects' => array(
				'code' => 200,
				'body' => array(
					'success' => true,
					'result'  => array(
						array( 'name' => 'site', 'production_branch' => 'main' ),
					),
				),
			),
		);

		$result = $this->dispatch(
			'aouwal_deploy_cloudflare_account',
			array(
				'cloudflare_account_id' => str_repeat( 'a', 32 ),
				'cloudflare_token'      => 'cf-token',
			)
		);

		$this->assertTrue( $result['success'] );
		$this->assertSame( 1, $result['data']['count'] );
		$this->assertSame( 'site', $result['data']['projects'][0]['name'] );
	}

	/**
	 * Netlify discovery returns the sites.
	 *
	 * @return void
	 */
	public function test_netlify_account_action() {
		$this->routes = array(
			'/sites' => array(
				'code' => 200,
				'body' => array(
					array( 'id' => 'site1', 'name' => 'Site One' ),
				),
			),
		);

		$result = $this->dispatch( 'aouwal_deploy_netlify_account', array( 'netlify_token' => 'nf-token' ) );

		$this->assertTrue( $result['success'] );
		$this->assertSame( 1, $result['data']['count'] );
		$this->assertSame( 'site1', $result['data']['sites'][0]['id'] );
	}

	/**
	 * A rejected token is an error result without the secret.
	 *
	 * @return void
	 */
	public function test_rejected_token() {
		$this->routes = array(
			'/user' => array(
				'code' => 401,
				'body' => array( 'message' => 'Bad credentials' ),
			),
		);

		$result = $this->dispatch( 'aouwal_deploy_github_account', array( 'github_token' => 'super-secret' ) );

		$this->assertFalse( $result['success'] );
		$this->assertStringNotContainsString( 'super-secret', $result['data']['message'] );
		$this->assertStringContainsString( 'rejected the access token', $result['data']['message'] );
	}
}
