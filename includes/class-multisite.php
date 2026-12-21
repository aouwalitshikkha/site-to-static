<?php
/**
 * Multisite export helpers: subsite exports and network exports.
 *
 * @package Aouwal_Static_Export
 */

defined( 'ABSPATH' ) || exit;

/**
 * Class AOUWAL_Multisite
 *
 * A subsite export runs the normal exporter inside switch_to_blog() so its
 * settings, home URL, uploads folder and queue table all belong to that
 * site. A network export runs each site's export in turn, copies each finished
 * static site into its own folder (site-<blog id>) and writes a combined log
 * plus one ZIP.
 */
class AOUWAL_Multisite {

	/**
	 * Network option holding the current or last network export state.
	 *
	 * @var string
	 */
	const OPTION = 'aouwal_network_export';

	/**
	 * Site transient used as the network export lock.
	 *
	 * @var string
	 */
	const LOCK = 'aouwal_network_export_lock';

	/**
	 * Seconds the network export lock stays valid without a refresh.
	 *
	 * @var int
	 */
	const LOCK_TTL = 600;

	/**
	 * Blog name for a site ID, safe on single-site installs too.
	 *
	 * @param int $blog_id Blog ID.
	 * @return string
	 */
	protected static function site_name( $blog_id ) {
		$blog_id = (int) $blog_id;
		if ( $blog_id <= 0 ) {
			return '';
		}
		if ( function_exists( 'get_blog_option' ) ) {
			return self::site_name( $blog_id );
		}
		return get_current_blog_id() === $blog_id ? (string) get_option( 'blogname' ) : '';
	}

	/**
	 * Home URL for a site ID, safe on single-site installs too.
	 *
	 * @param int $blog_id Blog ID.
	 * @return string URL without trailing slash.
	 */
	protected static function site_url( $blog_id ) {
		$blog_id = (int) $blog_id;
		if ( $blog_id > 0 && function_exists( 'get_home_url' ) ) {
			$url = (string) get_home_url( $blog_id );
			if ( '' !== $url ) {
				return untrailingslashit( $url );
			}
		}
		return untrailingslashit( home_url() );
	}

	/**
	 * Multisite site list with name, URL and blog ID.
	 *
	 * @return array<int,array{blog_id:int,name:string,url:string,domain:string,path:string}>
	 */
	public static function sites() {
		$out = array();
		if ( is_multisite() ) {
			$raw = get_sites(
				array(
					'number'   => 0,
					'orderby'  => 'id',
					'order'    => 'ASC',
					'deleted'  => 0,
					'spam'     => 0,
					'archived' => 0,
				)
			);
			foreach ( (array) $raw as $site ) {
				$blog_id = (int) $site->blog_id;
				$out[]   = array(
					'blog_id' => $blog_id,
					'name'    => self::site_name( $blog_id ),
					'url'     => self::site_url( $blog_id ),
					'domain'  => (string) $site->domain,
					'path'    => (string) $site->path,
				);
			}
		}

		$filtered = apply_filters( 'aouwal_multisite_sites', $out );
		return is_array( $filtered ) ? array_values( $filtered ) : array();
	}

	/**
	 * Subfolder name for one site inside a network export.
	 *
	 * @param int $blog_id Blog ID.
	 * @return string
	 */
	public static function site_folder( $blog_id ) {
		return (string) apply_filters( 'aouwal_multisite_site_folder', 'site-' . (int) $blog_id, (int) $blog_id );
	}

	/**
	 * Whether the current user can export one site (manage_options on it).
	 *
	 * @param int $blog_id Blog ID.
	 * @return bool
	 */
	public static function can_export_site( $blog_id ) {
		$blog_id = (int) $blog_id;
		if ( $blog_id <= 0 ) {
			return false;
		}
		if ( ! is_multisite() ) {
			return current_user_can( 'manage_options' );
		}
		$original = get_current_blog_id();
		$switched = $original !== $blog_id;
		if ( $switched ) {
			switch_to_blog( $blog_id );
		}
		$can = current_user_can( 'manage_options' );
		if ( $switched ) {
			restore_current_blog();
		}
		return (bool) $can;
	}

