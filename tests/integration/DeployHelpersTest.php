<?php
/**
 * Deployment target helpers: paths, results, REST payloads and webhooks.
 *
 * @package Aouwal_Static_Export
 */

namespace Aouwal\Tests\Integration;

use AOUWAL_Deploy;
use AOUWAL_Network;
use AOUWAL_REST_Target;
use AOUWAL_Webhooks;

/**
 * Exposes the protected static deployment helpers.
 */
class DeployProbe extends \AOUWAL_Deploy {

	/**
	 * Call a protected static method.
	 *
	 * @param string $method Method name.
	 * @param array  $args   Arguments.
	 * @return mixed
	 */
	public static function probe( $method, array $args = array() ) {
		return self::$method( ...$args );
	}
}

/**
 * Exposes the protected static REST target helpers.
 */
class RestTargetProbe extends \AOUWAL_REST_Target {

	/**
	 * Call a protected static method.
	 *
	 * @param string $method Method name.
	 * @param array  $args   Arguments.
	 * @return mixed
	 */
	public static function probe( $method, array $args = array() ) {
		return self::$method( ...$args );
	}
}

/**
 * Exposes the protected static webhook helpers.
 */
class WebhooksProbe extends \AOUWAL_Webhooks {

	/**
	 * Call a protected static method.
	 *
	 * @param string $method Method name.
	 * @param array  $args   Arguments.
	 * @return mixed
	 */
	public static function probe( $method, array $args = array() ) {
		return self::$method( ...$args );
	}
}

/**
 * Covers the pure helpers behind the deployment, REST and webhook flows.
 */
class DeployHelpersTest extends IntegrationTestCase {

	/**
	 * Temporary folders.
	 *
	 * @var string[]
	 */
	protected $sites = array();

	/**
	 * Remove the temporary folders.
	 *
	 * @return void
	 */
	public function tear_down() {
		foreach ( $this->sites as $dir ) {
			$this->rm_tree( $dir );
		}
		$this->sites = array();
		$_POST       = array();
		$_REQUEST    = array();
		parent::tear_down();
	}

