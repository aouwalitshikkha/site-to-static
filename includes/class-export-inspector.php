<?php
/**
 * Read-only inspection of finished exports.
 *
 * Provides job history, file comparison, integrity checks and a lightweight
 * static-site health audit. Nothing here writes to an export, queue or ZIP.
 *
 * @package Aouwal_Static_Export
 */

defined( 'ABSPATH' ) || exit;

/**
 * Class AOUWAL_Export_Inspector
 */
class AOUWAL_Export_Inspector {

	/**
	 * Maximum files hashed by one scan.
	 *
	 * @var int
	 */
	const MAX_FILES = 20000;

	/**
	 * Maximum HTML pages parsed by one audit.
	 *
	 * @var int
	 */
	const MAX_PAGES = 1500;

	/**
	 * Recent jobs, newest first.
	 *
	 * @return array
	 */
	public static function jobs() {
		$jobs = get_option( AOUWAL_Exporter::JOBS_OPTION, array() );
		if ( ! is_array( $jobs ) ) {
			return array();
		}

		$active    = AOUWAL_Exporter::active_job();
		$active_id = $active ? (string) $active['id'] : '';
		$result    = array();
		$exporter  = new AOUWAL_Exporter();

		foreach ( array_reverse( $jobs, true ) as $id => $job ) {
			if ( ! is_array( $job ) ) {
				continue;
			}
			$dir      = ! empty( $job['output_dir'] ) ? untrailingslashit( (string) $job['output_dir'] ) : '';
			$result[] = array(
				'id'          => (string) ( isset( $job['id'] ) ? $job['id'] : $id ),
				'phase'       => isset( $job['phase'] ) ? (string) $job['phase'] : '',
				'mode'        => isset( $job['mode'] ) ? (string) $job['mode'] : 'full',
				'environment' => AOUWAL_Environment::job_environment( (array) $job ),
				'started'     => isset( $job['started'] ) ? (string) $job['started'] : '',
				'finished'    => isset( $job['finished'] ) ? (string) $job['finished'] : '',
				'notice'      => isset( $job['notice'] ) ? (array) $job['notice'] : array(),
				'counts'      => $exporter->counts( (string) ( isset( $job['id'] ) ? $job['id'] : $id ) ),
				'bytes'       => '' !== $dir && is_dir( $dir ) ? self::dir_bytes( $dir ) : 0,
				'output_dir'  => $dir,
				'zip_path'    => isset( $job['zip_path'] ) ? (string) $job['zip_path'] : '',
				'output_ok'   => '' !== $dir && is_dir( $dir ),
				'zip_ok'      => ! empty( $job['zip_path'] ) && is_file( (string) $job['zip_path'] ),
				'active'      => $active_id === (string) ( isset( $job['id'] ) ? $job['id'] : $id ), // phpcs:ignore WordPress.PHP.YodaConditions.NotYoda -- Two variables; no literal to place first.
				'restored_at' => $active_id === (string) ( isset( $job['id'] ) ? $job['id'] : $id ) ? (int) ( isset( $active['restored_at'] ) ? $active['restored_at'] : 0 ) : 0, // phpcs:ignore WordPress.PHP.YodaConditions.NotYoda -- Two variables; no literal to place first.
				'deploy'      => isset( $job['deploy'] ) ? (array) $job['deploy'] : array(),
			);
		}

		return $result;
	}

	/**
	 * Directory size without loading file contents.
	 *
	 * @param string $dir Absolute directory.
	 * @return int
	 */
	protected static function dir_bytes( $dir ) {
		$bytes = 0;
		try {
			$iterator = new RecursiveIteratorIterator(
				new RecursiveDirectoryIterator( $dir, FilesystemIterator::SKIP_DOTS ),
				RecursiveIteratorIterator::LEAVES_ONLY
			);
			foreach ( $iterator as $file ) {
				if ( $file->isFile() ) {
					$bytes += (int) $file->getSize();
				}
			}
		} catch ( Exception $e ) {
			return 0;
		}
		return $bytes;
	}

	/**
	 * Hash every file in an export tree.
	 *
	 * @param string $dir Absolute directory.
	 * @return array{files:array<string,array{size:int,hash:string}>,truncated:bool}
	 */
	public static function scan( $dir ) {
		$files = array();
		$count = 0;
		$dir   = untrailingslashit( (string) $dir );

		if ( '' === $dir || ! is_dir( $dir ) ) {
			return array(
				'files'     => $files,
				'truncated' => false,
			);
		}

		try {
			$iterator = new RecursiveIteratorIterator(
				new RecursiveDirectoryIterator( $dir, FilesystemIterator::SKIP_DOTS ),
				RecursiveIteratorIterator::LEAVES_ONLY
			);
			foreach ( $iterator as $file ) {
				if ( ! $file->isFile() ) {
					continue;
				}
				++$count;
				if ( $count > self::MAX_FILES ) {
					return array(
						'files'     => $files,
						'truncated' => true,
					);
				}
				$path          = $file->getPathname();
				$rel           = str_replace( '\\', '/', substr( $path, strlen( $dir ) + 1 ) );
				$files[ $rel ] = array(
					'size' => (int) $file->getSize(),
					'hash' => (string) hash_file( 'sha256', $path ),
				);
			}
		} catch ( Exception $e ) {
			return array(
				'files'     => $files,
				'truncated' => false,
			);
		}

		ksort( $files );
		return array(
			'files'     => $files,
			'truncated' => false,
		);
	}