	/**
	 * Run one bounded site export step in the current blog context.
	 *
	 * Used by the network admin's subsite export and by network_step(). Runs
	 * at most $budget seconds of discover/crawl/finalize work before returning
	 * the current phase and counts.
	 *
	 * @param string $job_id Export job ID.
	 * @param float  $budget Seconds of work allowed for this request.
	 * @return array|WP_Error
	 */
	public static function step_site_export( $job_id, $budget = 8 ) {
		$exporter = new AOUWAL_Exporter();
		$job      = $exporter->get_job( $job_id );
		if ( ! $job ) {
			return new WP_Error( 'aouwal_ms_no_job', __( 'Export job not found.', 'aouwal-static-site-export' ) );
		}

		$batch_size = max( 1, min( 50, (int) AOUWAL_Settings::get( 'batch_size', 5 ) ) );
		$deadline   = microtime( true ) + max( 0.5, (float) $budget );
		$logs       = array();
		$guard      = 0;

		while ( $guard++ < 500 ) {
			$job = $exporter->get_job( $job_id );
			if ( ! $job ) {
				return new WP_Error( 'aouwal_ms_no_job', __( 'Export job not found.', 'aouwal-static-site-export' ) );
			}
			$phase = (string) $job['phase'];
			if ( in_array( $phase, array( AOUWAL_Exporter::PHASE_DONE, AOUWAL_Exporter::PHASE_CANCELLED, AOUWAL_Exporter::PHASE_PAUSED ), true ) ) {
				break;
			}

			if ( AOUWAL_Exporter::PHASE_FINALIZE === $phase ) {
				$res = $exporter->finalize( $job_id );
			} else {
				$res = $exporter->process_batch( $job_id, $batch_size );
			}
			if ( is_wp_error( $res ) ) {
				return $res;
			}
			if ( ! empty( $res['log'] ) ) {
				$logs = array_merge( $logs, array_map( 'strval', (array) $res['log'] ) );
			}
			if ( ! empty( $res['cancelled'] ) || ! empty( $res['paused'] ) ) {
				break;
			}

			if ( ! empty( $res['done'] ) ) {
				$fresh = $exporter->get_job( $job_id );
				$after = $fresh ? (string) $fresh['phase'] : '';
				if ( AOUWAL_Exporter::PHASE_DISCOVER === $phase || AOUWAL_Exporter::PHASE_CRAWL === $phase ) {
					$fin = $exporter->finalize( $job_id );
					if ( is_wp_error( $fin ) ) {
						return $fin;
					}
					if ( ! empty( $fin['log'] ) ) {
						$logs = array_merge( $logs, array_map( 'strval', (array) $fin['log'] ) );
					}
					if ( ! empty( $fin['cancelled'] ) || ! empty( $fin['paused'] ) || ! empty( $fin['done'] ) ) {
						break;
					}
				} elseif ( AOUWAL_Exporter::PHASE_FINALIZE === $phase || AOUWAL_Exporter::PHASE_DONE === $after ) {
					break;
				}
			}

			if ( microtime( true ) >= $deadline ) {
				break;
			}
		}

		$job    = $exporter->get_job( $job_id );
		$phase  = $job ? (string) $job['phase'] : AOUWAL_Exporter::PHASE_CANCELLED;
		$counts = $exporter->counts( $job_id );
		$done   = in_array( $phase, array( AOUWAL_Exporter::PHASE_DONE, AOUWAL_Exporter::PHASE_CANCELLED ), true );

		return array(
			'job_id'    => (string) $job_id,
			'phase'     => $phase,
			'done'      => $done,
			'cancelled' => AOUWAL_Exporter::PHASE_CANCELLED === $phase,
			'paused'    => AOUWAL_Exporter::PHASE_PAUSED === $phase,
			'counts'    => $counts,
			'log'       => array_values( array_unique( $logs ) ),
			'zip_url'   => AOUWAL_Exporter::PHASE_DONE === $phase ? $exporter->get_download_url( $job_id ) : '',
		);
	}

	/**
	 * Default network export state.
	 *
	 * @return array
	 */
	public static function state_defaults() {
		return array(
			'id'             => '',
			'started'        => '',
			'finished'       => '',
			'status'         => '',
			'sites'          => array(),
			'index'          => 0,
			'current_job'    => '',
			'current_counts' => null,
			'current_phase'  => '',
			'completed'      => array(),
			'log'            => array(),
			'output_dir'     => '',
			'site_dir'       => '',
			'zip_path'       => '',
			'log_path'       => '',
			'log_json'       => '',
			'error'          => '',
		);
	}

