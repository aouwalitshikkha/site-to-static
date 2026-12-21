<?php
/**
 * Export inspector reporting and preview rewriting.
 *
 * @package Aouwal_Static_Export
 */

namespace Aouwal\Tests\Integration;

use AOUWAL_Exporter;
use AOUWAL_Export_Inspector;

/**
 * Covers the job list, comparison, reports and preview helpers.
 */
class ExportInspectorReportTest extends IntegrationTestCase {

	/**
	 * Job and export tree.
	 *
	 * @var array
	 */
	protected $job = array();

	/**
	 * Build a finished job with a small tree.
	 *
	 * @return void
	 */
	public function set_up() {
		parent::set_up();

		$this->job = $this->make_job( str_repeat( 'a', 20 ), AOUWAL_Exporter::PHASE_DONE );
		file_put_contents( $this->job['output_dir'] . '/404.html', '<html>404</html>' );
		file_put_contents( $this->job['output_dir'] . '/about.html', '<html>about</html>' );
		file_put_contents( $this->job['output_dir'] . '/app.css', 'body{}' );
		file_put_contents( $this->job['output_dir'] . '/index.html', '<html><head></head><body><a href="/about.html">a</a><img src="/app.css" srcset="/app.css 1x, /missing.png 2x"></body></html>' );
		file_put_contents( $this->job['zip_path'], 'zip' );
	}

	/**
	 * Jobs are newest first and report their filesystem state.
	 *
	 * @return void
	 */
	public function test_jobs() {
		$jobs = AOUWAL_Export_Inspector::jobs();

		$this->assertCount( 1, $jobs );
		$this->assertSame( $this->job['id'], $jobs[0]['id'] );
		$this->assertTrue( $jobs[0]['output_ok'] );
		$this->assertTrue( $jobs[0]['zip_ok'] );
		$this->assertGreaterThan( 0, $jobs[0]['bytes'] );
	}

	/**
	 * Scan hashes files; compare reports added, changed and deleted.
	 *
	 * @return void
	 */
	public function test_scan_and_compare() {
		$scan = AOUWAL_Export_Inspector::scan( $this->job['output_dir'] );

		$this->assertFalse( $scan['truncated'] );
		$this->assertArrayHasKey( 'index.html', $scan['files'] );
		$this->assertSame( 64, strlen( $scan['files']['index.html']['hash'] ) );

		$other = $this->make_job( str_repeat( 'b', 20 ), AOUWAL_Exporter::PHASE_DONE );
		file_put_contents( $other['output_dir'] . '/index.html', '<html><body>new</body></html>' );
		file_put_contents( $other['output_dir'] . '/added.html', '<html>added</html>' );

		$compare = AOUWAL_Export_Inspector::compare( $this->job['id'], $other['id'] );

		$this->assertIsArray( $compare );
		$this->assertSame( 1, $compare['summary']['added'] );
		$this->assertSame( 1, $compare['summary']['changed'] );
		$this->assertSame( 3, $compare['summary']['deleted'] );
		$this->assertArrayHasKey( 'index.html', $compare['changed'] );

		$csv = AOUWAL_Export_Inspector::compare_csv( $compare );
		$this->assertStringContainsString( 'added,added.html', $csv );
		$this->assertStringContainsString( 'changed,index.html', $csv );

		$json = json_decode( AOUWAL_Export_Inspector::compare_json( $compare ), true );
		$this->assertSame( $other['id'], $json['job_b'] );
	}

	/**
	 * Paginated archive links resolve against the real directory depth.
	 *
	 * A single regex pass over "blog/page/10/../../../sample-page/" used to
	 * consume two parent segments, so every paginated archive reported
	 * broken links that were not broken.
	 *
	 * @return void
	 */
	public function test_health_resolves_parent_segments_once() {
		$dir = $this->job['output_dir'];
		wp_mkdir_p( $dir . '/blog/page/10' );
		wp_mkdir_p( $dir . '/sample-page' );
		file_put_contents( $dir . '/sample-page/index.html', '<html><body>sample</body></html>' );
		file_put_contents( $dir . '/blog/index.html', '<html><body>blog</body></html>' );
		file_put_contents(
			$dir . '/blog/page/10/index.html',
			'<html><body>'
			. '<a href="../../../sample-page/">ok</a>'
			. '<a href="../../../about.html">ok</a>'
			. '<a href="../../">ok</a>'
			. '<a href="../../../missing/">broken</a>'
			. '<a href="./">ok</a>'
			. '</body></html>'
		);

		$health = AOUWAL_Export_Inspector::health( $this->job['id'] );
		$rows   = array_values(
			array_filter(
				(array) $health['issues'],
				static function ( $issue ) {
					return 'blog/page/10/index.html' === $issue['path'];
				}
			)
		);

		$this->assertCount( 1, $rows );
		$this->assertSame( 'broken_link', $rows[0]['type'] );
		$this->assertStringContainsString( 'missing/', $rows[0]['message'] );
	}

