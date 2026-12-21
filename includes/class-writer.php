<?php
/**
 * Output path mapping and file writing.
 *
 * @package Aouwal_Static_Export
 */

defined( 'ABSPATH' ) || exit;

/**
 * Class AOUWAL_Writer
 */
class AOUWAL_Writer {

	/**
	 * Absolute output directory for a job.
	 *
	 * @var string
	 */
	protected $output_dir;

	/**
	 * Per-request output statistics.
	 *
	 * @var array{html_in:int,html_out:int,gzip_files:int,gzip_bytes:int}
	 */
	protected $stats = array(
		'html_in'    => 0,
		'html_out'   => 0,
		'gzip_files' => 0,
		'gzip_bytes' => 0,
	);

	/**
	 * Home URL without trailing slash.
	 *
	 * @var string
	 */
	protected $home_url;

	/**
	 * Site URL without trailing slash.
	 *
	 * @var string
	 */
	protected $site_url;

	/**
	 * Home path component (e.g. "/w").
	 *
	 * @var string
	 */
	protected $home_path;

	/**
	 * Site path component (e.g. "/w").
	 *
	 * @var string
	 */
	protected $site_path;

	/**
	 * Hosts considered internal.
	 *
	 * @var string[]
	 */
	protected $hosts;

	/**
	 * Constructor.
	 *
	 * @param string $output_dir Absolute output directory.
	 */
	public function __construct( $output_dir = '' ) {
		$this->output_dir = rtrim( $output_dir, '/\\' );
		$this->home_url   = untrailingslashit( home_url() );
		$this->site_url   = untrailingslashit( site_url() );
		$this->home_path  = (string) wp_parse_url( $this->home_url, PHP_URL_PATH );
		$this->site_path  = (string) wp_parse_url( $this->site_url, PHP_URL_PATH );
		$this->home_path  = '/' === $this->home_path ? '' : untrailingslashit( $this->home_path );
		$this->site_path  = '/' === $this->site_path ? '' : untrailingslashit( $this->site_path );

		$hosts = array();
		foreach ( array( $this->home_url, $this->site_url ) as $u ) {
			$host = wp_parse_url( $u, PHP_URL_HOST );
			if ( $host ) {
				$hosts[] = strtolower( $host );
			}
		}
		$this->hosts = array_values( array_unique( $hosts ) );
	}

	/**
	 * Set the output directory.
	 *
	 * @param string $dir Directory.
	 * @return void
	 */
	public function set_output_dir( $dir ) {
		$this->output_dir = rtrim( $dir, '/\\' );
	}

	/**
	 * Absolute path for a local (output-relative) path.
	 *
	 * @param string $local Local path.
	 * @return string
	 */
	public function abs_path( $local ) {
		return $this->output_dir . '/' . ltrim( $local, '/' );
	}

	/**
	 * Whether a URL belongs to this site.
	 *
	 * @param string $url URL.
	 * @return bool
	 */
	public function is_internal_host( $url ) {
		$host = wp_parse_url( $url, PHP_URL_HOST );
		if ( ! $host ) {
			return true; // Protocol-relative / relative => internal.
		}
		return in_array( strtolower( $host ), $this->hosts, true );
	}

	/**
	 * Whether a URL is internal to the site (host + within home/site path).
	 *
	 * @param string $url URL.
	 * @return bool
	 */
	public function is_internal_url( $url ) {
		if ( ! $this->is_internal_host( $url ) ) {
			return false;
		}
		$host = wp_parse_url( $url, PHP_URL_HOST );
		if ( ! $host ) {
			return true;
		}
		$path = (string) wp_parse_url( $url, PHP_URL_PATH );
		foreach ( array( $this->home_path, $this->site_path ) as $base ) {
			if ( '' === $base ) {
				return true;
			}
			if ( $path === $base || 0 === strpos( $path, $base . '/' ) ) {
				return true;
			}
		}
		return false;
	}

