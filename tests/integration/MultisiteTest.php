<?php
/**
 * Multisite helpers and network export orchestration.
 *
 * @package Aouwal_Static_Export
 */

namespace Aouwal\Tests\Integration;

use AOUWAL_Multisite;
use ReflectionMethod;
use WP_Error;

/**
 * Covers site discovery, capabilities and a full network export run.
 */
class MultisiteTest extends IntegrationTestCase {

	/**
	 * Set up an admin user and a single-site site list filter.
	 *
	 * @return void
	 */
	public function set_up() {
		parent::set_up();
		wp_set_current_user( 1 );
		remove_all_filters( 'aouwal_multisite_sites' );
		remove_all_filters( 'aouwal_multisite_site_folder' );
		delete_site_option( AOUWAL_Multisite::OPTION );
		delete_site_transient( AOUWAL_Multisite::LOCK );
	}

	/**
	 * Remove the network state, filters and files.
	 *
	 * @return void
	 */
	public function tear_down() {
		remove_all_filters( 'aouwal_multisite_sites' );
		remove_all_filters( 'aouwal_multisite_site_folder' );
		remove_all_filters( 'pre_http_request' );

		$state = AOUWAL_Multisite::network_state();
		if ( ! empty( $state['zip_path'] ) && is_file( $state['zip_path'] ) ) {
			wp_delete_file( $state['zip_path'] );
		}
		if ( ! empty( $state['output_dir'] ) && is_dir( $state['output_dir'] ) ) {
			$this->dirs[] = $state['output_dir'];
		}
		delete_site_option( AOUWAL_Multisite::OPTION );
		delete_site_transient( AOUWAL_Multisite::LOCK );

		parent::tear_down();
	}

	/**
	 * HTTP mock returning a simple page for every request.
	 *
	 * @param false|array|WP_Error $preempt Preempt.
	 * @param array                $args    Request args.
	 * @param string               $url     URL.
	 * @return array
	 */
	public function mock_http( $preempt, $args, $url ) {
		unset( $preempt, $args, $url );
		return array(
			'headers'  => array( 'content-type' => 'text/html; charset=UTF-8' ),
			'body'     => '<html><head><title>Network mock</title></head><body><p>Network export content</p></body></html>',
			'response' => array(
				'code'    => 200,
				'message' => 'OK',
			),
			'cookies'  => array(),
		);
	}

	/**
	 * Site list filter, folder naming and capability helper.
	 *
	 * @return void
	 */
	public function test_sites_folder_and_capabilities() {
		$blog_id = get_current_blog_id();
		add_filter(
			'aouwal_multisite_sites',
			static function () use ( $blog_id ) {
				return array(
					array(
						'blog_id' => $blog_id,
						'name'    => 'Primary Site',
						'url'     => untrailingslashit( home_url() ),
						'domain'  => 'example.org',
						'path'    => '/',
					),
					array(
						'blog_id' => 5,
						'name'    => 'Second Site',
						'url'     => 'https://example.org/second',
						'domain'  => 'example.org',
						'path'    => '/second/',
					),
				);
			}
		);

		$sites = AOUWAL_Multisite::sites();
		$this->assertCount( 2, $sites );
		$this->assertSame( 'Primary Site', $sites[0]['name'] );
		$this->assertSame( 5, $sites[1]['blog_id'] );

		$this->assertSame( 'site-7', AOUWAL_Multisite::site_folder( 7 ) );
		add_filter(
			'aouwal_multisite_site_folder',
			static function () {
				return 'custom';
			}
		);
		$this->assertSame( 'custom', AOUWAL_Multisite::site_folder( 7 ) );
		remove_all_filters( 'aouwal_multisite_site_folder' );

		$this->assertTrue( AOUWAL_Multisite::can_export_site( $blog_id ) );
		$this->assertFalse( AOUWAL_Multisite::can_export_site( 0 ) );

		// No sites available refuses a network export with a clear error.
		remove_all_filters( 'aouwal_multisite_sites' );
		add_filter( 'aouwal_multisite_sites', '__return_empty_array' );
		$error = AOUWAL_Multisite::network_start();
		$this->assertWPError( $error );
		$this->assertSame( 'aouwal_network_no_sites', $error->get_error_code() );

		// A failed site is recorded and the run moves to the next site.
		$state = AOUWAL_Multisite::state_defaults();
		$state['sites'] = array( $blog_id );
		$method = new ReflectionMethod( 'AOUWAL_Multisite', 'record_site_failure' );
		$method->setAccessible( true );
		$failed = $method->invoke( null, $state, $blog_id, 'Test failure' );
		$this->assertSame( 1, $failed['index'] );
		$this->assertSame( 'error', $failed['completed'][ $blog_id ]['status'] );
		$this->assertStringContainsString( 'Test failure', (string) end( $failed['log'] ) );
	}

