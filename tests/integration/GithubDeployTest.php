<?php
/**
 * GitHub deployment gating, file hashing and helpers.
 *
 * @package Aouwal_Static_Export
 */

namespace Aouwal\Tests\Integration;

use AOUWAL_Deploy;
use AOUWAL_Network;
use AOUWAL_Writer;

/**
 * Covers the parts of deploy_github() that do not call the GitHub API.
 */
class GithubDeployTest extends IntegrationTestCase {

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
	 * A target needs an owner, a repository and a token.
	 *
	 * @return void
	 */
	public function test_configured() {
		$this->assertFalse( AOUWAL_Deploy::github_configured() );

		update_option(
			'aouwal_deploy',
			array(
				'github_owner' => 'owner',
				'github_repo'  => 'repo',
			)
		);
		$this->assertFalse( AOUWAL_Deploy::github_configured() );

		update_option(
			'aouwal_deploy',
			array(
				'github_owner' => 'owner',
				'github_repo'  => 'repo',
				'github_token' => (string) AOUWAL_Network::encrypt( 'token' ),
			)
		);
		$this->assertTrue( AOUWAL_Deploy::github_configured() );
	}

	/**
	 * An unconfigured deploy fails before any request.
	 *
	 * @return void
	 */
	public function test_deploy_requires_configuration() {
		$result = AOUWAL_Deploy::deploy_github( str_repeat( 'a', 20 ) );

		$this->assertFalse( (bool) $result['ok'] );
		$this->assertSame( 'github', $result['target'] );
		$this->assertStringContainsString( 'not configured', $result['message'] );
	}

	/**
	 * scan_files returns git blob SHAs for every file.
	 *
	 * @return void
	 */
	public function test_scan_files_hashes() {
		$dir = get_temp_dir() . 'aouwal-github-' . wp_generate_password( 6, false, false );
		$this->dirs[] = $dir;
		wp_mkdir_p( $dir . '/sub' );
		file_put_contents( $dir . '/index.html', '<html>home</html>' );
		file_put_contents( $dir . '/sub/app.css', 'body{}' );

		$fs  = AOUWAL_Writer::filesystem_instance();
		$out = array();
		$this->static_call( 'scan_files', array( $fs, $dir, '', &$out ) );

		$html = '<html>home</html>';
		$this->assertSame( sha1( 'blob ' . strlen( $html ) . "\0" . $html ), $out['index.html'] );
		$this->assertSame( sha1( 'blob 6' . "\0body{}" ), $out['sub/app.css'] );
	}

	/**
	 * The configured path is prefixed to every remote path.
	 *
	 * @return void
	 */
	public function test_remote_path() {
		update_option( 'aouwal_deploy', array( 'github_path' => '/site/' ) );
		$this->assertSame( 'site/a.html', $this->static_call( 'remote_path', array( 'a.html' ) ) );

		update_option( 'aouwal_deploy', array( 'github_path' => '' ) );
		$this->assertSame( 'a.html', $this->static_call( 'remote_path', array( 'a.html' ) ) );
	}

	/**
	 * The commit message template replaces the date token.
	 *
	 * @return void
	 */
	public function test_commit_message() {
		update_option( 'aouwal_deploy', array( 'github_message' => 'Static export {date}' ) );

		$message = (string) $this->static_call( 'commit_message', array( 'github_message' ) );

		$this->assertStringStartsWith( 'Static export ', $message );
		$this->assertStringNotContainsString( '{date}', $message );
	}
}
