<?php
/**
 * Multilingual URL discovery, hreflang and localisation.
 *
 * @package Aouwal_Static_Export
 */

namespace Aouwal\Tests\Integration;

use AOUWAL_HTML_Processor;
use AOUWAL_Multilingual;
use AOUWAL_URL_Discovery;
use AOUWAL_Writer;

/**
 * Covers the WPML/Polylang/TranslatePress adapter through the language filter.
 */
class MultilingualTest extends IntegrationTestCase {

	/**
	 * Deterministic permalinks and two path-prefix languages.
	 *
	 * @return void
	 */
	public function set_up() {
		parent::set_up();

		$this->set_permalink_structure( '/%postname%/' );
		global $wp_rewrite;
		$wp_rewrite->init();
		$wp_rewrite->add_permastruct( 'category', 'category/%category%', false );
		$wp_rewrite->flush_rules();

		AOUWAL_Multilingual::flush();
		add_filter( 'aouwal_multilingual_languages', array( $this, 'languages' ) );
		AOUWAL_Multilingual::flush();
	}

	/**
	 * Remove the filter and its cached language list.
	 *
	 * @return void
	 */
	public function tear_down() {
		remove_all_filters( 'aouwal_multilingual_languages' );
		remove_all_filters( 'aouwal_multilingual_post_target' );
		AOUWAL_Multilingual::flush();
		parent::tear_down();
	}

	/**
	 * English (no prefix) and French (/fr/) test languages.
	 *
	 * @param array $languages Languages.
	 * @return array
	 */
	public function languages( $languages ) {
		return array(
			'en' => array(
				'home'    => home_url( '/' ),
				'slug'    => 'en',
				'default' => true,
			),
			'fr' => array(
				'home'    => home_url( '/fr/' ),
				'slug'    => 'fr',
			),
		);
	}

	/**
	 * Language detection, prefix swapping and query preservation.
	 *
	 * @return void
	 */
	public function test_languages_and_url_localization() {
		$this->assertTrue( AOUWAL_Multilingual::is_active() );
		$this->assertSame( 'filter', AOUWAL_Multilingual::plugin() );
		$this->assertSame( 'en', AOUWAL_Multilingual::default_code() );
		$this->assertSame( array( 'en', 'fr' ), array_keys( AOUWAL_Multilingual::languages() ) );
		$this->assertSame( home_url( '/fr/' ), AOUWAL_Multilingual::home( 'fr' ) );
		$this->assertSame( array( 'example.org' ), AOUWAL_Multilingual::hosts() );

		$this->assertSame( home_url( '/fr/sample-page/' ), AOUWAL_Multilingual::localize_url( home_url( '/sample-page/' ), 'fr' ) );
		$this->assertSame( home_url( '/sample-page/' ), AOUWAL_Multilingual::localize_url( home_url( '/fr/sample-page/' ), 'en' ) );
		$this->assertSame( home_url( '/fr/sample-page/?a=1#top' ), AOUWAL_Multilingual::localize_url( home_url( '/sample-page/' ) . '?a=1#top', 'fr' ) );
		$this->assertSame( 'https://external.example/foo/', AOUWAL_Multilingual::localize_url( 'https://external.example/foo/', 'fr' ) );
		$this->assertSame( home_url( '/fr/' ), AOUWAL_Multilingual::localize_url( home_url( '/' ), 'fr' ) );
	}