	/**
	 * Strip a base path only when it ends on a path boundary.
	 *
	 * `/wp` strips from `/wp` and `/wp/about/`, but not from `/wp2/about/` or
	 * `/wp-admin/`. Shared by URL discovery, the crawler, sitemap/llms output
	 * and URL Rules so subdirectory installs behave the same everywhere.
	 *
	 * @param string $path Path or URL.
	 * @param string $base Base path or URL.
	 * @return string
	 */
	public static function strip_path_base( $path, $base ) {
		$path = (string) $path;
		$base = (string) $base;

		if ( '' === $base || '/' === $base ) {
			return $path;
		}

		$base = untrailingslashit( $base );
		if ( $path === $base ) {
			return '/';
		}
		if ( 0 === strpos( $path, $base . '/' ) ) {
			return substr( $path, strlen( $base ) );
		}

		return $path;
	}

	/**
	 * Normalize ./ and ../ segments in a URL path.
	 *
	 * @param string $path Path.
	 * @return string
	 */
	public static function normalize_path( $path ) {
		$is_abs   = ( 0 === strpos( $path, '/' ) );
		$segments = explode( '/', $path );
		$out      = array();
		foreach ( $segments as $seg ) {
			if ( '' === $seg || '.' === $seg ) {
				continue;
			}
			if ( '..' === $seg ) {
				array_pop( $out );
				continue;
			}
			$out[] = $seg;
		}
		return ( $is_abs ? '/' : '' ) . implode( '/', $out );
	}

	/**
	 * Strip the site base path from a URL path.
	 *
	 * The base is only stripped on a path boundary, so a site installed in
	 * `/w` does not swallow `/w2/` or `/wp-content/` from the same host.
	 *
	 * @param string $path URL path.
	 * @return string
	 */
	protected function strip_base( $path ) {
		foreach ( array( $this->home_path, $this->site_path ) as $base ) {
			if ( '' === $base ) {
				continue;
			}
			$stripped = self::strip_path_base( $path, $base );
			if ( $stripped !== $path ) {
				$path = $stripped;
				break;
			}
		}
		return ltrim( $path, '/' );
	}

	/**
	 * Rewrite the WordPress uploads folder in an output-relative path.
	 *
	 * Only internal asset paths that start with wp-content/uploads/ are
	 * affected, and only when the rewrite is on. The mapping is applied on the
	 * relative path (after the site base is stripped), so subdirectory installs
	 * keep working. The folder comes from AOUWAL_Settings::uploads_target(), so
	 * the file layout, the markup, _headers, _redirects and the server rules
	 * always agree.
	 *
	 * @param string $rel Output-relative path.
	 * @return string
	 */
	protected function rewrite_uploads_path( $rel ) {
		$rel = ltrim( (string) $rel, '/' );
		if ( '' === $rel ) {
			return $rel;
		}

		$target = AOUWAL_Settings::uploads_target();
		if ( '' === $target ) {
			return $rel;
		}

		$source = 'wp-content/uploads/';
		if ( 0 === strpos( $rel, $source ) ) {
			$rel = $target . '/' . substr( $rel, strlen( $source ) );
		} elseif ( 'wp-content/uploads' === $rel ) {
			$rel = $target;
		}

		return $rel;
	}
	/**
	 * Map a URL to an output-relative local path.
	 *
	 * @param string $url  Absolute URL.
	 * @param string $type "page" or "asset".
	 * @return string
	 */
	public function url_to_local_path( $url, $type = 'page' ) {
		$parts = wp_parse_url( $url );
		$path  = isset( $parts['path'] ) ? (string) $parts['path'] : '/';
		$query = isset( $parts['query'] ) ? (string) $parts['query'] : '';
		$path  = rawurldecode( $path );

		$internal = $this->is_internal_host( $url );

		if ( 'asset' === $type ) {
			$rel = $this->strip_base( $path );
			$rel = $this->rewrite_uploads_path( $rel );
			if ( ! $internal ) {
				$host = isset( $parts['host'] ) ? strtolower( $parts['host'] ) : 'external';
				if ( ! empty( $parts['port'] ) ) {
					$host .= '_' . $parts['port'];
				}
				$dir  = dirname( ltrim( $rel, '/' ) );
				$dir  = ( '.' === $dir || '/' === $dir || '\\' === $dir ) ? '' : trim( $dir, '/' ) . '/';
				$file = class_exists( 'AOUWAL_External_Assets' ) ? AOUWAL_External_Assets::filename( $url ) : basename( $rel );
				$rel  = 'assets/' . $host . '/' . $dir . $file;
			} elseif ( '' === $rel ) {
				$rel = 'assets/' . md5( $url );
			}
			return $this->clean_path( $rel );
		}

		// Page.
		$rel = $this->strip_base( $path );
		$rel = $this->rewrite_uploads_path( $rel );

		if ( '' === $rel ) {
			if ( '' !== $query ) {
				return '_q/' . md5( $url ) . '.html';
			}
			return 'index.html';
		}

		if ( $this->looks_like_feed( $rel, $query ) ) {
			$rel = rtrim( $rel, '/' );
			if ( 0 === strpos( $query, 'feed=' ) ) {
				$fmt = sanitize_file_name( substr( $query, 5 ) );
				return $this->clean_path( $rel . '/feed-' . $fmt . '.xml' );
			}
			return $this->clean_path( $rel . '/index.xml' );
		}

		// A trailing slash always means a directory, even when the slug
		// contains a dot (e.g. /v1.2/ must not become a file named "v1.2").
		if ( '/' === substr( $rel, -1 ) ) {
			return $this->clean_path( rtrim( $rel, '/' ) . '/index.html' );
		}

		$ext  = strtolower( (string) pathinfo( $rel, PATHINFO_EXTENSION ) );
		$name = (string) pathinfo( $rel, PATHINFO_FILENAME );
		$dir  = dirname( $rel );
		$pre  = ( '.' === $dir || '' === $dir ) ? '' : $dir . '/';

		if ( in_array( $ext, array( 'html', 'htm' ), true ) ) {
			// Permalinks that already end in .html: keep the flat file name.
			return $this->clean_path( $rel );
		}

		if ( 'php' === $ext ) {
			// A .php endpoint cannot run on a static host. Keep the file name
			// but serve it as .html so /index.php becomes index.html.
			return $this->clean_path( $pre . $name . '.html' );
		}

		if ( '' !== $ext && in_array( $ext, $this->file_extensions(), true ) ) {
			// A real file (PDF, XML, image, ...) rather than a page URL.
			return $this->clean_path( $rel );
		}

		return $this->clean_path( $rel . '/index.html' );
	}

