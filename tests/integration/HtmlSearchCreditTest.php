<?php
/**
 * Injected search widget and credit comments.
 *
 * @package Aouwal_Static_Export
 */

namespace Aouwal\Tests\Integration;

use AOUWAL_Brand;
use AOUWAL_HTML_Processor;
use AOUWAL_Writer;

/**
 * Exposes the protected HTML processor helpers.
 */
class HtmlProcessorProbe extends \AOUWAL_HTML_Processor {

	/**
	 * Call a protected method.
	 *
	 * @param string $method Method name.
	 * @param array  $args   Arguments.
	 * @return mixed
	 */
	public function probe( $method, array $args = array() ) {
		return $this->$method( ...$args );
	}
}

/**
 * Covers add_static_search, add_pagefind_search and the credit comments.
 */
class HtmlSearchCreditTest extends IntegrationTestCase {

	/**
	 * Temporary folders.
	 *
	 * @var string[]
	 */
	protected $sites = array();

	/**
	 * Temporary binary files.
	 *
	 * @var string[]
	 */
	protected $binaries = array();

	/**
	 * Remove the temporary folders and binaries.
	 *
	 * @return void
	 */
	public function tear_down() {
		foreach ( $this->sites as $dir ) {
			$this->rm_tree( $dir );
		}
		$this->sites = array();

		foreach ( $this->binaries as $file ) {
			if ( is_file( $file ) ) {
				unlink( $file );
			}
		}
		$this->binaries = array();

		parent::tear_down();
	}

	/**
	 * Processor bound to a throwaway folder.
	 *
	 * @return HtmlProcessorProbe
	 */
	protected function processor() {
		$dir = trailingslashit( get_temp_dir() ) . 'aouwal-html-' . wp_generate_password( 8, false );
		wp_mkdir_p( $dir );
		$this->sites[] = $dir;

		return new HtmlProcessorProbe( new AOUWAL_Writer( $dir ) );
	}

	/**
	 * Load a page.
	 *
	 * @param string $html HTML.
	 * @return array{0:\DOMDocument,1:\DOMXPath}
	 */
	protected function document( $html ) {
		$doc = new \DOMDocument();
		$doc->loadHTML( '<html><head><title>x</title></head><body>' . $html . '</body></html>' );
		return array( $doc, new \DOMXPath( $doc ) );
	}

	/**
	 * The built-in engine adds the widget and its assets once.
	 *
	 * @return void
	 */
	public function test_static_search() {
		update_option( 'aouwal_settings', array( 'search_engine' => 'builtin' ) );
		$processor = $this->processor();

		list( $doc, $xpath ) = $this->document( '<p>text</p>' );
		$processor->probe( 'add_static_search', array( $doc, $xpath, 'index.html' ) );

		$widgets = $xpath->query( '//*[@data-aouwal-search]' );
		$this->assertSame( 1, $widgets->length );
		$this->assertSame( 'aouwal-search', $widgets->item( 0 )->getAttribute( 'class' ) );

		$this->assertSame( 1, $xpath->query( '//link[@data-aouwal-search-assets]' )->length );
		$this->assertSame( 'assets/aouwal-search.css', $xpath->query( '//link[@data-aouwal-search-assets]' )->item( 0 )->getAttribute( 'href' ) );
		$this->assertSame( 1, $xpath->query( '//script[@data-aouwal-search-assets]' )->length );
		$this->assertSame( 'search-index.json', $xpath->query( '//script[@data-aouwal-search-assets]' )->item( 0 )->getAttribute( 'data-index' ) );

		// A second pass adds nothing.
		$processor->probe( 'add_static_search', array( $doc, $xpath, 'index.html' ) );
		$this->assertSame( 1, $xpath->query( '//*[@data-aouwal-search]' )->length );
		$this->assertSame( 1, $xpath->query( '//link[@data-aouwal-search-assets]' )->length );

		// The engine can be off.
		update_option( 'aouwal_settings', array( 'search_engine' => 'none' ) );
		list( $off, $off_xpath ) = $this->document( '<p>text</p>' );
		$processor->probe( 'add_static_search', array( $off, $off_xpath, 'index.html' ) );
		$this->assertSame( 0, $off_xpath->query( '//*[@data-aouwal-search]' )->length );
	}

	/**
	 * The Fuse.js engine adds the bundled runtime, the Fuse UI script and the
	 * stylesheet once.
	 *
	 * @return void
	 */
	public function test_fuse_search_assets() {
		update_option( 'aouwal_settings', array( 'search_engine' => 'fuse' ) );
		$processor = $this->processor();

		list( $doc, $xpath ) = $this->document( '<p>text</p>' );
		$processor->probe( 'add_static_search', array( $doc, $xpath, 'index.html' ) );

		$this->assertSame( 1, $xpath->query( '//*[@data-aouwal-search]' )->length );
		$this->assertSame( 1, $xpath->query( '//link[@data-aouwal-search-assets]' )->length );
		$this->assertSame( 'assets/aouwal-search.css', $xpath->query( '//link[@data-aouwal-search-assets]' )->item( 0 )->getAttribute( 'href' ) );

		$scripts = $xpath->query( '//script[@data-aouwal-search-assets]' );
		$this->assertSame( 2, $scripts->length );
		$this->assertSame( 'assets/aouwal-fuse.js', $scripts->item( 0 )->getAttribute( 'src' ) );
		$this->assertSame( 'assets/aouwal-search.js', $scripts->item( 1 )->getAttribute( 'src' ) );
		$this->assertSame( 'search-index.json', $scripts->item( 1 )->getAttribute( 'data-index' ) );

		// A second pass adds nothing.
		$processor->probe( 'add_static_search', array( $doc, $xpath, 'index.html' ) );
		$this->assertSame( 2, $xpath->query( '//script[@data-aouwal-search-assets]' )->length );
	}