	/**
	 * Current or last network export state.
	 *
	 * @return array
	 */
	public static function network_state() {
		$state = get_site_option( self::OPTION, array() );
		if ( ! is_array( $state ) ) {
			return self::state_defaults();
		}
		return array_merge( self::state_defaults(), $state );
	}

	/**
	 * Start a network export for the given sites (or every site).
	 *
	 * @param int[]|null $blog_ids Site IDs, or null for every site.
	 * @return array|WP_Error
	 */
	public static function network_start( $blog_ids = null ) {
		$current = self::network_state();
		if ( get_site_transient( self::LOCK ) && 'running' === $current['status'] ) {
			return new WP_Error( 'aouwal_network_running', __( 'A network export is already running.', 'aouwal-static-site-export' ) );
		}
		delete_site_transient( self::LOCK );

		$available = array_map(
			static function ( $site ) {
				return (int) $site['blog_id'];
			},
			self::sites()
		);
		if ( null === $blog_ids || empty( $blog_ids ) ) {
			$ids = $available;
		} else {
			$ids = array_values( array_intersect( array_map( 'intval', (array) $blog_ids ), $available ) );
		}
		if ( empty( $ids ) ) {
			return new WP_Error( 'aouwal_network_no_sites', __( 'No sites are available for a network export.', 'aouwal-static-site-export' ) );
		}

		if ( ! class_exists( 'AOUWAL_Zip' ) || ! AOUWAL_Zip::available() ) {
			return new WP_Error( 'aouwal_zip_missing', __( 'The PHP zip extension is not available.', 'aouwal-static-site-export' ) );
		}

		$base = AOUWAL_Exporter::base_dir();
		if ( '' === $base ) {
			return new WP_Error( 'aouwal_uploads', __( 'Could not determine the export directory.', 'aouwal-static-site-export' ) );
		}

		$id       = substr( md5( uniqid( (string) wp_rand(), true ) ), 0, 20 );
		$output   = trailingslashit( $base ) . 'network-' . $id;
		$site_dir = $output . '/site';
		if ( ! wp_mkdir_p( $site_dir ) ) {
			return new WP_Error( 'aouwal_mkdir', __( 'Could not create the network export directory.', 'aouwal-static-site-export' ) );
		}
		AOUWAL_Exporter::protect_base_dir( $base );

		$state               = self::state_defaults();
		$state['id']         = $id;
		$state['started']    = gmdate( 'Y-m-d H:i:s' );
		$state['status']     = 'running';
		$state['sites']      = $ids;
		$state['output_dir'] = $output;
		$state['site_dir']   = $site_dir;
		$state['zip_path']   = trailingslashit( $base ) . 'network-' . $id . '.zip';
		$state['log_path']   = $site_dir . '/export-log.txt';
		$state['log_json']   = $site_dir . '/export-log.json';
		$state['log'][]      = sprintf(
			/* translators: 1: network export ID, 2: number of sites. */
			__( 'Network export %1$s started for %2$d site(s).', 'aouwal-static-site-export' ),
			$id,
			count( $ids )
		);

		update_site_option( self::OPTION, $state );
		set_site_transient( self::LOCK, $id, self::LOCK_TTL );

		return self::network_summary( $state );
	}