	/**
	 * Extensions that identify a real file rather than a page URL.
	 *
	 * Anything not listed here is treated as a page slug and written as
	 * `<slug>/index.html`, so dotted slugs such as "/v1.2" still resolve.
	 *
	 * @return string[]
	 */
	protected function file_extensions() {
		return array(
			// Documents and data.
			'pdf',
			'txt',
			'csv',
			'xml',
			'json',
			'rss',
			'atom',
			'zip',
			'gz',
			'tar',
			'doc',
			'docx',
			'xls',
			'xlsx',
			'ppt',
			'pptx',
			'odt',
			'ods',
			'rtf',
			// Front-end assets.
			'css',
			'js',
			'mjs',
			'map',
			'wasm',
			'png',
			'jpg',
			'jpeg',
			'gif',
			'svg',
			'webp',
			'avif',
			'ico',
			'bmp',
			'tif',
			'tiff',
			'mp3',
			'm4a',
			'wav',
			'ogg',
			'flac',
			'mp4',
			'm4v',
			'mov',
			'webm',
			'ogv',
			'avi',
			'woff',
			'woff2',
			'ttf',
			'otf',
			'eot',
		);
	}

	/**
	 * Whether a path looks like a feed endpoint.
	 *
	 * @param string $path  URL path.
	 * @param string $query Query string.
	 * @return bool
	 */
	protected function looks_like_feed( $path, $query ) {
		if ( preg_match( '#(^|/)feed/?$#', $path ) ) {
			return true;
		}
		if ( preg_match( '#(^|/)rss/?$#', $path ) ) {
			return true;
		}
		if ( '' !== $query && preg_match( '/(^|&)feed=/', $query ) ) {
			return true;
		}
		return false;
	}

	/**
	 * Normalize a path (collapse slashes, resolve dots).
	 *
	 * @param string $path Path.
	 * @return string
	 */
	protected function clean_path( $path ) {
		$path     = str_replace( '\\', '/', $path );
		$path     = preg_replace( '#/+#', '/', $path );
		$segments = explode( '/', (string) $path );
		$out      = array();
		foreach ( $segments as $seg ) {
			if ( '' === $seg || '.' === $seg ) {
				continue;
			}
			if ( '..' === $seg ) {
				array_pop( $out );
				continue;
			}
			$seg   = preg_replace( '/[\x00-\x1F\x7F]/', '', $seg );
			$out[] = $seg;
		}
		return implode( '/', $out );
	}

