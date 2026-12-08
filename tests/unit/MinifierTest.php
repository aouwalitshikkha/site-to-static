<?php
/**
 * HTML minifier behavior.
 *
 * @package Aouwal_Static_Export
 */

namespace Aouwal\Tests\Unit;

use AOUWAL_Minifier;
use PHPUnit\Framework\TestCase;

/**
 * Covers the conservative minifier.
 */
class MinifierTest extends TestCase {

	/**
	 * Empty input is returned unchanged.
	 *
	 * @return void
	 */
	public function test_empty_string() {
		$this->assertSame( '', AOUWAL_Minifier::html( '' ) );
	}

	/**
	 * Whitespace between tags is removed.
	 *
	 * @return void
	 */
	public function test_collapses_gaps_between_tags() {
		$this->assertSame( '<div><p>x</p></div>', AOUWAL_Minifier::html( "<div>\n\t<p>x</p>\n</div>" ) );
	}

	/**
	 * Text node spacing is not rewritten.
	 *
	 * @return void
	 */
	public function test_keeps_text_spacing() {
		$html = '<p>one <strong>two</strong> three</p>';
		$this->assertSame( $html, AOUWAL_Minifier::html( $html ) );
	}

	/**
	 * Protected blocks keep their exact content.
	 *
	 * @return void
	 */
	public function test_protects_pre_textarea_script_style() {
		$pre      = "<pre>\n  a\n  b\n</pre>";
		$script   = "<script>\nvar a = 1;\n</script>";
		$textarea = "<textarea>\n  raw\n</textarea>";
		$style    = "<style>\n.a { color: red; }\n</style>";
		$html     = $pre . "\n" . $script . "\n" . $textarea . "\n" . $style;

		$out = AOUWAL_Minifier::html( $html );

		$this->assertStringContainsString( $pre, $out );
		$this->assertStringContainsString( $script, $out );
		$this->assertStringContainsString( $textarea, $out );
		$this->assertStringContainsString( $style, $out );
	}

	/**
	 * Normal comments are removed, conditional and credit comments are kept.
	 *
	 * @return void
	 */
	public function test_comment_policy() {
		$html = '<!-- normal --><!--[if IE]><p>ie</p><![endif]--><!-- Aouwal Static Site Export -->';
		$out  = AOUWAL_Minifier::html( $html );

		$this->assertStringNotContainsString( '<!-- normal -->', $out );
		$this->assertStringContainsString( '<!--[if IE]>', $out );
		$this->assertStringContainsString( 'Aouwal Static Site Export', $out );
	}

	/**
	 * Leading and trailing whitespace is trimmed.
	 *
	 * @return void
	 */
	public function test_trims_surrounding_whitespace() {
		$this->assertSame( '<p>x</p>', AOUWAL_Minifier::html( "  \n<p>x</p>\n  " ) );
	}
}