	/**
	 * Advance the running network export by a bounded amount of work.
	 *
	 * @param float $budget Seconds of work allowed for this request.
	 * @return array Summary for the admin screen.
	 */
	public static function network_step( $budget = 8 ) {
		$state = self::network_state();
		if ( empty( $state['id'] ) || 'running' !== $state['status'] ) {
			return self::network_summary( $state );
		}

		set_site_transient( self::LOCK, $state['id'], self::LOCK_TTL );
		$deadline = microtime( true ) + max( 0.5, (float) $budget );
		$guard    = 0;

		while ( 'running' === $state['status'] && microtime( true ) < $deadline && $guard++ < 200 ) {
			if ( (int) $state['index'] >= count( $state['sites'] ) ) {
				$state = self::network_finalize( $state );
				break;
			}

			$blog_id  = (int) $state['sites'][ $state['index'] ];
			$original = get_current_blog_id();
			$switched = $original !== $blog_id;
			if ( $switched ) {
				switch_to_blog( $blog_id );
			}

			try {
				if ( '' === (string) $state['current_job'] ) {
					$exporter = new AOUWAL_Exporter();
					$start    = $exporter->start();
					if ( is_wp_error( $start ) ) {
						$state = self::record_site_failure( $state, $blog_id, $start->get_error_message() );
					} else {
						$state['current_job'] = (string) $start['job_id'];
						$state['log'][]       = sprintf(
							/* translators: 1: site name, 2: site URL. */
							__( 'Started %1$s (%2$s).', 'aouwal-static-site-export' ),
							self::site_name( $blog_id ),
							self::site_url( $blog_id )
						);
						update_site_option( self::OPTION, $state );
					}
				}

				if ( 'running' === $state['status'] && '' !== (string) $state['current_job'] ) {
					$remaining = max( 0.5, min( 8.0, $deadline - microtime( true ) ) );
					$result    = self::step_site_export( $state['current_job'], $remaining );

					if ( is_wp_error( $result ) ) {
						$state = self::record_site_failure( $state, $blog_id, $result->get_error_message() );
					} else {
						$state['current_counts'] = isset( $result['counts'] ) ? $result['counts'] : null;
						$state['current_phase']  = (string) $result['phase'];

						if ( ! empty( $result['paused'] ) ) {
							$message         = __( 'The site export was paused. Resume or cancel it before running the network export again.', 'aouwal-static-site-export' );
							$state           = self::record_site_failure( $state, $blog_id, $message );
							$state['status'] = 'error';
							$state['error']  = $message;
						} elseif ( ! empty( $result['cancelled'] ) ) {
							$state['completed'][ $blog_id ] = self::site_entry( $state, $blog_id, 'cancelled', $result['counts'], '' );
							$state['log'][]                 = sprintf(
								/* translators: %s: site name. */
								__( '%s was cancelled and skipped in the network export.', 'aouwal-static-site-export' ),
								self::site_name( $blog_id )
							);
							$state['index']       = (int) $state['index'] + 1;
							$state['current_job'] = '';
						} elseif ( ! empty( $result['done'] ) ) {
							$exporter   = new AOUWAL_Exporter();
							$job        = $exporter->get_job( $state['current_job'] );
							$notices    = ( $job && isset( $job['notice'] ) && is_array( $job['notice'] ) ) ? array_map( 'strval', $job['notice'] ) : array();
							$source_dir = ( $job && ! empty( $job['output_dir'] ) ) ? (string) $job['output_dir'] : '';
							$folder     = self::site_folder( $blog_id );
							$dest_dir   = $state['site_dir'] . '/' . $folder;
							$copied     = 0;

							if ( '' !== $source_dir && is_dir( $source_dir ) ) {
								$writer = new AOUWAL_Writer( $state['site_dir'] );
								if ( $writer->copy_dir( $source_dir, $dest_dir ) ) {
									$copied = self::count_files( $dest_dir );
								}
							}

							$counts                         = isset( $result['counts'] ) ? $result['counts'] : array();
							$state['completed'][ $blog_id ] = self::site_entry( $state, $blog_id, 'done', $counts, $folder, $copied, $notices );
							$state['log'][]                 = sprintf(
								/* translators: 1: site name, 2: exported items, 3: failed items, 4: copied files. */
								__( 'Finished %1$s: %2$d exported, %3$d failed, %4$d files copied.', 'aouwal-static-site-export' ),
								self::site_name( $blog_id ),
								isset( $counts['done'] ) ? (int) $counts['done'] : 0,
								isset( $counts['error'] ) ? (int) $counts['error'] : 0,
								$copied
							);
							foreach ( $notices as $notice ) {
								$state['log'][] = self::site_name( $blog_id ) . ': ' . $notice;
							}
							$state['index']       = (int) $state['index'] + 1;
							$state['current_job'] = '';
						}
					}
				}
			} finally {
				if ( $switched ) {
					restore_current_blog();
				}
			}

			update_site_option( self::OPTION, $state );
			if ( 'running' !== $state['status'] ) {
				break;
			}
		}

		if ( 'running' === $state['status'] && (int) $state['index'] >= count( $state['sites'] ) ) {
			$state = self::network_finalize( $state );
		}

		update_site_option( self::OPTION, $state );
		if ( 'running' !== $state['status'] ) {
			delete_site_transient( self::LOCK );
		} else {
			set_site_transient( self::LOCK, $state['id'], self::LOCK_TTL );
		}

		return self::network_summary( $state );
	}

