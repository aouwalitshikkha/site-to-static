<?php
/**
 * URL discovery.
 *
 * @package Aouwal_Static_Export
 */

defined( 'ABSPATH' ) || exit;

/**
 * Class AOUWAL_URL_Discovery
 */
class AOUWAL_URL_Discovery {

	/**
	 * Ordered URL rules.
	 *
	 * @var AOUWAL_URL_Rules
	 */
	protected $rules;

	/**
	 * Constructor.
	 */
	public function __construct() {
		$this->rules = new AOUWAL_URL_Rules();
	}

	/**
	 * Discover all URLs to export.
	 *
	 * @return string[]
	 */
	public function discover() {
		$urls  = array();
		$codes = $this->multilingual_codes();
		$langs = empty( $codes ) ? array( '' ) : $codes;

		foreach ( $langs as $lang ) {
			$urls[] = '' === $lang ? home_url( '/' ) : AOUWAL_Multilingual::home( $lang );
			$urls   = array_merge( $urls, $this->discover_home_pagination( $lang ) );

			$post_types = (array) AOUWAL_Settings::get( 'post_types', array( 'post', 'page' ) );
			if ( AOUWAL_Settings::get( 'include_attachments' ) ) {
				$post_types[] = 'attachment';
			}

			foreach ( array_unique( $post_types ) as $post_type ) {
				foreach ( $this->get_post_ids( $post_type ) as $id ) {
					if ( '' === $lang ) {
						$link = ( 'attachment' === $post_type ) ? get_attachment_link( $id ) : get_permalink( $id );
					} else {
						$target = AOUWAL_Multilingual::post_target( $id, $post_type, $lang );
						$link   = $target['url'];
					}
					if ( $link ) {
						$urls[] = $link;
					}
				}
			}

			if ( AOUWAL_Settings::get( 'include_taxonomies' ) ) {
				$urls = array_merge( $urls, $this->discover_taxonomies( $lang ) );
			}

			if ( AOUWAL_Settings::get( 'include_authors' ) ) {
				$urls = array_merge( $urls, $this->discover_authors( $lang ) );
			}

			if ( AOUWAL_Settings::get( 'include_dates' ) ) {
				$urls = array_merge( $urls, $this->discover_dates( $lang ) );
			}

			if ( AOUWAL_Settings::get( 'include_feeds' ) ) {
				$urls = array_merge( $urls, $this->discover_feeds( $lang ) );
			}
		}

		$urls = array_merge( $urls, AOUWAL_Settings::additional_urls() );

		$urls = array_map( array( $this, 'normalize' ), $urls );
		$urls = array_filter( $urls );

		$this->rules->reset_stats();
		$urls = array_values( array_unique( $urls ) );

		return array_values( array_filter( $urls, array( $this, 'is_allowed' ) ) );
	}

	/**
	 * Language codes active on this site, empty when no multilingual plugin is active.
	 *
	 * @return string[]
	 */
	protected function multilingual_codes() {
		if ( ! class_exists( 'AOUWAL_Multilingual' ) ) {
			return array();
		}
		return array_map( 'strval', array_keys( AOUWAL_Multilingual::languages() ) );
	}

	/**
	 * Discover every URL with the fingerprint that decides whether it changed.
	 *
	 * A fingerprint is only used by a changed-only export. Empty means "always
	 * export": the homepage, feeds, additional URLs and anything whose source
	 * cannot be fingerprinted are rebuilt on every run.
	 *
	 * @return array<string,array{url:string,kind:string,fingerprint:string}>
	 */
	public function discover_items() {
		$items = array();
		foreach ( $this->discovery_tasks() as $task ) {
			$cursor = 0;
			do {
				$chunk = $this->discover_chunk( $task, $cursor, 500 );
				foreach ( $chunk['items'] as $url => $item ) {
					// The "always" task runs last and wins over a post URL for
					// the same address (home, posts page, feeds).
					if ( isset( $items[ $url ] ) && 'always' !== $item['kind'] ) {
						continue;
					}
					$items[ $url ] = $item;
				}
				$cursor = (int) $chunk['cursor'];
			} while ( ! $chunk['done'] );
		}

		return $items;
	}