	/**
	 * Compare two jobs by file content.
	 *
	 * @param string $job_a Older/newer job ID.
	 * @param string $job_b Other job ID.
	 * @return array|WP_Error
	 */
	public static function compare( $job_a, $job_b ) {
		$exporter = new AOUWAL_Exporter();
		$ja       = $exporter->get_job( (string) $job_a );
		$jb       = $exporter->get_job( (string) $job_b );
		if ( ! $ja || ! $jb ) {
			return new WP_Error( 'aouwal_no_job', __( 'One of the exports was not found.', 'aouwal-static-site-export' ) );
		}
		if ( empty( $ja['output_dir'] ) || ! is_dir( (string) $ja['output_dir'] ) || empty( $jb['output_dir'] ) || ! is_dir( (string) $jb['output_dir'] ) ) {
			return new WP_Error( 'aouwal_missing_output', __( 'One of the export folders no longer exists.', 'aouwal-static-site-export' ) );
		}

		$a = self::scan( (string) $ja['output_dir'] );
		$b = self::scan( (string) $jb['output_dir'] );

		$added   = array();
		$changed = array();
		$deleted = array();

		foreach ( $b['files'] as $path => $info ) {
			if ( ! isset( $a['files'][ $path ] ) ) {
				$added[ $path ] = $info;
			} elseif ( $a['files'][ $path ]['hash'] !== $info['hash'] ) {
				$changed[ $path ] = array(
					'size_a' => $a['files'][ $path ]['size'],
					'size_b' => $info['size'],
					'hash_a' => $a['files'][ $path ]['hash'],
					'hash_b' => $info['hash'],
				);
			}
		}
		foreach ( $a['files'] as $path => $info ) {
			if ( ! isset( $b['files'][ $path ] ) ) {
				$deleted[ $path ] = $info;
			}
		}

		ksort( $added );
		ksort( $changed );
		ksort( $deleted );

		return array(
			'job_a'     => (string) $job_a,
			'job_b'     => (string) $job_b,
			'added'     => $added,
			'changed'   => $changed,
			'deleted'   => $deleted,
			'truncated' => $a['truncated'] || $b['truncated'],
			'summary'   => array(
				'added'         => count( $added ),
				'changed'       => count( $changed ),
				'deleted'       => count( $deleted ),
				'bytes_added'   => array_sum( wp_list_pluck( $added, 'size' ) ),
				'bytes_deleted' => array_sum( wp_list_pluck( $deleted, 'size' ) ),
			),
		);
	}

	/**
	 * Verify a finished export tree and ZIP.
	 *
	 * @param string $job_id Job ID.
	 * @return array|WP_Error
	 */
	public static function integrity( $job_id ) {
		$exporter = new AOUWAL_Exporter();
		$job      = $exporter->get_job( (string) $job_id );
		if ( ! $job || AOUWAL_Exporter::PHASE_DONE !== ( isset( $job['phase'] ) ? $job['phase'] : '' ) ) {
			return new WP_Error( 'aouwal_not_done', __( 'Verify needs a finished export.', 'aouwal-static-site-export' ) );
		}
		if ( empty( $job['output_dir'] ) || ! is_dir( (string) $job['output_dir'] ) ) {
			return new WP_Error( 'aouwal_missing_output', __( 'The export folder no longer exists.', 'aouwal-static-site-export' ) );
		}

		$dir    = untrailingslashit( (string) $job['output_dir'] );
		$scan   = self::scan( $dir );
		$files  = $scan['files'];
		$issues = array();
		$pages  = 0;

		foreach ( $files as $path => $info ) {
			if ( 'index.html' === basename( $path ) ) {
				++$pages;
				if ( 0 === $info['size'] ) {
					$issues[] = array(
						'type'    => 'empty_page',
						'path'    => $path,
						'message' => __( 'Empty page file.', 'aouwal-static-site-export' ),
					);
				}
			}
			if ( 0 === $info['size'] && preg_match( '~\.(?:html|css|js|json|xml|txt)$~i', $path ) ) {
				$issues[] = array(
					'type'    => 'empty_file',
					'path'    => $path,
					'message' => __( 'Empty text file.', 'aouwal-static-site-export' ),
				);
			}
		}

		if ( ! isset( $files['404.html'] ) ) {
			$issues[] = array(
				'type'    => 'missing_404',
				'path'    => '404.html',
				'message' => __( '404.html is missing.', 'aouwal-static-site-export' ),
			);
		}

		if ( ! empty( $job['zip_path'] ) && is_file( (string) $job['zip_path'] ) && class_exists( 'ZipArchive' ) ) {
			$zip = new ZipArchive();
			if ( true === $zip->open( (string) $job['zip_path'] ) ) {
				$zip_count = (int) $zip->numFiles;
				$zip->close();
				if ( $zip_count < count( $files ) ) {
					$issues[] = array(
						'type'    => 'zip_mismatch',
						'path'    => '',
						'message' => sprintf(
							/* translators: 1: ZIP entry count, 2: file count. */
							__( 'ZIP has %1$d entries but the folder has %2$d files.', 'aouwal-static-site-export' ),
							$zip_count,
							count( $files )
						),
					);
				}
			}
		}

		return array(
			'job_id'    => (string) $job_id,
			'ok'        => empty( $issues ),
			'pages'     => $pages,
			'files'     => count( $files ),
			'truncated' => $scan['truncated'],
			'issues'    => $issues,
		);
	}

