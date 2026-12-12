<?php
/**
 * Optional Pagefind integration.
 *
 * Pagefind is a separate static search indexer. The plugin never bundles it:
 * when an administrator enables the option and the binary is installed, the
 * exporter runs it against the finished export so the generated bundle lives
 * in the site folder and works without PHP.
 *
 * @package Aouwal_Static_Site_Export
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Run the Pagefind binary against an export.
 */
class AOUWAL_Pagefind {

	/**
	 * Binary name used when the setting is empty.
	 */
	const DEFAULT_BINARY = 'pagefind';

	/**
	 * Lower bound for the index build time limit, in seconds.
	 */
	const MIN_SECONDS = 10;

	/**
	 * Upper bound for the index build time limit, in seconds.
	 */
	const MAX_SECONDS = 600;

	/**
	 * Whether Pagefind is the selected search engine.
	 *
	 * @return bool
	 */
	public static function enabled() {
		return 'pagefind' === AOUWAL_Settings::search_engine();
	}

	/**
	 * Configured binary name or absolute path.
	 *
	 * @return string
	 */
	public static function binary() {
		$binary = trim( (string) AOUWAL_Settings::get( 'pagefind_binary', self::DEFAULT_BINARY ) );
		return '' === $binary ? self::DEFAULT_BINARY : $binary;
	}

	/**
	 * Seconds the index build may run before it is stopped.
	 *
	 * @return int
	 */
	public static function time_limit() {
		$value = (int) AOUWAL_Settings::get( 'pagefind_max_seconds', 120 );
		return max( self::MIN_SECONDS, min( self::MAX_SECONDS, $value ) );
	}

	/**
	 * Whether the configured binary can be executed.
	 *
	 * A binary on disk is not enough: the host may disable proc_open() and the
	 * other process functions. Without this check the build would call a
	 * removed function and fatal instead of skipping Pagefind.
	 *
	 * @return bool
	 */
	public static function available() {
		if ( ! self::process_available() ) {
			return false;
		}

		$binary = self::binary();

		if ( self::is_absolute( $binary ) ) {
			return is_file( $binary ) && self::is_executable( $binary );
		}

		return '' !== self::locate( $binary );
	}

	/**
	 * Whether a file can be run as a program on this platform.
	 *
	 * PHP's is_executable() returns false for .bat and .cmd on Windows, so a
	 * wrapper script would be reported as missing. Match the extension list
	 * used by locate() instead.
	 *
	 * @param string $file File path.
	 * @return bool
	 */
	protected static function is_executable( $file ) {
		if ( '\\' !== DIRECTORY_SEPARATOR ) {
			return is_executable( $file );
		}

		$ext = strtolower( (string) pathinfo( $file, PATHINFO_EXTENSION ) );
		return is_file( $file ) && in_array( $ext, array( 'exe', 'com', 'bat', 'cmd' ), true );
	}

	/**
	 * Whether PHP exposes the process functions Pagefind needs.
	 *
	 * @return bool
	 */
	protected static function process_available() {
		foreach ( array( 'proc_open', 'proc_get_status', 'proc_terminate', 'proc_close' ) as $function ) {
			if ( ! function_exists( $function ) ) {
				return false;
			}
		}
		return true;
	}