	/**
	 * Discovery tasks in execution order.
	 *
	 * Posts and attachments are chunked by offset; archives and the small
	 * "always" set are generated in one pass. "always" runs last so the home
	 * page, posts page and feeds keep their always-rebuild kind.
	 *
	 * @return array<int,array{type:string,post_type?:string}>
	 */
	public function discovery_tasks() {
		$tasks      = array();
		$post_types = (array) AOUWAL_Settings::get( 'post_types', array( 'post', 'page' ) );
		if ( AOUWAL_Settings::get( 'include_attachments' ) ) {
			$post_types[] = 'attachment';
		}
		$post_types = array_values( array_unique( array_filter( $post_types ) ) );
		$codes      = $this->multilingual_codes();
		$langs      = empty( $codes ) ? array( '' ) : $codes;

		foreach ( $langs as $lang ) {
			foreach ( $post_types as $post_type ) {
				$task = array(
					'type'      => 'posts',
					'post_type' => (string) $post_type,
				);
				if ( '' !== $lang ) {
					$task['lang'] = (string) $lang;
				}
				$tasks[] = $task;
			}
		}

		foreach ( $langs as $lang ) {
			$task = array( 'type' => 'archives' );
			if ( '' !== $lang ) {
				$task['lang'] = (string) $lang;
			}
			$tasks[] = $task;
		}

		foreach ( $langs as $lang ) {
			$task = array( 'type' => 'always' );
			if ( '' !== $lang ) {
				$task['lang'] = (string) $lang;
			}
			$tasks[] = $task;
		}

		return $tasks;
	}

	/**
	 * Fetch one discovery chunk.
	 *
	 * @param array $task   Task definition from discovery_tasks().
	 * @param int   $cursor Offset for a posts task.
	 * @param int   $limit  Maximum URLs per chunk.
	 * @return array{items:array<string,array{url:string,kind:string,fingerprint:string}>,done:bool,cursor:int}
	 */
	public function discover_chunk( array $task, $cursor = 0, $limit = 300 ) {
		$limit  = max( 1, min( 1000, (int) $limit ) );
		$cursor = max( 0, (int) $cursor );
		$items  = array();
		$type   = isset( $task['type'] ) ? (string) $task['type'] : '';
		$lang   = isset( $task['lang'] ) ? (string) $task['lang'] : '';

		$this->rules->reset_stats();

		if ( 'posts' === $type ) {
			$post_type = isset( $task['post_type'] ) ? (string) $task['post_type'] : 'post';
			$ids       = get_posts(
				array(
					'post_type'        => $post_type,
					'post_status'      => 'publish',
					'posts_per_page'   => $limit,
					'offset'           => $cursor,
					'fields'           => 'ids',
					'orderby'          => 'ID',
					'order'            => 'ASC',
					'suppress_filters' => false,
					'no_found_rows'    => true,
				)
			);
			$ids       = array_map( 'intval', (array) $ids );
			$modified  = $this->modified_times( $ids );

			// One query primes every post in the chunk; without it get_permalink()
			// runs SELECT * FROM wp_posts WHERE ID = N once per post.
			if ( ! empty( $ids ) ) {
				_prime_post_caches( $ids, false, true );
			}

			foreach ( $ids as $id ) {
				$target_id = $id;
				if ( '' === $lang ) {
					$link = ( 'attachment' === $post_type ) ? get_attachment_link( $id ) : get_permalink( $id );
				} else {
					$target    = AOUWAL_Multilingual::post_target( $id, $post_type, $lang );
					$link      = $target['url'];
					$target_id = $target['id'];
				}
				if ( ! $link ) {
					continue;
				}
				$fingerprint = isset( $modified[ $target_id ] )
					? (string) $modified[ $target_id ]
					: ( isset( $modified[ $id ] ) ? (string) $modified[ $id ] : '' );
				$item        = $this->make_item( $link, 'post', $fingerprint );
				if ( $item ) {
					$items[ $item['url'] ] = $item;
				}
			}

			return array(
				'items'  => $items,
				'done'   => count( $ids ) < $limit,
				'cursor' => $cursor + count( $ids ),
				'rules'  => $this->rules->stats(),
			);
		}

		if ( 'archives' === $type ) {
			$urls = array();
			if ( AOUWAL_Settings::get( 'include_taxonomies' ) ) {
				$urls = array_merge( $urls, $this->discover_taxonomies( $lang ) );
			}
			if ( AOUWAL_Settings::get( 'include_authors' ) ) {
				$urls = array_merge( $urls, $this->discover_authors( $lang ) );
			}
			if ( AOUWAL_Settings::get( 'include_dates' ) ) {
				$urls = array_merge( $urls, $this->discover_dates( $lang ) );
			}

			$fingerprints = $this->archive_fingerprints( $lang );
			foreach ( $urls as $url ) {
				$key = $this->archive_parent( $this->normalize( $url ) );
				$fp  = '';
				if ( isset( $fingerprints[ $this->normalize( $url ) ] ) ) {
					$fp = $fingerprints[ $this->normalize( $url ) ];
				} elseif ( '' !== $key && isset( $fingerprints[ $key ] ) ) {
					$fp = $fingerprints[ $key ];
				}
				$item = $this->make_item( $url, '' === $fp ? 'always' : 'archive', $fp );
				if ( $item ) {
					$items[ $item['url'] ] = $item;
				}
			}

			return array(
				'items'  => $items,
				'done'   => true,
				'cursor' => 0,
				'rules'  => $this->rules->stats(),
			);
		}

		if ( 'always' === $type ) {
			foreach ( $this->always_urls( $lang ) as $url ) {
				$item = $this->make_item( $url, 'always', '' );
				if ( $item ) {
					$items[ $item['url'] ] = $item;
				}
			}
			return array(
				'items'  => $items,
				'done'   => true,
				'cursor' => 0,
				'rules'  => $this->rules->stats(),
			);
		}

		return array(
			'items'  => array(),
			'done'   => true,
			'cursor' => 0,
			'rules'  => $this->rules->stats(),
		);
	}

