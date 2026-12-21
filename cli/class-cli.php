<?php
/**
 * WP-CLI commands.
 *
 * @package Aouwal_Static_Export
 */

defined( 'ABSPATH' ) || exit;

if ( ! defined( 'WP_CLI' ) || ! WP_CLI ) {
	return;
}

/**
 * Export the site to static HTML.
 */
class AOUWAL_CLI {

	/**
	 * Whether stdout carries JSON.
	 *
	 * @var bool
	 */
	protected $json = false;

	/**
	 * Run a static export.
	 *
	 * ## OPTIONS
	 *
	 * [--batch=<n>]
	 * : Number of URLs processed per loop iteration.
	 * ---
	 * default: 10
	 * ---
	 *
	 * [--changed-only]
	 * : Reuse the last export and re-export only pages and assets that
	 * changed, overriding the saved export mode for this run.
	 *
	 * [--full]
	 * : Re-crawl every page and asset, overriding the saved export mode for
	 * this run.
	 *
	 * [--timeout=<seconds>]
	 * : Request timeout for this run, overriding the saved setting (1-120).
	 *
	 * [--delay=<milliseconds>]
	 * : Pause between crawl requests for this run, overriding the saved
	 * setting (0-3000).
	 *
	 * [--origin=<url>]
	 * : Send crawl requests to this origin for this run, overriding the saved
	 * setting. Links still use the site URL.
	 *
	 * [--format=<format>]
	 * : Output format. "table" is the default human output. "json" prints one
	 * JSON object on stdout and sends log lines to stderr. "porcelain" is an
	 * alias for "json".
	 * ---
	 * default: table
	 * ---
	 *
	 * [--output-dir=<path>]
	 * : Copy the finished site tree to this directory. The directory must be
	 * missing or empty unless --force is used.
	 *
	 * [--zip=<path>]
	 * : Copy the finished ZIP to this path. The file must not exist unless
	 * --force is used. The path must end in .zip.
	 *
	 * [--force]
	 * : Replace a non-empty --output-dir or an existing --zip file.
	 *
	 * ## EXIT STATUS
	 *
	 * 0: export completed without failed items.
	 * 1: export completed with failed items, or was cancelled.
	 * 2: could not start (lock, invalid flag or path, missing zip extension).
	 *
	 * ## EXAMPLES
	 *
	 *     wp aouwal-static-export run --timeout=90 --delay=250
	 *     wp aouwal-static-export run --changed-only
	 *     wp aouwal-static-export run --format=json --zip=/var/www/site.zip
	 *     wp aouwal-static-export run --output-dir=/var/www/static --force
	 *
	 * @param array $args       Positional args.
	 * @param array $assoc_args Associative args.
	 * @return void
	 */
	public function run( $args, $assoc_args ) {
		$format = isset( $assoc_args['format'] ) ? strtolower( (string) $assoc_args['format'] ) : 'table';
		if ( ! in_array( $format, array( 'table', 'json', 'porcelain' ), true ) ) {
			$this->fail( 'Invalid --format. Use "table", "json" or "porcelain".', 2 );
		}
		$this->json = in_array( $format, array( 'json', 'porcelain' ), true );
		$force      = ! empty( $assoc_args['force'] );

		$output_override = '';
		$zip_override    = '';

		if ( isset( $assoc_args['output-dir'] ) ) {
			$output_override = $this->validate_target( (string) $assoc_args['output-dir'], false, $force );
			if ( is_wp_error( $output_override ) ) {
				$this->fail( $output_override->get_error_message(), 2 );
			}
		}
		if ( isset( $assoc_args['zip'] ) ) {
			$zip_override = $this->validate_target( (string) $assoc_args['zip'], true, $force );
			if ( is_wp_error( $zip_override ) ) {
				$this->fail( $zip_override->get_error_message(), 2 );
			}
		}
		if ( '' !== $output_override && '' !== $zip_override && $output_override === $zip_override ) {
			$this->fail( '--output-dir and --zip must be different paths.', 2 );
		}

		$batch = isset( $assoc_args['batch'] ) ? max( 1, (int) $assoc_args['batch'] ) : 10;

		$overrides = array();
		if ( isset( $assoc_args['timeout'] ) ) {
			$overrides['request_timeout'] = min( 120, max( 1, (int) $assoc_args['timeout'] ) );
		}
		if ( isset( $assoc_args['delay'] ) ) {
			$overrides['request_delay'] = min( 3000, max( 0, (int) $assoc_args['delay'] ) );
		}
		if ( isset( $assoc_args['origin'] ) ) {
			$origin = AOUWAL_Network::sanitize_origin( (string) $assoc_args['origin'] );
			if ( '' === $origin ) {
				$this->fail( 'The --origin value is not a usable URL. Use http:// or https:// with a host, without credentials, a query string or a fragment.', 2 );
			}
			$overrides['crawl_origin'] = $origin;
		}
		if ( ! empty( $overrides ) ) {
			AOUWAL_Network::set_overrides( $overrides );
		}

		// The mode flags never write the setting, so a one-off changed-only
		// cron run cannot change what the admin screen does next time.
		$runtime = array();
		if ( isset( $assoc_args['changed-only'] ) ) {
			$runtime['export_mode'] = 'changed';
		}
		if ( isset( $assoc_args['full'] ) ) {
			$runtime['export_mode'] = 'full';
		}
		if ( ! empty( $runtime ) ) {
			AOUWAL_Settings::set_runtime( $runtime );
		}

		$exporter = new AOUWAL_Exporter();
		$start    = $exporter->start();

		if ( is_wp_error( $start ) ) {
			$this->fail( $start->get_error_message(), 2 );
		}

		$job_id = $start['job_id'];
		$job    = $exporter->get_job( $job_id );
		$mode   = ( $job && isset( $job['mode'] ) ) ? $job['mode'] : 'full';
		$reused = ( $job && ! empty( $job['reused'] ) ) ? ' from the previous export' : '';

		if ( ! empty( $start['total'] ) ) {
			$this->line(
				$start['total'] > 0
				? sprintf( 'Discovered %d URLs%s (job %s, %s export).', $start['total'], $reused, $job_id, $mode )
				: sprintf( 'Discovering URLs%s (job %s, %s export).', $reused, $job_id, $mode )
			);
		} else {
			$this->line( sprintf( 'Discovering URLs (job %s, %s export).', $job_id, $mode ) );
		}

		$outcome = $this->run_batches( $exporter, $job_id, $batch, (int) $start['total'] );

		if ( isset( $outcome['error'] ) ) {
			// The crawl already started, so a processing or packaging failure
			// is an export failure (1), not a "could not start" refusal (2).
			$this->fail( $outcome['error']->get_error_message(), 1 );
		}

		if ( ! empty( $outcome['cancelled'] ) ) {
			$job = $exporter->get_job( $job_id );
			if ( $job && ! empty( $job['notice'] ) ) {
				foreach ( (array) $job['notice'] as $notice ) {
					$this->line( $notice );
				}
			}
			$this->warning( 'Export cancelled. Partial files were removed.' );
			$this->emit_error( 'Export cancelled.', 1, $job_id );
			WP_CLI::halt( 1 );
		}

		if ( ! empty( $outcome['paused'] ) ) {
			$this->warning( sprintf( 'Export paused. Continue it with: wp aouwal-static-export resume --batch=%d', $batch ) );
			if ( $this->json ) {
				$job = $exporter->get_job( $job_id );
				fwrite( STDOUT, (string) wp_json_encode( $this->summary( $job, array( 'counts' => $outcome['counts'] ), $job['output_dir'], $job['zip_path'] ) ) . "\n" ); // phpcs:ignore WordPress.WP.AlternativeFunctions.file_system_operations_fwrite -- JSON CLI output to stdout.
			}
			WP_CLI::halt( 0 );
		}

		$final = isset( $outcome['final'] ) ? $outcome['final'] : array();
		$job   = isset( $outcome['job'] ) ? $outcome['job'] : $exporter->get_job( $job_id );

		$paths = $this->publish( $job, $output_override, $zip_override, $force );
		if ( is_wp_error( $paths ) ) {
			$this->fail( $paths->get_error_message(), 2 );
		}

		$summary = $this->summary( $job, $final, $paths['output_dir'], $paths['zip'] );

		if ( $this->json ) {
			fwrite( STDOUT, (string) wp_json_encode( $summary ) . "\n" ); // phpcs:ignore WordPress.WP.AlternativeFunctions.file_system_operations_fwrite -- JSON CLI output to stdout.
		} else {
			WP_CLI::success( sprintf( 'Export complete: %s', $paths['zip'] ) );
		}

		foreach ( (array) ( isset( $final['deploy'] ) ? $final['deploy'] : array() ) as $row ) {
			if ( ! empty( $row['ok'] ) ) {
				$this->line( $row['message'] );
			} else {
				$this->warning( $row['message'] );
			}
		}

		if ( ! empty( $final['counts']['error'] ) ) {
			foreach ( (array) $final['log'] as $notice ) {
				$this->warning( $notice );
			}
			WP_CLI::halt( 1 );
		}
	}