	/**
	 * Lightweight post-export health and SEO audit.
	 *
	 * @param string $job_id Job ID.
	 * @return array|WP_Error
	 */
	public static function health( $job_id ) {
		$exporter = new AOUWAL_Exporter();
		$job      = $exporter->get_job( (string) $job_id );
		if ( ! $job || AOUWAL_Exporter::PHASE_DONE !== ( isset( $job['phase'] ) ? $job['phase'] : '' ) ) {
			return new WP_Error( 'aouwal_not_done', __( 'Audit needs a finished export.', 'aouwal-static-site-export' ) );
		}
		if ( empty( $job['output_dir'] ) || ! is_dir( (string) $job['output_dir'] ) ) {
			return new WP_Error( 'aouwal_missing_output', __( 'The export folder no longer exists.', 'aouwal-static-site-export' ) );
		}

		$dir     = untrailingslashit( (string) $job['output_dir'] );
		$scan    = self::scan( $dir );
		$files   = $scan['files'];
		$paths   = array_keys( $files );
		$set     = array_flip( $paths );
		$issues  = array();
		$compat  = array();
		$pages   = array_values(
			array_filter(
				$paths,
				function ( $p ) {
					return 'html' === strtolower( (string) pathinfo( $p, PATHINFO_EXTENSION ) );
				}
			)
		);
		$limited = count( $pages ) > self::MAX_PAGES;
		$pages   = array_slice( $pages, 0, self::MAX_PAGES );

		$public = (string) AOUWAL_Settings::get( 'public_url', '' );
		$public = '' !== $public ? untrailingslashit( $public ) : untrailingslashit( home_url() );
		$host   = strtolower( (string) wp_parse_url( $public, PHP_URL_HOST ) );
		$base   = trim( (string) wp_parse_url( $public, PHP_URL_PATH ), '/' );

		foreach ( $pages as $page ) {
			$content = self::read_file( $dir . '/' . $page );
			if ( '' === $content ) {
				continue;
			}
			$doc = new DOMDocument();
			libxml_use_internal_errors( true );
			$doc->loadHTML( '<?xml encoding="utf-8" ?>' . $content );
			libxml_clear_errors();
			$xpath = new DOMXPath( $doc );

			$canonicals = $xpath->query( '//link[translate(@rel,"ABCDEFGHIJKLMNOPQRSTUVWXYZ","abcdefghijklmnopqrstuvwxyz")="canonical"]' );
			foreach ( $canonicals as $node ) {
				$href = trim( (string) $node->getAttribute( 'href' ) );
				if ( '' === $href ) {
					continue;
				}
				$h = strtolower( (string) wp_parse_url( $href, PHP_URL_HOST ) );
				if ( '' !== $h && $host !== $h ) {
					$issues[] = array(
						'type'    => 'canonical_host',
						'path'    => $page,
						/* translators: %s: canonical host name. */
						'message' => sprintf( __( 'Canonical points at %s.', 'aouwal-static-site-export' ), $h ),
					);
				}
				if ( false !== strpos( strtolower( $href ), 'localhost' ) ) {
					$issues[] = array(
						'type'    => 'canonical_localhost',
						'path'    => $page,
						'message' => __( 'Canonical contains localhost.', 'aouwal-static-site-export' ),
					);
				}
			}

			$alternates = $xpath->query( '//link[translate(@rel,"ABCDEFGHIJKLMNOPQRSTUVWXYZ","abcdefghijklmnopqrstuvwxyz")="alternate"][@hreflang]' );
			foreach ( $alternates as $node ) {
				$href = trim( (string) $node->getAttribute( 'href' ) );
				if ( '' === $href || 0 === strpos( $href, '#' ) ) {
					continue;
				}
				$target = self::resolve( $page, $href );
				if ( '' !== $target && ! isset( $set[ $target ] ) && ! isset( $set[ $target . 'index.html' ] ) ) {
					$issues[] = array(
						'type'    => 'hreflang_missing',
						'path'    => $page,
						/* translators: %s: hreflang target path. */
						'message' => sprintf( __( 'hreflang target missing: %s', 'aouwal-static-site-export' ), $target ),
					);
				}
			}

			foreach ( array(
				'//a[@href]'     => 'href',
				'//img[@src]'    => 'src',
				'//script[@src]' => 'src',
				'//link[@href]'  => 'href',
			) as $query => $attr ) {
				$nodes = $xpath->query( $query );
				foreach ( $nodes as $node ) {
					$raw = trim( (string) $node->getAttribute( $attr ) );
					if ( '' === $raw || preg_match( '~^(?:#|data:|mailto:|tel:|javascript:|sms:)~i', $raw ) ) {
						continue;
					}
					$target = self::resolve( $page, $raw );
					if ( '' === $target ) {
						continue;
					}
					if ( ! isset( $set[ $target ] ) && ! isset( $set[ $target . 'index.html' ] ) ) {
						$issues[] = array(
							'type'    => 'broken_link',
							'path'    => $page,
							/* translators: %s: missing link target path. */
							'message' => sprintf( __( 'Missing target: %s', 'aouwal-static-site-export' ), $target ),
						);
					}
				}
			}

			$scripts = $xpath->query( '//script[@type="application/ld+json"]' );
			foreach ( $scripts as $node ) {
				$json = trim( (string) $node->textContent ); // phpcs:ignore WordPress.NamingConventions.ValidVariableName.UsedPropertyNotSnakeCase
				if ( '' !== $json && null === json_decode( $json, true ) && JSON_ERROR_NONE !== json_last_error() ) {
					$issues[] = array(
						'type'    => 'jsonld_invalid',
						'path'    => $page,
						'message' => __( 'Invalid JSON-LD.', 'aouwal-static-site-export' ),
					);
				}
			}

			// The generated 404 page is not part of the site content.
			if ( '404.html' !== $page ) {
				$compat = array_merge( $compat, self::compat_findings( $page, $xpath, $host, $public ) );
			}
		}

		$sitemap = $dir . '/sitemap.xml';
		if ( is_file( $sitemap ) ) {
			$xml = self::read_file( $sitemap );
			if ( '' !== $xml ) {
				$dom = new DOMDocument();
				if ( false !== @$dom->loadXML( $xml ) ) { // phpcs:ignore WordPress.PHP.NoSilencedErrors.Discouraged
					$locs = $dom->getElementsByTagName( 'loc' );
					$seen = array();
					foreach ( $locs as $loc ) {
						$url  = trim( (string) $loc->nodeValue ); // phpcs:ignore WordPress.NamingConventions.ValidVariableName.UsedPropertyNotSnakeCase
						$path = ltrim( (string) wp_parse_url( $url, PHP_URL_PATH ), '/' );
						if ( '' !== $base && 0 === strpos( $path, $base . '/' ) ) {
							$path = substr( $path, strlen( $base ) + 1 );
						}
						if ( isset( $seen[ $path ] ) ) {
							$issues[] = array(
								'type'    => 'sitemap_duplicate',
								'path'    => $path,
								'message' => __( 'Duplicate sitemap URL.', 'aouwal-static-site-export' ),
							);
						}
						$seen[ $path ] = true;
						$check         = '' === $path ? 'index.html' : $path;
						if ( ! isset( $set[ $check ] ) && ! isset( $set[ rtrim( $check, '/' ) . '/index.html' ] ) ) {
							$issues[] = array(
								'type'    => 'sitemap_missing',
								'path'    => $check,
								'message' => __( 'Sitemap URL has no exported file.', 'aouwal-static-site-export' ),
							);
						}
					}
				}
			}
		}

		$redirects = $dir . '/_redirects';
		if ( is_file( $redirects ) ) {
			foreach ( preg_split( '/\R/', (string) self::read_file( $redirects ) ) as $line ) {
				$line = trim( (string) $line );
				if ( '' === $line || '#' === $line[0] ) {
					continue;
				}
				$parts = preg_split( '/\s+/', $line );
				if ( count( $parts ) < 2 ) {
					continue;
				}
				$to = (string) $parts[1];
				if ( '' === $to || 0 === strpos( $to, 'http' ) || false !== strpos( $to, '*' ) || false !== strpos( $to, ':' ) ) {
					continue;
				}
				$to_path = ltrim( (string) wp_parse_url( $to, PHP_URL_PATH ), '/' );
				if ( '' !== $to_path && ! isset( $set[ $to_path ] ) && ! isset( $set[ rtrim( $to_path, '/' ) . '/index.html' ] ) ) {
					$issues[] = array(
						'type'    => 'redirect_missing',
						'path'    => $to_path,
						/* translators: %s: redirect destination path. */
						'message' => sprintf( __( 'Redirect destination is not in the export: %s', 'aouwal-static-site-export' ), $to_path ),
					);
				}
			}
		}

		if ( AOUWAL_Settings::get( 'generate_robots', 1 ) && ! isset( $files['robots.txt'] ) ) {
			$issues[] = array(
				'type'    => 'robots_missing',
				'path'    => 'robots.txt',
				'message' => __( 'robots.txt was requested but is missing.', 'aouwal-static-site-export' ),
			);
		}
		if ( isset( $files['robots.txt'] ) && isset( $files['sitemap.xml'] ) ) {
			$robots = self::read_file( $dir . '/robots.txt' );
			if ( '' !== $robots && false === stripos( $robots, 'sitemap:' ) ) {
				$issues[] = array(
					'type'    => 'robots_sitemap',
					'path'    => 'robots.txt',
					'message' => __( 'robots.txt does not link to the sitemap.', 'aouwal-static-site-export' ),
				);
			}
		}

		$headers_file = $dir . '/_headers';
		if ( is_file( $headers_file ) ) {
			foreach ( preg_split( '/\R/', (string) self::read_file( $headers_file ) ) as $line ) {
				$line = trim( (string) $line );
				if ( '' === $line || '#' === $line[0] || '/' !== $line[0] || false !== strpos( $line, '*' ) || false !== strpos( $line, ':' ) ) {
					continue;
				}
				$rule = ltrim( $line, '/' );
				if ( '' !== $rule && ! isset( $set[ $rule ] ) && ! isset( $set[ rtrim( $rule, '/' ) . '/index.html' ] ) ) {
					$issues[] = array(
						'type'    => 'headers_missing',
						'path'    => $rule,
						/* translators: %s: path used in the _headers file. */
						'message' => sprintf( __( 'A _headers rule points at a missing path: %s', 'aouwal-static-site-export' ), $rule ),
					);
				}
			}
		}

		$by_type = array();
		foreach ( $issues as $issue ) {
			$by_type[ $issue['type'] ] = isset( $by_type[ $issue['type'] ] ) ? $by_type[ $issue['type'] ] + 1 : 1;
		}

		$compat_by_type = array();
		foreach ( $compat as $row ) {
			$compat_by_type[ $row['type'] ] = isset( $compat_by_type[ $row['type'] ] ) ? $compat_by_type[ $row['type'] ] + 1 : 1;
		}

		return array(
			'job_id'         => (string) $job_id,
			'pages'          => count( $pages ),
			'files'          => count( $paths ),
			'truncated'      => $limited || $scan['truncated'],
			'issues'         => $issues,
			'by_type'        => $by_type,
			'compat'         => $compat,
			'compat_by_type' => $compat_by_type,
			'ok'             => empty( $issues ),
		);
	}

