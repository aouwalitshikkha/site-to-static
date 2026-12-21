<?php
/**
 * HTML rewriting and stripping.
 *
 * @package Aouwal_Static_Export
 */

namespace Aouwal\Tests\Integration;

use AOUWAL_HTML_Processor;
use AOUWAL_Writer;

/**
 * Covers the DOM pass that produces the exported markup.
 */
class HtmlProcessorTest extends IntegrationTestCase {

	/**
	 * Processor rooted in a temporary writer.
	 *
	 * @return AOUWAL_HTML_Processor
	 */
	protected function processor() {
		$dir          = get_temp_dir() . 'aouwal-html-' . wp_generate_password( 6, false, false );
		$this->dirs[] = $dir;
		wp_mkdir_p( $dir );

		return new AOUWAL_HTML_Processor( new AOUWAL_Writer( $dir ) );
	}

	/**
	 * Process one document.
	 *
	 * @param string $html  Input HTML.
	 * @param string $local Local path of the page.
	 * @return string
	 */
	protected function transform( $html, $local = 'index.html' ) {
		$result = $this->processor()->process( $html, home_url( '/' ), $local );
		return $result['html'];
	}

	/**
	 * Internal links become relative to the page.
	 *
	 * @return void
	 */
	public function test_internal_link_is_relative() {
		$out = $this->transform( '<html><body><a href="' . esc_url( home_url( '/about/' ) ) . '">About</a></body></html>' );

		$this->assertStringContainsString( 'href="about/"', $out );
	}

	/**
	 * Links from a nested page walk back to the root.
	 *
	 * @return void
	 */
	public function test_nested_page_link_prefix() {
		$out = $this->transform( '<html><body><a href="' . esc_url( home_url( '/about/' ) ) . '">About</a></body></html>', 'blog/post/index.html' );

		$this->assertStringContainsString( 'href="../../about/"', $out );
	}

	/**
	 * External links are not rewritten.
	 *
	 * @return void
	 */
	public function test_external_link_is_kept() {
		$out = $this->transform( '<html><body><a href="https://example.net/page">Out</a></body></html>' );

		$this->assertStringContainsString( 'href="https://example.net/page"', $out );
	}

	/**
	 * Script bodies containing tag-like strings survive intact.
	 *
	 * @return void
	 */
	public function test_script_body_is_protected() {
		$script = '<script>var html = "<div>not a tag</div>";</script>';
		$out    = $this->transform( '<html><body>' . $script . '</body></html>' );

		$this->assertStringContainsString( 'var html = "<div>not a tag</div>";', $out );
	}

	/**
	 * Void elements are not turned into containers.
	 *
	 * @return void
	 */
	public function test_void_elements_stay_void() {
		$out = $this->transform( '<html><body><video><source src="a.mp4"><track src="b.vtt"><img src="c.jpg"></video></body></html>' );

		$this->assertStringNotContainsString( '</source>', $out );
		$this->assertStringNotContainsString( '</track>', $out );
		$this->assertStringContainsString( '<img', $out );
	}

	/**
	 * Comment areas are removed when strip_comments is on (default).
	 *
	 * @return void
	 */
	public function test_comment_area_is_stripped() {
		$html = '<html><body><div id="comments"><p>Visitor comment</p></div><div id="content">Keep me</div></body></html>';
		$out  = $this->transform( $html );

		$this->assertStringNotContainsString( 'Visitor comment', $out );
		$this->assertStringContainsString( 'Keep me', $out );
	}