	/**
	 * Retry only the failed items of the newest finished export.
	 *
	 * ## OPTIONS
	 *
	 * [--batch=<n>]
	 * : Number of URLs processed per loop iteration.
	 * ---
	 * default: 10
	 * ---
	 *
	 * ## EXAMPLES
	 *
	 *     wp aouwal-static-export retry
	 *     wp aouwal-static-export retry --batch=5
	 *
	 * @param array $args       Positional args.
	 * @param array $assoc_args Associative args.
	 * @return void
	 */
	public function retry( $args, $assoc_args ) {
		$batch    = isset( $assoc_args['batch'] ) ? max( 1, (int) $assoc_args['batch'] ) : 10;
		$exporter = new AOUWAL_Exporter();
		$state    = $exporter->status();

		if ( '' === $state['job_id'] ) {
			WP_CLI::error( 'No export to retry.' );
		}

		$result = $exporter->retry_failed( $state['job_id'] );
		if ( is_wp_error( $result ) ) {
			WP_CLI::error( $result->get_error_message() );
		}

		WP_CLI::log( sprintf( 'Requeued %d failed item(s) from job %s.', (int) $result['retried'], $state['job_id'] ) );
		$this->finish_human( $exporter, $state['job_id'], $this->run_batches( $exporter, $state['job_id'], $batch, (int) $result['total'] ) );
	}

	/**
	 * Process the queue until it is empty, then package the export.
	 *
	 * @param AOUWAL_Exporter $exporter Exporter instance.
	 * @param string          $job_id   Job ID.
	 * @param int             $batch    URLs per loop iteration.
	 * @param int             $total    Total number of queued items.
	 * @return array Outcome for the caller.
	 */
	protected function run_batches( $exporter, $job_id, $batch, $total ) {
		$progress = ( $this->json || $total < 1 ) ? null : \WP_CLI\Utils\make_progress_bar( 'Exporting', max( 1, $total ) );
		$done     = 0;

		while ( true ) {
			$result = $exporter->process_batch( $job_id, $batch );
			if ( is_wp_error( $result ) ) {
				if ( $progress ) {
					$progress->finish();
				}
				return array( 'error' => $result );
			}

			if ( ! empty( $result['cancelled'] ) ) {
				if ( $progress ) {
					$progress->finish();
				}
				return array(
					'cancelled' => true,
					'job'       => $exporter->get_job( $job_id ),
				);
			}

			if ( ! empty( $result['paused'] ) ) {
				if ( $progress ) {
					$progress->finish();
				}
				return array(
					'paused' => true,
					'counts' => $result['counts'],
					'job'    => $exporter->get_job( $job_id ),
				);
			}

			$counts  = $result['counts'];
			$current = $counts['done'] + $counts['error'];
			if ( ! $progress && ! $this->json && $counts['total'] > 0 ) {
				$progress = \WP_CLI\Utils\make_progress_bar( 'Exporting', max( 1, (int) $counts['total'] ) );
			}
			if ( $progress ) {
				$progress->tick( max( 0, $current - $done ) );
			}
			$done = $current;

			if ( ! empty( $result['log'] ) ) {
				foreach ( $result['log'] as $line ) {
					$this->line( $line );
				}
			}

			if ( ! empty( $result['done'] ) ) {
				break;
			}
		}

		$final = array();
		$guard = 0;
		do {
			$final = $exporter->finalize( $job_id );
			if ( is_wp_error( $final ) ) {
				if ( $progress ) {
					$progress->finish();
				}
				return array( 'error' => $final );
			}

			// A cancel can land between the last batch and this call.
			if ( ! empty( $final['cancelled'] ) ) {
				if ( $progress ) {
					$progress->finish();
				}
				return array(
					'cancelled' => true,
					'job'       => $exporter->get_job( $job_id ),
				);
			}

			if ( ! empty( $final['paused'] ) ) {
				if ( $progress ) {
					$progress->finish();
				}
				return array(
					'paused' => true,
					'counts' => isset( $final['counts'] ) ? $final['counts'] : array(),
					'job'    => $exporter->get_job( $job_id ),
				);
			}
		} while ( empty( $final['done'] ) && ++$guard < 2000 );

		if ( empty( $final['done'] ) ) {
			if ( $progress ) {
				$progress->finish();
			}
			return array( 'error' => new WP_Error( 'aouwal_finalize_incomplete', __( 'The export could not finish packaging. Check the export log and try again.', 'aouwal-static-site-export' ) ) );
		}

		if ( $progress ) {
			$progress->finish();
		}

		return array(
			'final' => $final,
			'job'   => $exporter->get_job( $job_id ),
		);
	}

	/**
	 * Finish a human-only retry or resume run.
	 *
	 * @param AOUWAL_Exporter $exporter Exporter.
	 * @param string          $job_id   Job ID.
	 * @param array           $outcome  run_batches() result.
	 * @return void
	 */
	protected function finish_human( $exporter, $job_id, array $outcome ) {
		if ( isset( $outcome['error'] ) ) {
			WP_CLI::error( $outcome['error']->get_error_message() );
		}
		if ( ! empty( $outcome['cancelled'] ) ) {
			$job = $exporter->get_job( $job_id );
			if ( $job && ! empty( $job['notice'] ) ) {
				foreach ( (array) $job['notice'] as $line ) {
					WP_CLI::log( $line );
				}
			}
			WP_CLI::warning( 'Export cancelled. Partial files were removed.' );
			WP_CLI::halt( 1 );
		}
		if ( ! empty( $outcome['paused'] ) ) {
			WP_CLI::warning( sprintf( 'Export paused. Continue it with: wp aouwal-static-export resume --job=%s', $job_id ) );
			WP_CLI::halt( 0 );
		}

		$final = isset( $outcome['final'] ) ? $outcome['final'] : array();
		$job   = isset( $outcome['job'] ) ? $outcome['job'] : $exporter->get_job( $job_id );
		$zip   = ( $job && ! empty( $job['zip_path'] ) ) ? $job['zip_path'] : '';
		WP_CLI::success( sprintf( 'Export complete: %s', $zip ) );

		foreach ( (array) ( isset( $final['deploy'] ) ? $final['deploy'] : array() ) as $row ) {
			if ( ! empty( $row['ok'] ) ) {
				WP_CLI::log( $row['message'] );
			} else {
				WP_CLI::warning( $row['message'] );
			}
		}

		if ( ! empty( $final['counts']['error'] ) ) {
			foreach ( (array) $final['log'] as $notice ) {
				WP_CLI::warning( $notice );
			}
			WP_CLI::halt( 1 );
		}
	}