	/**
	 * Dynamic features that stop working once the site is static.
	 *
	 * Returns one row per kind and page: the certainty, the page path, a
	 * one-line explanation and the suggested action. Only references that a
	 * static host cannot answer are reported, so a newsletter form posting to
	 * an external service is left alone.
	 *
	 * @param string   $page     Page-relative path.
	 * @param DOMXPath $xpath    Page document.
	 * @param string   $host     Public host name.
	 * @param string   $base_url Public base URL used to build the page permalink.
	 * @return array
	 */
	protected static function compat_findings( $page, $xpath, $host, $base_url = '' ) {
		$rows          = array();
		$permalink     = '';
		if ( '' !== (string) $base_url ) {
			$base = untrailingslashit( (string) $base_url );
			if ( 'index.html' === $page ) {
				$permalink = $base . '/';
			} elseif ( '/index.html' === substr( $page, -11 ) ) {
				$permalink = $base . '/' . substr( $page, 0, -10 );
			} else {
				$permalink = $base . '/' . ltrim( $page, '/' );
			}
		}
		$add           = static function ( $type, $certainty, $message ) use ( &$rows, $page, $permalink ) {
			if ( isset( $rows[ $type ] ) ) {
				++$rows[ $type ]['count'];
				return;
			}
			$rows[ $type ] = array(
				'type'      => $type,
				'path'      => $page,
				'url'       => $permalink,
				'certainty' => $certainty,
				'message'   => $message,
				'count'     => 1,
			);
		};
		$search_on     = in_array( strtolower( (string) AOUWAL_Settings::get( 'search_engine', 'none' ) ), array( '', 'none' ), true );
		$public_host   = strtolower( (string) wp_parse_url( (string) AOUWAL_Settings::get( 'public_url', '' ), PHP_URL_HOST ) );
		$site_host     = strtolower( (string) wp_parse_url( home_url(), PHP_URL_HOST ) );

		foreach ( $xpath->query( '//form' ) as $form ) {
			$action     = trim( (string) $form->getAttribute( 'action' ) );
			$form_class = strtolower( (string) $form->getAttribute( 'class' ) );
			$is_search  = $xpath->query( './/input[translate(@type,"ABCDEFGHIJKLMNOPQRSTUVWXYZ","abcdefghijklmnopqrstuvwxyz")="search" or @name="s"]', $form )->length > 0
				|| 'search' === strtolower( trim( (string) $form->getAttribute( 'role' ) ) )
				|| false !== strpos( $form_class, 'search' );
			if ( $is_search && $search_on ) {
				$add( 'search', 'Confirmed', __( 'A search form remains but no search index is enabled. Remove it or enable the built-in index (or Pagefind).', 'aouwal-static-site-export' ) );
				continue;
			}

			$path      = (string) wp_parse_url( $action, PHP_URL_PATH );
			$form_host = strtolower( (string) wp_parse_url( $action, PHP_URL_HOST ) );
			if ( '' !== $form_host && $host !== $form_host && $public_host !== $form_host && $site_host !== $form_host ) {
				continue; // External endpoint (newsletter, Formspree) usually keeps working.
			}
			if ( preg_match( '~/(admin-ajax|wp-login|xmlrpc)\.php$~', $path ) || 0 === strpos( $path, '/wp-admin/' ) ) {
				$add( 'form_wp', 'Confirmed', __( 'A form posts to a WordPress endpoint (admin-ajax.php, wp-login.php or wp-admin). Replace it with a static form service or a hosted endpoint.', 'aouwal-static-site-export' ) );
			} elseif ( '' === $form_host ) {
				$add( 'form_site', 'Confirmed', __( 'A form posts back to this site, which cannot answer it once static. Replace it with a static form service or a hosted endpoint.', 'aouwal-static-site-export' ) );
			}
		}

		foreach ( $xpath->query( '//a[@href]' ) as $link ) {
			$path = (string) wp_parse_url( (string) $link->getAttribute( 'href' ), PHP_URL_PATH );
			if ( preg_match( '~/(cart|checkout|my-account)(/|$)~', $path ) || false !== strpos( $path, 'wc-ajax' ) ) {
				$add( 'woocommerce', 'Confirmed', __( 'A WooCommerce cart, checkout or account link is exported. Keep those pages on WordPress and link to them.', 'aouwal-static-site-export' ) );
			} elseif ( preg_match( '~/(wp-login\.php|wp-admin)(/|$)~', $path ) ) {
				$add( 'login', 'Confirmed', __( 'A login or admin link is exported. Keep login on WordPress or use a hosted members service.', 'aouwal-static-site-export' ) );
			}
		}

		$ajax = '~admin-ajax\.php|wp-json|rest_route|wc-ajax|wp-api-fetch~i';
		foreach ( $xpath->query( '//script[@src]' ) as $script ) {
			if ( preg_match( $ajax, (string) $script->getAttribute( 'src' ) ) ) {
				$add( 'ajax', 'Possible', __( 'A script calls a WordPress AJAX or REST endpoint. Check that the feature degrades gracefully or remove the script.', 'aouwal-static-site-export' ) );
				break;
			}
		}
		if ( ! isset( $rows['ajax'] ) ) {
			foreach ( $xpath->query( '//script[not(@src)]' ) as $script ) {
				if ( preg_match( $ajax, (string) $script->textContent ) ) { // phpcs:ignore WordPress.NamingConventions.ValidVariableName.UsedPropertyNotSnakeCase
					$add( 'ajax', 'Possible', __( 'Inline JavaScript calls a WordPress AJAX or REST endpoint. Check that the feature degrades gracefully or remove the script.', 'aouwal-static-site-export' ) );
					break;
				}
			}
		}

		foreach ( $xpath->query( '//iframe[@src]' ) as $frame ) {
			$frame_host = strtolower( (string) wp_parse_url( (string) $frame->getAttribute( 'src' ), PHP_URL_HOST ) );
			if ( '' !== $frame_host && $frame_host !== $host ) {
				$add(
					'embed',
					'Possible',
					sprintf(
						/* translators: %s: embedded host name. */
						__( 'A third-party embed loads from %s. Confirm it still works without cookies or a login on the new host.', 'aouwal-static-site-export' ),
						$frame_host
					)
				);
				break;
			}
		}

		foreach ( $xpath->query( '//script[@src] | //link[@href]' ) as $node ) {
			$tag = strtolower( (string) $node->tagName ); // phpcs:ignore WordPress.NamingConventions.ValidVariableName.UsedPropertyNotSnakeCase
			if ( 'link' === $tag ) {
				$rel = strtolower( (string) $node->getAttribute( 'rel' ) );
				if ( false === strpos( $rel, 'stylesheet' ) ) {
					continue;
				}
				$src = trim( (string) $node->getAttribute( 'href' ) );
			} else {
				$src = trim( (string) $node->getAttribute( 'src' ) );
			}
			$asset_host = strtolower( (string) wp_parse_url( $src, PHP_URL_HOST ) );
			if ( '' !== $asset_host && $asset_host !== $host && $asset_host !== $public_host && $asset_host !== $site_host ) {
				$add(
					'external_asset',
					'Possible',
					sprintf(
						/* translators: %s: external asset host name. */
						__( 'A script or stylesheet loads from %s. Confirm the host allows embedding and is not rate-limited.', 'aouwal-static-site-export' ),
						$asset_host
					)
				);
				break;
			}
		}

		return array_slice( array_values( $rows ), 0, 10 );
	}

