<?php
/**
 * Ordered URL include/exclude rules.
 *
 * @package Aouwal_Static_Export
 */

namespace Aouwal\Tests\Integration;

use AOUWAL_URL_Rules;

/**
 * Covers parsing, matching, first-match-wins and counters.
 */
class UrlRulesTest extends IntegrationTestCase {

	/**
	 * Build a rule set.
	 *
	 * @param string $text Rule text.
	 * @return AOUWAL_URL_Rules
	 */
	protected function rules( $text ) {
		return new AOUWAL_URL_Rules( $text );
	}

	/**
	 * No rules means every URL is allowed.
	 *
	 * @return void
	 */
	public function test_default_allows() {
		$result = $this->rules( '' )->evaluate( home_url( '/anything/' ) );

		$this->assertTrue( $result['allowed'] );
		$this->assertSame( 'default', $result['action'] );
	}

	/**
	 * Exact and prefix rules match and exclude.
	 *
	 * @return void
	 */
	public function test_exact_and_prefix() {
		$url = home_url( '/private/' );

		$this->assertFalse( $this->rules( 'exclude exact /private/' )->is_allowed( $url ) );
		$this->assertTrue( $this->rules( 'exclude exact /private/' )->is_allowed( home_url( '/public/' ) ) );
		$this->assertFalse( $this->rules( 'exclude prefix /priv' )->is_allowed( home_url( '/private/x/' ) ) );
	}

	/**
	 * The first matching rule wins.
	 *
	 * @return void
	 */
	public function test_first_match_wins() {
		$include_first = $this->rules(
			"include prefix /docs/\n" .
			"exclude prefix /docs/draft/"
		);
		$this->assertTrue( $include_first->is_allowed( home_url( '/docs/draft/post/' ) ) );

		$exclude_first = $this->rules(
			"exclude prefix /docs/draft/\n" .
			"include prefix /docs/"
		);
		$this->assertFalse( $exclude_first->is_allowed( home_url( '/docs/draft/post/' ) ) );
		$this->assertTrue( $exclude_first->is_allowed( home_url( '/docs/published/' ) ) );
	}

	/**
	 * Glob, regex, query, host, extension and contains rules.
	 *
	 * @return void
	 */
	public function test_rule_types() {
		$this->assertFalse( $this->rules( 'exclude glob /blog/*' )->is_allowed( home_url( '/blog/post/' ) ) );
		$this->assertTrue( $this->rules( 'exclude glob /blog/*' )->is_allowed( home_url( '/about/' ) ) );

		$this->assertFalse( $this->rules( 'exclude regex ~^/tag/~' )->is_allowed( home_url( '/tag/news/' ) ) );
		$this->assertTrue( $this->rules( 'exclude regex ~^/tag/~' )->is_allowed( home_url( '/tags/news/' ) ) );

		$this->assertFalse( $this->rules( 'exclude query utm_source' )->is_allowed( home_url( '/post/?utm_source=news' ) ) );
		$this->assertTrue( $this->rules( 'exclude query utm_source' )->is_allowed( home_url( '/post/' ) ) );

		$this->assertFalse( $this->rules( 'exclude host cdn.example.com' )->is_allowed( 'https://cdn.example.com/file.css' ) );
		$this->assertTrue( $this->rules( 'exclude host cdn.example.com' )->is_allowed( home_url( '/file.css' ) ) );

		$this->assertFalse( $this->rules( 'exclude ext pdf' )->is_allowed( home_url( '/guide.pdf' ) ) );
		$this->assertTrue( $this->rules( 'exclude ext pdf' )->is_allowed( home_url( '/guide.html' ) ) );

		$this->assertFalse( $this->rules( 'exclude contains checkout' )->is_allowed( home_url( '/shop/checkout/step-2/' ) ) );
		$this->assertTrue( $this->rules( 'exclude contains checkout' )->is_allowed( home_url( '/shop/cart/' ) ) );
	}

	/**
	 * A malformed regex is ignored, not fatal.
	 *
	 * @return void
	 */
	public function test_invalid_regex_is_ignored() {
		$result = $this->rules( 'exclude regex ~[unclosed~' )->evaluate( home_url( '/page/' ) );

		$this->assertTrue( $result['allowed'] );
	}

	/**
	 * Comments and malformed lines are skipped.
	 *
	 * @return void
	 */
	public function test_parse_skips_invalid_lines() {
		$rules = AOUWAL_URL_Rules::parse(
			"# comment\n" .
			"nonsense\n" .
			"exclude\n" .
			"exclude bogus /x/\n" .
			"exclude exact /real/"
		);

		$this->assertCount( 1, $rules );
		$this->assertSame( 'exclude', $rules[0]['action'] );
		$this->assertSame( 'exact', $rules[0]['type'] );
	}

	/**
	 * Counters track evaluated, included and per-rule exclusions.
	 *
	 * @return void
	 */
	public function test_counters() {
		$rules = $this->rules( 'exclude prefix /private/' );

		$this->assertTrue( $rules->is_allowed( home_url( '/a/' ) ) );
		$this->assertFalse( $rules->is_allowed( home_url( '/private/b/' ) ) );

		$stats = $rules->stats();
		$this->assertSame( 2, $stats['evaluated'] );
		$this->assertSame( 1, $stats['included'] );
		$this->assertSame( 1, $stats['excluded'] );
		$this->assertSame( 1, $stats['by_rule']['exclude prefix /private/'] );
	}
}