	/**
	 * Print a log line on stdout in human mode and stderr in JSON mode.
	 *
	 * @param string $message Message.
	 * @return void
	 */
	protected function line( $message ) {
		if ( $this->json ) {
			fwrite( STDERR, (string) $message . "\n" ); // phpcs:ignore WordPress.WP.AlternativeFunctions.file_system_operations_fwrite -- CLI log line; stdout is reserved for JSON.
			return;
		}
		WP_CLI::log( (string) $message );
	}

	/**
	 * Print a warning on stderr.
	 *
	 * @param string $message Message.
	 * @return void
	 */
	protected function warning( $message ) {
		if ( $this->json ) {
			fwrite( STDERR, 'Warning: ' . (string) $message . "\n" ); // phpcs:ignore WordPress.WP.AlternativeFunctions.file_system_operations_fwrite -- CLI warning; stdout is reserved for JSON.
			return;
		}
		WP_CLI::warning( (string) $message );
	}

	/**
	 * Emit a JSON error object when JSON mode is active.
	 *
	 * @param string $message Message.
	 * @param int    $code    Exit code.
	 * @param string $job_id  Optional job ID.
	 * @return void
	 */
	protected function emit_error( $message, $code, $job_id = '' ) {
		if ( ! $this->json ) {
			return;
		}
		$data = array(
			'error'  => (string) $message,
			'code'   => (int) $code,
			'job_id' => (string) $job_id,
		);
		fwrite( STDOUT, (string) wp_json_encode( $data ) . "\n" ); // phpcs:ignore WordPress.WP.AlternativeFunctions.file_system_operations_fwrite -- JSON CLI output to stdout.
	}

	/**
	 * Stop with a human error or a JSON error object.
	 *
	 * @param string $message Message.
	 * @param int    $code    Exit code.
	 * @return void
	 */
	protected function fail( $message, $code = 2 ) {
		if ( $this->json ) {
			$this->emit_error( $message, $code );
			fwrite( STDERR, 'Error: ' . (string) $message . "\n" ); // phpcs:ignore WordPress.WP.AlternativeFunctions.file_system_operations_fwrite -- CLI error; stdout is reserved for JSON.
			WP_CLI::halt( (int) $code );
		}
		fwrite( STDERR, 'Error: ' . (string) $message . "\n" ); // phpcs:ignore WordPress.WP.AlternativeFunctions.file_system_operations_fwrite -- CLI error.
		WP_CLI::halt( (int) $code );
	}

	/**
	 * Build the machine-readable summary.
	 *
	 * @param array  $job        Job data.
	 * @param array  $finalized  finalize() result.
	 * @param string $output_dir Final output directory.
	 * @param string $zip        Final ZIP path.
	 * @return array
	 */
	protected function summary( $job, array $finalized, $output_dir, $zip ) {
		$job      = is_array( $job ) ? $job : array();
		$counts   = isset( $finalized['counts'] ) ? $finalized['counts'] : array();
		$started  = isset( $job['started'] ) ? (string) $job['started'] : '';
		$end      = isset( $job['finished'] ) ? (string) $job['finished'] : '';
		$duration = 0;
		if ( '' !== $started && '' !== $end ) {
			$duration = max( 0, strtotime( $end ) - strtotime( $started ) );
		}
		if ( file_exists( $zip ) ) {
			clearstatcache( true, $zip );
		}

		return array(
			'job_id'     => isset( $job['id'] ) ? (string) $job['id'] : '',
			'mode'       => isset( $job['mode'] ) ? (string) $job['mode'] : 'full',
			'reused'     => ! empty( $job['reused'] ),
			'counts'     => $counts,
			'output_dir' => (string) $output_dir,
			'zip'        => (string) $zip,
			'bytes'      => file_exists( $zip ) ? (int) filesize( $zip ) : 0,
			'duration'   => (int) $duration,
			'started'    => $started,
			'finished'   => $end,
			'stats'      => isset( $job['stats'] ) ? (array) $job['stats'] : array(),
			'deploy'     => isset( $finalized['deploy'] ) ? (array) $finalized['deploy'] : array(),
		);
	}

	/**
	 * Copy the finished export to the requested paths.
	 *
	 * @param array  $job             Job data.
	 * @param string $output_override Destination folder, or empty.
	 * @param string $zip_override    Destination ZIP, or empty.
	 * @param bool   $force           Replace existing paths.
	 * @return array|WP_Error
	 */
	protected function publish( $job, $output_override, $zip_override, $force ) {
		$source_dir = isset( $job['output_dir'] ) ? untrailingslashit( wp_normalize_path( (string) $job['output_dir'] ) ) : '';
		$source_zip = isset( $job['zip_path'] ) ? (string) $job['zip_path'] : '';
		$out_dir    = '' !== $output_override ? $output_override : $source_dir;
		$out_zip    = '' !== $zip_override ? $zip_override : $source_zip;

		if ( '' === $source_dir || ! is_dir( $source_dir ) ) {
			return new WP_Error( 'aouwal_publish_source', __( 'The export folder is missing, so it cannot be copied to --output-dir.', 'aouwal-static-site-export' ) );
		}

		$fs = AOUWAL_Writer::filesystem_instance();
		if ( ! $fs ) {
			return new WP_Error( 'aouwal_publish_fs', __( 'Could not initialize the WordPress filesystem.', 'aouwal-static-site-export' ) );
		}

		if ( '' !== $output_override ) {
			$target = untrailingslashit( wp_normalize_path( $output_override ) );
			if ( $target === $source_dir || 0 === strpos( $target . '/', $source_dir . '/' ) || 0 === strpos( $source_dir . '/', $target . '/' ) ) {
				return new WP_Error( 'aouwal_publish_overlap', __( '--output-dir must not be inside the export folder or contain it.', 'aouwal-static-site-export' ) );
			}
			if ( $fs->exists( $target ) ) {
				if ( $force ) {
					if ( ! $fs->delete( $target, true ) ) {
						return new WP_Error( 'aouwal_publish_delete', __( 'Could not clear --output-dir.', 'aouwal-static-site-export' ) );
					}
				} else {
					$entries = $fs->dirlist( $target );
					if ( ! is_array( $entries ) || ! empty( $entries ) ) {
						return new WP_Error( 'aouwal_publish_exists', __( '--output-dir is not empty. Use --force to replace it.', 'aouwal-static-site-export' ) );
					}
				}
			}
			if ( ! wp_mkdir_p( $target ) || ! $this->copy_tree_cli( $fs, $source_dir, $target ) ) {
				return new WP_Error( 'aouwal_publish_copy', __( 'Could not copy the export to --output-dir.', 'aouwal-static-site-export' ) );
			}
			$out_dir = $target;
		}

		if ( '' !== $zip_override ) {
			$target = wp_normalize_path( $zip_override );
			if ( $fs->exists( $target ) ) {
				if ( ! $force ) {
					return new WP_Error( 'aouwal_zip_exists', __( '--zip already exists. Use --force to replace it.', 'aouwal-static-site-export' ) );
				}
				if ( ! $fs->delete( $target ) ) {
					return new WP_Error( 'aouwal_zip_delete', __( 'Could not replace the existing --zip file.', 'aouwal-static-site-export' ) );
				}
			}
			if ( ! $fs->copy( $source_zip, $target, true ) ) {
				return new WP_Error( 'aouwal_zip_copy', __( 'Could not copy the ZIP to --zip.', 'aouwal-static-site-export' ) );
			}
			$out_zip = $target;
		}

		return array(
			'output_dir' => $out_dir,
			'zip'        => $out_zip,
		);
	}