	/**
	 * Build the Pagefind bundle inside an export folder.
	 *
	 * A missing binary or a failed build is reported and never fails the
	 * export: the pages stay usable and the log explains what to install.
	 *
	 * @param string $output_dir Export folder.
	 * @return array{ok:bool,message:string,files:int,timed_out:bool}
	 */
	public static function build( $output_dir ) {
		$site   = untrailingslashit( (string) $output_dir );
		$bundle = $site . '/pagefind';
		$fail   = static function ( $message ) {
			return array(
				'ok'        => false,
				'message'   => $message,
				'files'     => 0,
				'timed_out' => false,
			);
		};

		if ( ! self::process_available() ) {
			return $fail( __( 'Pagefind is enabled, but PHP process functions are disabled on this server. The export finished without a search index.', 'aouwal-static-site-export' ) );
		}

		if ( ! self::available() ) {
			return $fail(
				sprintf(
					/* translators: %s: Pagefind binary name or path. */
					__( 'Pagefind is enabled, but the binary "%s" was not found. Install it on the server or set an absolute path in Settings > Cleanup & output. The export finished without a search index.', 'aouwal-static-site-export' ),
					self::binary()
				)
			);
		}

		if ( ! is_dir( $site ) || ! is_readable( $site ) ) {
			return $fail( __( 'Pagefind could not read the export folder. The export finished without a search index.', 'aouwal-static-site-export' ) );
		}

		// Build in a temporary site so a failed rebuild keeps the previous
		// working pagefind/ bundle and the HTML that references it.
		$temp = untrailingslashit( dirname( $site ) ) . '/.aouwal-pf-' . strtolower( wp_generate_password( 12, false, false ) );
		if ( ! wp_mkdir_p( $temp ) ) {
			return $fail( __( 'Pagefind could not create a temporary build folder. The export finished without a new search index.', 'aouwal-static-site-export' ) );
		}

		$copied = self::copy_html( $site, $temp );
		if ( $copied < 1 ) {
			self::delete_dir( $temp );
			return $fail( __( 'Pagefind found no HTML pages to index. The export finished without a new search index.', 'aouwal-static-site-export' ) );
		}

		$command = self::command( $temp );

		$descriptors = array(
			0 => array( 'pipe', 'r' ),
			1 => array( 'pipe', 'w' ),
			2 => array( 'pipe', 'w' ),
		);

		try {
			// phpcs:ignore Generic.PHP.ForbiddenFunctions.Found,WordPress.PHP.DiscouragedPHPFunctions.system_calls_proc_open -- Pagefind is a separate opt-in binary and there is no other way to run it. The command is escaped and the binary path is an administrator setting.
			$process = proc_open( $command, $descriptors, $pipes, $temp );
		} catch ( \Throwable $e ) {
			$process = false;
		}
		if ( ! is_resource( $process ) ) {
			self::delete_dir( $temp );
			return $fail( __( 'Pagefind could not be started. Check that the binary is executable by the web server user.', 'aouwal-static-site-export' ) );
		}

		// phpcs:ignore WordPress.WP.AlternativeFunctions.file_system_operations_fclose -- Process pipes, not files.
		fclose( $pipes[0] );
		stream_set_blocking( $pipes[1], false );
		stream_set_blocking( $pipes[2], false );

		$deadline  = time() + self::time_limit();
		$output    = '';
		$timed_out = false;
		$exit      = null;

		while ( true ) {
			$status  = proc_get_status( $process );
			$output .= (string) stream_get_contents( $pipes[1] );
			$output .= (string) stream_get_contents( $pipes[2] );

			if ( empty( $status['running'] ) ) {
				$exit = (int) $status['exitcode'];
				break;
			}

			if ( time() >= $deadline ) {
				$timed_out = true;
				proc_terminate( $process, 9 );
				break;
			}

			usleep( 100000 );
		}

		// phpcs:ignore WordPress.WP.AlternativeFunctions.file_system_operations_fclose -- Process pipes, not files.
		fclose( $pipes[1] );
		// phpcs:ignore WordPress.WP.AlternativeFunctions.file_system_operations_fclose -- Process pipes, not files.
		fclose( $pipes[2] );
		proc_close( $process );

		$new_bundle = $temp . '/pagefind';
		$files      = self::count_files( $new_bundle );

		if ( $timed_out ) {
			self::delete_dir( $temp );
			return array(
				'ok'        => false,
				'message'   => sprintf(
					/* translators: %d: number of seconds. */
					__( 'Pagefind did not finish within %d seconds and was stopped. The previous search index, if any, was kept; raise the time limit or index fewer pages.', 'aouwal-static-site-export' ),
					self::time_limit()
				),
				'files'     => 0,
				'timed_out' => true,
			);
		}

		if ( 0 !== $exit || 0 === $files ) {
			$detail = trim( wp_strip_all_tags( (string) $output ) );
			if ( strlen( $detail ) > 300 ) {
				$detail = substr( $detail, -300 );
			}
			self::delete_dir( $temp );
			return array(
				'ok'        => false,
				'message'   => sprintf(
					/* translators: 1: exit code, 2: Pagefind output. */
					__( 'Pagefind exited with code %1$d and wrote no usable index. The previous search index, if any, was kept. %2$s', 'aouwal-static-site-export' ),
					(int) $exit,
					$detail
				),
				'files'     => 0,
				'timed_out' => false,
			);
		}

		if ( ! self::replace_bundle( $new_bundle, $bundle ) ) {
			self::delete_dir( $temp );
			return $fail( __( 'Pagefind built an index but it could not replace the previous pagefind folder. The previous search index, if any, was kept.', 'aouwal-static-site-export' ) );
		}

		self::delete_dir( $temp );

		return array(
			'ok'        => true,
			'message'   => sprintf(
				/* translators: %d: number of files in the Pagefind bundle. */
				__( 'Pagefind indexed the export and wrote %d files to pagefind/.', 'aouwal-static-site-export' ),
				$files
			),
			'files'     => $files,
			'timed_out' => false,
		);
	}