	/**
	 * CSV report for a comparison.
	 *
	 * @param array $compare compare() result.
	 * @return string
	 */
	public static function compare_csv( array $compare ) {
		$fh = fopen( 'php://temp', 'r+' ); // phpcs:ignore WordPress.WP.AlternativeFunctions.file_system_operations_fopen -- In-memory CSV generation, no file access.
		if ( ! $fh ) {
			return '';
		}
		fputcsv( $fh, array( 'change', 'path', 'size_a', 'size_b', 'hash_a', 'hash_b' ), ',', '"', '\\' );
		foreach ( (array) $compare['added'] as $path => $info ) {
			fputcsv( $fh, array( 'added', $path, 0, $info['size'], '', $info['hash'] ), ',', '"', '\\' );
		}
		foreach ( (array) $compare['changed'] as $path => $info ) {
			fputcsv( $fh, array( 'changed', $path, $info['size_a'], $info['size_b'], $info['hash_a'], $info['hash_b'] ), ',', '"', '\\' );
		}
		foreach ( (array) $compare['deleted'] as $path => $info ) {
			fputcsv( $fh, array( 'deleted', $path, $info['size'], 0, $info['hash'], '' ), ',', '"', '\\' );
		}
		rewind( $fh );
		$csv = (string) stream_get_contents( $fh );
		fclose( $fh ); // phpcs:ignore WordPress.WP.AlternativeFunctions.file_system_operations_fclose -- In-memory stream.
		return $csv;
	}