	/**
	 * Approximate number of URLs a discovery run will produce.
	 *
	 * Used only for the "discovered X of ~Y" hint. Pagination and term sums
	 * are not expanded here, so the value is deliberately approximate.
	 *
	 * @return int
	 */
	public function estimate_total() {
		$codes = $this->multilingual_codes();
		$langs = empty( $codes ) ? array( '' ) : $codes;
		$total = 0;

		foreach ( $langs as $lang ) {
			$total += count( $this->always_urls( $lang ) );

			$post_types = (array) AOUWAL_Settings::get( 'post_types', array( 'post', 'page' ) );
			if ( AOUWAL_Settings::get( 'include_attachments' ) ) {
				$post_types[] = 'attachment';
			}
			foreach ( array_unique( array_filter( $post_types ) ) as $post_type ) {
				if ( '' === $lang ) {
					$counts = wp_count_posts( $post_type );
					$total += isset( $counts->publish ) ? (int) $counts->publish : 0;
				} else {
					$total += AOUWAL_Multilingual::post_count( $post_type, $lang );
				}
			}

			if ( AOUWAL_Settings::get( 'include_taxonomies' ) ) {
				foreach ( get_taxonomies( array( 'public' => true ), 'names' ) as $taxonomy ) {
					$count  = wp_count_terms(
						array(
							'taxonomy'   => $taxonomy,
							'hide_empty' => true,
						)
					);
					$total += is_wp_error( $count ) ? 0 : (int) $count;
				}
			}
			if ( AOUWAL_Settings::get( 'include_authors' ) ) {
				$users  = count_users();
				$total += isset( $users['total_users'] ) ? (int) $users['total_users'] : 0;
			}
			if ( AOUWAL_Settings::get( 'include_dates' ) ) {
				$total += count( $this->date_counts() );
			}
		}

		return max( 0, $total );
	}

	/**
	 * Modification times for a chunk of post IDs.
	 *
	 * @param int[] $ids Post IDs.
	 * @return array<int,string>
	 */
	protected function modified_times( array $ids ) {
		if ( empty( $ids ) ) {
			return array();
		}

		global $wpdb;
		$placeholders = implode( ', ', array_fill( 0, count( $ids ), '%d' ) );
		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery,WordPress.DB.DirectDatabaseQuery.NoCaching,PluginCheck.Security.DirectDB.UnescapedDBParameter -- Chunked post_modified_gmt lookup for discovery; values are prepared.
		$rows = $wpdb->get_results(
			$wpdb->prepare(
				"SELECT ID, post_modified_gmt FROM {$wpdb->posts} WHERE ID IN ({$placeholders})", // phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared,WordPress.DB.PreparedSQLPlaceholders.UnfinishedPrepare -- Placeholders are generated from the ID count; values are prepared.
				$ids
			)
		);

		$modified = array();
		foreach ( (array) $rows as $row ) {
			$modified[ (int) $row->ID ] = (string) $row->post_modified_gmt;
		}
		return $modified;
	}

	/**
	 * Normalise one discovered URL into an item, or null when excluded.
	 *
	 * @param string $url         URL.
	 * @param string $kind        post, archive or always.
	 * @param string $fingerprint Fingerprint.
	 * @return array{url:string,kind:string,fingerprint:string}|null
	 */
	protected function make_item( $url, $kind, $fingerprint ) {
		$url = $this->normalize( (string) $url );
		if ( '' === $url || ! $this->is_allowed( $url ) ) {
			return null;
		}

		return apply_filters(
			'aouwal_discovery_item',
			array(
				'url'         => $url,
				'kind'        => (string) $kind,
				'fingerprint' => (string) $fingerprint,
			),
			$url,
			$kind,
			$fingerprint
		);
	}


	/**
	 * URLs that must be re-exported on every changed-only run.
	 *
	 * The homepage, the posts page and their pagination all render the newest
	 * posts, so a new post changes them without changing the modified time of
	 * any page. Feeds and additional URLs are treated the same way: there is
	 * no reliable fingerprint for them.
	 *
	 * @param string $lang Language code, empty for the current site.
	 * @return string[]
	 */
	protected function always_urls( $lang = '' ) {
		$urls = array( '' === $lang ? home_url( '/' ) : AOUWAL_Multilingual::home( $lang ) );
		$urls = array_merge( $urls, $this->discover_home_pagination( $lang ) );

		$posts_page = (int) get_option( 'page_for_posts' );
		if ( $posts_page > 0 ) {
			if ( '' === $lang ) {
				$link = get_permalink( $posts_page );
			} else {
				$target = AOUWAL_Multilingual::post_target( $posts_page, 'page', $lang );
				$link   = $target['url'];
			}
			if ( $link ) {
				$urls[] = $link;
			}
		}

		if ( AOUWAL_Settings::get( 'include_feeds' ) ) {
			$urls = array_merge( $urls, $this->discover_feeds( $lang ) );
		}

		if ( '' === $lang || AOUWAL_Multilingual::default_code() === $lang ) {
			$urls = array_merge( $urls, AOUWAL_Settings::additional_urls() );
		}

		return array_values( array_filter( array_map( array( $this, 'normalize' ), $urls ) ) );
	}