	/**
	 * Recursively copy a directory through WP_Filesystem.
	 *
	 * @param WP_Filesystem_Base $fs Filesystem.
	 * @param string             $from Source.
	 * @param string             $to   Destination.
	 * @return bool
	 */
	protected function copy_tree_cli( $fs, $from, $to ) {
		$entries = $fs->dirlist( $from );
		if ( ! is_array( $entries ) ) {
			return false;
		}

		$ok = true;
		foreach ( $entries as $name => $info ) {
			if ( '.' === $name || '..' === $name ) {
				continue;
			}
			$src = trailingslashit( $from ) . $name;
			$dst = trailingslashit( $to ) . $name;
			if ( ! empty( $info['type'] ) && 'd' === $info['type'] ) {
				if ( ! is_dir( $dst ) && ! wp_mkdir_p( $dst ) ) {
					$ok = false;
					continue;
				}
				$ok = $this->copy_tree_cli( $fs, $src, $dst ) && $ok;
				continue;
			}
			$content = $fs->get_contents( $src );
			if ( ! is_string( $content ) || ! $fs->put_contents( $dst, $content, FS_CHMOD_FILE ) ) {
				$ok = false;
			}
		}
		return $ok;
	}

	/**
	 * Validate and normalize an output target.
	 *
	 * @param string $raw    Raw flag value.
	 * @param bool   $is_zip Whether this is the ZIP target.
	 * @param bool   $force  Whether replacement is allowed.
	 * @return string|WP_Error
	 */
	protected function validate_target( $raw, $is_zip, $force ) {
		$raw = trim( (string) $raw );
		if ( '' === $raw ) {
			return new WP_Error( 'aouwal_path_empty', __( 'The path cannot be empty.', 'aouwal-static-site-export' ) );
		}

		if ( 0 === strpos( $raw, '~' ) ) {
			$home = getenv( 'HOME' );
			if ( ! $home && getenv( 'USERPROFILE' ) ) {
				$home = getenv( 'USERPROFILE' );
			}
			if ( $home ) {
				$raw = rtrim( $home, '/\\' ) . substr( $raw, 1 );
			}
		}

		$path = wp_normalize_path( $raw );
		if ( ! preg_match( '#^(/|[A-Za-z]:/)#', $path ) && ! path_is_absolute( $path ) ) {
			$cwd  = getcwd();
			$path = wp_normalize_path( ( $cwd ? $cwd : ABSPATH ) . '/' . $path );
		}
		if ( preg_match( '#(^|/)\.\.(/|$)#', $path ) ) {
			return new WP_Error( 'aouwal_path_traversal', __( 'The path cannot contain "..".', 'aouwal-static-site-export' ) );
		}

		$path      = $is_zip ? $path : untrailingslashit( $path );
		$forbidden = array(
			untrailingslashit( wp_normalize_path( ABSPATH ) ),
			untrailingslashit( wp_normalize_path( WP_CONTENT_DIR ) ),
		);
		if ( in_array( $path, $forbidden, true ) ) {
			return new WP_Error( 'aouwal_path_root', __( 'The path cannot be the WordPress root or wp-content.', 'aouwal-static-site-export' ) );
		}

		if ( $is_zip ) {
			if ( '.zip' !== strtolower( substr( $path, -4 ) ) ) {
				return new WP_Error( 'aouwal_zip_extension', __( 'The --zip path must end in .zip.', 'aouwal-static-site-export' ) );
			}
			if ( is_dir( $path ) ) {
				return new WP_Error( 'aouwal_zip_dir', __( 'The --zip path is a directory.', 'aouwal-static-site-export' ) );
			}
			if ( file_exists( $path ) && ! $force ) {
				return new WP_Error( 'aouwal_zip_exists', __( '--zip already exists. Use --force to replace it.', 'aouwal-static-site-export' ) );
			}
			$parent = dirname( $path );
			if ( ! is_dir( $parent ) && ! wp_mkdir_p( $parent ) ) {
				return new WP_Error( 'aouwal_zip_parent', __( 'The parent directory for --zip does not exist and could not be created.', 'aouwal-static-site-export' ) );
			}
			return $path;
		}

		if ( file_exists( $path ) ) {
			if ( ! is_dir( $path ) ) {
				return new WP_Error( 'aouwal_output_file', __( '--output-dir points at a file.', 'aouwal-static-site-export' ) );
			}
			$entries = scandir( $path );
			$has     = is_array( $entries ) && count( array_diff( $entries, array( '.', '..' ) ) ) > 0;
			if ( $has && ! $force ) {
				return new WP_Error( 'aouwal_output_exists', __( '--output-dir is not empty. Use --force to replace it.', 'aouwal-static-site-export' ) );
			}
		}
		return $path;
	}

	/**
	 * Report a cancelled export and exit 1.
	 *
	 * @param AOUWAL_Exporter $exporter Exporter instance.
	 * @param string          $job_id   Job ID.
	 * @return void
	 */
	protected function report_cancelled( $exporter, $job_id ) {
		$job = $exporter->get_job( $job_id );
		if ( $job && ! empty( $job['notice'] ) ) {
			foreach ( (array) $job['notice'] as $line ) {
				WP_CLI::log( $line );
			}
		}
		WP_CLI::warning( 'Export cancelled. Partial files were removed.' );
		WP_CLI::halt( 1 );
	}