	/**
	 * Build a relative href from one local path to another.
	 *
	 * @param string $from_local Local path of the current document.
	 * @param string $to_local   Local path of the target.
	 * @param bool   $to_dir     Whether the target is a directory index.
	 * @return string
	 */
	public function relative_href( $from_local, $to_local, $to_dir = false ) {
		$from_dir = dirname( $from_local );
		if ( '.' === $from_dir ) {
			$from_dir = '';
		}
		$from_parts = array_values( array_filter( explode( '/', str_replace( '\\', '/', $from_dir ) ), 'strlen' ) );
		$to_parts   = array_values( array_filter( explode( '/', str_replace( '\\', '/', $to_local ) ), 'strlen' ) );

		if ( $to_dir && count( $to_parts ) > 0 && 'index.html' === end( $to_parts ) ) {
			array_pop( $to_parts );
		}

		$common = 0;
		$max    = min( count( $from_parts ), count( $to_parts ) );
		while ( $common < $max && $from_parts[ $common ] === $to_parts[ $common ] ) {
			++$common;
		}

		$up  = count( $from_parts ) - $common;
		$rel = str_repeat( '../', $up ) . implode( '/', array_slice( $to_parts, $common ) );

		if ( '' === $rel ) {
			$rel = './';
		} elseif ( $to_dir ) {
			$rel = rtrim( $rel, '/' ) . '/';
		}

		return $rel;
	}

	/**
	 * Build an href for the configured URL style.
	 *
	 * @param string $from_local Local path of current document.
	 * @param string $to_local   Target local path.
	 * @param bool   $to_dir     Whether target is a directory index.
	 * @return string
	 */
	public function href( $from_local, $to_local, $to_dir = false ) {
		if ( 'root' === AOUWAL_Settings::get( 'url_style', 'relative' ) ) {
			$target = $to_local;
			if ( $to_dir && 'index.html' === basename( $target ) ) {
				$target = dirname( $target );
				$target = ( '.' === $target || '' === $target ) ? '' : $target;
			}
			if ( '' === $target || 'index.html' === $target ) {
				return '/';
			}
			return '/' . ltrim( $target, '/' );
		}
		return $this->relative_href( $from_local, $to_local, $to_dir );
	}

	/**
	 * Ensure the directory for a local path exists.
	 *
	 * @param string $local Local path.
	 * @return void
	 */
	public function ensure_dir_for( $local ) {
		$abs = $this->abs_path( $local );
		$dir = dirname( $abs );
		if ( ! is_dir( $dir ) ) {
			wp_mkdir_p( $dir );
		}
	}

	/**
	 * Whether gzip sidecars can be written on this server.
	 *
	 * @return bool
	 */
	public static function gzip_available() {
		$available = function_exists( 'gzencode' ) && extension_loaded( 'zlib' );

		/**
		 * Filters whether pre-compressed .gz sidecars are available.
		 *
		 * @param bool $available Whether zlib is available.
		 */
		return (bool) apply_filters( 'aouwal_gzip_available', $available );
	}

	/**
	 * Reset per-request statistics.
	 *
	 * @return void
	 */
	public function reset_stats() {
		$this->stats = array(
			'html_in'    => 0,
			'html_out'   => 0,
			'gzip_files' => 0,
			'gzip_bytes' => 0,
		);
	}

	/**
	 * Per-request statistics.
	 *
	 * @return array{html_in:int,html_out:int,gzip_files:int,gzip_bytes:int}
	 */
	public function get_stats() {
		return $this->stats;
	}

	/**
	 * Whether a local path is HTML.
	 *
	 * @param string $local Local path.
	 * @return bool
	 */
	protected function is_html_path( $local ) {
		return (bool) preg_match( '/\.html?$/i', (string) $local );
	}

