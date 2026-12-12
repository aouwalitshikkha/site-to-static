<?php
/**
 * Deployment rollback flows with mocked provider responses.
 *
 * @package Aouwal_Static_Site_Export
 */

namespace Aouwal\Tests\Integration;

use AOUWAL_Deploy;
use AOUWAL_Exporter;
use AOUWAL_Network;
use WP_Error;

/**
 * Covers rollback() dispatch and the GitHub, Cloudflare and Netlify rollbacks.
 */
class DeployRollbackTest extends IntegrationTestCase {

	/**
	 * Recorded requests.
	 *
	 * @var array[]
	 */
	protected $requests = array();

	/**
	 * Routes keyed by "METHOD path-fragment".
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
	 * Answer the configured routes.
	 *
	 * @param false|array|WP_Error $preempt Preempt.
	 * @param array                $args    Args.
	 * @param string               $url     URL.
	 * @return array|WP_Error
	 */
	public function mock_http( $preempt, $args, $url ) {
		$path   = (string) wp_parse_url( $url, PHP_URL_PATH );
		$method = isset( $args['method'] ) ? strtoupper( (string) $args['method'] ) : 'GET';
		$this->requests[] = array(
			'method' => $method,
			'path'   => $path,
			'body'   => isset( $args['body'] ) ? $args['body'] : '',
		);

		foreach ( $this->routes as $route ) {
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
	 * Encrypt a token or skip.
	 *
	 * @param string $value Plain value.
	 * @return string
	 */
	protected function encrypted( $value ) {
		$token = AOUWAL_Network::encrypt( $value );
		if ( is_wp_error( $token ) ) {
			$this->markTestSkipped( 'No crypto support.' );
		}
		return (string) $token;
	}

	/**
	 * Store deployment settings.
	 *
	 * @param array $values Values.
	 * @return void
	 */
	protected function deploy( array $values ) {
		update_option( AOUWAL_Deploy::OPTION, array_merge( AOUWAL_Deploy::defaults(), $values ), false );
	}

	/**
	 * Record a publication row for a finished job.
	 *
	 * @param string $target Target.
	 * @param string $job_id Job ID.
	 * @param array  $extra  Extra row fields.
	 * @return string Publication ID.
	 */
	protected function publication( $target, $job_id, array $extra = array() ) {
		$map = AOUWAL_Deploy::record_publications(
			$job_id,
			array(
				array_merge(
					array(
						'ok'     => true,
						'target' => $target,
						'commit' => 'ref-' . $target,
						'url'    => 'https://example.test/' . $target,
					),
					$extra
				),
			)
		);

		return (string) $map[ $target ];
	}

	/**
	 * rollback() refuses an unknown, disabled or missing publication.
	 *
	 * @return void
	 */
	public function test_rollback_guards() {
		$this->deploy( array() );

		$unknown = AOUWAL_Deploy::rollback( 'missing', str_repeat( 'a', 20 ) );
		$this->assertFalse( $unknown['ok'] );
		$this->assertSame( 'Unknown deployment target.', $unknown['message'] );

		$disabled = AOUWAL_Deploy::rollback( 'github', str_repeat( 'a', 20 ) );
		$this->assertFalse( $disabled['ok'] );
		$this->assertSame( 'That deployment target is not enabled.', $disabled['message'] );
	}

	/**
	 * A publication whose job is gone cannot be rolled back.
	 *
	 * @return void
	 */
	public function test_rollback_without_job() {
		$this->deploy(
			array(
				'github_enabled' => 1,
				'github_owner'   => 'owner',
				'github_repo'    => 'repo',
				'github_branch'  => 'main',
				'github_token'   => $this->encrypted( 'gh-token' ),
			)
		);

		$id = $this->publication( 'github', str_repeat( 'b', 20 ) );

		$result = AOUWAL_Deploy::rollback( 'github', $id );
		$this->assertFalse( $result['ok'] );
		$this->assertSame( 'The export for that publication is no longer available.', $result['message'] );
	}

	/**
	 * GitHub rollback commits the stored tree on top of the branch head.
	 *
	 * @return void
	 */
	public function test_github_rollback() {
		$job = $this->make_job( str_repeat( 'c', 20 ), AOUWAL_Exporter::PHASE_DONE );
		$this->deploy(
			array(
				'github_enabled' => 1,
				'github_owner'   => 'owner',
				'github_repo'    => 'repo',
				'github_branch'  => 'main',
				'github_token'   => $this->encrypted( 'gh-token' ),
			)
		);

		$id = $this->publication(
			'github',
			$job['id'],
			array(
				'tree' => 'tree123',
				'path' => 'public',
			)
		);

		$this->routes = array(
			array(
				'method' => 'GET',
				'path'   => '/git/ref/heads/main',
				'code'   => 200,
				'body'   => array( 'object' => array( 'sha' => 'head1' ) ),
			),
			array(
				'method' => 'GET',
				'path'   => '/git/trees/tree123',
				'code'   => 200,
				'body'   => array( 'tree' => array( array( 'path' => 'public', 'sha' => 'folder1', 'type' => 'tree' ) ) ),
			),
			array(
				'method' => 'GET',
				'path'   => '/git/commits/head1',
				'code'   => 200,
				'body'   => array( 'tree' => array( 'sha' => 'treehead' ) ),
			),
			array(
				'method' => 'POST',
				'path'   => '/git/trees',
				'code'   => 201,
				'body'   => array( 'sha' => 'treenew' ),
			),
			array(
				'method' => 'POST',
				'path'   => '/git/commits',
				'code'   => 201,
				'body'   => array( 'sha' => 'commitnew' ),
			),
			array(
				'method' => 'PATCH',
				'path'   => '/git/refs/heads/main',
				'code'   => 200,
				'body'   => array( 'object' => array( 'sha' => 'commitnew' ) ),
			),
		);

		$result = AOUWAL_Deploy::rollback( 'github', $id );

		$this->assertTrue( $result['ok'], $result['message'] );
		$this->assertSame( 'github', $result['target'] );
		$this->assertSame( $id, $result['rollback_of'] );

		// The rollback tree entry points at the folder from the publication.
		$tree_call = null;
		foreach ( $this->requests as $request ) {
			if ( 'POST' === $request['method'] && false !== strpos( $request['path'], '/git/trees' ) ) {
				$tree_call = $request;
			}
		}
		$this->assertNotNull( $tree_call );
		$body = json_decode( (string) $tree_call['body'], true );
		$this->assertSame( 'treehead', $body['base_tree'] );
		$this->assertSame( 'public', $body['tree'][0]['path'] );
		$this->assertSame( 'folder1', $body['tree'][0]['sha'] );

		// The publication is marked as rolled back.
		$pub = AOUWAL_Deploy::publication( $id );
		$this->assertNotSame( 'live', $pub['status'] );
	}

	/**
	 * Cloudflare rollback calls the provider rollback endpoint.
	 *
	 * @return void
	 */
	public function test_cloudflare_rollback() {
		$job = $this->make_job( str_repeat( 'd', 20 ), AOUWAL_Exporter::PHASE_DONE );
		$this->deploy(
			array(
				'cloudflare_enabled'    => 1,
				'cloudflare_account_id' => str_repeat( 'a', 32 ),
				'cloudflare_project'    => 'proj',
				'cloudflare_token'      => $this->encrypted( 'cf-token' ),
			)
		);

		$id = $this->publication( 'cloudflare', $job['id'], array( 'commit' => 'dep1' ) );

		$this->routes = array(
			array(
				'method' => 'POST',
				'path'   => '/deployments/dep1/rollback',
				'code'   => 200,
				'body'   => array( 'success' => true, 'result' => array( 'url' => 'https://dep1.proj.pages.dev' ) ),
			),
		);

		$result = AOUWAL_Deploy::rollback( 'cloudflare', $id );

		$this->assertTrue( $result['ok'], $result['message'] );
		$this->assertSame( 'dep1', $result['commit'] );
		$this->assertSame( 'https://dep1.proj.pages.dev', $result['url'] );
		$this->assertStringContainsString( 'Rolled Cloudflare Pages project proj', $result['message'] );

		$paths = array_column( $this->requests, 'path' );
		$this->assertNotEmpty( preg_grep( '~/accounts/.*/pages/projects/proj/deployments/dep1/rollback~', $paths ) );
	}

	/**
	 * Netlify rollback restores the previous deploy.
	 *
	 * @return void
	 */
	public function test_netlify_rollback() {
		$job = $this->make_job( str_repeat( 'e', 20 ), AOUWAL_Exporter::PHASE_DONE );
		$this->deploy(
			array(
				'netlify_enabled' => 1,
				'netlify_site_id' => 'site1',
				'netlify_token'   => $this->encrypted( 'nf-token' ),
			)
		);

		$id = $this->publication( 'netlify', $job['id'], array( 'commit' => 'deploy9' ) );

		$this->routes = array(
			array(
				'method' => 'POST',
				'path'   => '/deploys/deploy9/restore',
				'code'   => 200,
				'body'   => array( 'ssl_url' => 'https://site1.netlify.app' ),
			),
		);

		$result = AOUWAL_Deploy::rollback( 'netlify', $id );

		$this->assertTrue( $result['ok'], $result['message'] );
		$this->assertSame( 'deploy9', $result['commit'] );
		$this->assertSame( 'https://site1.netlify.app', $result['url'] );
		$this->assertStringContainsString( 'Netlify', $result['message'] );

		$paths = array_column( $this->requests, 'path' );
		$this->assertNotEmpty( preg_grep( '~/sites/site1/deploys/deploy9/restore~', $paths ) );
	}
}