	/**
	 * Fingerprint of every singular post, page and attachment, keyed by URL.
	 *
	 * `post_modified_gmt` changes on every save, so an edited post is always
	 * re-exported and an untouched one is skipped without a request.
	 *
	 * @return array<string,string>
	 */
	protected function post_fingerprints() {
		$post_types = (array) AOUWAL_Settings::get( 'post_types', array( 'post', 'page' ) );
		if ( AOUWAL_Settings::get( 'include_attachments' ) ) {
			$post_types[] = 'attachment';
		}
		$post_types = array_values( array_unique( array_filter( $post_types ) ) );
		if ( empty( $post_types ) ) {
			return array();
		}

		global $wpdb;
		$placeholders = implode( ', ', array_fill( 0, count( $post_types ), '%s' ) );

		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery,WordPress.DB.DirectDatabaseQuery.NoCaching,PluginCheck.Security.DirectDB.UnescapedDBParameter -- One grouped lookup per discovery run; caching would serve stale modification times to the next export. Values are prepared.
		$rows = $wpdb->get_results(
			$wpdb->prepare(
				"SELECT ID, post_modified_gmt FROM {$wpdb->posts} WHERE post_type IN ({$placeholders}) AND post_status = 'publish'", // phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared,WordPress.DB.PreparedSQLPlaceholders.UnfinishedPrepare -- Placeholders are generated from the post-type count; values are prepared.
				$post_types
			)
		);

		$modified = array();
		foreach ( (array) $rows as $row ) {
			$modified[ (int) $row->ID ] = (string) $row->post_modified_gmt;
		}

		$map = array();
		foreach ( $post_types as $post_type ) {
			foreach ( $this->get_post_ids( $post_type ) as $id ) {
				if ( ! isset( $modified[ $id ] ) ) {
					continue;
				}
				$link = ( 'attachment' === $post_type ) ? get_attachment_link( $id ) : get_permalink( $id );
				if ( $link ) {
					$map[ $this->normalize( $link ) ] = $modified[ $id ];
				}
			}
		}

		return $map;
	}