	/**
	 * Dynamic features are reported per page with a certainty.
	 *
	 * A form posting to WordPress, a cart link, a login link, an AJAX/REST
	 * reference and an external iframe are confirmed or possible; a newsletter
	 * form pointing at an external service is not reported.
	 *
	 * @return void
	 */
	public function test_health_reports_dynamic_features() {
		$dir = $this->job['output_dir'];
		file_put_contents(
			$dir . '/dynamic.html',
			'<html><body>'
			. '<form action="/wp-admin/admin-ajax.php"><input type="text" name="x"></form>'
			. '<form action="https://example.us1.list-manage.com/subscribe"><input type="email" name="EMAIL"></form>'
			. '<a href="/cart/">Cart</a>'
			. '<a href="/wp-login.php">Log in</a>'
			. '<script src="/wp-includes/js/wp-api.js"></script>'
			. '<script>var u = "/wp-json/wp/v2/posts";</script>'
			. '<iframe src="https://www.youtube.com/embed/abc"></iframe>'
			. '</body></html>'
		);

		$health = AOUWAL_Export_Inspector::health( $this->job['id'] );
		$rows   = array();
		foreach ( (array) $health['compat'] as $row ) {
			if ( 'dynamic.html' === $row['path'] ) {
				$rows[ $row['type'] ] = $row;
			}
		}
		$types = array_keys( $rows );
		sort( $types );

		$this->assertSame( array( 'ajax', 'embed', 'form_wp', 'login', 'woocommerce' ), $types );
		$this->assertSame( 'Confirmed', $rows['form_wp']['certainty'] );
		$this->assertSame( 'Confirmed', $rows['woocommerce']['certainty'] );
		$this->assertSame( 'Confirmed', $rows['login']['certainty'] );
		$this->assertSame( 'Possible', $rows['ajax']['certainty'] );
		$this->assertSame( 'Possible', $rows['embed']['certainty'] );
		$this->assertStringNotContainsString( 'list-manage', wp_json_encode( $rows ) );
		$this->assertArrayHasKey( 'compat_by_type', $health );
	}

	/**
	 * Compatibility findings skip the generated 404 page, deduplicate per
	 * page and kind, report an external stylesheet and leave a clean page out.
	 *
	 * @return void
	 */
	public function test_health_compat_dedupes_and_skips_404() {
		$dir = $this->job['output_dir'];
		file_put_contents( $dir . '/404.html', '<html><body><a href="/wp-login.php">Log in</a></body></html>' );
		file_put_contents(
			$dir . '/shop.html',
			'<html><body>'
			. '<a href="/cart/">Cart</a><a href="/checkout/">Checkout</a>'
			. '<form action="/wp-admin/admin-ajax.php"><input name="x"></form>'
			. '<link rel="stylesheet" href="https://fonts.example.net/css?family=Inter" />'
			. '</body></html>'
		);
		file_put_contents( $dir . '/clean.html', '<html><body><p>Static text</p><a href="/about.html">About</a></body></html>' );

		$health = AOUWAL_Export_Inspector::health( $this->job['id'] );
		$rows   = (array) $health['compat'];
		$paths  = array_column( $rows, 'path' );

		$this->assertNotContains( '404.html', $paths );
		$this->assertNotContains( 'clean.html', $paths );

		$shop = array_values(
			array_filter(
				$rows,
				static function ( $row ) {
					return 'shop.html' === $row['path'];
				}
			)
		);
		$by_type = array_column( $shop, null, 'type' );
		$this->assertArrayHasKey( 'woocommerce', $by_type );
		$this->assertSame( 2, $by_type['woocommerce']['count'] );
		$this->assertSame( untrailingslashit( home_url() ) . '/shop.html', $by_type['woocommerce']['url'] );
		$this->assertSame( 'Possible', $by_type['external_asset']['certainty'] );
		$this->assertSame( 'Confirmed', $by_type['form_wp']['certainty'] );
	}