	/**
	 * JSON report for a comparison.
	 *
	 * @param array $compare compare() result.
	 * @return string
	 */
	public static function compare_json( array $compare ) {
		return (string) wp_json_encode( $compare, JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES );
	}

	/**
	 * JSON report for an audit.
	 *
	 * @param array $audit health() result.
	 * @return string
	 */
	public static function audit_json( array $audit ) {
		return (string) wp_json_encode( $audit, JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES );
	}

	/**
	 * CSV report for an audit.
	 *
	 * @param array $audit health() result.
	 * @return string
	 */
	public static function audit_csv( array $audit ) {
		$fh = fopen( 'php://temp', 'r+' ); // phpcs:ignore WordPress.WP.AlternativeFunctions.file_system_operations_fopen -- In-memory CSV generation, no file access.
		if ( ! $fh ) {
			return '';
		}
		fputcsv( $fh, array( 'type', 'path', 'message' ), ',', '"', '\\' );
		foreach ( (array) $audit['issues'] as $issue ) {
			fputcsv( $fh, array( $issue['type'], $issue['path'], $issue['message'] ), ',', '"', '\\' );
		}
		foreach ( (array) ( $audit['compat'] ?? array() ) as $row ) {
			fputcsv( $fh, array( $row['type'], $row['path'], $row['certainty'] . ': ' . $row['message'] ), ',', '"', '\\' );
		}
		rewind( $fh );
		$csv = (string) stream_get_contents( $fh );
		fclose( $fh ); // phpcs:ignore WordPress.WP.AlternativeFunctions.file_system_operations_fclose -- In-memory stream.
		return $csv;
	}

	/**
	 * Queue rows for a job report.
	 *
	 * @param string $job_id Job ID.
	 * @return array
	 */
	public static function report_rows( $job_id ) {
		global $wpdb;
		$table = $wpdb->prefix . 'aouwal_job_items';

		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery,WordPress.DB.DirectDatabaseQuery.NoCaching,PluginCheck.Security.DirectDB.UnescapedDBParameter -- Custom job-queue table; read-only report.
		$rows = $wpdb->get_results(
			$wpdb->prepare(
				"SELECT source_url, item_type, status, http_status, message, attempts, origin_url, fingerprint FROM {$table} WHERE job_id = %s ORDER BY id ASC", // phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared
				(string) $job_id
			),
			ARRAY_A
		);

		return is_array( $rows ) ? $rows : array();
	}

	/**
	 * CSV report for a job.
	 *
	 * @param string $job_id Job ID.
	 * @return string
	 */
	public static function report_csv( $job_id ) {
		$rows = self::report_rows( $job_id );
		$fh   = fopen( 'php://temp', 'r+' ); // phpcs:ignore WordPress.WP.AlternativeFunctions.file_system_operations_fopen -- In-memory CSV generation, no file access.
		if ( ! $fh ) {
			return '';
		}
		fputcsv( $fh, array( 'url', 'type', 'status', 'http_status', 'message', 'attempts', 'origin', 'fingerprint' ), ',', '"', '\\' );
		foreach ( $rows as $row ) {
			fputcsv( $fh, array( $row['source_url'], $row['item_type'], $row['status'], $row['http_status'], $row['message'], $row['attempts'], $row['origin_url'], $row['fingerprint'] ), ',', '"', '\\' );
		}
		rewind( $fh );
		$csv = (string) stream_get_contents( $fh );
		fclose( $fh ); // phpcs:ignore WordPress.WP.AlternativeFunctions.file_system_operations_fclose -- In-memory stream.
		return $csv;
	}

	/**
	 * JSON report for a job.
	 *
	 * @param string $job_id Job ID.
	 * @return string
	 */
	public static function report_json( $job_id ) {
		return (string) wp_json_encode(
			array(
				'job_id' => (string) $job_id,
				'rows'   => self::report_rows( $job_id ),
			),
			JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES
		);
	}