	/**
	 * A network export runs every site into its own folder, with a combined
	 * log and one ZIP.
	 *
	 * @return void
	 */
	public function test_network_export_runs_and_writes_combined_log() {
		add_filter( 'pre_http_request', array( $this, 'mock_http' ), 10, 3 );

		update_option(
			'aouwal_settings',
			array(
				'post_types'          => array( 'page' ),
				'include_attachments' => 0,
				'include_taxonomies'  => 0,
				'include_authors'     => 0,
				'include_dates'       => 0,
				'include_feeds'       => 0,
				'page_404'            => 'builtin',
				'generate_sitemap'    => 0,
				'generate_robots'     => 0,
				'generate_llms'       => 0,
				'generate_headers'    => 0,
				'generate_htaccess'   => 0,
				'minify_html'         => 0,
				'search_engine'       => 'none',
				'retry_count'         => 0,
				'batch_size'          => 5,
				'public_url'          => '',
			)
		);

		$blog_id = get_current_blog_id();
		add_filter(
			'aouwal_multisite_sites',
			static function () use ( $blog_id ) {
				return array(
					array(
						'blog_id' => $blog_id,
						'name'    => 'Primary Site',
						'url'     => untrailingslashit( home_url() ),
						'domain'  => 'example.org',
						'path'    => '/',
					),
				);
			}
		);

		$summary = AOUWAL_Multisite::network_start();
		$this->assertIsArray( $summary );
		$this->assertSame( 'running', $summary['status'] );
		$this->assertSame( 1, $summary['total'] );

		$guard = 0;
		do {
			$summary = AOUWAL_Multisite::network_step( 20 );
			++$guard;
		} while ( 'running' === $summary['status'] && $guard < 30 );

		$this->assertSame( 'done', $summary['status'], 'Network export did not finish: ' . wp_json_encode( $summary ) );
		$this->assertSame( 1, $summary['completed_count'] );
		$this->assertNotEmpty( $summary['download_url'] );
		$this->assertNotEmpty( $summary['log_url'] );

		$state = AOUWAL_Multisite::network_state();
		$this->assertSame( 'done', $state['status'] );
		$this->assertFileExists( $state['zip_path'] );
		$this->assertFileExists( $state['log_path'] );
		$this->assertFileExists( $state['log_json'] );
		$this->assertFileExists( $state['site_dir'] . '/' . AOUWAL_Multisite::site_folder( $blog_id ) . '/index.html' );

		$blog_name = (string) get_option( 'blogname' );
		$this->assertNotSame( '', $blog_name );

		$log = (string) file_get_contents( $state['log_path'] );
		$this->assertStringContainsString( 'Network static export', $log );
		$this->assertStringContainsString( $blog_name, $log );
		$this->assertStringContainsString( 'Finished', $log );

		$json = json_decode( (string) file_get_contents( $state['log_json'] ), true );
		$this->assertIsArray( $json );
		$this->assertSame( 'done', $json['status'] );
		$this->assertCount( 1, $json['sites'] );
		$this->assertSame( 'done', $json['sites'][0]['status'] );
		$this->assertSame( $blog_name, $json['sites'][0]['name'] );
		$this->assertSame( 'site-' . $blog_id, $json['sites'][0]['folder'] );

		$this->assertSame( $state['zip_path'], AOUWAL_Multisite::download_file( 'zip' ) );
		$this->assertSame( $state['log_path'], AOUWAL_Multisite::download_file( 'log' ) );

		$again = AOUWAL_Multisite::network_step( 5 );
		$this->assertSame( 'done', $again['status'] );
	}
}