	/**
	 * Whether a local path should get a .gz sidecar.
	 *
	 * @param string $local Local path.
	 * @return bool
	 */
	protected function is_gzip_extension( $local ) {
		return (bool) preg_match( '/\.(?:html?|css|js|mjs|json|svg|xml)$/i', (string) $local );
	}

	/**
	 * Write string contents to a local path.
	 *
	 * Export output lives only inside the job directory under
	 * wp_upload_dir() . '/aouwal-static-site-export', and is written
	 * exclusively via WP_Filesystem. Paths escaping the output directory
	 * are refused.
	 *
	 * When enabled, HTML is minified here (the single place every page and
	 * asset is written), and a .gz sidecar is added for text assets.
	 *
	 * @param string $local    Local path.
	 * @param string $contents Contents.
	 * @return bool
	 */
	public function write( $local, $contents ) {
		$abs = $this->abs_path( $local );
		if ( ! $this->is_within_output_dir( $abs ) ) {
			return false;
		}
		$this->ensure_dir_for( $local );

		$fs = $this->filesystem();
		if ( ! $fs ) {
			return false;
		}

		$contents = (string) $contents;

		if ( AOUWAL_Settings::get( 'minify_html' ) && $this->is_html_path( $local ) ) {
			$before                   = strlen( $contents );
			$contents                 = AOUWAL_Minifier::html( $contents );
			$this->stats['html_in']  += $before;
			$this->stats['html_out'] += strlen( $contents );
		}

		if ( ! $fs->put_contents( $abs, $contents, FS_CHMOD_FILE ) ) {
			return false;
		}

		if ( AOUWAL_Settings::get( 'gzip_static' ) && self::gzip_available() && $this->is_gzip_extension( $local ) ) {
			$compressed = gzencode( $contents, 9 );
			if ( ! is_string( $compressed ) || '' === $compressed ) {
				return false;
			}
			if ( ! $fs->put_contents( $abs . '.gz', $compressed, FS_CHMOD_FILE ) ) {
				return false;
			}
			++$this->stats['gzip_files'];
			$this->stats['gzip_bytes'] += strlen( $compressed );
		}

		return true;
	}

	/**
	 * Whether an absolute path stays inside the output directory.
	 *
	 * @param string $abs Absolute path.
	 * @return bool
	 */
	protected function is_within_output_dir( $abs ) {
		$base = rtrim( str_replace( '\\', '/', (string) $this->output_dir ), '/' );
		$path = str_replace( '\\', '/', (string) $abs );
		if ( '' === $base ) {
			return false;
		}
		if ( $path !== $base && 0 !== strpos( $path, $base . '/' ) ) {
			return false;
		}

		// A prefix match alone accepts "base/../outside". Reject traversal and
		// control characters in the part below the output directory.
		$relative = $path === $base ? '' : substr( $path, strlen( $base ) + 1 );
		if ( preg_match( '~(^|/)\.\.(/|$)~', $relative ) ) {
			return false;
		}
		if ( preg_match( '/[\x00-\x1F\x7F]/', $relative ) ) {
			return false;
		}

		// A symlink inside the output directory can point anywhere. Resolve the
		// nearest existing segment and require the real target to stay under
		// the real output root, so write() and delete_local() cannot be
		// redirected outside the export.
		$real_base = realpath( $this->output_dir );
		if ( false === $real_base ) {
			// The root does not exist yet, so it cannot contain a symlink.
			return true;
		}

		$probe = $abs;
		$guard = 0;
		while ( ! file_exists( $probe ) && ! is_link( $probe ) && dirname( $probe ) !== $probe && $guard < 64 ) {
			$probe = dirname( $probe );
			++$guard;
		}

		$real_probe = realpath( $probe );
		if ( false === $real_probe ) {
			return false;
		}

		$real_base  = rtrim( str_replace( '\\', '/', $real_base ), '/' );
		$real_probe = str_replace( '\\', '/', $real_probe );

		return $real_probe === $real_base || 0 === strpos( $real_probe, $real_base . '/' );
	}

	/**
	 * Get an initialized WP_Filesystem instance, if available.
	 *
	 * @return WP_Filesystem_Base|null
	 */
	protected function filesystem() {
		return self::filesystem_instance();
	}