	/**
	 * Exported HTML page paths for preview selection.
	 *
	 * Walks the tree without hashing files, so the picker stays cheap on a
	 * large export.
	 *
	 * @param string $job_id Job ID.
	 * @param int    $limit  Maximum paths returned.
	 * @return string[]
	 */
	public static function page_list( $job_id, $limit = 2000 ) {
		$exporter = new AOUWAL_Exporter();
		$job      = $exporter->get_job( (string) $job_id );
		if ( ! $job || empty( $job['output_dir'] ) || ! is_dir( (string) $job['output_dir'] ) ) {
			return array();
		}

		$root = untrailingslashit( (string) $job['output_dir'] );
		$out  = array();
		try {
			$iterator = new RecursiveIteratorIterator(
				new RecursiveDirectoryIterator( $root, FilesystemIterator::SKIP_DOTS ),
				RecursiveIteratorIterator::LEAVES_ONLY
			);
			foreach ( $iterator as $file ) {
				if ( ! $file->isFile() || 'html' !== strtolower( (string) $file->getExtension() ) ) {
					continue;
				}
				$out[] = str_replace( '\\', '/', substr( $file->getPathname(), strlen( $root ) + 1 ) );
				if ( count( $out ) >= max( 1, (int) $limit ) ) {
					break;
				}
			}
		} catch ( Exception $e ) {
			return $out;
		}

		sort( $out );
		return $out;
	}

	/**
	 * Exported HTML page paths for preview selection.
	 *
	 * @param string $job_id Job ID.
	 * @return string[]
	 */
	public static function page_paths( $job_id ) {
		return self::page_list( $job_id, self::MAX_FILES );
	}

	/**
	 * Content type for a preview file.
	 *
	 * @param string $path File path.
	 * @return string
	 */
	public static function content_type( $path ) {
		$ext = strtolower( (string) pathinfo( $path, PATHINFO_EXTENSION ) );
		$map = array(
			'html'  => 'text/html; charset=UTF-8',
			'htm'   => 'text/html; charset=UTF-8',
			'css'   => 'text/css; charset=UTF-8',
			'js'    => 'text/javascript; charset=UTF-8',
			'mjs'   => 'text/javascript; charset=UTF-8',
			'json'  => 'application/json; charset=UTF-8',
			'map'   => 'application/json; charset=UTF-8',
			'xml'   => 'application/xml; charset=UTF-8',
			'svg'   => 'image/svg+xml',
			'txt'   => 'text/plain; charset=UTF-8',
			'png'   => 'image/png',
			'jpg'   => 'image/jpeg',
			'jpeg'  => 'image/jpeg',
			'gif'   => 'image/gif',
			'webp'  => 'image/webp',
			'avif'  => 'image/avif',
			'ico'   => 'image/x-icon',
			'bmp'   => 'image/bmp',
			'woff'  => 'font/woff',
			'woff2' => 'font/woff2',
			'ttf'   => 'font/ttf',
			'otf'   => 'font/otf',
			'eot'   => 'application/vnd.ms-fontobject',
			'mp4'   => 'video/mp4',
			'webm'  => 'video/webm',
			'mp3'   => 'audio/mpeg',
			'ogg'   => 'audio/ogg',
			'wav'   => 'audio/wav',
			'pdf'   => 'application/pdf',
			'wasm'  => 'application/wasm',
		);
		return isset( $map[ $ext ] ) ? $map[ $ext ] : 'application/octet-stream';
	}

	/**
	 * Admin preview URL for one file of a finished export.
	 *
	 * @param string $job_id Job ID.
	 * @param string $path   Relative path.
	 * @return string
	 */
	public static function preview_url( $job_id, $path ) {
		return add_query_arg(
			array(
				'action'   => 'aouwal_preview',
				'job_id'   => (string) $job_id,
				'path'     => ltrim( (string) $path, '/' ),
				'_wpnonce' => wp_create_nonce( 'aouwal_preview' ),
			),
			admin_url( 'admin-post.php' )
		);
	}

	/**
	 * Rewrite exported HTML so local assets load through the preview endpoint.
	 *
	 * Links to other pages are disabled and local URLs are replaced with
	 * admin-post preview URLs. The result is only for visual comparison; it is
	 * never written to disk.
	 *
	 * @param string $job_id  Job ID.
	 * @param string $page    Page-relative path.
	 * @param string $content Raw HTML.
	 * @return string
	 */
	public static function rewrite_html( $job_id, $page, $content ) {
		if ( '' === trim( (string) $content ) ) {
			return '';
		}

		$doc = new DOMDocument();
		libxml_use_internal_errors( true );
		$doc->loadHTML( '<?xml encoding="utf-8" ?>' . $content );
		libxml_clear_errors();

		$xpath = new DOMXPath( $doc );
		$map   = array(
			'//*[@href]'   => 'href',
			'//*[@src]'    => 'src',
			'//*[@poster]' => 'poster',
		);
		foreach ( $map as $query => $attr ) {
			$nodes = $xpath->query( $query );
			foreach ( $nodes as $node ) {
				$node->setAttribute( $attr, self::preview_attribute( $job_id, $page, $node->getAttribute( $attr ), $attr ) );
			}
		}

		$srcset = $xpath->query( '//*[@srcset]' );
		foreach ( $srcset as $node ) {
			$parts = array();
			foreach ( explode( ',', (string) $node->getAttribute( 'srcset' ) ) as $part ) {
				$piece = preg_split( '/\s+/', trim( $part ), 2 );
				if ( empty( $piece[0] ) ) {
					continue;
				}
				$url     = self::preview_attribute( $job_id, $page, $piece[0], 'src' );
				$parts[] = $url . ( isset( $piece[1] ) ? ' ' . $piece[1] : '' );
			}
			$node->setAttribute( 'srcset', implode( ', ', $parts ) );
		}

		foreach ( $xpath->query( '//style' ) as $node ) {
			$node->textContent = self::rewrite_css( $job_id, $page, (string) $node->textContent ); // phpcs:ignore WordPress.NamingConventions.ValidVariableName.UsedPropertyNotSnakeCase
		}
		foreach ( $xpath->query( '//*[@style]' ) as $node ) {
			$node->setAttribute( 'style', self::rewrite_css( $job_id, $page, (string) $node->getAttribute( 'style' ) ) );
		}

		// Links must not navigate the preview away from the compared page.
		$base = $doc->createElement( 'base' );
		$base->setAttribute( 'target', '_self' );
		$heads = $doc->getElementsByTagName( 'head' );
		if ( $heads->length > 0 ) {
			$heads->item( 0 )->insertBefore( $base, $heads->item( 0 )->firstChild );
		}

		return (string) $doc->saveHTML();
	}