	/**
	 * Show the state of the newest export.
	 *
	 * ## OPTIONS
	 *
	 * [--format=<format>]
	 * : table, json or csv. JSON includes the stored audit report; JSON and
	 * CSV include the compatibility findings.
	 * ---
	 * default: table
	 * ---
	 *
	 * ## EXAMPLES
	 *
	 *     wp aouwal-static-export status
	 *     wp aouwal-static-export status --format=json
	 *
	 * @param array $args       Positional args.
	 * @param array $assoc_args Associative args.
	 * @return void
	 */
	public function status( $args = array(), $assoc_args = array() ) {
		unset( $args );
		$format = isset( $assoc_args['format'] ) ? strtolower( (string) $assoc_args['format'] ) : 'table';
		if ( ! in_array( $format, array( 'table', 'json', 'csv' ), true ) ) {
			WP_CLI::error( 'Invalid --format. Use "table", "json" or "csv".' );
		}

		$exporter = new AOUWAL_Exporter();
		$state    = $exporter->status();

		if ( '' === $state['job_id'] ) {
			if ( 'json' === $format ) {
				WP_CLI::line(
					(string) wp_json_encode(
						array(
							'job_id' => '',
							'compat' => array(),
						)
					)
				);
			} elseif ( 'csv' === $format ) {
				WP_CLI::line( 'type,path,certainty,message' );
			} else {
				WP_CLI::log( 'No export has run yet.' );
			}
			return;
		}

		$counts = $state['counts'];
		$job    = $exporter->get_job( $state['job_id'] );
		$audit  = ( $job && ! empty( $job['audit'] ) && is_array( $job['audit'] ) ) ? $job['audit'] : null;
		$compat = ( $audit && ! empty( $audit['compat'] ) && is_array( $audit['compat'] ) ) ? array_values( $audit['compat'] ) : array();

		if ( 'json' === $format ) {
			WP_CLI::line(
				(string) wp_json_encode(
					array_merge(
						(array) $state,
						array(
							'mode'   => ( $job && isset( $job['mode'] ) ) ? (string) $job['mode'] : 'full',
							'audit'  => $audit,
							'compat' => $compat,
						)
					)
				)
			);
			return;
		}

		if ( 'csv' === $format ) {
			$fh = fopen( 'php://temp', 'r+' ); // phpcs:ignore WordPress.WP.AlternativeFunctions.file_system_operations_fopen -- In-memory CSV generation, no file access.
			if ( $fh ) {
				fputcsv( $fh, array( 'type', 'path', 'certainty', 'message' ), ',', '"', '\\' );
				foreach ( $compat as $row ) {
					fputcsv(
						$fh,
						array(
							(string) ( $row['type'] ?? '' ),
							(string) ( $row['path'] ?? '' ),
							(string) ( $row['certainty'] ?? '' ),
							(string) ( $row['message'] ?? '' ),
						),
						',',
						'"',
						'\\'
					);
				}
				rewind( $fh );
				WP_CLI::line( rtrim( (string) stream_get_contents( $fh ), "\r\n" ) );
				fclose( $fh ); // phpcs:ignore WordPress.WP.AlternativeFunctions.file_system_operations_fclose -- In-memory stream.
			}
			return;
		}
		WP_CLI::log( sprintf( 'Job:       %s', $state['job_id'] ) );
		WP_CLI::log( sprintf( 'Mode:      %s', ( $job && isset( $job['mode'] ) ) ? $job['mode'] : 'full' ) );
		if ( ! empty( $state['active_job'] ) ) {
			WP_CLI::log( sprintf( 'Active:    %s (restored %s)', $state['active_job'], wp_date( 'Y-m-d H:i', (int) $state['active_at'] ) ) );
		} else {
			WP_CLI::log( 'Active:    newest finished export' );
		}
		WP_CLI::log( sprintf( 'Phase:     %s', $state['phase'] ) );
		if ( ! empty( $state['discover'] ) && empty( $state['discover']['done'] ) ) {
			WP_CLI::log( sprintf( 'Discovered: %d of ~%d', (int) $state['discover']['urls'], (int) $state['discover']['estimate'] ) );
		}
		if ( ! empty( $state['finalize']['stage'] ) && 'post' !== $state['finalize']['stage'] ) {
			WP_CLI::log( sprintf( 'Finalize:  %s (%d of %d files)', $state['finalize']['stage'], (int) $state['finalize']['packed'], (int) $state['finalize']['total'] ) );
		}
		WP_CLI::log( sprintf( 'Processed: %d of %d', $counts['done'] + $counts['error'], $counts['total'] ) );
		WP_CLI::log( sprintf( 'Pending:   %d', $counts['pending'] ) );
		WP_CLI::log( sprintf( 'Errors:    %d', $counts['error'] ) );

		if ( '' !== $state['current_url'] ) {
			WP_CLI::log( sprintf( 'Last URL:  %s', $state['current_url'] ) );
		}

		foreach ( (array) $state['notice'] as $line ) {
			WP_CLI::log( 'Notice:    ' . $line );
		}

		if ( is_array( $audit ) ) {
			$issue_count = isset( $audit['issues'] ) && is_array( $audit['issues'] ) ? count( $audit['issues'] ) : 0;
			WP_CLI::log( sprintf( 'Audit:     %d issue(s), %d compatibility finding(s)', $issue_count, count( $compat ) ) );
			foreach ( $compat as $row ) {
				WP_CLI::log(
					sprintf(
						'Compat:    %s [%s] %s: %s',
						isset( $row['type'] ) ? (string) $row['type'] : '',
						isset( $row['certainty'] ) ? (string) $row['certainty'] : '',
						isset( $row['path'] ) ? (string) $row['path'] : '',
						isset( $row['message'] ) ? (string) $row['message'] : ''
					)
				);
			}
		}

		if ( $counts['error'] > 0 ) {
			$health = $exporter->health( $state['job_id'] );
			foreach ( $health['reasons'] as $reason => $number ) {
				WP_CLI::log( sprintf( 'Reason:    %d× %s', (int) $number, $reason ) );
			}
			foreach ( $health['failed'] as $failure ) {
				$origin = '' !== $failure['origin'] ? ' found on ' . $failure['origin'] : '';
				WP_CLI::log( sprintf( 'Failed:    %s (%s)%s', $failure['url'], $failure['reason'], $origin ) );
			}
		}
	}

	/**
	 * Deploy the newest finished export to every enabled target.
	 *
	 * ## OPTIONS
	 *
	 * [--job=<id>]
	 * : Deploy this job instead of the newest one.
	 *
	 * [--target=<targets>]
	 * : Comma-separated target keys to deploy, for example github or
	 * cloudflare,netlify. Defaults to every enabled target.
	 *
	 * ## EXAMPLES
	 *
	 *     wp aouwal-static-export deploy
	 *     wp aouwal-static-export deploy --job=0123456789abcdef0123
	 *     wp aouwal-static-export deploy --target=cloudflare
	 *     wp aouwal-static-export deploy --target=github,netlify
	 *
	 * @param array $args       Positional args.
	 * @param array $assoc_args Associative args.
	 * @return void
	 */
	public function deploy( $args, $assoc_args ) {
		$exporter = new AOUWAL_Exporter();
		$state    = $exporter->status();
		$default  = ! empty( $state['active_job'] ) ? $state['active_job'] : $state['job_id'];
		$job_id   = isset( $assoc_args['job'] ) ? sanitize_text_field( (string) $assoc_args['job'] ) : $default;

		if ( '' === $job_id ) {
			WP_CLI::error( 'No export to deploy.' );
		}
		if ( 1 !== preg_match( '/^[a-f0-9]{20}$/', $job_id ) ) {
			WP_CLI::error( 'The job id is not valid.' );
		}

		$job = $exporter->get_job( $job_id );
		if ( ! $job || AOUWAL_Exporter::PHASE_DONE !== $job['phase'] ) {
			WP_CLI::error( 'Only a finished export can be deployed.' );
		}

		$targets = array();
		if ( isset( $assoc_args['target'] ) ) {
			$raw = trim( (string) $assoc_args['target'] );
			if ( '' === $raw ) {
				WP_CLI::error( 'The --target option needs at least one target key.', false );
				WP_CLI::halt( 2 );
			}

			$enabled = AOUWAL_Deploy::enabled_targets();
			foreach ( array_filter( array_map( 'sanitize_key', explode( ',', $raw ) ) ) as $target ) {
				if ( ! in_array( $target, $enabled, true ) ) {
					WP_CLI::error(
						sprintf(
							'Deployment target "%1$s" is not enabled. Enabled targets: %2$s.',
							$target,
							empty( $enabled ) ? 'none' : implode( ', ', $enabled )
						),
						false
					);
					WP_CLI::halt( 2 );
				}
				$targets[] = $target;
			}
		}

		$results = AOUWAL_Deploy::deploy_job( $job_id, empty( $targets ) ? null : $targets );
		if ( empty( $results ) ) {
			WP_CLI::error( 'No deployment target is enabled. Enable a target and save its settings in the Deploy tab first.' );
		}

		$exporter->record_deploy( $job_id, $results );

		$failed = false;
		foreach ( $results as $row ) {
			if ( ! empty( $row['ok'] ) ) {
				WP_CLI::log( $row['message'] );
			} else {
				$failed = true;
				WP_CLI::warning( $row['message'] );
			}
		}

		if ( $failed ) {
			WP_CLI::halt( 1 );
		}

		WP_CLI::success( 'Deployment complete.' );
	}