	/**
	 * Build one completed-site entry for the state.
	 *
	 * @param array  $state   Network state.
	 * @param int    $blog_id Blog ID.
	 * @param string $status  done or cancelled.
	 * @param array  $counts  Export counts.
	 * @param string $folder  Copied folder name.
	 * @param int    $files   Copied file count.
	 * @param array  $notices Export notices.
	 * @return array
	 */
	protected static function site_entry( array $state, $blog_id, $status, $counts, $folder, $files = 0, array $notices = array() ) {
		return array(
			'blog_id' => (int) $blog_id,
			'name'    => self::site_name( $blog_id ),
			'url'     => self::site_url( $blog_id ),
			'status'  => (string) $status,
			'counts'  => is_array( $counts ) ? $counts : array(),
			'folder'  => (string) $folder,
			'files'   => (int) $files,
			'notices' => $notices,
			'job_id'  => isset( $state['current_job'] ) ? (string) $state['current_job'] : '',
		);
	}

	/**
	 * Record a failed site and move on to the next site.
	 *
	 * @param array  $state   Network state.
	 * @param int    $blog_id Blog ID.
	 * @param string $message Failure message.
	 * @return array
	 */
	protected static function record_site_failure( array $state, $blog_id, $message ) {
		$name                           = self::site_name( $blog_id );
		$entry                          = self::site_entry( $state, $blog_id, 'error', array(), '' );
		$entry['error']                 = (string) $message;
		$state['completed'][ $blog_id ] = $entry;
		$state['log'][]                 = sprintf(
			/* translators: 1: site name, 2: error message. */
			__( '%1$s failed: %2$s', 'aouwal-static-site-export' ),
			$name,
			(string) $message
		);
		$state['index']          = (int) $state['index'] + 1;
		$state['current_job']    = '';
		$state['current_counts'] = null;
		$state['current_phase']  = '';
		return $state;
	}

	/**
	 * Write the combined log and build the network ZIP.
	 *
	 * @param array $state Network state.
	 * @return array Updated state.
	 */
	protected static function network_finalize( array $state ) {
		$fs = AOUWAL_Writer::filesystem_instance();
		if ( ! $fs ) {
			$state['status'] = 'error';
			$state['error']  = __( 'Could not access the filesystem to finish the network export.', 'aouwal-static-site-export' );
			return $state;
		}

		$state['finished'] = gmdate( 'Y-m-d H:i:s' );
		$text              = '# Network static export ' . $state['id'] . "\n";
		$text             .= '# Started: ' . $state['started'] . "\n";
		$text             .= '# Finished: ' . $state['finished'] . "\n\n";
		foreach ( $state['log'] as $line ) {
			$text .= $line . "\n";
		}
		$text .= "\n## Sites\n";
		foreach ( $state['completed'] as $entry ) {
			$text .= sprintf(
				'- %1$s (%2$s): %3$s',
				(string) $entry['name'],
				(string) $entry['url'],
				(string) $entry['status']
			);
			if ( 'done' === $entry['status'] ) {
				$text .= sprintf(
					/* translators: 1: exported items, 2: failed items, 3: folder name. */
					__( ' - %1$d exported, %2$d failed, folder %3$s', 'aouwal-static-site-export' ),
					isset( $entry['counts']['done'] ) ? (int) $entry['counts']['done'] : 0,
					isset( $entry['counts']['error'] ) ? (int) $entry['counts']['error'] : 0,
					(string) $entry['folder']
				);
			} elseif ( ! empty( $entry['error'] ) ) {
				$text .= ' - ' . (string) $entry['error'];
			}
			$text .= "\n";
			foreach ( (array) $entry['notices'] as $notice ) {
				$text .= '    ' . (string) $notice . "\n";
			}
		}

		$json = array(
			'id'         => $state['id'],
			'started'    => $state['started'],
			'finished'   => $state['finished'],
			'status'     => 'done',
			'log'        => array_values( $state['log'] ),
			'sites'      => array_values( $state['completed'] ),
			'zip_path'   => $state['zip_path'],
			'output_dir' => $state['output_dir'],
		);

		$fs->put_contents( $state['log_path'], $text, FS_CHMOD_FILE );
		$fs->put_contents( $state['log_json'], (string) wp_json_encode( $json, JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES ), FS_CHMOD_FILE );

		$zip    = new AOUWAL_Zip();
		$result = $zip->zip_dir( $state['site_dir'], $state['zip_path'] );
		if ( is_wp_error( $result ) ) {
			$state['status'] = 'error';
			$state['error']  = $result->get_error_message();
			return $state;
		}

		$state['status'] = 'done';
		$state['error']  = '';
		return $state;
	}

