<?php
/**
 * Finalize extras: headers, redirects, search and Pagefind failure.
 *
 * @package Aouwal_Static_Export
 */

namespace Aouwal\Tests\Integration;

use AOUWAL_Exporter;

/**
 * Calls individual finalize stages with a controlled job.
 */
class FinalizeExtrasTest extends IntegrationTestCase {

	/**
	 * Run one extras stage.
	 *
	 * @param string $id    Job ID.
	 * @param string $stage Stage.
	 * @return array
	 */
	protected function stage( $id, $stage ) {
		$ex  = new AOUWAL_Exporter();
		$job = $ex->get_job( $id );

		$writer = new \ReflectionProperty( 'AOUWAL_Exporter', 'writer' );
		$writer->setAccessible( true );
		$writer->getValue( $ex )->set_output_dir( (string) $job['output_dir'] );

		$reflection = new \ReflectionMethod( 'AOUWAL_Exporter', 'finalize_extras_stage' );
		$reflection->setAccessible( true );
		return (array) $reflection->invoke( $ex, $id, $stage );
	}

	/**
	 * Header and Apache rules are written when enabled.
	 *
	 * @return void
	 */
	public function test_headers_and_htaccess() {
		update_option(
			'aouwal_settings',
			array(
				'generate_headers'  => 1,
				'generate_htaccess' => 1,
			)
		);

		$id  = str_repeat( 'a', 20 );
		$job = $this->make_job( $id, AOUWAL_Exporter::PHASE_FINALIZE );

		$this->stage( $id, 'headers' );

		$this->assertFileExists( $job['output_dir'] . '/_headers' );
		$this->assertFileExists( $job['output_dir'] . '/.htaccess' );
		$this->assertStringContainsString( 'Cache-Control', (string) file_get_contents( $job['output_dir'] . '/_headers' ) );
	}

	/**
	 * Disabled header generation writes nothing.
	 *
	 * @return void
	 */
	public function test_headers_disabled() {
		update_option( 'aouwal_settings', array( 'generate_headers' => 0, 'generate_htaccess' => 0 ) );

		$id  = str_repeat( 'b', 20 );
		$job = $this->make_job( $id, AOUWAL_Exporter::PHASE_FINALIZE );

		$this->stage( $id, 'headers' );

		$this->assertFileDoesNotExist( $job['output_dir'] . '/_headers' );
		$this->assertFileDoesNotExist( $job['output_dir'] . '/.htaccess' );
	}

	/**
	 * A preserved redirects file is written.
	 *
	 * @return void
	 */
	public function test_redirects() {
		update_option(
			'aouwal_settings',
			array(
				'preserve_redirects'         => 1,
				'disable_builtin_redirects'  => 1,
			)
		);

		$id  = str_repeat( 'c', 20 );
		$job = $this->make_job( $id, AOUWAL_Exporter::PHASE_FINALIZE );

		$this->stage( $id, 'redirects' );

		$this->assertFileExists( $job['output_dir'] . '/_redirects' );
	}

	/**
	 * The built-in search index is written from exported pages.
	 *
	 * @return void
	 */
	public function test_builtin_search_index() {
		update_option(
			'aouwal_settings',
			array(
				'search_engine'       => 'builtin',
				'static_search'       => 1,
				'search_index_max_mb' => 1,
			)
		);

		$id  = str_repeat( 'd', 20 );
		$job = $this->make_job( $id, AOUWAL_Exporter::PHASE_FINALIZE );

		global $wpdb;
		// phpcs:ignore WordPress.DB.DirectDatabaseQuery -- Test fixture on the plugin table.
		$wpdb->insert(
			$wpdb->prefix . 'aouwal_job_items',
			array(
				'job_id'     => $id,
				'item_type'  => 'page',
				'source_url' => home_url( '/' ),
				'url_hash'   => md5( 'page|' . home_url( '/' ) ),
				'local_path' => 'index.html',
				'status'     => 'done',
				'created_at' => current_time( 'mysql' ),
			)
		);
		file_put_contents(
			$job['output_dir'] . '/index.html',
			'<html><head><title>Home</title></head><body><p>Hello search world</p></body></html>'
		);

		$this->stage( $id, 'search' );

		$this->assertFileExists( $job['output_dir'] . '/search-index.json' );
		$this->assertStringContainsString( 'Home', (string) file_get_contents( $job['output_dir'] . '/search-index.json' ) );
	}