	/**
	 * Delete a stored export and free its disk space.
	 *
	 * ## OPTIONS
	 *
	 * [<job-id>]
	 * : Export ID from `history`.
	 *
	 * [--all-except-active]
	 * : Delete every stored export except the active snapshot.
	 *
	 * [--force]
	 * : Delete a rollback candidate and its publication history.
	 *
	 * ## EXAMPLES
	 *
	 *     wp aouwal-static-export delete 0123456789abcdef0123
	 *     wp aouwal-static-export delete 0123456789abcdef0123 --force
	 *     wp aouwal-static-export delete --all-except-active
	 *
	 * @param array $args       Positional args.
	 * @param array $assoc_args Associative args.
	 * @return void
	 */
	public function delete( $args, $assoc_args ) {
		$exporter = new AOUWAL_Exporter();

		if ( ! empty( $assoc_args['all-except-active'] ) ) {
			$result = $exporter->delete_all_except_active( ! empty( $assoc_args['force'] ) );
			WP_CLI::success(
				sprintf(
					/* translators: 1: deleted count, 2: kept job ID, 3: failed count. */
					__( 'Deleted %1$d export(s). Kept %2$s. %3$d failed.', 'aouwal-static-site-export' ),
					(int) $result['deleted'],
					'' !== $result['kept'] ? $result['kept'] : __( 'none', 'aouwal-static-site-export' ),
					count( $result['failed'] )
				)
			);
			if ( $result['failed'] ) {
				WP_CLI::halt( 1 );
			}
			return;
		}

		$job_id = isset( $args[0] ) ? sanitize_text_field( (string) $args[0] ) : '';
		if ( 1 !== preg_match( '/^[a-f0-9]{20}$/', $job_id ) ) {
			WP_CLI::error( 'Pass an export ID from `wp aouwal-static-export history`, or --all-except-active.', 2 );
		}

		$result = $exporter->delete_job( $job_id, ! empty( $assoc_args['force'] ) );
		if ( is_wp_error( $result ) ) {
			WP_CLI::error( $result->get_error_message() );
		}

		WP_CLI::success( sprintf( 'Export %s deleted.', $job_id ) );
	}

	/**
	 * Cancel the newest export and delete its partial files.
	 *
	 * ## EXAMPLES
	 *
	 *     wp aouwal-static-export cancel
	 *
	 * @return void
	 */
	public function cancel() {
		$exporter = new AOUWAL_Exporter();
		$state    = $exporter->status();

		if ( '' === $state['job_id'] ) {
			WP_CLI::error( 'No export to cancel.' );
		}

		$result = $exporter->cancel( $state['job_id'] );
		if ( is_wp_error( $result ) ) {
			WP_CLI::error( $result->get_error_message() );
		}

		foreach ( (array) $result['log'] as $line ) {
			WP_CLI::log( $line );
		}
		WP_CLI::success( 'Export cancelled.' );
	}

	/**
	 * Resume the newest paused export.
	 *
	 * ## OPTIONS
	 *
	 * [--batch=<n>]
	 * : Number of URLs processed per loop iteration.
	 * ---
	 * default: 10
	 * ---
	 *
	 * ## EXAMPLES
	 *
	 *     wp aouwal-static-export resume --batch=5
	 *
	 * @param array $args       Positional args.
	 * @param array $assoc_args Associative args.
	 * @return void
	 */
	public function resume( $args, $assoc_args ) {
		$batch    = isset( $assoc_args['batch'] ) ? max( 1, (int) $assoc_args['batch'] ) : 10;
		$exporter = new AOUWAL_Exporter();
		$state    = $exporter->status();

		if ( '' === $state['job_id'] ) {
			WP_CLI::error( 'No export to resume.' );
		}

		$result = $exporter->resume( $state['job_id'] );
		if ( is_wp_error( $result ) ) {
			WP_CLI::error( $result->get_error_message() );
		}

		WP_CLI::log( sprintf( 'Resuming job %s at %d of %d.', $state['job_id'], $result['counts']['done'] + $result['counts']['error'], $result['total'] ) );

		$this->finish_human( $exporter, $state['job_id'], $this->run_batches( $exporter, $state['job_id'], $batch, (int) $result['total'] ) );
	}
	/**
	 * List finished and running exports.
	 *
	 * ## OPTIONS
	 *
	 * [--format=<format>]
	 * : table or json.
	 * ---
	 * default: table
	 * ---
	 *
	 * ## EXAMPLES
	 *
	 *     wp aouwal-static-export history
	 *     wp aouwal-static-export history --format=json
	 *
	 * @param array $args       Positional args.
	 * @param array $assoc_args Associative args.
	 * @return void
	 */
	public function history( $args, $assoc_args ) {
		$format = isset( $assoc_args['format'] ) ? strtolower( (string) $assoc_args['format'] ) : 'table';
		$rows   = array();

		foreach ( AOUWAL_Export_Inspector::jobs() as $job ) {
			$rows[] = array(
				'id'       => $job['id'],
				'phase'    => $job['phase'],
				'mode'     => $job['mode'],
				'finished' => '' !== $job['finished'] ? $job['finished'] : $job['started'],
				'done'     => (int) $job['counts']['done'] + (int) $job['counts']['skipped'],
				'error'    => (int) $job['counts']['error'],
				'bytes'    => (int) $job['bytes'],
				'active'   => ! empty( $job['active'] ) ? 'yes' : 'no',
				'output'   => ! empty( $job['output_ok'] ) ? 'yes' : 'no',
			);
		}

		if ( 'json' === $format ) {
			fwrite( STDOUT, (string) wp_json_encode( $rows ) . "\n" ); // phpcs:ignore WordPress.WP.AlternativeFunctions.file_system_operations_fwrite -- JSON CLI output to stdout.
			return;
		}

		if ( empty( $rows ) ) {
			WP_CLI::log( 'No export has run yet.' );
			return;
		}
		\WP_CLI\Utils\format_items( 'table', $rows, array( 'id', 'phase', 'mode', 'finished', 'done', 'error', 'bytes', 'active' ) );
	}

	/**
	 * Restore a finished export as the active snapshot.
	 *
	 * ## OPTIONS
	 *
	 * [<job-id>]
	 * : Export ID, or use --latest.
	 *
	 * [--latest]
	 * : Clear the restored snapshot and use the newest finished export.
	 *
	 * ## EXAMPLES
	 *
	 *     wp aouwal-static-export restore 0123456789abcdef0123
	 *     wp aouwal-static-export restore --latest
	 *
	 * @param array $args       Positional args.
	 * @param array $assoc_args Associative args.
	 * @return void
	 */
	public function restore( $args, $assoc_args ) {
		if ( ! empty( $assoc_args['latest'] ) ) {
			AOUWAL_Exporter::clear_active();
			WP_CLI::success( 'The newest finished export is active again.' );
			return;
		}

		$job_id = isset( $args[0] ) ? sanitize_text_field( (string) $args[0] ) : '';
		if ( 1 !== preg_match( '/^[a-f0-9]{20}$/', $job_id ) ) {
			WP_CLI::error( 'The job id is not valid.' );
		}

		$result = AOUWAL_Exporter::restore( $job_id );
		if ( is_wp_error( $result ) ) {
			WP_CLI::error( $result->get_error_message() );
		}

		WP_CLI::success( sprintf( 'Export %s is now the active snapshot.', $job_id ) );
	}