	/**
	 * srcset, inline CSS URLs and query strings are rewritten; the fragment
	 * survives and the query string is dropped.
	 *
	 * @return void
	 */
	public function test_srcset_style_and_query_are_rewritten() {
		$out = $this->transform(
			'<html><head><style>body{background:url("' . esc_url( home_url( '/img/bg.png' ) ) . '")}</style></head>'
			. '<body><img src="' . esc_url( home_url( '/img/a.png' ) ) . '" srcset="'
			. esc_url( home_url( '/img/a.png' ) ) . ' 1x, ' . esc_url( home_url( '/img/b.png' ) ) . ' 2x">'
			. '<a href="' . esc_url( home_url( '/post/' ) ) . '?utm=1#frag">Link</a></body></html>'
		);

		$this->assertStringContainsString( 'src="img/a.png"', $out );
		$this->assertStringContainsString( 'img/a.png 1x', $out );
		$this->assertStringContainsString( 'img/b.png 2x', $out );
		$this->assertStringContainsString( 'img/bg.png', $out );
		$this->assertStringContainsString( 'href="post/#frag"', $out );
		$this->assertStringNotContainsString( 'utm=1', $out );
		$this->assertStringNotContainsString( (string) wp_parse_url( home_url( '/' ), PHP_URL_HOST ), $out );
	}

	/**
	 * Feed links are removed when include_feeds is off.
	 *
	 * @return void
	 */
	public function test_feed_links_are_stripped_when_disabled() {
		update_option( 'aouwal_settings', array( 'include_feeds' => 0 ) );
		$html = '<html><head><link rel="alternate" type="application/rss+xml" href="' . esc_url( home_url( '/feed/' ) ) . '"></head>'
			. '<body><a href="' . esc_url( home_url( '/feed/' ) ) . '">RSS</a></body></html>';
		$out  = $this->transform( $html );

		$this->assertStringNotContainsString( '/feed/', $out );
	}

	/**
	 * API links are removed and wp-json anchors are unwrapped by default.
	 *
	 * @return void
	 */
	public function test_api_links_are_stripped() {
		$html = '<html><head><link rel="https://api.w.org/" href="' . esc_url( home_url( '/wp-json/' ) ) . '"></head>'
			. '<body><a href="' . esc_url( home_url( '/wp-json/wp/v2/posts' ) ) . '">API text</a></body></html>';
		$out  = $this->transform( $html );

		$this->assertStringNotContainsString( 'wp-json', $out );
		$this->assertStringContainsString( 'API text', $out );
	}

	/**
	 * SEO plugin head tags are preserved exactly as written.
	 *
	 * Yoast, Rank Math and others emit robots (including noindex), canonical,
	 * Open Graph, Twitter and JSON-LD tags. The export keeps them as emitted:
	 * noindex is not stripped and canonical/og/schema URLs are not rewritten.
	 * Body links are still made relative.
	 *
	 * @return void
	 */
	public function test_seo_plugin_tags_are_preserved() {
		$schema = wp_json_encode(
			array(
				'@context' => 'https://schema.org',
				'@id'      => home_url( '/brta/#article' ),
				'url'      => home_url( '/brta/' ),
			)
		);
		$html   = '<html><head>'
			. '<meta name="robots" content="noindex, follow" />'
			. '<link rel="canonical" href="' . esc_url( home_url( '/brta/' ) ) . '" />'
			. '<meta property="og:url" content="' . esc_url( home_url( '/brta/' ) ) . '" />'
			. '<meta property="og:image" content="' . esc_url( home_url( '/wp-content/uploads/photo.jpg' ) ) . '" />'
			. '<script type="application/ld+json">' . $schema . '</script>'
			. '</head><body><a href="' . esc_url( home_url( '/about/' ) ) . '">About</a></body></html>';

		$out = $this->transform( $html, 'brta/index.html' );

		$this->assertStringContainsString( '<meta name="robots" content="noindex, follow">', $out );
		$this->assertStringContainsString( 'rel="canonical" href="' . esc_url( home_url( '/brta/' ) ) . '"', $out );
		$this->assertStringContainsString( 'property="og:url" content="' . esc_url( home_url( '/brta/' ) ) . '"', $out );
		$this->assertStringContainsString( 'property="og:image" content="' . esc_url( home_url( '/wp-content/uploads/photo.jpg' ) ) . '"', $out );
		$this->assertStringContainsString( $schema, $out );
		$this->assertStringContainsString( 'href="../about/"', $out );
	}
}