	/**
	 * Compact state for the network admin screen.
	 *
	 * @param array $state Network state.
	 * @return array
	 */
	public static function network_summary( array $state ) {
		$total      = count( $state['sites'] );
		$index      = (int) $state['index'];
		$current_id = ( $index < $total && ! empty( $state['sites'][ $index ] ) ) ? (int) $state['sites'][ $index ] : 0;
		$current    = '';
		if ( $current_id > 0 ) {
			$current = self::site_name( $current_id );
		}
		$status = '' === $state['id'] ? 'idle' : (string) $state['status'];

		return array(
			'id'              => (string) $state['id'],
			'status'          => $status,
			'started'         => (string) $state['started'],
			'finished'        => (string) $state['finished'],
			'total'           => $total,
			'completed_count' => count( $state['completed'] ),
			'index'           => $index,
			'current_blog'    => $current_id,
			'current_site'    => $current,
			'current_phase'   => (string) $state['current_phase'],
			'current_counts'  => $state['current_counts'],
			'error'           => (string) $state['error'],
			'log'             => array_slice( array_values( $state['log'] ), -50 ),
			'sites'           => array_values( $state['completed'] ),
			'download_url'    => 'done' === $status ? self::download_url( 'zip' ) : '',
			'log_url'         => 'done' === $status ? self::download_url( 'log' ) : '',
		);
	}

	/**
	 * Signed admin-post URL for the network ZIP or combined log.
	 *
	 * @param string $type zip or log.
	 * @return string
	 */
	public static function download_url( $type = 'zip' ) {
		$type = 'log' === $type ? 'log' : 'zip';
		return add_query_arg(
			array(
				'action'   => 'aouwal_network_download',
				'type'     => $type,
				'_wpnonce' => wp_create_nonce( 'aouwal_network_download' ),
			),
			admin_url( 'admin-post.php' )
		);
	}

	/**
	 * Validated path of the network ZIP or combined log.
	 *
	 * @param string $type zip or log.
	 * @return string|WP_Error
	 */
	public static function download_file( $type = 'zip' ) {
		$state = self::network_state();
		if ( empty( $state['id'] ) || 'done' !== $state['status'] ) {
			return new WP_Error( 'aouwal_network_missing', __( 'Network export not found.', 'aouwal-static-site-export' ) );
		}
		$type = 'log' === $type ? 'log' : 'zip';
		$path = wp_normalize_path( 'zip' === $type ? (string) $state['zip_path'] : (string) $state['log_path'] );
		if ( '' === $path || ! is_file( $path ) ) {
			return new WP_Error( 'aouwal_network_missing', __( 'Network export file not found.', 'aouwal-static-site-export' ) );
		}
		$allowed = false;
		foreach ( AOUWAL_Exporter::storage_dirs() as $dir ) {
			$dir = wp_normalize_path( $dir );
			if ( $path === $dir || 0 === strpos( $path, rtrim( $dir, '/' ) . '/' ) ) {
				$allowed = true;
				break;
			}
		}
		if ( ! $allowed ) {
			return new WP_Error( 'aouwal_network_missing', __( 'Network export file not found.', 'aouwal-static-site-export' ) );
		}
		return $path;
	}

	/**
	 * Count files in a folder.
	 *
	 * @param string $dir Directory.
	 * @return int
	 */
	protected static function count_files( $dir ) {
		if ( ! is_dir( $dir ) ) {
			return 0;
		}
		$count = 0;
		try {
			$iterator = new RecursiveIteratorIterator( new RecursiveDirectoryIterator( $dir, FilesystemIterator::SKIP_DOTS ) );
			foreach ( $iterator as $file ) {
				if ( $file instanceof SplFileInfo && $file->isFile() ) {
					++$count;
				}
			}
		} catch ( Exception $e ) {
			return $count;
		}
		return $count;
	}
}