	/**
	 * Copy the exported HTML files into a temporary site.
	 *
	 * Pagefind only reads HTML through its html glob, so the temporary site
	 * does not need the assets. This keeps the previous bundle in place until
	 * the new one is complete.
	 *
	 * @param string $source Export folder.
	 * @param string $dest   Temporary folder.
	 * @return int Number of copied files, or 0 on failure.
	 */
	protected static function copy_html( $source, $dest ) {
		$fs = AOUWAL_Writer::filesystem_instance();
		if ( ! $fs ) {
			return 0;
		}

		$copied = 0;
		foreach ( self::html_files( $source ) as $relative ) {
			$target = $dest . '/' . $relative;
			wp_mkdir_p( dirname( $target ) );
			if ( ! $fs->copy( $source . '/' . $relative, $target, true ) ) {
				return 0;
			}
			++$copied;
		}

		return $copied;
	}

	/**
	 * Swap a finished bundle into place, keeping the old one on failure.
	 *
	 * @param string $new_bundle Built bundle.
	 * @param string $bundle     Live bundle path.
	 * @return bool True when the new bundle is live.
	 */
	protected static function replace_bundle( $new_bundle, $bundle ) {
		if ( ! is_dir( $new_bundle ) ) {
			return false;
		}

		$fs = AOUWAL_Writer::filesystem_instance();
		if ( ! $fs ) {
			return false;
		}

		$backup = $bundle . '.old-' . strtolower( wp_generate_password( 8, false, false ) );
		$had    = is_dir( $bundle );

		if ( $had && ! $fs->move( $bundle, $backup, true ) ) {
			return false;
		}

		if ( ! $fs->move( $new_bundle, $bundle, true ) ) {
			if ( $had ) {
				$fs->move( $backup, $bundle, true );
			}
			return false;
		}

		if ( $had ) {
			self::delete_dir( $backup );
		}

		return true;
	}

	/**
	 * Escaped command line for the current export folder.
	 *
	 * @param string $site Export folder.
	 * @return string
	 */
	protected static function command( $site ) {
		$parts = array(
			escapeshellarg( self::binary() ),
			'--site',
			escapeshellarg( $site ),
			'--output-subdir',
			'pagefind',
			'--glob',
			escapeshellarg( '**/*.html' ),
			'--quiet',
		);

		return implode( ' ', $parts );
	}