	/**
	 * Fingerprint of every archive URL, keyed by URL.
	 *
	 * Archives use a count, the sum of their posts' modification times and the
	 * newest modification. A sum (not a maximum) means editing, adding or
	 * removing any post in the archive changes the fingerprint, which is what
	 * re-exports "the archives that contain it". The newest modification is
	 * carried so sitemap.xml can emit lastmod without an extra query.
	 *
	 * @param string $lang Language code, empty for the current site.
	 * @return array<string,string>
	 */
	protected function archive_fingerprints( $lang = '' ) {
		$map = array();

		if ( AOUWAL_Settings::get( 'include_taxonomies' ) ) {
			$sums = $this->term_sums();
			foreach ( get_taxonomies( array( 'public' => true ), 'names' ) as $taxonomy ) {
				$terms = '' === $lang
					? get_terms(
						array(
							'taxonomy'   => $taxonomy,
							'hide_empty' => true,
							'number'     => 0,
						)
					)
					: AOUWAL_Multilingual::terms_for_language( $taxonomy, $lang );
				if ( is_wp_error( $terms ) ) {
					continue;
				}
				foreach ( (array) $terms as $term ) {
					$link = '' === $lang ? get_term_link( $term ) : AOUWAL_Multilingual::term_url( $term, $taxonomy, $lang );
					if ( is_wp_error( $link ) || ! $link ) {
						continue;
					}
					$key                              = $taxonomy . ':' . (int) $term->term_id;
					$map[ $this->normalize( $link ) ] = isset( $sums[ $key ] ) ? $sums[ $key ] : (string) (int) $term->count . ':0:0';
				}
			}
		}

		if ( AOUWAL_Settings::get( 'include_authors' ) ) {
			$sums  = $this->author_sums();
			$users = get_users(
				array(
					'has_published_posts' => true,
					'fields'              => 'ID',
				)
			);
			foreach ( $users as $user_id ) {
				$link = get_author_posts_url( (int) $user_id );
				if ( $link && '' !== $lang ) {
					$link = AOUWAL_Multilingual::localize_url( $link, $lang, 'author' );
				}
				if ( ! $link ) {
					continue;
				}
				$map[ $this->normalize( $link ) ] = isset( $sums[ (int) $user_id ] )
					? $sums[ (int) $user_id ]
					: (string) (int) count_user_posts( (int) $user_id, 'post', true ) . ':0:0';
			}
		}

		if ( AOUWAL_Settings::get( 'include_dates' ) ) {
			$counts = $this->date_counts();

			$years = wp_get_archives(
				array(
					'type'   => 'yearly',
					'format' => 'custom',
					'echo'   => false,
				)
			);
			if ( preg_match_all( '#href=["\']([^"\']+)["\']#i', (string) $years, $m ) ) {
				foreach ( $m[1] as $link ) {
					if ( '' !== $lang ) {
						$link = AOUWAL_Multilingual::localize_url( $link, $lang, 'date' );
					}
					if ( ! preg_match( '#/(\d{4})/?$#', $link, $year ) || ! isset( $counts['year'][ $year[1] ] ) ) {
						continue;
					}
					$map[ $this->normalize( $link ) ] = $counts['year'][ $year[1] ] . ':' . ( isset( $counts['year_sum'][ $year[1] ] ) ? $counts['year_sum'][ $year[1] ] : 0 ) . ':' . ( isset( $counts['year_max'][ $year[1] ] ) ? $counts['year_max'][ $year[1] ] : '0' );
				}
			}

			$months = wp_get_archives(
				array(
					'type'   => 'monthly',
					'format' => 'custom',
					'echo'   => false,
				)
			);
			if ( preg_match_all( '#href=["\']([^"\']+)["\']#i', (string) $months, $m2 ) ) {
				foreach ( $m2[1] as $link ) {
					if ( '' !== $lang ) {
						$link = AOUWAL_Multilingual::localize_url( $link, $lang, 'date' );
					}
					if ( ! preg_match( '#/(\d{4})/(\d{2})/?$#', $link, $ym ) ) {
						continue;
					}
					$key = $ym[1] . '-' . $ym[2];
					if ( ! isset( $counts['month'][ $key ] ) ) {
						continue;
					}
					$map[ $this->normalize( $link ) ] = $counts['month'][ $key ] . ':' . ( isset( $counts['month_sum'][ $key ] ) ? $counts['month_sum'][ $key ] : 0 ) . ':' . ( isset( $counts['month_max'][ $key ] ) ? $counts['month_max'][ $key ] : '0' );
				}
			}
		}

		return $map;
	}

	/**
	 * Published post count and modification-time sum per term.
	 *
	 * One grouped query for every taxonomy keeps archive fingerprinting to a
	 * single lookup instead of one query per term.
	 *
	 * @return array<string,string> "taxonomy:term_id" => "count:sum"
	 */
	protected function term_sums() {
		static $sums = null;

		if ( null !== $sums ) {
			return $sums;
		}

		global $wpdb;
		$sums = array();

		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery,WordPress.DB.DirectDatabaseQuery.NoCaching,PluginCheck.Security.DirectDB.UnescapedDBParameter,WordPress.DB.PreparedSQL.NotPrepared -- One aggregate lookup per discovery run over core tables with no user input; caching would serve stale fingerprints.
		$rows = $wpdb->get_results(
			"SELECT tt.taxonomy, tt.term_id, COUNT(p.ID) AS n, COALESCE(SUM(UNIX_TIMESTAMP(p.post_modified)), 0) AS s, COALESCE(DATE_FORMAT(MAX(p.post_modified_gmt), '%Y%m%d%H%i%s'), '0') AS m
			FROM {$wpdb->term_relationships} tr
			INNER JOIN {$wpdb->term_taxonomy} tt ON tt.term_taxonomy_id = tr.term_taxonomy_id
			INNER JOIN {$wpdb->posts} p ON p.ID = tr.object_id AND p.post_status = 'publish'
			GROUP BY tt.taxonomy, tt.term_id"
		);

		foreach ( (array) $rows as $row ) {
			$sums[ $row->taxonomy . ':' . (int) $row->term_id ] = (int) $row->n . ':' . (int) $row->s . ':' . (string) $row->m;
		}

		return $sums;
	}

	/**
	 * Published post count and modification-time sum per author.
	 *
	 * @return array<int,string> Author ID => "count:sum".
	 */
	protected function author_sums() {
		static $sums = null;

		if ( null !== $sums ) {
			return $sums;
		}

		global $wpdb;
		$sums = array();

		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery,WordPress.DB.DirectDatabaseQuery.NoCaching,PluginCheck.Security.DirectDB.UnescapedDBParameter -- One aggregate lookup per discovery run; caching would serve stale fingerprints. Values are prepared.
		$rows = $wpdb->get_results(
			$wpdb->prepare(
				"SELECT post_author, COUNT(ID) AS n, COALESCE(SUM(UNIX_TIMESTAMP(post_modified)), 0) AS s, COALESCE(DATE_FORMAT(MAX(post_modified_gmt), '%%Y%%m%%d%%H%%i%%s'), '0') AS m FROM {$wpdb->posts} WHERE post_type = %s AND post_status = 'publish' GROUP BY post_author", // phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared
				'post'
			)
		);

		foreach ( (array) $rows as $row ) {
			$sums[ (int) $row->post_author ] = (int) $row->n . ':' . (int) $row->s . ':' . (string) $row->m;
		}

		return $sums;
	}