	/**
	 * Get an initialized WP_Filesystem instance for any caller.
	 *
	 * Shared with AOUWAL_Zip so the ZIP writer can delete and replace files
	 * through the same abstraction instead of raw filesystem calls.
	 *
	 * @return WP_Filesystem_Base|null
	 */
	public static function filesystem_instance() {
		global $wp_filesystem;
		if ( $wp_filesystem instanceof WP_Filesystem_Base ) {
			return $wp_filesystem;
		}
		if ( ! function_exists( 'WP_Filesystem' ) ) {
			require_once ABSPATH . 'wp-admin/includes/file.php';
		}
		if ( function_exists( 'WP_Filesystem' ) && WP_Filesystem() ) {
			global $wp_filesystem;
			if ( $wp_filesystem instanceof WP_Filesystem_Base ) {
				return $wp_filesystem;
			}
		}
		return null;
	}

	/**
	 * Whether a local file already exists.
	 *
	 * @param string $local Local path.
	 * @return bool
	 */
	public function exists( $local ) {
		return file_exists( $this->abs_path( $local ) );
	}

	/**
	 * Copy a whole directory tree into the output directory.
	 *
	 * Used by a changed-only export to start from the previous export instead
	 * of an empty directory, so unchanged files are already in place. Every
	 * path is handled by WP_Filesystem, like every other file operation.
	 *
	 * @param string $source      Absolute source directory.
	 * @param string $destination Absolute destination directory.
	 * @return bool True when every entry was copied.
	 */
	public function copy_dir( $source, $destination ) {
		$source      = rtrim( str_replace( '\\', '/', (string) $source ), '/' );
		$destination = rtrim( str_replace( '\\', '/', (string) $destination ), '/' );

		if ( '' === $source || '' === $destination || $source === $destination ) {
			return false;
		}
		if ( ! is_dir( $source ) ) {
			return false;
		}
		if ( ! $this->is_within_output_dir( $destination ) ) {
			return false;
		}

		$fs = $this->filesystem();
		if ( ! $fs ) {
			return false;
		}

		if ( ! is_dir( $destination ) && ! wp_mkdir_p( $destination ) ) {
			return false;
		}

		return $this->copy_tree( $fs, $source, $destination );
	}

	/**
	 * Recursive helper for copy_dir().
	 *
	 * @param WP_Filesystem_Base $fs   Filesystem.
	 * @param string             $from Absolute source directory.
	 * @param string             $to   Absolute destination directory.
	 * @return bool
	 */
	protected function copy_tree( $fs, $from, $to ) {
		$entries = $fs->dirlist( $from, false );
		if ( ! is_array( $entries ) ) {
			return false;
		}

		$ok = true;
		foreach ( $entries as $name => $info ) {
			$name = (string) $name;
			if ( '' === $name || '.' === $name || '..' === $name ) {
				continue;
			}

			$src = trailingslashit( $from ) . $name;
			$dst = trailingslashit( $to ) . $name;

			if ( isset( $info['type'] ) && 'd' === $info['type'] ) {
				if ( ! is_dir( $dst ) && ! wp_mkdir_p( $dst ) ) {
					$ok = false;
					continue;
				}
				$ok = $this->copy_tree( $fs, $src, $dst ) && $ok;
				continue;
			}

			if ( ! is_dir( dirname( $dst ) ) && ! wp_mkdir_p( dirname( $dst ) ) ) {
				$ok = false;
				continue;
			}
			$ok = (bool) $fs->copy( $src, $dst, true ) && $ok;
		}

		return $ok;
	}

	/**
	 * Delete one output-relative file.
	 *
	 * Refuses any path outside the output directory, so an orphan cleanup can
	 * never remove a file the export did not create.
	 *
	 * @param string $local Local path.
	 * @return bool
	 */
	public function delete_local( $local ) {
		$abs = $this->abs_path( $local );
		if ( ! $this->is_within_output_dir( $abs ) || '' === (string) $local ) {
			return false;
		}

		$fs = $this->filesystem();
		if ( ! $fs ) {
			return false;
		}

		$deleted = false;
		if ( $fs->exists( $abs ) && $fs->delete( $abs ) ) {
			$deleted = true;
		}
		if ( $fs->exists( $abs . '.gz' ) && $fs->delete( $abs . '.gz' ) ) {
			$deleted = true;
		}

		return $deleted;
	}
}
