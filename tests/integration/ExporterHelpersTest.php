<?php
/**
 * Exporter guards and generated-file helpers.
 *
 * @package Aouwal_Static_Export
 */

namespace Aouwal\Tests\Integration;

use AOUWAL_Brand;
use AOUWAL_Exporter;
use AOUWAL_Export_State;
use AOUWAL_Writer;
use ReflectionProperty;

/**
 * Exposes the protected export state snapshots.
 */
class ExportStateProbe extends \AOUWAL_Export_State {

	/**
	 * Call a protected static method.
	 *
	 * @param string $method Method name.
	 * @param mixed  ...$args Arguments.
	 * @return mixed
	 */
	public static function probe( $method, ...$args ) {
		return self::$method( ...$args );
	}
}

/**
 * Covers the isolated exporter helpers used by the crawl and finalize flows.
 */
class ExporterHelpersTest extends IntegrationTestCase {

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
		parent::tear_down();
	}

	/**
	 * Create a temporary folder.
	 *
	 * @param array $files Relative path => contents.
	 * @return string
	 */
	protected function site( array $files = array() ) {
		$dir = trailingslashit( get_temp_dir() ) . 'aouwal-exp-' . wp_generate_password( 8, false );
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
	 * Point the exporter writer at a folder.
	 *
	 * @param AOUWAL_Exporter $exporter Exporter.
	 * @param string          $dir      Folder.
	 * @return void
	 */
	protected function writer_at( AOUWAL_Exporter $exporter, $dir ) {
		$property = new ReflectionProperty( AOUWAL_Exporter::class, 'writer' );
		$property->setAccessible( true );
		$property->setValue( $exporter, new AOUWAL_Writer( $dir ) );
	}

	/**
	 * The staging noindex tag is added once and before </head>.
	 *
	 * @return void
	 */
	public function test_staging_noindex_html() {
		$exporter = new AOUWAL_Exporter();

		$html = $this->call( $exporter, 'staging_noindex_html', array( '<html><head><title>T</title></head><body>x</body></html>' ) );
		$this->assertStringContainsString( '<!-- aouwal-staging -->', $html );
		$this->assertStringContainsString( '<meta name="robots" content="noindex, nofollow" />', $html );
		$this->assertStringContainsString( 'noindex, nofollow" />' . "\n" . '</head>', $html );

		$again = $this->call( $exporter, 'staging_noindex_html', array( $html ) );
		$this->assertSame( $html, $again, 'The tag is not added twice.' );

		$bare = $this->call( $exporter, 'staging_noindex_html', array( '<p>fragment</p>' ) );
		$this->assertStringStartsWith( '<!-- aouwal-staging -->', $bare );
	}

	/**
	 * strip_staging_noindex removes the tag from every page in a tree.
	 *
	 * @return void
	 */
	public function test_strip_staging_noindex() {
		$tag  = '<!-- aouwal-staging -->' . "\n" . '<meta name="robots" content="noindex, nofollow" />' . "\n";
		$site = $this->site(
			array(
				'index.html'      => '<html><head>' . $tag . '</head><body>home</body></html>',
				'blog/index.html' => '<html><head>' . $tag . '</head><body>post</body></html>',
				'plain.html'      => '<html><head></head><body>plain</body></html>',
				'style.css'      => 'body{}',
			)
		);

		$exporter = new AOUWAL_Exporter();
		$this->call( $exporter, 'strip_staging_noindex', array( $site ) );

		foreach ( array( 'index.html', 'blog/index.html' ) as $file ) {
			$html = (string) file_get_contents( $site . '/' . $file );
			$this->assertStringNotContainsString( 'aouwal-staging', $html, $file );
			$this->assertStringNotContainsString( 'noindex, nofollow', $html, $file );
			$this->assertStringContainsString( '</head>', $html, $file );
		}

		$this->assertStringContainsString( 'plain', (string) file_get_contents( $site . '/plain.html' ) );

		// A missing folder is ignored.
		$this->call( $exporter, 'strip_staging_noindex', array( $site . '/nope' ) );
		$this->assertDirectoryDoesNotExist( $site . '/nope' );
	}

	/**
	 * is_non_html() trusts the extension and then the content type.
	 *
	 * @return void
	 */
	public function test_is_non_html() {
		$exporter = new AOUWAL_Exporter();

		foreach ( array( 'feed.xml', 'data.json', 'robots.txt', 'feed.rss', 'atom.atom', 'style.xsl' ) as $path ) {
			$this->assertTrue( $this->call( $exporter, 'is_non_html', array( $path, array() ) ), $path );
		}

		$this->assertTrue( $this->call( $exporter, 'is_non_html', array( 'page/index.html', array( 'content-type' => 'application/json' ) ) ) );
		$this->assertTrue( $this->call( $exporter, 'is_non_html', array( 'page/index.html', array( 'content-type' => array( 'text/xml; charset=UTF-8' ) ) ) ) );
		$this->assertFalse( $this->call( $exporter, 'is_non_html', array( 'page/index.html', array( 'content-type' => 'text/html; charset=UTF-8' ) ) ) );
		$this->assertFalse( $this->call( $exporter, 'is_non_html', array( 'page/index.html', array() ) ) );
		$this->assertFalse( $this->call( $exporter, 'is_non_html', array( 'page/index.html', array( 'content-type' => 'image/png' ) ) ) );
	}

	/**
	 * The XML credit follows the declaration and precedes the content.
	 *
	 * @return void
	 */
	public function test_inject_xml_comment() {
		update_option( 'aouwal_settings', array( 'show_credit' => 1 ) );
		$exporter = new AOUWAL_Exporter();

		$with_decl = $this->call( $exporter, 'inject_xml_comment', array( '<?xml version="1.0"?><urlset></urlset>' ) );
		$this->assertStringStartsWith( '<?xml version="1.0"?>' . "\n" . '<!--', $with_decl );
		$this->assertStringContainsString( '<urlset>', $with_decl );

		$no_decl = $this->call( $exporter, 'inject_xml_comment', array( '<urlset></urlset>' ) );
		$this->assertStringStartsWith( '<!--', $no_decl );
		$this->assertStringContainsString( AOUWAL_Brand::REPO, $no_decl );
	}

	/**
	 * The built-in 404 is self-contained, styled and marked noindex.
	 *
	 * @return void
	 */
	public function test_fallback_404() {
		update_option( 'blogname', 'Example Site' );
		$exporter = new AOUWAL_Exporter();

		$html = $this->call( $exporter, 'fallback_404_html' );

		$this->assertStringContainsString( '<!DOCTYPE html>', $html );
		$this->assertStringContainsString( 'noindex, follow', $html );
		$this->assertStringContainsString( 'Example Site', $html );
		$this->assertStringContainsString( 'class="code"', $html );
		$this->assertStringContainsString( 'href="./"', $html );
		$this->assertStringNotContainsString( 'http', $html, 'The fallback is self-contained.' );
	}

	/**
	 * add_404_noindex() adds one robots tag only.
	 *
	 * @return void
	 */
	public function test_404_noindex() {
		$exporter = new AOUWAL_Exporter();

		$html = $this->call( $exporter, 'add_404_noindex', array( '<html><head><title>x</title></head><body></body></html>' ) );
		$this->assertSame( 1, substr_count( $html, 'name="robots"' ) );
		$this->assertStringContainsString( 'noindex, follow', $html );

		$existing = '<html><head><meta name="robots" content="index"></head><body></body></html>';
		$this->assertSame( $existing, $this->call( $exporter, 'add_404_noindex', array( $existing ) ) );

		$fragment = $this->call( $exporter, 'add_404_noindex', array( '<p>x</p>' ) );
		$this->assertSame( '<p>x</p>', $fragment );
	}

	/**
	 * add_404_base() points at the site root or the public URL path.
	 *
	 * @return void
	 */
	public function test_404_base() {
		$exporter = new AOUWAL_Exporter();

		$html = $this->call( $exporter, 'add_404_base', array( '<html><head><title>x</title></head><body></body></html>' ) );
		$this->assertStringContainsString( '<head><base href="/">', $html );

		update_option( 'aouwal_settings', array( 'public_url' => 'https://example.test/site/' ) );
		$sub = $this->call( $exporter, 'add_404_base', array( '<html><head></head><body></body></html>' ) );
		$this->assertStringContainsString( '<base href="/site/">', $sub );

		$has_base = '<html><head><base href="/keep/"></head></html>';
		$this->assertSame( $has_base, $this->call( $exporter, 'add_404_base', array( $has_base ) ) );

		// Pagefind builds exclude the 404 page from the index.
		update_option( 'aouwal_settings', array( 'search_engine' => 'pagefind' ) );
		$pagefind = $this->call( $exporter, 'add_404_base', array( '<html><body>x</body></html>' ) );
		$this->assertStringContainsString( '<body data-pagefind-ignore', $pagefind );
		$this->assertStringContainsString( '<base href="/">', $pagefind );
	}

	/**
	 * fingerprint_date() reads both archive fingerprint shapes.
	 *
	 * @return void
	 */
	public function test_fingerprint_date() {
		$exporter = new AOUWAL_Exporter();

		$this->assertSame(
			'2026-01-02T03:04:05+00:00',
			$this->call( $exporter, 'fingerprint_date', array( '12:34:20260102030405' ) )
		);
		$this->assertSame(
			'2026-01-02T03:04:05+00:00',
			$this->call( $exporter, 'fingerprint_date', array( '2026-01-02 03:04:05' ) )
		);
		$this->assertSame( '', $this->call( $exporter, 'fingerprint_date', array( '' ) ) );
		$this->assertSame( '', $this->call( $exporter, 'fingerprint_date', array( 'nonsense' ) ) );
		$this->assertSame( '', $this->call( $exporter, 'fingerprint_date', array( '0000-00-00 00:00:00' ) ) );
	}

	/**
	 * delete_sitemap_children() removes numbered shards only.
	 *
	 * @return void
	 */
	public function test_delete_sitemap_children() {
		$site = $this->site(
			array(
				'sitemap.xml'   => '<xml/>',
				'sitemap-1.xml' => '<xml/>',
				'sitemap-2.xml' => '<xml/>',
				'index.html'    => 'x',
			)
		);

		$exporter = new AOUWAL_Exporter();
		$this->writer_at( $exporter, $site );
		$this->call( $exporter, 'delete_sitemap_children' );

		$this->assertFileExists( $site . '/sitemap.xml' );
		$this->assertFileDoesNotExist( $site . '/sitemap-1.xml' );
		$this->assertFileDoesNotExist( $site . '/sitemap-2.xml' );
		$this->assertFileExists( $site . '/index.html' );
	}

	/**
	 * finalize_state() merges the stored stages with the defaults.
	 *
	 * @return void
	 */
	public function test_finalize_state() {
		$exporter = new AOUWAL_Exporter();

		$defaults = $this->call( $exporter, 'finalize_state', array( array() ) );
		$this->assertSame( '404', $defaults['stage'] );
		$this->assertFalse( $defaults['zip_ready'] );
		$this->assertSame( array(), $defaults['notices'] );

		$merged = $this->call(
			$exporter,
			'finalize_state',
			array(
				array(
					'finalize' => array(
						'stage'     => 'zip',
						'zip_ready' => true,
						'notices'   => array( 'one' ),
					),
				),
			)
		);
		$this->assertSame( 'zip', $merged['stage'] );
		$this->assertTrue( $merged['zip_ready'] );
		$this->assertSame( array( 'one' ), $merged['notices'] );
		$this->assertSame( 0, $merged['zip_offset'] );
	}

	/**
	 * The finalize stage order is a straight chain ending in post.
	 *
	 * @return void
	 */
	public function test_next_finalize_stage() {
		$exporter = new AOUWAL_Exporter();

		$order = array( '404', 'sitemap', 'robots', 'llms', 'search', 'pagefind', 'redirects', 'headers', 'zip', 'post' );
		for ( $i = 0; $i < count( $order ) - 1; $i++ ) {
			$this->assertSame( $order[ $i + 1 ], $this->call( $exporter, 'next_finalize_stage', array( $order[ $i ] ) ), $order[ $i ] );
		}
		$this->assertSame( 'post', $this->call( $exporter, 'next_finalize_stage', array( 'post' ) ) );
		$this->assertSame( 'post', $this->call( $exporter, 'next_finalize_stage', array( 'unknown' ) ) );
	}

	/**
	 * write_failure() marks the row errored and names the local path.
	 *
	 * @return void
	 */
	public function test_write_failure() {
		global $wpdb;

		$job_id  = str_repeat( 'd', 20 );
		$this->make_job( $job_id, AOUWAL_Exporter::PHASE_CRAWL );
		$item_id = $this->add_item( $job_id, home_url( '/write-fail/' ) );

		// phpcs:ignore WordPress.DB.DirectDatabaseQuery -- Test fixture on the plugin table.
		$item = $wpdb->get_row( $wpdb->prepare( "SELECT * FROM {$wpdb->prefix}aouwal_job_items WHERE id = %d", $item_id ) );
		$this->assertNotNull( $item );
		$item->local_path = 'write-fail/index.html';

		$line = $this->call( new AOUWAL_Exporter(), 'write_failure', array( $item, 500, 3 ) );

		$this->assertStringContainsString( '[error]', $line );
		$this->assertStringContainsString( 'Could not write write-fail/index.html', $line );

		// phpcs:ignore WordPress.DB.DirectDatabaseQuery -- Test assertion on the plugin table.
		$row = $wpdb->get_row( $wpdb->prepare( "SELECT * FROM {$wpdb->prefix}aouwal_job_items WHERE id = %d", $item_id ) );
		$this->assertSame( 'error', $row->status );
		$this->assertSame( 500, (int) $row->http_status );
		$this->assertSame( 3, (int) $row->attempts );
		$this->assertStringContainsString( 'Could not write', (string) $row->message );
	}

	/**
	 * The changed-only signature includes templates, menus and widgets.
	 *
	 * @return void
	 */
	public function test_state_snapshots() {
		$hash = ExportStateProbe::probe( 'template_hash', array( array( 'a' => 1 ) ) );
		$this->assertMatchesRegularExpression( '/^[a-f0-9]{32}$/', $hash );
		$this->assertSame( $hash, ExportStateProbe::probe( 'template_hash', array( array( 'a' => 1 ) ) ) );
		$this->assertNotSame( $hash, ExportStateProbe::probe( 'template_hash', array( array( 'a' => 2 ) ) ) );

		$menu_id = wp_create_nav_menu( 'Primary' );
		$this->assertIsInt( $menu_id );
		wp_update_nav_menu_item(
			$menu_id,
			0,
			array(
				'menu-item-title'  => 'Home',
				'menu-item-url'    => home_url( '/' ),
				'menu-item-status' => 'publish',
			)
		);
		set_theme_mod( 'nav_menu_locations', array( 'primary' => $menu_id ) );

		$menus = ExportStateProbe::probe( 'menu_snapshot' );
		$this->assertArrayHasKey( 'menus', $menus );
		$this->assertArrayHasKey( 'items', $menus );
		$this->assertArrayHasKey( 'locations', $menus );
		$this->assertSame( $menu_id, (int) $menus['menus'][0]['id'] );
		$this->assertSame( 'Primary', $menus['menus'][0]['name'] );
		$this->assertNotEmpty( $menus['items'] );
		$this->assertSame( $menu_id, (int) $menus['locations']['primary'] );

		update_option( 'widget_text', array( 2 => array( 'title' => 'Hello' ), '_multiwidget' => 1 ) );
		update_option( 'sidebars_widgets', array( 'sidebar-1' => array( 'text-2' ) ) );

		$widgets = ExportStateProbe::probe( 'widget_snapshot' );
		$this->assertArrayHasKey( 'options', $widgets );
		$this->assertArrayHasKey( 'sidebars', $widgets );
		$this->assertArrayHasKey( 'widget_text', $widgets['options'] );
		$this->assertSame( array( 'sidebar-1' => array( 'text-2' ) ), $widgets['sidebars'] );
	}
}
