<?php
/**
 * URL discovery tasks, chunk parity and archive pagination.
 *
 * @package Aouwal_Static_Export
 */

namespace Aouwal\Tests\Integration;

use AOUWAL_URL_Discovery;

/**
 * Covers the chunked discovery runner.
 */
class DiscoveryTest extends IntegrationTestCase {

	/**
	 * Deterministic permalinks and settings.
	 *
	 * @return void
	 */
	public function set_up() {
		parent::set_up();

		$this->set_permalink_structure( '/%postname%/' );

		// WP_Rewrite::init() built the category/author permastructs before the
		// structure was set in the test, so rebuild them for pretty links.
		global $wp_rewrite;
		$wp_rewrite->init();
		$wp_rewrite->add_permastruct( 'category', 'category/%category%', false );
		$wp_rewrite->flush_rules();

		update_option(
			'aouwal_settings',
			array(
				'post_types'          => array( 'post', 'page' ),
				'include_attachments' => 0,
				'include_taxonomies'  => 1,
				'include_authors'     => 1,
				'include_dates'       => 0,
				'include_feeds'       => 1,
			)
		);
	}

	/**
	 * Tasks follow the selected post types and always include archives/always.
	 *
	 * @return void
	 */
	public function test_tasks() {
		$tasks = ( new AOUWAL_URL_Discovery() )->discovery_tasks();
		$types = array_map(
			static function ( $task ) {
				return $task['type'] . ( isset( $task['post_type'] ) ? ':' . $task['post_type'] : '' );
			},
			$tasks
		);

		$this->assertSame( array( 'posts:post', 'posts:page', 'archives', 'always' ), $types );
	}

	/**
	 * Posts are chunked by offset and the chunked set equals discover_items().
	 *
	 * @return void
	 */
	public function test_posts_chunk_parity() {
		for ( $i = 1; $i <= 5; $i++ ) {
			self::factory()->post->create( array( 'post_title' => 'Post ' . $i ) );
		}

		$discovery = new AOUWAL_URL_Discovery();
		$items     = array();
		$cursor    = 0;
		$guard     = 0;

		do {
			$chunk = $discovery->discover_chunk( array( 'type' => 'posts', 'post_type' => 'post' ), $cursor, 2 );
			foreach ( $chunk['items'] as $url => $item ) {
				$items[ $url ] = $item;
			}
			$cursor = (int) $chunk['cursor'];
			++$guard;
		} while ( ! $chunk['done'] && $guard < 10 );

		$this->assertCount( 5, $items );
		$this->assertTrue( (bool) $chunk['done'] );

		foreach ( $items as $item ) {
			$this->assertSame( 'post', $item['kind'] );
			$this->assertNotSame( '', $item['fingerprint'] );
		}

		$all = $discovery->discover_items();
		$this->assertSame( array_keys( $items ), array_values( array_intersect( array_keys( $all ), array_keys( $items ) ) ) );
	}

	/**
	 * A category archive with more posts than posts_per_page gets page 2.
	 *
	 * @return void
	 */
	public function test_archive_pagination() {
		update_option( 'posts_per_page', 2 );
		$category = self::factory()->category->create( array( 'name' => 'News' ) );

		for ( $i = 1; $i <= 3; $i++ ) {
			self::factory()->post->create(
				array(
					'post_title'    => 'News ' . $i,
					'post_category' => array( $category ),
				)
			);
		}

		$chunk = ( new AOUWAL_URL_Discovery() )->discover_chunk( array( 'type' => 'archives' ), 0, 100 );
		$urls  = array_keys( $chunk['items'] );

		$page_two = array_values( preg_grep( '~/news/page/2/?$~', $urls ) );
		$this->assertNotEmpty( $page_two, wp_json_encode( $urls ) );
	}

	/**
	 * The estimate covers at least the published posts and pages.
	 *
	 * @return void
	 */
	public function test_estimate() {
		self::factory()->post->create();
		self::factory()->post->create( array( 'post_type' => 'page' ) );

		$this->assertGreaterThanOrEqual( 2, ( new AOUWAL_URL_Discovery() )->estimate_total() );
	}

	/**
	 * Date archives, their counts and home pagination are discovered.
	 *
	 * @return void
	 */
	public function test_date_archives_and_home_pagination() {
		update_option(
			'aouwal_settings',
			array(
				'post_types'          => array( 'post' ),
				'include_attachments' => 0,
				'include_taxonomies'  => 0,
				'include_authors'     => 0,
				'include_dates'       => 1,
				'include_feeds'       => 0,
			)
		);
		update_option( 'posts_per_page', 1 );
		update_option( 'show_on_front', 'posts' );

		self::factory()->post->create( array( 'post_status' => 'publish' ) );
		self::factory()->post->create( array( 'post_status' => 'publish' ) );

		$urls = ( new AOUWAL_URL_Discovery() )->discover();

		$this->assertNotEmpty( preg_grep( '~/page/2/?$~', $urls ), wp_json_encode( $urls ) );
		$this->assertNotEmpty( preg_grep( '~/\d{4}/\d{2}/?$~', $urls ), wp_json_encode( $urls ) );
	}

	/**
	 * A posts chunk primes the post cache in one query instead of running a
	 * SELECT per permalink.
	 *
	 * @return void
	 */
	public function test_posts_chunk_primes_post_cache() {
		$ids = array();
		for ( $i = 1; $i <= 12; $i++ ) {
			$ids[] = self::factory()->post->create(
				array(
					'post_title'  => 'Primed ' . $i,
					'post_status' => 'publish',
				)
			);
		}
		wp_cache_flush();

		global $wpdb;
		$before = (int) $wpdb->num_queries;
		$chunk  = ( new AOUWAL_URL_Discovery() )->discover_chunk( array( 'type' => 'posts', 'post_type' => 'post' ), 0, 50 );
		$delta  = (int) $wpdb->num_queries - $before;

		$this->assertGreaterThanOrEqual( 12, count( $chunk['items'] ) );
		// Without priming this needed at least one SELECT per post.
		$this->assertLessThan( 12, $delta );
		foreach ( $ids as $id ) {
			$this->assertNotFalse( wp_cache_get( $id, 'posts' ) );
		}
	}
}