	/**
	 * Whether a path is absolute on this platform.
	 *
	 * @param string $path Path.
	 * @return bool
	 */
	protected static function is_absolute( $path ) {
		if ( '' === $path ) {
			return false;
		}
		if ( '/' === $path[0] || '\\' === $path[0] ) {
			return true;
		}
		return (bool) preg_match( '/^[A-Za-z]:[\\\\\/]/', $path );
	}

	/**
	 * Resolve a binary name against PATH.
	 *
	 * @param string $name Binary name.
	 * @return string Absolute path, or an empty string.
	 */
	protected static function locate( $name ) {
		$path = (string) getenv( 'PATH' );
		if ( '' === $path ) {
			return '';
		}

		$extensions = ( '\\' === DIRECTORY_SEPARATOR ) ? array( '', '.exe', '.bat', '.cmd' ) : array( '' );
		foreach ( explode( PATH_SEPARATOR, $path ) as $dir ) {
			$dir = rtrim( $dir, '/\\' );
			if ( '' === $dir ) {
				continue;
			}
			foreach ( $extensions as $extension ) {
				$file = $dir . DIRECTORY_SEPARATOR . $name . $extension;
				if ( is_file( $file ) && self::is_executable( $file ) ) {
					return $file;
				}
			}
		}

		return '';
	}

	/**
	 * JavaScript that starts the Pagefind UI on every widget.
	 *
	 * Kept in one place so the HTML processor and the out-of-band CLI build
	 * inject the same bootstrap code.
	 *
	 * @return string
	 */
	public static function init_script() {
		return "(function(){function start(){if(!window.PagefindUI){return;}var boxes=document.querySelectorAll('[data-aouwal-pagefind]');for(var i=0;i<boxes.length;i++){new window.PagefindUI({element:boxes[i],showSubResults:true,showImages:false});}}if(document.readyState==='loading'){document.addEventListener('DOMContentLoaded',start);}else{start();}})();";
	}

	/**
	 * Remove the injected Pagefind markup from an export.
	 *
	 * Called when the index build fails after the pages were already written
	 * with the widget and asset tags. Without this the export would reference
	 * a pagefind/ bundle that does not exist.
	 *
	 * @param string $output_dir Export folder.
	 * @return int Number of rewritten files.
	 */
	public static function strip_references( $output_dir ) {
		$root = untrailingslashit( (string) $output_dir );
		if ( '' === $root || ! is_dir( $root ) ) {
			return 0;
		}

		$fs = AOUWAL_Writer::filesystem_instance();
		if ( ! $fs ) {
			return 0;
		}

		$writer   = new AOUWAL_Writer( $root );
		$patterns = array(
			'~<div[^>]*data-aouwal-pagefind[^>]*>\s*</div>~i',
			'~<link[^>]*data-aouwal-pagefind-assets[^>]*>~i',
			'~<script[^>]*data-aouwal-pagefind-assets[^>]*>.*?</script>~is',
		);
		$count    = 0;

		foreach ( self::html_files( $root ) as $relative ) {
			$path = $root . '/' . $relative;
			$html = $fs->get_contents( $path );
			if ( ! is_string( $html ) || '' === $html ) {
				continue;
			}
			$clean = preg_replace( $patterns, '', $html );
			if ( ! is_string( $clean ) || $clean === $html ) {
				continue;
			}
			if ( $writer->write( $relative, $clean ) ) {
				++$count;
			}
		}

		return $count;
	}