	/**
	 * Discovery produces every language home, post, archive and pagination URL.
	 *
	 * @return void
	 */
	public function test_discovery_exports_every_language() {
		update_option(
			'aouwal_settings',
			array(
				'post_types'          => array( 'post', 'page' ),
				'include_attachments' => 0,
				'include_taxonomies'  => 1,
				'include_authors'     => 0,
				'include_dates'       => 0,
				'include_feeds'       => 0,
			)
		);
		update_option( 'show_on_front', 'posts' );
		update_option( 'posts_per_page', 1 );

		$post  = self::factory()->post->create(
			array(
				'post_title'  => 'Hello world',
				'post_name'   => 'hello-world',
				'post_status' => 'publish',
			)
		);
		$page  = self::factory()->post->create(
			array(
				'post_type'   => 'page',
				'post_title'  => 'About',
				'post_name'   => 'about',
				'post_status' => 'publish',
			)
		);
		$other = self::factory()->post->create(
			array(
				'post_title'  => 'Second post',
				'post_name'   => 'second-post',
				'post_status' => 'publish',
			)
		);
		$this->assertGreaterThan( 0, $post );
		$this->assertGreaterThan( 0, $page );
		$this->assertGreaterThan( 0, $other );

		$discovery = new AOUWAL_URL_Discovery();
		$tasks     = $discovery->discovery_tasks();
		$langs     = array_values( array_unique( array_filter( array_column( $tasks, 'lang' ) ) ) );
		sort( $langs );
		$this->assertSame( array( 'en', 'fr' ), $langs );

		$items = $discovery->discover_items();
		$urls  = array_keys( $items );

		$this->assertContains( home_url( '/' ), $urls );
		$this->assertContains( home_url( '/fr/' ), $urls );
		$this->assertContains( home_url( '/hello-world/' ), $urls );
		$this->assertContains( home_url( '/fr/hello-world/' ), $urls );
		$this->assertContains( home_url( '/about/' ), $urls );
		$this->assertContains( home_url( '/fr/about/' ), $urls );
		$this->assertContains( home_url( '/page/2/' ), $urls );
		$this->assertContains( home_url( '/fr/page/2/' ), $urls );

		$term_url = get_term_link( get_term_by( 'slug', 'uncategorized', 'category' ), 'category' );
		if ( ! is_wp_error( $term_url ) ) {
			$this->assertContains( $term_url, $urls );
			$this->assertContains( AOUWAL_Multilingual::localize_url( $term_url, 'fr' ), $urls );
		}

		$this->assertSame( array_values( array_unique( $urls ) ), $urls );

		$chunk = $discovery->discover_chunk(
			array(
				'type' => 'posts',
				'lang' => 'fr',
			),
			0,
			50
		);
		$this->assertArrayHasKey( home_url( '/fr/hello-world/' ), $chunk['items'] );
		$this->assertArrayNotHasKey( home_url( '/hello-world/' ), $chunk['items'] );
		$this->assertSame( home_url( '/fr/' ), AOUWAL_Multilingual::home( 'fr' ) );
	}

	/**
	 * A post URL filter can provide translated slugs per language.
	 *
	 * @return void
	 */
	public function test_post_target_filter_and_fingerprint() {
		update_option(
			'aouwal_settings',
			array(
				'post_types'         => array( 'post' ),
				'include_taxonomies' => 0,
				'include_authors'    => 0,
				'include_dates'      => 0,
				'include_feeds'      => 0,
			)
		);

		$post = self::factory()->post->create(
			array(
				'post_title'  => 'News',
				'post_name'   => 'news',
				'post_status' => 'publish',
			)
		);

		add_filter(
			'aouwal_multilingual_post_target',
			static function ( $target, $post_id, $post_type, $code ) use ( $post ) {
				if ( (int) $post_id === (int) $post && 'fr' === $code ) {
					$target['url'] = home_url( '/fr/actualites/' );
				}
				return $target;
			},
			10,
			4
		);

		$chunk = ( new AOUWAL_URL_Discovery() )->discover_chunk(
			array(
				'type'      => 'posts',
				'post_type' => 'post',
				'lang'      => 'fr',
			),
			0,
			50
		);

		$this->assertArrayHasKey( home_url( '/fr/actualites/' ), $chunk['items'] );
		$item = $chunk['items'][ home_url( '/fr/actualites/' ) ];
		$this->assertSame( 'post', $item['kind'] );
		$this->assertSame( (string) get_post_field( 'post_modified_gmt', $post ), $item['fingerprint'] );
	}

	/**
	 * Terms are returned for one language and keep the language prefix.
	 *
	 * @return void
	 */
	public function test_terms_and_term_urls() {
		$term_id = self::factory()->term->create(
			array(
				'taxonomy' => 'category',
				'name'     => 'Guides',
				'slug'     => 'guides',
			)
		);
		$term = get_term( $term_id, 'category' );
		self::factory()->post->create(
			array(
				'post_status'   => 'publish',
				'post_category' => array( $term_id ),
			)
		);

		$terms = AOUWAL_Multilingual::terms_for_language( 'category', 'fr' );
		$ids   = array_map(
			static function ( $item ) {
				return (int) $item->term_id;
			},
			$terms
		);
		$this->assertContains( $term_id, $ids );

		$url = AOUWAL_Multilingual::term_url( $term, 'category', 'fr' );
		$this->assertStringStartsWith( home_url( '/fr/' ), $url );
		$this->assertSame( AOUWAL_Multilingual::localize_url( get_term_link( $term, 'category' ), 'fr' ), $url );
	}