	/**
	 * Create a temporary folder.
	 *
	 * @param array $files Relative path => contents.
	 * @return string
	 */
	protected function site( array $files = array() ) {
		$dir = trailingslashit( get_temp_dir() ) . 'aouwal-dep-' . wp_generate_password( 8, false );
		wp_mkdir_p( $dir );
		$this->sites[] = $dir;

		foreach ( $files as $relative => $contents ) {
			$path = $dir . '/' . $relative;
			wp_mkdir_p( dirname( $path ) );
			file_put_contents( $path, $contents );
		}

		return $dir;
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
	 * Repository paths, slug and ref encoding.
	 *
	 * @return void
	 */
	public function test_github_paths() {
		$this->deploy(
			array(
				'github_owner' => 'owner name',
				'github_repo'  => 'repo',
			)
		);

		$this->assertSame( '/repos/owner%20name/repo', DeployProbe::probe( 'repo_path' ) );
		$this->assertSame( '/repos/owner%20name/repo/git/refs/heads/main', DeployProbe::probe( 'repo_path', array( '/git/refs/heads/main' ) ) );
		$this->assertSame( 'owner name/repo', DeployProbe::probe( 'repo_slug' ) );

		$this->assertSame( 'main', DeployProbe::probe( 'encode_ref', array( 'main' ) ) );
		$this->assertSame( 'gh-pages', DeployProbe::probe( 'encode_ref', array( 'gh-pages' ) ) );
		$this->assertSame( 'feature/deep', DeployProbe::probe( 'encode_ref', array( 'feature/deep' ) ) );
		$this->assertSame( 'a%20b', DeployProbe::probe( 'encode_ref', array( 'a b' ) ) );
	}

	/**
	 * Result rows and the deploy option name follow the environment.
	 *
	 * @return void
	 */
	public function test_result_rows() {
		$row = DeployProbe::probe( 'result', array( 'github' ) );
		$this->assertSame( 'github', $row['target'] );
		$this->assertFalse( $row['ok'] );
		$this->assertSame( '', $row['message'] );
		$this->assertSame( 0, $row['files'] );
		$this->assertArrayHasKey( 'time', $row );

		$fail = DeployProbe::probe( 'fail_result', array( 'cloudflare', 'Nope' ) );
		$this->assertFalse( $fail['ok'] );
		$this->assertSame( 'Nope', $fail['message'] );
		$this->assertSame( 'cloudflare', $fail['target'] );
	}

	/**
	 * Registry callbacks resolve from strings and stay callable.
	 *
	 * @return void
	 */
	public function test_callable_for() {
		$resolved = DeployProbe::probe( 'callable_for', array( 'test_github' ) );
		$this->assertSame( array( 'AOUWAL_Deploy', 'test_github' ), $resolved );
		$this->assertTrue( is_callable( $resolved ) );

		$array = array( 'AOUWAL_REST_Target', 'test' );
		$this->assertSame( $array, DeployProbe::probe( 'callable_for', array( $array ) ) );
	}

	/**
	 * connection_unchanged() compares the submitted non-secret values.
	 *
	 * @return void
	 */
	public function test_connection_unchanged() {
		$stored = array(
			'github_owner'  => 'owner',
			'github_repo'   => 'repo',
			'github_branch' => 'main',
		);

		$this->assertTrue(
			DeployProbe::probe(
				'connection_unchanged',
				array(
					'github',
					array(
						'github_owner'  => 'owner',
						'github_repo'   => 'repo',
						'github_branch' => 'main',
						'github_token'  => '',
					),
					$stored,
				)
			)
		);

		$this->assertFalse(
			DeployProbe::probe(
				'connection_unchanged',
				array(
					'github',
					array(
						'github_owner'  => 'other',
						'github_repo'   => 'repo',
						'github_branch' => 'main',
					),
					$stored,
				)
			)
		);

		// A new token always counts as a changed connection.
		$this->assertFalse(
			DeployProbe::probe(
				'connection_unchanged',
				array(
					'github',
					array(
						'github_owner'  => 'owner',
						'github_repo'   => 'repo',
						'github_branch' => 'main',
						'github_token'  => 'new-token',
					),
					$stored,
				)
			)
		);

		// An explicit clear also counts as changed.
		$this->assertFalse(
			DeployProbe::probe(
				'connection_unchanged',
				array(
					'github',
					array(
						'github_owner' => 'owner',
						'github_repo'  => 'repo',
						'github_clear' => 1,
					),
					$stored,
				)
			)
		);

		$this->assertFalse( DeployProbe::probe( 'connection_unchanged', array( 'missing', array(), $stored ) ) );
	}

	/**
	 * guard_save refuses a save that was never tested.
	 *
	 * @return void
	 */
	public function test_guard_save() {
		$stored = array_merge( AOUWAL_Deploy::defaults(), array( 'github_owner' => 'old' ) );
		$new    = array_merge( $stored, array( 'github_owner' => 'new' ) );

		$_POST = array();
		$this->assertSame( $new, AOUWAL_Deploy::guard_save( $new, $stored ) );

		// Another option page is ignored.
		$_POST = array(
			'option_page'   => 'aouwal_settings_group',
			'aouwal_deploy' => array( '_scope' => 'github' ),
		);
		$this->assertSame( $new, AOUWAL_Deploy::guard_save( $new, $stored ) );

		// An untested scope keeps the stored values.
		$_POST = array(
			'option_page'   => 'aouwal_deploy_group',
			'aouwal_deploy' => array( '_scope' => 'github' ),
		);
		$this->assertSame( $stored, AOUWAL_Deploy::guard_save( $new, $stored ) );

		// Saving exactly what is stored is allowed.
		$this->assertSame( $stored, AOUWAL_Deploy::guard_save( $stored, $stored ) );
	}

	/**
	 * REST settings, success codes, failures and result rows.
	 *
	 * @return void
	 */
	public function test_rest_helpers() {
		$this->deploy(
			array(
				'rest_url'     => 'https://hooks.test/deploy',
				'rest_method'  => 'POST',
				'rest_success' => '200, 202',
			)
		);

		$this->assertSame( 'https://hooks.test/deploy', RestTargetProbe::probe( 'setting', array( 'url', '' ) ) );
		$this->assertSame( 'fallback', RestTargetProbe::probe( 'setting', array( 'missing', 'fallback' ) ) );

		$this->assertTrue( RestTargetProbe::probe( 'is_success', array( 200 ) ) );
		$this->assertTrue( RestTargetProbe::probe( 'is_success', array( 202 ) ) );
		$this->assertFalse( RestTargetProbe::probe( 'is_success', array( 201 ) ) );

		$message = RestTargetProbe::probe(
			'failure_message',
			array(
				array(
					'response' => array( 'code' => 404 ),
					'body'     => '<b>Missing</b> endpoint',
				),
			)
		);
		$this->assertStringContainsString( 'HTTP 404', $message );
		$this->assertStringContainsString( 'Missing endpoint', $message );
		$this->assertStringNotContainsString( '<b>', $message );

		$row = RestTargetProbe::probe( 'result', array( true, 'Done', 200 ) );
		$this->assertSame( 'rest', $row['target'] );
		$this->assertTrue( $row['ok'] );
		$this->assertSame( 'Done', $row['message'] );
		$this->assertSame( 200, $row['status'] );

		$this->assertIsInt( RestTargetProbe::probe( 'memory_available' ) );
		$this->assertTrue( RestTargetProbe::probe( 'manifest_memory_error', array( 1024 ) ) );
	}

	/**
	 * REST headers parse custom lines and add the configured auth.
	 *
	 * @return void
	 */
	public function test_rest_headers() {
		$token = AOUWAL_Network::encrypt( 'secret-token' );
		if ( is_wp_error( $token ) ) {
			$this->markTestSkipped( 'No crypto support.' );
		}

		$this->deploy(
			array(
				'rest_auth'    => 'bearer',
				'rest_token'   => (string) $token,
				'rest_headers' => "X-One: 1\nbad line\nX-Two: two:three\nX Three: no\n",
			)
		);

		$headers = RestTargetProbe::probe( 'headers' );
		$this->assertSame( '1', $headers['X-One'] );
		$this->assertSame( 'two:three', $headers['X-Two'] );
		$this->assertArrayNotHasKey( 'X Three', $headers );
		$this->assertSame( 'Bearer secret-token', $headers['Authorization'] );
		$this->assertSame( 'secret-token', RestTargetProbe::probe( 'secret', array( 'token' ) ) );

		$pass = AOUWAL_Network::encrypt( 'pw' );
		$this->deploy(
			array(
				'rest_auth'  => 'basic',
				'rest_user'  => 'joe',
				'rest_pass'  => (string) $pass,
			)
		);
		$basic = RestTargetProbe::probe( 'headers' );
		$this->assertSame( 'Basic ' . base64_encode( 'joe:pw' ), $basic['Authorization'] );

		$this->deploy(
			array(
				'rest_auth'  => 'custom',
				'rest_token' => (string) $token,
			)
		);
		$custom = RestTargetProbe::probe( 'headers' );
		$this->assertSame( 'secret-token', $custom['Authorization'] );
	}

	/**
	 * The REST manifest lists every file with its hash.
	 *
	 * @return void
	 */
	public function test_rest_manifest() {
		$site = $this->site(
			array(
				'index.html'    => '<html>home</html>',
				'assets/app.js' => 'js',
			)
		);

		$result = RestTargetProbe::probe( 'manifest_json', array( $site ) );
		$this->assertIsArray( $result );
		$this->assertSame( 2, $result['count'] );

		$files = json_decode( $result['json'], true );
		$this->assertIsArray( $files );
		$this->assertCount( 2, $files );
		$paths = array_column( $files, 'path' );
		$this->assertContains( 'index.html', $paths );
		$this->assertContains( 'assets/app.js', $paths );
		$this->assertSame( 64, strlen( $files[0]['sha256'] ) );

		$empty = RestTargetProbe::probe( 'manifest_json', array( $site . '/nope' ) );
		$this->assertSame( '[]', $empty['json'] );
		$this->assertSame( 0, $empty['count'] );
	}

	/**
	 * pause() waits before a retry.
	 *
	 * @return void
	 */
	public function test_rest_pause() {
		$start = microtime( true );
		RestTargetProbe::probe( 'pause', array( 0 ) );
		$this->assertGreaterThanOrEqual( 0.4, microtime( true ) - $start );
	}

	/**
	 * sanitize() normalizes the Cloudflare and Netlify scopes.
	 *
	 * @return void
	 */
	public function test_deploy_sanitize_targets() {
		update_option( AOUWAL_Deploy::OPTION, array(), false );

		$account = '0123456789abcdef0123456789abcdef';
		$cf      = AOUWAL_Deploy::sanitize(
			array(
				'_scope'                => 'cloudflare',
				'cloudflare_enabled'    => 1,
				'cloudflare_on_export'  => 1,
				'cloudflare_account_id' => ' 0123456789ABCDEF 0123456789abcdef ',
				'cloudflare_project'    => ' My Project ',
				'cloudflare_zone_id'    => 'not-a-zone',
				'cloudflare_token'      => 'cf-token',
			)
		);

		$this->assertSame( 1, $cf['cloudflare_enabled'] );
		$this->assertSame( 1, $cf['cloudflare_on_export'] );
		$this->assertSame( $account, $cf['cloudflare_account_id'] );
		$this->assertSame( 'myproject', $cf['cloudflare_project'], 'The project is slugified.' );
		$this->assertSame( '', $cf['cloudflare_zone_id'] );
		$this->assertNotSame( 'cf-token', $cf['cloudflare_token'] );
		$this->assertSame( 'cf-token', AOUWAL_Network::decrypt( (string) $cf['cloudflare_token'] ) );
		update_option( AOUWAL_Deploy::OPTION, $cf, false );

		$nf = AOUWAL_Deploy::sanitize(
			array(
				'_scope'           => 'netlify',
				'netlify_enabled'  => 1,
				'netlify_site_id'  => ' site/one ',
				'netlify_token'    => 'nf-token',
			)
		);

		$this->assertSame( 1, $nf['netlify_enabled'] );
		$this->assertSame( 'siteone', $nf['netlify_site_id'] );
		$this->assertNotSame( 'nf-token', $nf['netlify_token'] );
		$this->assertSame( 'nf-token', AOUWAL_Network::decrypt( (string) $nf['netlify_token'] ) );

		// The other target's stored values survive a scoped save.
		$this->assertSame( $account, $nf['cloudflare_account_id'] );
		$this->assertSame( 'myproject', $nf['cloudflare_project'] );
	}

	/**
	 * Webhook endpoints, payload and delivery records.
	 *
	 * @return void
	 */
	public function test_webhook_helpers() {
		update_option(
			AOUWAL_Webhooks::OPTION,
			array(
				'ep1' => array(
					'enabled' => 1,
					'url'     => 'http://localhost/one',
					'events'  => array( 'export.completed' ),
				),
				'ep2' => array(
					'enabled' => 0,
					'url'     => 'http://localhost/two',
					'events'  => array( 'export.completed' ),
				),
				'ep3' => array(
					'enabled' => 1,
					'url'     => 'http://localhost/three',
					'events'  => array( 'deploy.completed' ),
				),
			),
			false
		);

		$rows = WebhooksProbe::probe( 'endpoints_for', array( 'export.completed' ) );
		$this->assertCount( 1, $rows );
		$this->assertSame( 'ep1', $rows[0]['id'] );
		$this->assertSame( array(), WebhooksProbe::probe( 'endpoints_for', array( 'nothing' ) ) );

		$payload = WebhooksProbe::probe(
			'payload',
			array(
				'export.completed',
				array(
					'job_id' => str_repeat( 'a', 20 ),
					'counts' => array( 'done' => 1 ),
					'ignored' => 'nope',
				),
			)
		);
		$this->assertSame( 'export.completed', $payload['event'] );
		$this->assertSame( 32, strlen( $payload['id'] ) );
		$this->assertSame( home_url( '/' ), $payload['site'] );
		$this->assertSame( str_repeat( 'a', 20 ), $payload['job_id'] );
		$this->assertArrayNotHasKey( 'ignored', $payload );

		WebhooksProbe::probe( 'record', array( 'ep1', 'export.completed', 500, str_repeat( 'x', 400 ) ) );
		$all = AOUWAL_Webhooks::all();
		$this->assertSame( 500, $all['ep1']['last']['code'] );
		$this->assertFalse( $all['ep1']['last']['ok'] );
		$this->assertSame( 300, strlen( $all['ep1']['last']['message'] ) );

		WebhooksProbe::probe( 'record', array( 'missing', 'export.completed', 200 ) );
		$this->assertArrayNotHasKey( 'missing', AOUWAL_Webhooks::all() );
	}

	/**
	 * Webhook URLs need HTTPS unless the host is local.
	 *
	 * @return void
	 */
	public function test_webhook_urls() {
		$this->assertFalse( WebhooksProbe::probe( 'url_allowed', array( 'ftp://example.com/x', false ) ) );
		$this->assertFalse( WebhooksProbe::probe( 'url_allowed', array( 'http://example.com/x', false ) ) );
		$this->assertFalse( WebhooksProbe::probe( 'url_allowed', array( 'https://user:pass@example.com/x', false ) ) );
		$this->assertFalse( WebhooksProbe::probe( 'url_allowed', array( 'not a url', false ) ) );

		$target = WebhooksProbe::probe( 'url_target', array( 'http://localhost/hook', false ) );
		$this->assertIsArray( $target );
		$this->assertSame( 'localhost', $target['host'] );
		$this->assertNotSame( '', $target['ip'] );
		$this->assertTrue( WebhooksProbe::probe( 'url_allowed', array( 'http://localhost/hook', false ) ) );
	}

	/**
	 * backoff() sleeps between delivery attempts.
	 *
	 * @return void
	 */
	public function test_webhook_backoff() {
		$start = microtime( true );
		WebhooksProbe::probe( 'backoff', array( 0 ) );
		$this->assertGreaterThanOrEqual( 0.4, microtime( true ) - $start );
	}
}
