<?php
/**
 * Full mocked deployment flows for GitHub, Cloudflare Pages and Netlify.
 *
 * @package Aouwal_Static_Export
 */

namespace Aouwal\Tests\Integration;

use AOUWAL_Deploy;
use AOUWAL_Exporter;
use AOUWAL_Network;
use WP_Error;

/**
 * Answers the provider endpoints with a small in-memory router.
 */
class DeployFlowTest extends IntegrationTestCase {

	/**
	 * Registered routes.
	 *
	 * @var array
	 */
	protected $routes = array();

	/**
	 * Captured requests.
	 *
	 * @var array
	 */
	protected $calls = array();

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
		$this->routes = array();
		$this->calls  = array();
		parent::tear_down();
	}

	/**
	 * Answer a registered route.
	 *
	 * @param false|array|WP_Error $preempt Preempt.
	 * @param array                $args    Args.
	 * @param string               $url     URL.
	 * @return array|WP_Error
	 */
	public function mock_http( $preempt, $args, $url ) {
		$method = isset( $args['method'] ) ? strtoupper( (string) $args['method'] ) : 'GET';
		$path   = (string) wp_parse_url( $url, PHP_URL_PATH );
		$query  = (string) wp_parse_url( $url, PHP_URL_QUERY );

		$this->calls[] = array(
			'method' => $method,
			'path'   => $path,
			'query'  => $query,
			'url'    => $url,
			'args'   => $args,
		);

		foreach ( $this->routes as $route ) {
			if ( $route['method'] !== $method || ! preg_match( $route['path'], $path ) ) {
				continue;
			}
			return call_user_func( $route['handler'], $args, $path, $query );
		}

		return $this->respond( 404, array( 'message' => 'No mock route for ' . $method . ' ' . $path ) );
	}

	/**
	 * Build an HTTP response.
	 *
	 * @param int          $code    Status code.
	 * @param array|string $data    Body.
	 * @param array        $headers Headers.
	 * @return array
	 */
	protected function respond( $code, $data, array $headers = array() ) {
		return array(
			'headers'  => $headers,
			'body'     => is_string( $data ) ? $data : (string) wp_json_encode( $data ),
			'response' => array(
				'code'    => (int) $code,
				'message' => '',
			),
			'cookies'  => array(),
		);
	}

	/**
	 * Register one route.
	 *
	 * @param string   $method  HTTP method.
	 * @param string   $pattern Path regex.
	 * @param callable $handler Handler.
	 * @return void
	 */
	protected function route( $method, $pattern, $handler ) {
		$this->routes[] = array(
			'method'  => strtoupper( $method ),
			'path'    => $pattern,
			'handler' => $handler,
		);
	}

	/**
	 * Register a fixed JSON response.
	 *
	 * @param string $method  Method.
	 * @param string $pattern Path regex.
	 * @param int    $code    Status.
	 * @param array  $data    Body.
	 * @param array  $headers Headers.
	 * @return void
	 */
	protected function json_route( $method, $pattern, $code, array $data, array $headers = array() ) {
		$this->route(
			$method,
			$pattern,
			function () use ( $code, $data, $headers ) {
				return $this->respond( $code, $data, $headers );
			}
		);
	}

	/**
	 * Calls matching a method and path.
	 *
	 * @param string $method Method.
	 * @param string $regex  Path regex.
	 * @return array
	 */
	protected function matching( $method, $regex ) {
		return array_values(
			array_filter(
				$this->calls,
				static function ( $call ) use ( $method, $regex ) {
					return $call['method'] === $method && preg_match( $regex, $call['path'] );
				}
			)
		);
	}

	/**
	 * Git blob SHA for contents.
	 *
	 * @param string $content Contents.
	 * @return string
	 */
	protected function git_sha( $content ) {
		return sha1( 'blob ' . strlen( $content ) . "\0" . $content );
	}

	/**
	 * A job with two output files.
	 *
	 * @param string $id Job ID.
	 * @return array
	 */
	protected function job_with_files( $id ) {
		$job = $this->make_job( $id, AOUWAL_Exporter::PHASE_DONE );
		wp_mkdir_p( $job['output_dir'] . '/assets' );
		file_put_contents( $job['output_dir'] . '/assets/app.css', 'body{color:red}' );
		return $job;
	}

	/**
	 * Configure GitHub.
	 *
	 * @param array $extra Extra settings.
	 * @return void
	 */
	protected function github( array $extra = array() ) {
		update_option(
			'aouwal_deploy',
			array_merge(
				array(
					'github_enabled' => 1,
					'github_owner'   => 'owner',
					'github_repo'    => 'repo',
					'github_token'   => (string) AOUWAL_Network::encrypt( 'token' ),
					'github_branch'  => 'gh-pages',
					'github_message' => 'Deploy {date}',
					'github_path'    => '',
					'github_prune'   => 0,
				),
				$extra
			)
		);
	}

	/**
	 * A new branch is created from the default branch and every file uploaded.
	 *
	 * @return void
	 */
	public function test_github_new_branch_flow() {
		$this->github();
		$job = $this->job_with_files( str_repeat( 'a', 20 ) );

		$this->json_route( 'GET', '#/git/ref/heads/gh-pages$#', 404, array( 'message' => 'Not Found' ) );
		$this->json_route( 'GET', '#/repos/owner/repo$#', 200, array( 'default_branch' => 'gh-pages' ) );

		$this->route(
			'POST',
			'#/git/blobs$#',
			function ( $args ) {
				$body = json_decode( (string) $args['body'], true );
				$raw  = base64_decode( (string) $body['content'] );
				return $this->respond( 201, array( 'sha' => $this->git_sha( $raw ) ) );
			}
		);
		$this->json_route( 'POST', '#/git/trees$#', 201, array( 'sha' => 'tree-1' ) );
		$this->json_route( 'POST', '#/git/commits$#', 201, array( 'sha' => 'commit-1', 'html_url' => 'https://github.com/owner/repo/commit/commit-1' ) );
		$this->json_route( 'POST', '#/git/refs$#', 201, array( 'ref' => 'refs/heads/gh-pages' ) );

		$result = AOUWAL_Deploy::deploy_github( $job['id'] );

		$this->assertTrue( $result['ok'], $result['message'] );
		$this->assertSame( 'commit-1', $result['commit'] );
		$this->assertSame( 'tree-1', $result['tree'] );
		$this->assertSame( 2, $result['files'] );
		$this->assertSame( 0, $result['skipped'] );
		$this->assertSame( 'https://github.com/owner/repo/commit/commit-1', $result['url'] );

		$this->assertCount( 2, $this->matching( 'POST', '#/git/blobs$#' ) );

		$trees = $this->matching( 'POST', '#/git/trees$#' );
		$this->assertCount( 1, $trees );
		$body  = json_decode( (string) $trees[0]['args']['body'], true );
		$paths = wp_list_pluck( $body['tree'], 'path' );
		$this->assertCount( 2, $body['tree'] );
		$this->assertContains( 'index.html', $paths );
		$this->assertContains( 'assets/app.css', $paths );

		$refs = $this->matching( 'POST', '#/git/refs$#' );
		$this->assertCount( 1, $refs );
		$this->assertSame( 'refs/heads/gh-pages', json_decode( (string) $refs[0]['args']['body'], true )['ref'] );
	}

	/**
	 * An unchanged export creates no commit.
	 *
	 * @return void
	 */
	public function test_github_unchanged_flow() {
		$this->github();
		$job = $this->job_with_files( str_repeat( 'b', 20 ) );

		$entries = array(
			array(
				'type' => 'blob',
				'path' => 'index.html',
				'sha'  => $this->git_sha( '<html><body>test</body></html>' ),
			),
			array(
				'type' => 'blob',
				'path' => 'assets/app.css',
				'sha'  => $this->git_sha( 'body{color:red}' ),
			),
		);

		$this->json_route( 'GET', '#/git/ref/heads/gh-pages$#', 200, array( 'object' => array( 'sha' => 'head-1' ) ) );
		$this->json_route( 'GET', '#/git/commits/head-1$#', 200, array( 'tree' => array( 'sha' => 'base-1' ) ) );
		$this->json_route( 'GET', '#/git/trees/base-1$#', 200, array( 'truncated' => false, 'tree' => $entries ) );

		$result = AOUWAL_Deploy::deploy_github( $job['id'] );

		$this->assertTrue( $result['ok'], $result['message'] );
		$this->assertSame( 2, $result['skipped'] );
		$this->assertSame( 0, $result['files'] );
		$this->assertStringContainsString( 'Already up to date', $result['message'] );
		$this->assertCount( 0, $this->matching( 'POST', '#/git/blobs$#' ) );
		$this->assertCount( 0, $this->matching( 'POST', '#/git/commits$#' ) );
	}

	/**
	 * Pruning removes a remote file under the target folder.
	 *
	 * @return void
	 */
	public function test_github_prune_flow() {
		$this->github(
			array(
				'github_path'  => 'site',
				'github_prune' => 1,
			)
		);
		$job = $this->job_with_files( str_repeat( 'c', 20 ) );

		$entries = array(
			array(
				'type' => 'blob',
				'path' => 'site/index.html',
				'sha'  => $this->git_sha( '<html><body>test</body></html>' ),
			),
			array(
				'type' => 'blob',
				'path' => 'site/old.html',
				'sha'  => 'old-sha',
			),
		);

		$this->json_route( 'GET', '#/git/ref/heads/gh-pages$#', 200, array( 'object' => array( 'sha' => 'head-1' ) ) );
		$this->json_route( 'GET', '#/git/commits/head-1$#', 200, array( 'tree' => array( 'sha' => 'base-1' ) ) );
		$this->json_route( 'GET', '#/git/trees/base-1$#', 200, array( 'truncated' => false, 'tree' => $entries ) );
		$this->route(
			'POST',
			'#/git/blobs$#',
			function ( $args ) {
				$body = json_decode( (string) $args['body'], true );
				return $this->respond( 201, array( 'sha' => $this->git_sha( base64_decode( (string) $body['content'] ) ) ) );
			}
		);
		$this->json_route( 'POST', '#/git/trees$#', 201, array( 'sha' => 'tree-1' ) );
		$this->json_route( 'POST', '#/git/commits$#', 201, array( 'sha' => 'commit-1' ) );
		$this->json_route( 'PATCH', '#/git/refs/heads/gh-pages$#', 200, array( 'object' => array( 'sha' => 'commit-1' ) ) );

		$result = AOUWAL_Deploy::deploy_github( $job['id'] );

		$this->assertTrue( $result['ok'], $result['message'] );
		$this->assertSame( 1, $result['files'] );
		$this->assertSame( 1, $result['deleted'] );

		$trees = $this->matching( 'POST', '#/git/trees$#' );
		$body  = json_decode( (string) $trees[0]['args']['body'], true );
		$found = false;
		foreach ( $body['tree'] as $entry ) {
			if ( 'site/old.html' === $entry['path'] ) {
				$found = true;
				$this->assertNull( $entry['sha'] );
			}
		}
		$this->assertTrue( $found );
	}

	/**
	 * A rate-limit refusal is reported without retrying in a loop.
	 *
	 * @return void
	 */
	public function test_github_rate_limit() {
		$this->github();
		$job = $this->job_with_files( str_repeat( 'd', 20 ) );

		$this->json_route(
			'GET',
			'#/git/ref/heads/gh-pages$#',
			403,
			array( 'message' => 'API rate limit exceeded' ),
			array(
				'x-ratelimit-remaining' => '0',
				'x-ratelimit-reset'     => (string) ( time() + 3600 ),
			)
		);

		$result = AOUWAL_Deploy::deploy_github( $job['id'] );

		$this->assertFalse( $result['ok'] );
		$this->assertStringContainsString( 'rate limit', strtolower( $result['message'] ) );
		$this->assertCount( 1, $this->matching( 'GET', '#/git/ref/heads/gh-pages$#' ) );
	}

	/**
	 * Configure Cloudflare Pages.
	 *
	 * @return void
	 */
	protected function cloudflare() {
		update_option(
			'aouwal_deploy',
			array(
				'cloudflare_enabled'    => 1,
				'cloudflare_account_id' => 'acc',
				'cloudflare_project'    => 'proj',
				'cloudflare_token'      => (string) AOUWAL_Network::encrypt( 'token' ),
				'cloudflare_branch'     => '',
				'cloudflare_message'    => 'Deploy {date}',
				'cloudflare_purge'      => 0,
			)
		);
	}

	/**
	 * Register the Pages project and asset endpoints.
	 *
	 * @param array $missing Hashes the project reports as missing.
	 * @return void
	 */
	protected function cloudflare_routes( array $missing ) {
		$this->json_route( 'GET', '#/accounts/acc/pages/projects/proj$#', 200, array( 'success' => true, 'result' => array( 'production_branch' => 'main', 'subdomain' => 'proj.pages.dev' ) ) );
		$this->json_route( 'GET', '#/upload-token$#', 200, array( 'success' => true, 'result' => array( 'jwt' => 'jwt' ) ) );
		$this->json_route( 'POST', '#/pages/assets/check-missing$#', 200, array( 'success' => true, 'result' => $missing ) );
		$this->json_route( 'POST', '#/pages/assets/upload$#', 200, array( 'success' => true ) );
		$this->json_route( 'POST', '#/pages/assets/upsert-hashes$#', 200, array( 'success' => true ) );
		$this->json_route( 'POST', '#/deployments$#', 200, array( 'success' => true, 'result' => array( 'id' => 'dep-1', 'url' => 'https://proj.pages.dev', 'latest_stage' => array( 'status' => 'success' ) ) ) );
	}

	/**
	 * Every missing asset is uploaded and the manifest is sent.
	 *
	 * @return void
	 */
	public function test_cloudflare_upload_flow() {
		$this->cloudflare();
		$job = $this->job_with_files( str_repeat( 'e', 20 ) );

		$html = '<html><body>test</body></html>';
		$css  = 'body{color:red}';
		$hash = static function ( $contents, $ext ) {
			return substr( hash( 'sha256', base64_encode( $contents ) . $ext ), 0, 32 );
		};

		$this->cloudflare_routes( array( $hash( $html, 'html' ), $hash( $css, 'css' ) ) );

		$result = AOUWAL_Deploy::deploy_cloudflare( $job['id'] );

		$this->assertTrue( $result['ok'], $result['message'] );
		$this->assertSame( 2, $result['files'] );
		$this->assertSame( 0, $result['skipped'] );
		$this->assertSame( 'https://proj.pages.dev', $result['url'] );
		$this->assertSame( 'dep-1', $result['commit'] );
		$this->assertStringContainsString( 'Cloudflare Pages project proj', $result['message'] );

		$this->assertCount( 1, $this->matching( 'POST', '#/pages/assets/upload$#' ) );

		$deploy = $this->matching( 'POST', '#/deployments$#' );
		$this->assertCount( 1, $deploy );
		$this->assertStringContainsString( 'name="manifest"', (string) $deploy[0]['args']['body'] );
		$this->assertStringContainsString( '/index.html', (string) $deploy[0]['args']['body'] );
	}

	/**
	 * When the project already has every hash nothing is uploaded.
	 *
	 * @return void
	 */
	public function test_cloudflare_unchanged_flow() {
		$this->cloudflare();
		$job = $this->job_with_files( str_repeat( 'f', 20 ) );

		$this->cloudflare_routes( array() );

		$result = AOUWAL_Deploy::deploy_cloudflare( $job['id'] );

		$this->assertTrue( $result['ok'], $result['message'] );
		$this->assertSame( 0, $result['files'] );
		$this->assertSame( 2, $result['skipped'] );
		$this->assertCount( 0, $this->matching( 'POST', '#/pages/assets/upload$#' ) );
	}

	/**
	 * Configure Netlify.
	 *
	 * @return void
	 */
	protected function netlify() {
		update_option(
			'aouwal_deploy',
			array(
				'netlify_enabled' => 1,
				'netlify_site_id' => 'site1',
				'netlify_token'   => (string) AOUWAL_Network::encrypt( 'token' ),
			)
		);
	}

	/**
	 * Only the hashes Netlify requires are uploaded, then the deploy is ready.
	 *
	 * @return void
	 */
	public function test_netlify_upload_flow() {
		$this->netlify();
		$job = $this->job_with_files( str_repeat( 'g', 20 ) );

		$html = sha1( '<html><body>test</body></html>' );
		$css  = sha1( 'body{color:red}' );

		$this->route(
			'POST',
			'#/sites/site1/deploys$#',
			function ( $args ) use ( $html, $css ) {
				$body = json_decode( (string) $args['body'], true );
				$this->assertArrayHasKey( '/index.html', $body['files'] );
				$this->assertArrayHasKey( '/assets/app.css', $body['files'] );
				return $this->respond(
					201,
					array(
						'id'             => 'deploy1',
						'state'          => 'ready',
						'required'       => array( $html, $css ),
						'deploy_ssl_url' => 'https://deploy1--site.netlify.app',
						'ssl_url'        => 'https://site.netlify.app',
					)
				);
			}
		);
		$this->json_route( 'PUT', '#/deploys/deploy1/files/#', 200, array( 'ok' => true ) );

		$result = AOUWAL_Deploy::deploy_netlify( $job['id'] );

		$this->assertTrue( $result['ok'], $result['message'] );
		$this->assertSame( 2, $result['files'] );
		$this->assertSame( 0, $result['skipped'] );
		$this->assertSame( 'deploy1', $result['commit'] );
		$this->assertSame( 'https://deploy1--site.netlify.app', $result['url'] );
		$this->assertCount( 2, $this->matching( 'PUT', '#/deploys/deploy1/files/#' ) );
	}

	/**
	 * A deploy that finishes with an error reports the provider message.
	 *
	 * @return void
	 */
	public function test_netlify_error_flow() {
		$this->netlify();
		$job = $this->job_with_files( str_repeat( 'h', 20 ) );

		$html = sha1( '<html><body>test</body></html>' );

		$this->json_route(
			'POST',
			'#/sites/site1/deploys$#',
			201,
			array(
				'id'       => 'deploy1',
				'state'    => 'building',
				'required' => array( $html ),
			)
		);
		$this->json_route( 'PUT', '#/deploys/deploy1/files/#', 200, array( 'ok' => true ) );
		$this->json_route(
			'GET',
			'#/deploys/deploy1$#',
			200,
			array(
				'id'            => 'deploy1',
				'state'         => 'error',
				'error_message' => 'Build failed: bad redirect',
			)
		);

		$result = AOUWAL_Deploy::deploy_netlify( $job['id'] );

		$this->assertFalse( $result['ok'] );
		$this->assertSame( 'Build failed: bad redirect', $result['message'] );
	}
}