	/**
	 * Archive URL for a paginated archive URL.
	 *
	 * `/category/news/page/2/` inherits the fingerprint of `/category/news/`,
	 * so every page of a changed archive is re-exported.
	 *
	 * @param string $url Paginated URL.
	 * @return string Archive URL, or an empty string when it is not paginated.
	 */
	protected function archive_parent( $url ) {
		$base = preg_quote( $this->pagination_base(), '#' );
		if ( ! preg_match( '#^(.*/)' . $base . '/\d+/?$#', (string) $url, $m ) ) {
			return '';
		}
		return $m[1];
	}

	/**
	 * Get published post IDs for a type.
	 *
	 * @param string $post_type Post type.
	 * @return int[]
	 */
	protected function get_post_ids( $post_type ) {
		$ids = get_posts(
			array(
				'post_type'        => $post_type,
				'post_status'      => 'publish',
				'posts_per_page'   => -1,
				'fields'           => 'ids',
				'orderby'          => 'ID',
				'order'            => 'ASC',
				'suppress_filters' => false,
			)
		);
		return array_map( 'intval', (array) $ids );
	}

	/**
	 * Discover pagination for the blog index (home or the posts page).
	 *
	 * @param string $lang Language code, empty for the current site.
	 * @return string[]
	 */
	protected function discover_home_pagination( $lang = '' ) {
		$posts_page = (int) get_option( 'page_for_posts' );

		if ( $posts_page > 0 ) {
			if ( '' === $lang ) {
				$base = get_permalink( $posts_page );
			} else {
				$target = AOUWAL_Multilingual::post_target( $posts_page, 'page', $lang );
				$base   = $target['url'];
			}
		} elseif ( 'posts' === get_option( 'show_on_front' ) ) {
			$base = '' === $lang ? home_url( '/' ) : AOUWAL_Multilingual::home( $lang );
		} else {
			// A static front page has no posts to paginate.
			return array();
		}

		if ( ! $base ) {
			return array();
		}

		if ( '' === $lang ) {
			$counts = wp_count_posts( 'post' );
			$total  = isset( $counts->publish ) ? (int) $counts->publish : 0;
		} else {
			$total = AOUWAL_Multilingual::post_count( 'post', $lang );
		}

		return $this->paginate( $base, $total, 0, $lang );
	}

	/**
	 * Build the paginated URLs for an archive.
	 *
	 * Mirrors get_pagenum_link(): the home root, an optional index.php, the
	 * request path, then the pagination base and the page number.
	 *
	 * @param string $base     Archive URL (page 1).
	 * @param int    $count    Published items in the archive.
	 * @param int    $per_page Items per page, 0 to use the site setting.
	 * @param string $lang     Language code, empty for the current site.
	 * @return string[]
	 */
	protected function paginate( $base, $count, $per_page = 0, $lang = '' ) {
		$count = (int) $count;
		if ( $count < 1 ) {
			return array();
		}

		$per_page = (int) $per_page;
		if ( $per_page < 1 ) {
			$per_page = (int) get_option( 'posts_per_page', 10 );
		}
		if ( $per_page < 1 ) {
			$per_page = 10;
		}

		$pages = (int) ceil( $count / $per_page );
		if ( $pages < 2 ) {
			return array();
		}

		// Query-based pagination (plain permalinks) cannot be exported: the
		// writer strips query strings, so every ?paged=N URL would overwrite
		// page 1 instead of getting its own file.
		if ( ! get_option( 'permalink_structure' ) ) {
			return array();
		}

		global $wp_rewrite;
		$base = untrailingslashit( (string) $base );
		$home = untrailingslashit( '' === $lang ? home_url() : AOUWAL_Multilingual::home( $lang ) );

		$path = $base;
		$path = AOUWAL_Writer::strip_path_base( $path, $home );
		$path = ltrim( $path, '/' );

		$index = '';
		if ( $wp_rewrite instanceof WP_Rewrite && $wp_rewrite->using_index_permalinks() ) {
			$index = $wp_rewrite->index;
		}

		$urls = array();
		for ( $page = 2; $page <= $pages; $page++ ) {
			$parts = array( $home );
			if ( '' !== $index ) {
				$parts[] = $index;
			}
			if ( '' !== $path ) {
				$parts[] = $path;
			}
			$parts[] = $this->pagination_base();
			$parts[] = $page;

			$urls[] = user_trailingslashit( implode( '/', array_filter( $parts ) ), 'paged' );
		}

		return $urls;
	}