	/**
	 * Integrity and health return readable arrays for a finished job.
	 *
	 * @return void
	 */
	public function test_integrity_and_health() {
		$integrity = AOUWAL_Export_Inspector::integrity( $this->job['id'] );

		$this->assertIsArray( $integrity );
		$this->assertSame( $this->job['id'], $integrity['job_id'] );
		$this->assertGreaterThanOrEqual( 1, $integrity['pages'] );
		$this->assertArrayHasKey( 'issues', $integrity );

		$health = AOUWAL_Export_Inspector::health( $this->job['id'] );
		$this->assertIsArray( $health );
		$this->assertSame( $this->job['id'], $health['job_id'] );

		$this->assertStringContainsString( 'job_id', AOUWAL_Export_Inspector::audit_json( $health ) );
		$this->assertStringContainsString( 'type,path,message', AOUWAL_Export_Inspector::audit_csv( $health ) );
	}

	/**
	 * Queue reports include every row in all three formats.
	 *
	 * @return void
	 */
	public function test_queue_reports() {
		$this->add_item( $this->job['id'], home_url( '/about/' ), 'done' );

		$rows = AOUWAL_Export_Inspector::report_rows( $this->job['id'] );
		$this->assertCount( 1, $rows );
		$this->assertSame( home_url( '/about/' ), $rows[0]['source_url'] );

		$csv = AOUWAL_Export_Inspector::report_csv( $this->job['id'] );
		$this->assertStringContainsString( 'url,type,status', $csv );
		$this->assertStringContainsString( home_url( '/about/' ), $csv );

		$json = json_decode( AOUWAL_Export_Inspector::report_json( $this->job['id'] ), true );
		$this->assertSame( $this->job['id'], $json['job_id'] );
		$this->assertCount( 1, $json['rows'] );
	}

	/**
	 * Page lists contain HTML only, sorted, and honor the limit.
	 *
	 * @return void
	 */
	public function test_page_list() {
		$pages = AOUWAL_Export_Inspector::page_list( $this->job['id'] );

		$this->assertSame( array( '404.html', 'about.html', 'index.html' ), $pages );
		$this->assertCount( 1, AOUWAL_Export_Inspector::page_list( $this->job['id'], 1 ) );
		$this->assertSame( $pages, AOUWAL_Export_Inspector::page_paths( $this->job['id'] ) );
	}

	/**
	 * Preview rewriting sends local assets through the endpoint and disables
	 * page links; external URLs and missing files stay untouched.
	 *
	 * @return void
	 */
	public function test_rewrite_html() {
		$html = AOUWAL_Export_Inspector::rewrite_html(
			$this->job['id'],
			'index.html',
			'<html><head></head><body><a href="/about.html">a</a><a href="https://external.test/">e</a><img src="/app.css" srcset="/app.css 1x, /missing.png 2x"></body></html>'
		);

		$this->assertStringContainsString( 'href="#"', $html );
		$this->assertStringContainsString( 'https://external.test/', $html );
		$this->assertStringContainsString( 'action=aouwal_preview', $html );
		$this->assertStringContainsString( 'path=app.css', $html );
		$this->assertStringContainsString( '/missing.png 2x', $html );
		$this->assertStringContainsString( '<base target="_self">', $html );

		$this->assertSame( '', AOUWAL_Export_Inspector::rewrite_html( $this->job['id'], 'index.html', '  ' ) );
	}

	/**
	 * CSS url() and @import are rewritten only when the target exists.
	 *
	 * @return void
	 */
	public function test_rewrite_css() {
		$css = AOUWAL_Export_Inspector::rewrite_css(
			$this->job['id'],
			'index.html',
			'body{background:url("/app.css")} @import "/missing.css"; .x{background:url(https://external.test/a.png)}'
		);

		$this->assertStringContainsString( 'action=aouwal_preview', $css );
		$this->assertStringContainsString( 'path=app.css', $css );
		$this->assertStringContainsString( '/missing.css', $css );
		$this->assertStringContainsString( 'https://external.test/a.png', $css );
	}

	/**
	 * read_file returns contents only for a readable file.
	 *
	 * @return void
	 */
	public function test_read_file() {
		$inspector = new AOUWAL_Export_Inspector();
		$content   = $this->call( $inspector, 'read_file', array( $this->job['output_dir'] . '/index.html' ) );

		$this->assertStringContainsString( '<html>', $content );
		$this->assertSame( '', $this->call( $inspector, 'read_file', array( $this->job['output_dir'] . '/missing.html' ) ) );
	}
}
