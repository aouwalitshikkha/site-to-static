<?php
/**
 * Comment provider markup and insertion.
 *
 * @package Aouwal_Static_Export
 */

namespace Aouwal\Tests\Integration;

use AOUWAL_Comments;

/**
 * Covers provider selection, configuration checks and the marker/render pair.
 */
class CommentsConfigTest extends IntegrationTestCase {

	/**
	 * Providers list, selection and fallback.
	 *
	 * @return void
	 */
	public function test_providers() {
		$this->assertSame(
			array( 'none', 'disqus', 'giscus', 'utterances', 'isso', 'custom' ),
			AOUWAL_Comments::providers()
		);

		update_option( 'aouwal_settings', array( 'comments_provider' => 'none' ) );
		$this->assertSame( 'none', AOUWAL_Comments::provider() );

		update_option( 'aouwal_settings', array( 'comments_provider' => 'giscus' ) );
		$this->assertSame( 'giscus', AOUWAL_Comments::provider() );

		update_option( 'aouwal_settings', array( 'comments_provider' => 'bogus' ) );
		$this->assertSame( 'none', AOUWAL_Comments::provider() );
	}

	/**
	 * Every provider needs its own required fields.
	 *
	 * @return void
	 */
	public function test_configured() {
		$cases = array(
			'none'       => array( array(), false ),
			'disqus'     => array( array( 'comments_shortname' => 'short' ), true ),
			'giscus'     => array(
				array(
					'comments_repo'            => 'owner/repo',
					'comments_repo_id'         => 'R_1',
					'comments_category_id'     => 'DIC_1',
				),
				true,
			),
			'utterances' => array( array( 'comments_repo' => 'owner/repo' ), true ),
			'isso'       => array( array( 'comments_isso_url' => 'https://isso.test' ), true ),
			'custom'     => array( array( 'comments_custom' => '<div class="mine"></div>' ), true ),
		);

		foreach ( $cases as $provider => $case ) {
			update_option(
				'aouwal_settings',
				array_merge( array( 'comments_provider' => $provider ), $case[0] )
			);
			$this->assertSame( $case[1], AOUWAL_Comments::configured(), $provider );
		}

		update_option( 'aouwal_settings', array( 'comments_provider' => 'disqus' ) );
		$this->assertFalse( AOUWAL_Comments::configured() );

		update_option( 'aouwal_settings', array( 'comments_provider' => 'custom', 'comments_custom' => '   ' ) );
		$this->assertFalse( AOUWAL_Comments::configured() );
	}

	/**
	 * mark() leaves a marker and render() swaps it for the provider container.
	 *
	 * @return void
	 */
	public function test_mark_and_render() {
		$this->set_permalink_structure( '/%postname%/' );

		$post = self::factory()->post->create_and_get(
			array(
				'post_title'  => 'With comments',
				'post_name'   => 'with-comments',
				'post_status' => 'publish',
			)
		);

		update_option(
			'aouwal_settings',
			array(
				'comments_provider'  => 'disqus',
				'comments_shortname' => 'mysite',
				'comments_lazy'      => 1,
			)
		);

		$source = get_permalink( $post );
		$doc    = new \DOMDocument();
		$doc->loadHTML( '<html><body><div class="comments-area"><p>Old form</p></div></body></html>' );
		$xpath = new \DOMXPath( $doc );

		AOUWAL_Comments::mark( $doc, $xpath, $source, 'with-comments/index.html' );

		$html = (string) $doc->saveHTML();
		$this->assertStringContainsString( '<!--' . AOUWAL_Comments::MARKER . '-->', $html );

		$rendered = AOUWAL_Comments::render( $html, $source, 'with-comments/index.html' );
		$this->assertStringNotContainsString( AOUWAL_Comments::MARKER, $rendered );
		$this->assertStringContainsString( 'id="aouwal-comments"', $rendered );
		$this->assertStringContainsString( 'aouwal-comments--disqus', $rendered );
		$this->assertStringContainsString( 'https://mysite.disqus.com/embed.js', $rendered );
		$this->assertStringContainsString( 'disqus_thread', $rendered );
		$this->assertStringContainsString( 'IntersectionObserver', $rendered );
	}

	/**
	 * mark() and render() are no-ops for the 404 page and unknown URLs.
	 *
	 * @return void
	 */
	public function test_skips_non_singular() {
		update_option(
			'aouwal_settings',
			array(
				'comments_provider'  => 'disqus',
				'comments_shortname' => 'mysite',
			)
		);

		$doc = new \DOMDocument();
		$doc->loadHTML( '<html><body><div class="comments-area"></div></body></html>' );
		$xpath = new \DOMXPath( $doc );

		AOUWAL_Comments::mark( $doc, $xpath, home_url( '/missing-page/' ), '404.html' );
		$this->assertStringNotContainsString( AOUWAL_Comments::MARKER, (string) $doc->saveHTML() );

		AOUWAL_Comments::mark( $doc, $xpath, home_url( '/no-such-post-xyz/' ), 'no-such-post-xyz/index.html' );
		$this->assertStringNotContainsString( AOUWAL_Comments::MARKER, (string) $doc->saveHTML() );

		$html = '<!--' . AOUWAL_Comments::MARKER . '--><p>x</p>';
		$this->assertSame( $html, AOUWAL_Comments::render( $html, home_url( '/no-such-post-xyz/' ), 'no-such-post-xyz/index.html' ) );
	}

	/**
	 * The custom provider embeds the stored markup verbatim.
	 *
	 * @return void
	 */
	public function test_custom_markup() {
		$this->set_permalink_structure( '/%postname%/' );

		$post = self::factory()->post->create_and_get(
			array(
				'post_title'  => 'Custom comments',
				'post_name'   => 'custom-comments',
				'post_status' => 'publish',
			)
		);

		update_option(
			'aouwal_settings',
			array(
				'comments_provider' => 'custom',
				'comments_custom'   => '<div class="mine">Talk</div>',
			)
		);

		$html = '<!--' . AOUWAL_Comments::MARKER . '-->';
		$out  = AOUWAL_Comments::render( $html, get_permalink( $post ), 'custom-comments/index.html' );

		$this->assertStringContainsString( 'aouwal-comments--custom', $out );
		$this->assertStringContainsString( '<div class="mine">Talk</div>', $out );
		$this->assertStringNotContainsString( 'IntersectionObserver', $out );
	}
}