	/**
	 * Pagination base from the rewrite rules.
	 *
	 * @return string
	 */
	protected function pagination_base() {
		global $wp_rewrite;
		if ( $wp_rewrite instanceof WP_Rewrite && ! empty( $wp_rewrite->pagination_base ) ) {
			return $wp_rewrite->pagination_base;
		}
		return 'page';
	}

	/**
	 * Published post counts grouped by year and month.
	 *
	 * One grouped lookup keeps date-archive discovery to a single query
	 * instead of one WP_Query per archive. The modification-time sums feed
	 * the archive fingerprints used by a changed-only export.
	 *
	 * @return array{year:array<string,int>,month:array<string,int>,year_sum:array<string,int>,month_sum:array<string,int>,year_max:array<string,string>,month_max:array<string,string>}
	 */
	protected function date_counts() {
		static $counts = null;

		if ( null !== $counts ) {
			return $counts;
		}

		global $wpdb;
		$counts = array(
			'year'      => array(),
			'month'     => array(),
			'year_sum'  => array(),
			'month_sum' => array(),
			'year_max'  => array(),
			'month_max' => array(),
		);

		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- One aggregate lookup per discovery run; caching would serve stale counts to the next export.
		$rows = $wpdb->get_results(
			$wpdb->prepare(
				"SELECT YEAR(post_date) AS y, MONTH(post_date) AS m, COUNT(ID) AS total, COALESCE(SUM(UNIX_TIMESTAMP(post_modified)), 0) AS s, COALESCE(DATE_FORMAT(MAX(post_modified_gmt), '%%Y%%m%%d%%H%%i%%s'), '0') AS mx FROM {$wpdb->posts} WHERE post_type = %s AND post_status = 'publish' GROUP BY y, m",
				'post'
			)
		);

		foreach ( (array) $rows as $row ) {
			$year  = (string) (int) $row->y;
			$month = str_pad( (string) (int) $row->m, 2, '0', STR_PAD_LEFT );
			$key   = $year . '-' . $month;
			$sum   = isset( $row->s ) ? (int) $row->s : 0;
			$max   = isset( $row->mx ) ? (string) $row->mx : '0';

			$counts['year'][ $year ]     = ( isset( $counts['year'][ $year ] ) ? $counts['year'][ $year ] : 0 ) + (int) $row->total;
			$counts['year_sum'][ $year ] = ( isset( $counts['year_sum'][ $year ] ) ? $counts['year_sum'][ $year ] : 0 ) + $sum;
			$counts['month'][ $key ]     = (int) $row->total;
			$counts['month_sum'][ $key ] = $sum;

			if ( ! isset( $counts['year_max'][ $year ] ) || strcmp( $max, $counts['year_max'][ $year ] ) > 0 ) {
				$counts['year_max'][ $year ] = $max;
			}
			$counts['month_max'][ $key ] = $max;
		}

		return $counts;
	}

	/**
	 * Discover taxonomy archive URLs.
	 *
	 * @param string $lang Language code, empty for the current site.
	 * @return string[]
	 */
	protected function discover_taxonomies( $lang = '' ) {
		$urls       = array();
		$taxonomies = get_taxonomies( array( 'public' => true ), 'names' );

		foreach ( $taxonomies as $taxonomy ) {
			$terms = '' === $lang
				? get_terms(
					array(
						'taxonomy'   => $taxonomy,
						'hide_empty' => true,
						'number'     => 0,
					)
				)
				: AOUWAL_Multilingual::terms_for_language( $taxonomy, $lang );
			if ( is_wp_error( $terms ) ) {
				continue;
			}
			foreach ( (array) $terms as $term ) {
				$link = '' === $lang ? get_term_link( $term ) : AOUWAL_Multilingual::term_url( $term, $taxonomy, $lang );
				if ( ! is_wp_error( $link ) && $link ) {
					$urls[] = $link;
					$urls   = array_merge( $urls, $this->paginate( $link, (int) $term->count, 0, $lang ) );
				}
			}
		}
		return $urls;
	}

	/**
	 * Discover author archive URLs.
	 *
	 * @param string $lang Language code, empty for the current site.
	 * @return string[]
	 */
	protected function discover_authors( $lang = '' ) {
		$urls  = array();
		$users = get_users(
			array(
				'has_published_posts' => true,
				'fields'              => 'ID',
			)
		);
		foreach ( $users as $user_id ) {
			$link = get_author_posts_url( (int) $user_id );
			if ( $link && '' !== $lang ) {
				$link = AOUWAL_Multilingual::localize_url( $link, $lang, 'author' );
			}
			if ( $link ) {
				$urls[] = $link;
				$count  = (int) count_user_posts( (int) $user_id, 'post', true );
				if ( '' !== $lang ) {
					$count = (int) apply_filters( 'aouwal_multilingual_author_count', $count, (int) $user_id, $lang );
				}
				$urls = array_merge( $urls, $this->paginate( $link, $count, 0, $lang ) );
			}
		}
		return $urls;
	}

