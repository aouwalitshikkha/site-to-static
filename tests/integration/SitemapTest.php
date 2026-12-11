<?php
/**
 * Sitemap generation and splitting.
 *
 * @package Aouwal_Static_Export
 */

namespace Aouwal\Tests\Integration;

use AOUWAL_Exporter;

/**
 * Covers write_sitemap() with small, deterministic limits.
 */
class SitemapTest extends IntegrationTestCase {

	/**
	 * Insert a finished page row.
	 *
	 * @param string $job_id      Job ID.
	 * @param string $url         Source URL.
	 * @param string $fingerprint Modification fingerprint.
	 * @return void
	 */
	protected function add_page( $job_id, $url, $fingerprint = '' ) {
		global $wpdb;
		// phpcs:ignore WordPress.DB.DirectDatabaseQuery -- Test fixture on the plugin table.
		$wpdb->insert(
			$wpdb->prefix . 'aouwal_job_items',
			array(
				'job_id'      => $job_id,
				'item_type'   => 'page',
				'source_url'  => $url,
				'url_hash'    => md5( 'page|' . $url ),
				'local_path'  => '',
				'status'      => 'done',
				'fingerprint' => $fingerprint,
				'created_at'  => current_time( 'mysql' ),
			)
		);
	}

	/**
	 * Run write_sitemap() for a job.
	 *
	 * @param string $job_id Job ID.
	 * @param array  $job    Job row.
	 * @return array|\WP_Error
	 */
	protected function write( $job_id, array $job ) {
		$ex = new AOUWAL_Exporter();
		$wr = new \ReflectionProperty( 'AOUWAL_Exporter', 'writer' );
		$wr->setAccessible( true );
		$wr->getValue( $ex )->set_output_dir( $job['output_dir'] );

		$method = new \ReflectionMethod( 'AOUWAL_Exporter', 'write_sitemap' );
		$method->setAccessible( true );

		return $method->invoke( $ex, $job_id );
	}

	/**
	 * A small URL limit produces children and an index.
	 *
	 * @return void
	 */
	public function test_splits_and_indexes() {
		$id  = str_repeat( '5', 20 );
		$job = $this->make_job( $id, AOUWAL_Exporter::PHASE_FINALIZE );
		for ( $i = 1; $i <= 7; $i++ ) {
			$this->add_page( $id, home_url( '/p/' . $i . '/' ) );
		}

		$max_urls = static function () {
			return 3;
		};
		add_filter( 'aouwal_sitemap_max_urls', $max_urls );
		$result = $this->write( $id, $job );
		remove_filter( 'aouwal_sitemap_max_urls', $max_urls );

		$this->assertIsArray( $result );
		$this->assertTrue( $result['index'] );
		$this->assertSame( 7, (int) $result['urls'] );
		$this->assertFileExists( $job['output_dir'] . '/sitemap.xml' );
		$this->assertFileExists( $job['output_dir'] . '/sitemap-1.xml' );
		$this->assertFileExists( $job['output_dir'] . '/sitemap-2.xml' );
		$this->assertFileExists( $job['output_dir'] . '/sitemap-3.xml' );

		$index = (string) file_get_contents( $job['output_dir'] . '/sitemap.xml' );
		$this->assertSame( 3, substr_count( $index, '<sitemap>' ) );

		$first = (string) file_get_contents( $job['output_dir'] . '/sitemap-1.xml' );
		$this->assertSame( 3, substr_count( $first, '<url>' ) );
	}

	/**
	 * Feeds, pagination and non-HTML files stay out of the sitemap.
	 *
	 * @return void
	 */
	public function test_excludes_feeds_and_pagination() {
		$id  = str_repeat( '6', 20 );
		$job = $this->make_job( $id, AOUWAL_Exporter::PHASE_FINALIZE );
		$this->add_page( $id, home_url( '/' ) );
		$this->add_page( $id, home_url( '/feed/' ) );
		$this->add_page( $id, home_url( '/page/2/' ) );
		$this->add_page( $id, home_url( '/sitemap.xml' ) );

		$result = $this->write( $id, $job );

		$this->assertIsArray( $result );
		$this->assertSame( 1, (int) $result['urls'] );

		$xml = (string) file_get_contents( $job['output_dir'] . '/sitemap.xml' );
		$this->assertStringNotContainsString( '/feed/', $xml );
		$this->assertStringNotContainsString( '/page/2/', $xml );
		$this->assertStringNotContainsString( 'sitemap.xml', $xml );
	}

	/**
	 * The byte budget includes the wrapper and applies to each child.
	 *
	 * @return void
	 */
	public function test_byte_cap_keeps_children_within_limit() {
		$id  = str_repeat( '7', 20 );
		$job = $this->make_job( $id, AOUWAL_Exporter::PHASE_FINALIZE );
		for ( $i = 1; $i <= 30; $i++ ) {
			$this->add_page( $id, home_url( '/long/' . $i . '/' ) );
		}

		$max_bytes = static function () {
			return 1024;
		};
		add_filter( 'aouwal_sitemap_max_bytes', $max_bytes );
		$result = $this->write( $id, $job );
		remove_filter( 'aouwal_sitemap_max_bytes', $max_bytes );

		$this->assertIsArray( $result );
		$this->assertTrue( $result['index'] );

		foreach ( (array) glob( $job['output_dir'] . '/sitemap-*.xml' ) as $file ) {
			$this->assertLessThanOrEqual( 1024, filesize( $file ), basename( $file ) );
		}
	}

	/**
	 * A modification fingerprint becomes a lastmod date.
	 *
	 * @return void
	 */
	public function test_lastmod_is_kept() {
		$id  = str_repeat( '8', 20 );
		$job = $this->make_job( $id, AOUWAL_Exporter::PHASE_FINALIZE );
		$this->add_page( $id, home_url( '/dated/' ), '2026-12-01 10:00:00' );

		$result = $this->write( $id, $job );

		$this->assertIsArray( $result );
		$xml = (string) file_get_contents( $job['output_dir'] . '/sitemap.xml' );
		$this->assertStringContainsString( '<lastmod>2026-12-01T10:00:00+00:00</lastmod>', $xml );
	}
}