	/**
	 * Pagefind searches only when the binary is available.
	 *
	 * @return void
	 */
	public function test_pagefind_search() {
		$processor = $this->processor();

		update_option( 'aouwal_settings', array( 'search_engine' => 'pagefind', 'pagefind_binary' => '/no/such/pagefind' ) );
		list( $missing, $missing_xpath ) = $this->document( '<p>text</p>' );
		$processor->probe( 'add_pagefind_search', array( $missing, $missing_xpath, 'index.html' ) );
		$this->assertSame( 0, $missing_xpath->query( '//*[@data-aouwal-pagefind]' )->length );

		$binary = trailingslashit( get_temp_dir() ) . 'aouwal-pf-' . wp_generate_password( 8, false ) . ( '\\' === DIRECTORY_SEPARATOR ? '.exe' : '' );
		file_put_contents( $binary, 'bin' );
		$this->binaries[] = $binary;
		if ( '\\' !== DIRECTORY_SEPARATOR ) {
			chmod( $binary, 0755 );
		}
		update_option( 'aouwal_settings', array( 'search_engine' => 'pagefind', 'pagefind_binary' => $binary ) );

		list( $doc, $xpath ) = $this->document( '<p>text</p>' );
		$processor->probe( 'add_pagefind_search', array( $doc, $xpath, 'blog/index.html' ) );

		$this->assertSame( 1, $xpath->query( '//*[@data-aouwal-pagefind]' )->length );
		$this->assertSame( 1, $xpath->query( '//link[@data-aouwal-pagefind-assets]' )->length );
		$this->assertSame(
			'../pagefind/pagefind-ui.css',
			$xpath->query( '//link[@data-aouwal-pagefind-assets]' )->item( 0 )->getAttribute( 'href' )
		);
		$this->assertSame( 2, $xpath->query( '//script[@data-aouwal-pagefind-assets]' )->length );
	}

	/**
	 * The brand comment is the first child of head.
	 *
	 * @return void
	 */
	public function test_brand_comment() {
		update_option( 'aouwal_settings', array( 'show_credit' => 1 ) );
		$processor = $this->processor();
		list( $doc, $xpath ) = $this->document( '<p>text</p>' );

		$this->assertTrue( $processor->probe( 'add_brand_comment', array( $doc ) ) );

		$head       = $doc->getElementsByTagName( 'head' )->item( 0 );
		$first      = $head->firstChild; // phpcs:ignore WordPress.NamingConventions.ValidVariableName.UsedPropertyNotSnakeCase -- DOM API.
		$this->assertSame( XML_COMMENT_NODE, $first->nodeType );
		$this->assertStringContainsString( AOUWAL_Brand::REPO, (string) $first->nodeValue );
		$this->assertGreaterThan( 0, $xpath->query( '//title' )->length, 'The comment precedes the title.' );

		// No head: the comment goes first inside html.
		$bare = new \DOMDocument();
		$bare->loadHTML( '<html><body><p>x</p></body></html>' );
		$this->assertTrue( $processor->probe( 'add_brand_comment', array( $bare ) ) );
		$this->assertStringContainsString( AOUWAL_Brand::REPO, $bare->saveHTML() );

		// Nothing to attach to.
		$empty = new \DOMDocument();
		$this->assertFalse( $processor->probe( 'add_brand_comment', array( $empty ) ) );
	}

	/**
	 * The footer comment is appended to body and carries the job id.
	 *
	 * @return void
	 */
	public function test_footer_comment() {
		update_option( 'aouwal_settings', array( 'show_credit' => 1 ) );
		$processor = $this->processor();
		$job_id    = str_repeat( 'a', 20 );

		list( $doc ) = $this->document( '<p>text</p>' );
		$processor->probe( 'add_footer_comment', array( $doc, $job_id ) );

		$body = $doc->getElementsByTagName( 'body' )->item( 0 );
		$last = $body->lastChild; // phpcs:ignore WordPress.NamingConventions.ValidVariableName.UsedPropertyNotSnakeCase -- DOM API.
		$this->assertSame( XML_COMMENT_NODE, $last->nodeType );
		$this->assertStringContainsString( 'Export: ' . substr( $job_id, 0, 12 ), (string) $last->nodeValue );

		// No body: the comment goes inside html.
		$bare = new \DOMDocument();
		$bare->loadHTML( '<html><p>x</p></html>' );
		$processor->probe( 'add_footer_comment', array( $bare, $job_id ) );
		$this->assertStringContainsString( 'Export: ' . substr( $job_id, 0, 12 ), $bare->saveHTML() );
	}
}