	/**
	 * Verify the integrity of a finished export.
	 *
	 * ## OPTIONS
	 *
	 * [<job-id>]
	 * : Export ID. Defaults to the active or newest finished export.
	 *
	 * [--format=<format>]
	 * : table, json or csv.
	 * ---
	 * default: table
	 * ---
	 *
	 * ## EXAMPLES
	 *
	 *     wp aouwal-static-export verify
	 *     wp aouwal-static-export verify 0123456789abcdef0123
	 *     wp aouwal-static-export verify --format=json
	 *
	 * @param array $args       Positional args.
	 * @param array $assoc_args Associative args.
	 * @return void
	 */
	public function verify( $args, $assoc_args ) {
		$format = isset( $assoc_args['format'] ) ? strtolower( (string) $assoc_args['format'] ) : 'table';
		if ( ! in_array( $format, array( 'table', 'json', 'csv' ), true ) ) {
			WP_CLI::error( 'Invalid --format. Use "table", "json" or "csv".' );
		}
		$job_id = isset( $args[0] ) ? sanitize_text_field( (string) $args[0] ) : $this->default_job_id();
		if ( '' === $job_id ) {
			WP_CLI::error( 'No finished export to verify.' );
		}

		$result = AOUWAL_Export_Inspector::integrity( $job_id );
		if ( is_wp_error( $result ) ) {
			WP_CLI::error( $result->get_error_message() );
		}

		$exporter = new AOUWAL_Exporter();
		$exporter->record_verify( $job_id, $result );

		if ( 'json' === $format ) {
			WP_CLI::line( (string) wp_json_encode( $result, JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES ) );
		} elseif ( 'csv' === $format ) {
			$fh = fopen( 'php://temp', 'r+' ); // phpcs:ignore WordPress.WP.AlternativeFunctions.file_system_operations_fopen -- In-memory CSV generation, no file access.
			if ( $fh ) {
				fputcsv( $fh, array( 'type', 'path', 'message' ), ',', '"', '\\' );
				foreach ( (array) $result['issues'] as $issue ) {
					fputcsv( $fh, array( (string) $issue['type'], (string) $issue['path'], (string) $issue['message'] ), ',', '"', '\\' );
				}
				rewind( $fh );
				WP_CLI::line( rtrim( (string) stream_get_contents( $fh ), "\r\n" ) );
				fclose( $fh ); // phpcs:ignore WordPress.WP.AlternativeFunctions.file_system_operations_fclose -- In-memory stream.
			}
		} else {
			WP_CLI::log( sprintf( '%d pages, %d files, %d issue(s).', (int) $result['pages'], (int) $result['files'], count( $result['issues'] ) ) );
			foreach ( $result['issues'] as $issue ) {
				WP_CLI::warning( sprintf( '%s: %s (%s)', $issue['type'], $issue['path'], $issue['message'] ) );
			}
		}

		if ( empty( $result['ok'] ) ) {
			WP_CLI::halt( 1 );
		}
		if ( 'table' === $format ) {
			WP_CLI::success( 'Integrity check passed.' );
		}
	}

	/**
	 * Build the Pagefind index for a finished export.
	 *
	 * The binary must be installed on the server. This command is useful in CI
	 * after `wp aouwal-static-export run`, where Pagefind can run even when the
	 * export itself did not wait for it.
	 *
	 * ## OPTIONS
	 *
	 * [<job-id>]
	 * : Export ID. Defaults to the active or newest finished export.
	 *
	 * ## EXAMPLES
	 *
	 *     wp aouwal-static-export pagefind
	 *     wp aouwal-static-export pagefind 0123456789abcdef0123
	 *
	 * @param array $args       Positional args.
	 * @param array $assoc_args Associative args.
	 * @return void
	 */
	public function pagefind( $args, $assoc_args ) {
		unset( $assoc_args );
		$job_id = isset( $args[0] ) ? sanitize_text_field( (string) $args[0] ) : $this->default_job_id();
		if ( '' === $job_id ) {
			WP_CLI::error( 'No finished export to index.' );
		}

		$job = ( new AOUWAL_Exporter() )->get_job( $job_id );
		if ( ! $job || empty( $job['output_dir'] ) ) {
			WP_CLI::error( 'Export job not found.' );
		}

		$result = AOUWAL_Pagefind::build( (string) $job['output_dir'] );
		if ( empty( $result['ok'] ) ) {
			// A failed rebuild keeps the previous bundle. Only when no bundle
			// exists is the dead markup removed from the exported pages.
			if ( ! is_file( untrailingslashit( (string) $job['output_dir'] ) . '/pagefind/pagefind-ui.js' ) ) {
				$stripped = AOUWAL_Pagefind::strip_references( (string) $job['output_dir'] );
				if ( $stripped > 0 ) {
					WP_CLI::log( sprintf( 'Removed the Pagefind UI from %d HTML file(s) because no working index exists.', $stripped ) );
				}
			}
			WP_CLI::warning( $result['message'] );
			WP_CLI::halt( 1 );
		}

		// Pages exported while the binary was missing have no widget. Add it
		// now that the bundle exists, otherwise the index would be unreachable.
		$injected = AOUWAL_Pagefind::inject( (string) $job['output_dir'] );

		WP_CLI::success( $result['message'] );
		if ( $injected > 0 ) {
			WP_CLI::log( sprintf( 'Added the Pagefind UI to %d HTML file(s).', $injected ) );
		}
	}

	/**
	 * Audit a finished export for broken links, SEO and sitemap problems.
	 *
	 * ## OPTIONS
	 *
	 * [<job-id>]
	 * : Export ID. Defaults to the active or newest finished export.
	 *
	 * [--format=<format>]
	 * : table, json or csv. JSON and CSV include the compatibility findings.
	 * ---
	 * default: table
	 * ---
	 *
	 * ## EXAMPLES
	 *
	 *     wp aouwal-static-export audit
	 *     wp aouwal-static-export audit --format=json
	 *
	 * @param array $args       Positional args.
	 * @param array $assoc_args Associative args.
	 * @return void
	 */
	public function audit( $args, $assoc_args ) {
		$format = isset( $assoc_args['format'] ) ? strtolower( (string) $assoc_args['format'] ) : 'table';
		if ( ! in_array( $format, array( 'table', 'json', 'csv' ), true ) ) {
			WP_CLI::error( 'Invalid --format. Use "table", "json" or "csv".' );
		}
		$job_id = isset( $args[0] ) ? sanitize_text_field( (string) $args[0] ) : $this->default_job_id();
		if ( '' === $job_id ) {
			WP_CLI::error( 'No finished export to audit.' );
		}

		$result = AOUWAL_Export_Inspector::health( $job_id );
		if ( is_wp_error( $result ) ) {
			WP_CLI::error( $result->get_error_message() );
		}

		$exporter = new AOUWAL_Exporter();
		$exporter->record_audit( $job_id, $result );

		$compat = isset( $result['compat'] ) && is_array( $result['compat'] ) ? $result['compat'] : array();

		if ( 'json' === $format ) {
			WP_CLI::line( AOUWAL_Export_Inspector::audit_json( $result ) );
		} elseif ( 'csv' === $format ) {
			WP_CLI::line( rtrim( AOUWAL_Export_Inspector::audit_csv( $result ), "\r\n" ) );
		} else {
			WP_CLI::log( sprintf( '%d pages, %d files, %d issue(s), %d compatibility finding(s).', (int) $result['pages'], (int) $result['files'], count( $result['issues'] ), count( $compat ) ) );
			foreach ( $result['issues'] as $issue ) {
				WP_CLI::warning( sprintf( '%s: %s (%s)', $issue['type'], $issue['path'], $issue['message'] ) );
			}
			foreach ( $compat as $row ) {
				WP_CLI::warning(
					sprintf(
						'%s [%s]: %s (%s)',
						isset( $row['type'] ) ? (string) $row['type'] : '',
						isset( $row['certainty'] ) ? (string) $row['certainty'] : '',
						isset( $row['path'] ) ? (string) $row['path'] : '',
						isset( $row['message'] ) ? (string) $row['message'] : ''
					)
				);
			}
		}

		if ( empty( $result['ok'] ) ) {
			WP_CLI::halt( 1 );
		}
		if ( 'table' === $format ) {
			WP_CLI::success( 'No health or SEO issues found.' );
		}
	}