	/**
	 * hreflang alternates are retargeted at the public URL only while a
	 * multilingual plugin is active; canonical keeps the exact SEO value.
	 *
	 * @return void
	 */
	public function test_hreflang_rewrites_to_public_url() {
		update_option( 'aouwal_settings', array( 'public_url' => 'https://static.example.test' ) );

		$html = '<html><head>'
			. '<link rel="canonical" href="' . esc_url( home_url( '/page/' ) ) . '" />'
			. '<link rel="alternate" hreflang="en" href="' . esc_url( home_url( '/page/' ) ) . '" />'
			. '<link rel="alternate" hreflang="fr" href="' . esc_url( home_url( '/fr/page/' ) ) . '" />'
			. '<link rel="alternate" hreflang="es" href="https://other.example/es/page/" />'
			. '</head><body><a href="' . esc_url( home_url( '/fr/about/' ) ) . '">Francais</a></body></html>';

		$dir = get_temp_dir() . 'aouwal-ml-' . wp_generate_password( 6, false, false );
		wp_mkdir_p( $dir );
		$this->dirs[] = $dir;
		$processor    = new AOUWAL_HTML_Processor( new AOUWAL_Writer( $dir ) );
		$out          = $processor->process( $html, home_url( '/page/' ), 'page/index.html' );
		$result       = $out['html'];

		$this->assertStringContainsString( 'rel="canonical" href="' . esc_url( home_url( '/page/' ) ) . '"', $result );
		$this->assertStringContainsString( 'hreflang="en" href="https://static.example.test/page/"', $result );
		$this->assertStringContainsString( 'hreflang="fr" href="https://static.example.test/fr/page/"', $result );
		$this->assertStringContainsString( 'hreflang="es" href="https://other.example/es/page/"', $result );
		$this->assertStringContainsString( 'href="../fr/about/"', $result );

		remove_filter( 'aouwal_multilingual_languages', array( $this, 'languages' ) );
		AOUWAL_Multilingual::flush();
		$this->assertFalse( AOUWAL_Multilingual::is_active() );

		$plain = $processor->process( $html, home_url( '/page/' ), 'page/index.html' );
		$this->assertStringContainsString( 'hreflang="fr" href="' . esc_url( home_url( '/fr/page/' ) ) . '"', $plain['html'] );
	}

	/**
	 * A list of language home URLs without keys is normalized with codes
	 * derived from the URL path and the first language as default.
	 *
	 * @return void
	 */
	public function test_list_languages_are_normalized() {
		remove_filter( 'aouwal_multilingual_languages', array( $this, 'languages' ) );
		add_filter(
			'aouwal_multilingual_languages',
			static function () {
				return array( home_url( '/de/' ) );
			}
		);
		AOUWAL_Multilingual::flush();

		$languages = AOUWAL_Multilingual::languages();
		$this->assertArrayHasKey( 'de', $languages );
		$this->assertTrue( $languages['de']['default'] );
		$this->assertSame( home_url( '/de/' ), $languages['de']['home'] );
		$this->assertSame( '/de', $languages['de']['path'] );
	}

	/**
	 * Without a multilingual plugin the adapter is inactive and single-site
	 * behaviour is untouched.
	 *
	 * @return void
	 */
	public function test_inactive_without_plugin() {
		remove_filter( 'aouwal_multilingual_languages', array( $this, 'languages' ) );
		AOUWAL_Multilingual::flush();

		$this->assertFalse( AOUWAL_Multilingual::is_active() );
		$this->assertSame( array(), AOUWAL_Multilingual::languages() );
		$this->assertSame( home_url( '/sample/' ), AOUWAL_Multilingual::localize_url( home_url( '/sample/' ), 'fr' ) );
		$this->assertSame( home_url( '/sample/' ), AOUWAL_Multilingual::localize_hreflang( home_url( '/sample/' ) ) );

		$target = AOUWAL_Multilingual::post_target( 0, 'post', 'fr' );
		$this->assertSame( 0, $target['id'] );

		$tasks = ( new AOUWAL_URL_Discovery() )->discovery_tasks();
		foreach ( $tasks as $task ) {
			$this->assertArrayNotHasKey( 'lang', $task );
		}
	}
}