	/**
	 * Discover date archive URLs (yearly + monthly).
	 *
	 * @param string $lang Language code, empty for the current site.
	 * @return string[]
	 */
	protected function discover_dates( $lang = '' ) {
		$urls   = array();
		$counts = $this->date_counts();

		$years = wp_get_archives(
			array(
				'type'   => 'yearly',
				'format' => 'custom',
				'echo'   => false,
			)
		);
		if ( preg_match_all( '#href=["\']([^"\']+)["\']#i', (string) $years, $m ) ) {
			foreach ( $m[1] as $link ) {
				if ( '' !== $lang ) {
					$link = AOUWAL_Multilingual::localize_url( $link, $lang, 'date' );
				}
				$urls[] = $link;
				if ( preg_match( '#/(\d{4})/?$#', $link, $year ) && ! empty( $counts['year'][ $year[1] ] ) ) {
					$urls = array_merge( $urls, $this->paginate( $link, (int) $counts['year'][ $year[1] ], 0, $lang ) );
				}
			}
		}

		$months = wp_get_archives(
			array(
				'type'   => 'monthly',
				'format' => 'custom',
				'echo'   => false,
			)
		);
		if ( preg_match_all( '#href=["\']([^"\']+)["\']#i', (string) $months, $m2 ) ) {
			foreach ( $m2[1] as $link ) {
				if ( '' !== $lang ) {
					$link = AOUWAL_Multilingual::localize_url( $link, $lang, 'date' );
				}
				$urls[] = $link;
				if ( ! preg_match( '#/(\d{4})/(\d{2})/?$#', $link, $ym ) ) {
					continue;
				}
				$key = $ym[1] . '-' . $ym[2];
				if ( ! empty( $counts['month'][ $key ] ) ) {
					$urls = array_merge( $urls, $this->paginate( $link, (int) $counts['month'][ $key ], 0, $lang ) );
				}
			}
		}

		return $urls;
	}

	/**
	 * Discover feed URLs.
	 *
	 * @param string $lang Language code, empty for the current site.
	 * @return string[]
	 */
	protected function discover_feeds( $lang = '' ) {
		$urls = array();

		$main = get_feed_link();
		if ( $main ) {
			$urls[] = '' === $lang ? $main : AOUWAL_Multilingual::localize_url( $main, $lang, 'feed' );
		}

		$taxonomies = get_taxonomies( array( 'public' => true ), 'names' );
		foreach ( $taxonomies as $taxonomy ) {
			$terms = '' === $lang
				? get_terms(
					array(
						'taxonomy'   => $taxonomy,
						'hide_empty' => true,
						'number'     => 0,
					)
				)
				: AOUWAL_Multilingual::terms_for_language( $taxonomy, $lang );
			if ( is_wp_error( $terms ) ) {
				continue;
			}
			foreach ( (array) $terms as $term ) {
				$feed = get_term_feed_link( $term->term_id, $taxonomy );
				if ( $feed && ! is_wp_error( $feed ) ) {
					$urls[] = '' === $lang ? $feed : AOUWAL_Multilingual::localize_url( $feed, $lang, 'feed' );
				}
			}
		}

		if ( AOUWAL_Settings::get( 'include_authors' ) ) {
			$users = get_users(
				array(
					'has_published_posts' => true,
					'fields'              => 'ID',
				)
			);
			foreach ( $users as $user_id ) {
				$feed = get_author_feed_link( (int) $user_id );
				if ( $feed && ! is_wp_error( $feed ) ) {
					$urls[] = '' === $lang ? $feed : AOUWAL_Multilingual::localize_url( $feed, $lang, 'feed' );
				}
			}
		}

		return $urls;
	}

	/**
	 * Normalize a URL to absolute internal form.
	 *
	 * @param string $url URL.
	 * @return string
	 */
	protected function normalize( $url ) {
		$url = trim( (string) $url );
		if ( '' === $url ) {
			return '';
		}
		if ( 0 === strpos( $url, '//' ) ) {
			$url = ( is_ssl() ? 'https:' : 'http:' ) . $url;
		}
		if ( 0 === strpos( $url, '/' ) ) {
			$url = home_url( $url );
		}
		return $url;
	}

	/**
	 * Rule counters from the last discover() or discover_chunk() call.
	 *
	 * @return array{evaluated:int,included:int,excluded:int,by_rule:array<string,int>}
	 */
	public function stats() {
		return $this->rules->stats();
	}

	/**
	 * Whether a URL passes exclusion rules.
	 *
	 * @param string $url URL.
	 * @return bool
	 */
	public function is_allowed( $url ) {
		$url = (string) $url;
		if ( '' === $url ) {
			return false;
		}

		if ( ! ( new AOUWAL_Writer() )->is_internal_url( $url ) ) {
			return false;
		}

		return $this->rules->is_allowed( $url );
	}
}