	/**
	 * Compare two finished exports.
	 *
	 * ## OPTIONS
	 *
	 * [<job-a>]
	 * : First export ID. Defaults to the second newest finished export.
	 *
	 * [<job-b>]
	 * : Second export ID. Defaults to the newest finished export.
	 *
	 * [--format=<format>]
	 * : table, json or csv.
	 * ---
	 * default: table
	 * ---
	 *
	 * ## EXAMPLES
	 *
	 *     wp aouwal-static-export compare
	 *     wp aouwal-static-export compare <id-a> <id-b> --format=json
	 *
	 * @param array $args       Positional args.
	 * @param array $assoc_args Associative args.
	 * @return void
	 */
	public function compare( $args, $assoc_args ) {
		$done = array_values(
			array_filter(
				AOUWAL_Export_Inspector::jobs(),
				function ( $job ) {
					return 'done' === $job['phase'] && ! empty( $job['output_ok'] );
				}
			)
		);

		$job_a = isset( $args[0] ) ? sanitize_text_field( (string) $args[0] ) : ( isset( $done[1] ) ? $done[1]['id'] : '' );
		$job_b = isset( $args[1] ) ? sanitize_text_field( (string) $args[1] ) : ( isset( $done[0] ) ? $done[0]['id'] : '' );

		if ( '' === $job_a || '' === $job_b ) {
			WP_CLI::error( 'Two finished exports are needed to compare.' );
		}

		$result = AOUWAL_Export_Inspector::compare( $job_a, $job_b );
		if ( is_wp_error( $result ) ) {
			WP_CLI::error( $result->get_error_message() );
		}

		$format = isset( $assoc_args['format'] ) ? strtolower( (string) $assoc_args['format'] ) : 'table';
		if ( 'json' === $format ) {
			fwrite( STDOUT, AOUWAL_Export_Inspector::compare_json( $result ) . "\n" ); // phpcs:ignore WordPress.WP.AlternativeFunctions.file_system_operations_fwrite -- JSON CLI output to stdout.
			return;
		}
		if ( 'csv' === $format ) {
			fwrite( STDOUT, AOUWAL_Export_Inspector::compare_csv( $result ) ); // phpcs:ignore WordPress.WP.AlternativeFunctions.file_system_operations_fwrite -- CSV CLI output to stdout.
			return;
		}

		WP_CLI::log( sprintf( 'Added: %d, changed: %d, deleted: %d.', $result['summary']['added'], $result['summary']['changed'], $result['summary']['deleted'] ) );
		$rows = array();
		foreach ( array( 'added', 'changed', 'deleted' ) as $type ) {
			foreach ( $result[ $type ] as $path => $info ) {
				$rows[] = array(
					'change' => $type,
					'path'   => $path,
					'size'   => isset( $info['size_b'] ) ? (int) $info['size_b'] : ( isset( $info['size'] ) ? (int) $info['size'] : 0 ),
				);
			}
		}
		if ( $rows ) {
			\WP_CLI\Utils\format_items( 'table', $rows, array( 'change', 'path', 'size' ) );
		}
	}

	/**
	 * List recorded publications per deployment target.
	 *
	 * ## OPTIONS
	 *
	 * [--target=<target>]
	 * : Only this target.
	 *
	 * [--format=<format>]
	 * : table or json.
	 * ---
	 * default: table
	 * ---
	 *
	 * @param array $args       Positional args.
	 * @param array $assoc_args Associative args.
	 * @return void
	 */
	public function publications( $args, $assoc_args ) {
		unset( $args );
		$target = isset( $assoc_args['target'] ) ? sanitize_key( (string) $assoc_args['target'] ) : '';
		$rows   = AOUWAL_Deploy::publications( $target );

		if ( 'json' === ( isset( $assoc_args['format'] ) ? $assoc_args['format'] : 'table' ) ) {
			fwrite( STDOUT, (string) wp_json_encode( $rows ) . "\n" ); // phpcs:ignore WordPress.WP.AlternativeFunctions.file_system_operations_fwrite -- JSON CLI output to stdout.
			return;
		}
		if ( empty( $rows ) ) {
			WP_CLI::log( 'No publications yet.' );
			return;
		}

		$items = array();
		foreach ( $rows as $row ) {
			$items[] = array(
				'id'        => $row['id'],
				'target'    => $row['target'],
				'job_id'    => $row['job_id'],
				'time'      => $row['time'],
				'reference' => substr( (string) $row['reference'], 0, 12 ),
				'status'    => $row['status'],
			);
		}
		\WP_CLI\Utils\format_items( 'table', $items, array( 'target', 'job_id', 'time', 'reference', 'status', 'id' ) );
	}

	/**
	 * Roll a deployment target back to a previous publication.
	 *
	 * ## OPTIONS
	 *
	 * --target=<target>
	 * : github, cloudflare or netlify.
	 *
	 * [--to=<publication-id>]
	 * : Publication ID from the publications command.
	 *
	 * [--previous]
	 * : Use the newest non-live publication for the target.
	 *
	 * ## EXAMPLES
	 *
	 *     wp aouwal-static-export rollback --target=github --previous
	 *     wp aouwal-static-export rollback --target=netlify --to=0123456789abcdef0123
	 *
	 * @param array $args       Positional args.
	 * @param array $assoc_args Associative args.
	 * @return void
	 */
	public function rollback( $args, $assoc_args ) {
		unset( $args );
		$target = isset( $assoc_args['target'] ) ? sanitize_key( (string) $assoc_args['target'] ) : '';
		if ( '' === $target ) {
			WP_CLI::error( 'Use --target=github, cloudflare or netlify.' );
		}

		$publication_id = isset( $assoc_args['to'] ) ? sanitize_text_field( (string) $assoc_args['to'] ) : '';
		if ( '' === $publication_id && ! empty( $assoc_args['previous'] ) ) {
			foreach ( AOUWAL_Deploy::publications( $target ) as $row ) {
				if ( isset( $row['status'] ) && 'live' !== $row['status'] ) {
					$publication_id = (string) $row['id'];
					break;
				}
			}
		}
		if ( '' === $publication_id ) {
			WP_CLI::error( 'No previous publication is available for that target.' );
		}

		$result = AOUWAL_Deploy::rollback( $target, $publication_id );
		if ( empty( $result['ok'] ) ) {
			WP_CLI::error( isset( $result['message'] ) ? $result['message'] : 'Rollback failed.' );
		}

		WP_CLI::success( isset( $result['message'] ) ? $result['message'] : 'Rollback complete.' );
	}

	/**
	 * Active job, or the newest finished job.
	 *
	 * @return string
	 */
	protected function default_job_id() {
		$job = AOUWAL_Exporter::latest_done_job();
		return ( $job && ! empty( $job['id'] ) ) ? (string) $job['id'] : '';
	}
}

WP_CLI::add_command( 'aouwal-static-export', 'AOUWAL_CLI' );