	/**
	 * The Fuse.js engine writes the index with the language field and copies
	 * the bundled runtime, UI script and stylesheet into the ZIP.
	 *
	 * @return void
	 */
	public function test_fuse_search_index_and_assets() {
		update_option(
			'aouwal_settings',
			array(
				'search_engine'       => 'fuse',
				'search_index_max_mb' => 1,
			)
		);

		$language = static function () {
			return 'fr';
		};
		add_filter( 'aouwal_search_page_language', $language );

		$id  = str_repeat( 'f', 20 );
		$job = $this->make_job( $id, AOUWAL_Exporter::PHASE_FINALIZE );

		global $wpdb;
		// phpcs:ignore WordPress.DB.DirectDatabaseQuery -- Test fixture on the plugin table.
		$wpdb->insert(
			$wpdb->prefix . 'aouwal_job_items',
			array(
				'job_id'     => $id,
				'item_type'  => 'page',
				'source_url' => home_url( '/fr/' ),
				'url_hash'   => md5( 'page|' . home_url( '/fr/' ) ),
				'local_path' => 'fr/index.html',
				'status'     => 'done',
				'created_at' => current_time( 'mysql' ),
			)
		);
		wp_mkdir_p( $job['output_dir'] . '/fr' );
		file_put_contents(
			$job['output_dir'] . '/fr/index.html',
			'<html><head><title>Accueil</title></head><body><h2>Bonjour</h2><p>Contenu francais</p></body></html>'
		);

		$this->stage( $id, 'search' );
		remove_filter( 'aouwal_search_page_language', $language );

		$raw = (string) file_get_contents( $job['output_dir'] . '/search-index.json' );
		$index = json_decode( $raw, true );
		$this->assertIsArray( $index );
		$this->assertCount( 1, $index['pages'] );
		$this->assertSame( 'Accueil', $index['pages'][0]['title'] );
		$this->assertSame( 'fr', $index['pages'][0]['language'] );
		$this->assertContains( 'Bonjour', $index['pages'][0]['headings'] );

		$this->assertFileExists( $job['output_dir'] . '/assets/aouwal-fuse.js' );
		$this->assertFileExists( $job['output_dir'] . '/assets/aouwal-search.js' );
		$this->assertFileExists( $job['output_dir'] . '/assets/aouwal-search.css' );
		$this->assertStringContainsString( 'Fuse.js v7.1.0', (string) file_get_contents( $job['output_dir'] . '/assets/aouwal-fuse.js' ) );
		$this->assertStringContainsString( 'window.Fuse', (string) file_get_contents( $job['output_dir'] . '/assets/aouwal-search.js' ) );
	}

	/**
	 * A failed Pagefind build strips the markup when no bundle exists.
	 *
	 * @return void
	 */
	public function test_pagefind_failure_strips_markup() {
		update_option(
			'aouwal_settings',
			array(
				'search_engine'   => 'pagefind',
				'pagefind_binary' => get_temp_dir() . 'missing-pagefind-binary',
			)
		);

		$id  = str_repeat( 'e', 20 );
		$job = $this->make_job( $id, AOUWAL_Exporter::PHASE_FINALIZE );
		file_put_contents(
			$job['output_dir'] . '/index.html',
			'<html><head><link rel="stylesheet" href="pagefind/pagefind-ui.css" data-aouwal-pagefind-assets=""></head>'
			. '<body><div class="aouwal-search aouwal-pagefind" data-aouwal-pagefind=""></div></body></html>'
		);

		$this->stage( $id, 'pagefind' );

		$html = (string) file_get_contents( $job['output_dir'] . '/index.html' );
		$this->assertStringNotContainsString( 'data-aouwal-pagefind', $html );
	}
}