	/**
	 * Rewrite a single HTML attribute for preview.
	 *
	 * @param string $job_id Job ID.
	 * @param string $page   Current page path.
	 * @param string $raw    Original value.
	 * @param string $attr   Attribute name.
	 * @return string
	 */
	protected static function preview_attribute( $job_id, $page, $raw, $attr ) {
		$raw = trim( (string) $raw );
		if ( '' === $raw || 0 === strpos( $raw, '#' ) || preg_match( '~^(?:data:|mailto:|tel:|javascript:|sms:)~i', $raw ) ) {
			return $raw;
		}

		$resolved = self::resolve( $page, $raw );
		if ( '' === $resolved || ! self::preview_file( $job_id, $resolved ) ) {
			return $raw;
		}
		if ( 'href' === $attr && preg_match( '~\.html?$~i', $resolved ) ) {
			return '#';
		}
		return self::preview_url( $job_id, $resolved );
	}

	/**
	 * Rewrite CSS url() and @import references for preview.
	 *
	 * @param string $job_id Job ID.
	 * @param string $page   Stylesheet or page path.
	 * @param string $css    Raw CSS.
	 * @return string
	 */
	public static function rewrite_css( $job_id, $page, $css ) {
		$css = (string) $css;
		if ( '' === $css ) {
			return '';
		}

		$css = preg_replace_callback(
			'~url\(\s*([\'"]?)([^\'")]+)\1\s*\)~i',
			function ( $m ) use ( $job_id, $page ) {
				$url = self::preview_attribute( $job_id, $page, $m[2], 'src' );
				return 'url("' . $url . '")';
			},
			$css
		);

		$css = preg_replace_callback(
			'~@import\s+([\'"])([^\'"]+)\1~i',
			function ( $m ) use ( $job_id, $page ) {
				$url = self::preview_attribute( $job_id, $page, $m[2], 'src' );
				return '@import "' . $url . '"';
			},
			$css
		);

		return (string) $css;
	}

	/**
	 * Resolve a preview path strictly inside a job output directory.
	 *
	 * @param string $job_id Job ID.
	 * @param string $path   Relative path.
	 * @return string Absolute path or empty.
	 */
	public static function preview_file( $job_id, $path ) {
		$exporter = new AOUWAL_Exporter();
		$job      = $exporter->get_job( (string) $job_id );
		if ( ! $job || AOUWAL_Exporter::PHASE_DONE !== ( isset( $job['phase'] ) ? $job['phase'] : '' ) ) {
			return '';
		}

		$root = ! empty( $job['output_dir'] ) ? realpath( (string) $job['output_dir'] ) : '';
		if ( ! $root ) {
			return '';
		}

		$path = ltrim( (string) $path, '/' );
		if ( '' === $path || false !== strpos( $path, '..' ) || false !== strpos( $path, "\0" ) ) {
			return '';
		}

		$real = realpath( $root . DIRECTORY_SEPARATOR . str_replace( '/', DIRECTORY_SEPARATOR, $path ) );
		if ( ! $real || 0 !== strpos( $real, $root . DIRECTORY_SEPARATOR ) || ! is_file( $real ) ) {
			return '';
		}

		return $real;
	}

	/**
	 * Read a local exported file.
	 *
	 * @param string $path Absolute path.
	 * @return string
	 */
	protected static function read_file( $path ) {
		$fs = AOUWAL_Writer::filesystem_instance();
		if ( ! $fs ) {
			return '';
		}
		$content = $fs->get_contents( $path );
		return false === $content ? '' : (string) $content;
	}

	/**
	 * Resolve an internal link relative to an exported page.
	 *
	 * @param string $page  Page-relative path.
	 * @param string $href  Raw href.
	 * @return string Empty for external or non-file links.
	 */
	protected static function resolve( $page, $href ) {
		$href = trim( (string) $href );
		if ( '' === $href || preg_match( '~^(?:#|data:|mailto:|tel:|javascript:|sms:)~i', $href ) ) {
			return '';
		}

		$parts = wp_parse_url( $href );
		if ( ! is_array( $parts ) ) {
			return '';
		}
		if ( ! empty( $parts['host'] ) ) {
			$home = strtolower( (string) wp_parse_url( home_url(), PHP_URL_HOST ) );
			$pub  = strtolower( (string) wp_parse_url( (string) AOUWAL_Settings::get( 'public_url', '' ), PHP_URL_HOST ) );
			if ( strtolower( (string) $parts['host'] ) !== $home && strtolower( (string) $parts['host'] ) !== $pub ) {
				return '';
			}
		}

		$path = isset( $parts['path'] ) ? rawurldecode( (string) $parts['path'] ) : '';
		if ( '' === $path ) {
			return '';
		}
		if ( '/' !== $path[0] ) {
			$dir  = dirname( $page );
			$path = ( '.' === $dir ? '' : $dir . '/' ) . $path;
		}

		// Resolve "." and ".." one segment at a time. A single preg_replace
		// pass matches "/10/.." and then "../.." in the same string, so
		// "blog/page/10/../../../sample-page/" lost one level too many and
		// paginated archive links were reported as broken.
		$trailing = '/' === substr( $path, -1 );
		$stack    = array();
		foreach ( explode( '/', $path ) as $segment ) {
			if ( '' === $segment || '.' === $segment ) {
				continue;
			}
			if ( '..' === $segment ) {
				array_pop( $stack );
				continue;
			}
			$stack[] = $segment;
		}

		$path = implode( '/', $stack );
		if ( '' === $path ) {
			return 'index.html';
		}

		return $trailing ? $path . '/' : $path;
	}
}
