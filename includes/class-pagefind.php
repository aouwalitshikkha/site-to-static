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
	 * @return bool
	 */
	public static function available() {
		$binary = self::binary();

		if ( self::is_absolute( $binary ) ) {
			return is_file( $binary ) && is_executable( $binary );
		}

		return '' !== self::locate( $binary );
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
		$site = untrailingslashit( (string) $output_dir );
		$fail = static function ( $message ) {
			return array(
				'ok'        => false,
				'message'   => $message,
				'files'     => 0,
				'timed_out' => false,
			);
		};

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

		$bundle = $site . '/pagefind';
		if ( is_dir( $bundle ) ) {
			self::delete_dir( $bundle );
		}

		$command = self::command( $site );

		$descriptors = array(
			0 => array( 'pipe', 'r' ),
			1 => array( 'pipe', 'w' ),
			2 => array( 'pipe', 'w' ),
		);

		// phpcs:ignore Generic.PHP.ForbiddenFunctions.Found,WordPress.PHP.DiscouragedPHPFunctions.system_calls_proc_open -- Pagefind is a separate binary and the only way to build its index. The command is escaped, the binary path is an administrator setting, the option is opt-in and nothing else can run here.
		$process = proc_open( $command, $descriptors, $pipes, $site );
		if ( ! is_resource( $process ) ) {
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

		$files = self::count_files( $bundle );

		if ( $timed_out ) {
			return array(
				'ok'        => false,
				'message'   => sprintf(
					/* translators: %d: number of seconds. */
					__( 'Pagefind did not finish within %d seconds and was stopped. The export finished without a complete search index; raise the time limit or index fewer pages.', 'aouwal-static-site-export' ),
					self::time_limit()
				),
				'files'     => $files,
				'timed_out' => true,
			);
		}

		if ( 0 !== $exit || 0 === $files ) {
			$detail = trim( wp_strip_all_tags( (string) $output ) );
			if ( strlen( $detail ) > 300 ) {
				$detail = substr( $detail, -300 );
			}
			return array(
				'ok'        => false,
				'message'   => sprintf(
					/* translators: 1: exit code, 2: Pagefind output. */
					__( 'Pagefind exited with code %1$d and wrote no usable index. %2$s', 'aouwal-static-site-export' ),
					(int) $exit,
					$detail
				),
				'files'     => $files,
				'timed_out' => false,
			);
		}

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
				if ( is_file( $file ) && is_executable( $file ) ) {
					return $file;
				}
			}
		}

		return '';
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