	/**
	 * Add the Pagefind UI to an export that was written without it.
	 *
	 * Used by `wp aouwal-static-export pagefind` when the export ran on a host
	 * where the binary was missing. Pages that already carry the widget are
	 * left alone, so the command is idempotent.
	 *
	 * @param string $output_dir Export folder.
	 * @return int Number of rewritten files.
	 */
	public static function inject( $output_dir ) {
		$root = untrailingslashit( (string) $output_dir );
		if ( '' === $root || ! is_file( $root . '/pagefind/pagefind-ui.js' ) ) {
			return 0;
		}

		$fs = AOUWAL_Writer::filesystem_instance();
		if ( ! $fs ) {
			return 0;
		}

		$writer = new AOUWAL_Writer( $root );
		$count  = 0;

		foreach ( self::html_files( $root ) as $relative ) {
			$path = $root . '/' . $relative;
			$html = $fs->get_contents( $path );
			if ( ! is_string( $html ) || '' === $html || false !== strpos( $html, 'data-aouwal-pagefind' ) ) {
				continue;
			}

			// The writer keeps the URL style of the rest of the export and
			// escapes the attribute. esc_url() would turn a relative path
			// into http://pagefind/..., which breaks the widget.
			$css = esc_attr( $writer->href( $relative, 'pagefind/pagefind-ui.css' ) );
			$js  = esc_attr( $writer->href( $relative, 'pagefind/pagefind-ui.js' ) );

			$head_pos = stripos( $html, '</head>' );
			if ( false !== $head_pos ) {
				// phpcs:disable WordPress.WP.EnqueuedResources.NonEnqueuedStylesheet,WordPress.WP.EnqueuedResources.NonEnqueuedScript -- Static export markup for the exported site, not an admin page.
				$assets = '<link rel="stylesheet" href="' . $css . '" data-aouwal-pagefind-assets="">'
					. '<script src="' . $js . '" defer data-aouwal-pagefind-assets=""></script>'
					. '<script data-aouwal-pagefind-assets="">' . self::init_script() . '</script>';
				// phpcs:enable WordPress.WP.EnqueuedResources.NonEnqueuedStylesheet,WordPress.WP.EnqueuedResources.NonEnqueuedScript
				$html = substr( $html, 0, $head_pos ) . $assets . substr( $html, $head_pos );
			}

			$body_pos = strripos( $html, '</body>' );
			if ( false !== $body_pos ) {
				$widget = '<div class="aouwal-search aouwal-pagefind" data-aouwal-pagefind=""></div>';
				$html   = substr( $html, 0, $body_pos ) . $widget . substr( $html, $body_pos );
			}

			if ( $writer->write( $relative, $html ) ) {
				++$count;
			}
		}

		return $count;
	}

	/**
	 * Exported HTML files, relative to the export root.
	 *
	 * @param string $root Export folder.
	 * @return string[]
	 */
	protected static function html_files( $root ) {
		$files    = array();
		$iterator = new RecursiveIteratorIterator(
			new RecursiveDirectoryIterator( $root, FilesystemIterator::SKIP_DOTS )
		);

		foreach ( $iterator as $file ) {
			if ( ! $file->isFile() || 'html' !== strtolower( (string) $file->getExtension() ) ) {
				continue;
			}
			$path = wp_normalize_path( $file->getPathname() );
			$rel  = ltrim( substr( $path, strlen( untrailingslashit( $root ) ) ), '/' );
			if ( 0 === strpos( $rel, 'pagefind/' ) ) {
				continue;
			}
			$files[] = $rel;
		}

		return $files;
	}

	/**
	 * Count files below a directory.
	 *
	 * @param string $dir Directory.
	 * @return int
	 */
	protected static function count_files( $dir ) {
		if ( ! is_dir( $dir ) ) {
			return 0;
		}

		$count    = 0;
		$iterator = new RecursiveIteratorIterator(
			new RecursiveDirectoryIterator( $dir, FilesystemIterator::SKIP_DOTS )
		);
		foreach ( $iterator as $file ) {
			if ( $file->isFile() ) {
				++$count;
			}
		}

		return $count;
	}

	/**
	 * Remove an old bundle with the filesystem API.
	 *
	 * @param string $dir Directory.
	 * @return void
	 */
	protected static function delete_dir( $dir ) {
		$fs = AOUWAL_Writer::filesystem_instance();
		if ( $fs ) {
			$fs->rmdir( $dir, true );
		}
	}
}
