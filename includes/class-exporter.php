<?php
/**
 * Export orchestration.
 *
 * @package Aouwal_Static_Export
 */

defined( 'ABSPATH' ) || exit;

/**
 * Class AOUWAL_Exporter
 */
class AOUWAL_Exporter {

	/**
	 * Jobs option name.
	 *
	 * @var string
	 */
	const JOBS_OPTION = 'aouwal_jobs';

	/**
	 * Option that stores the restored active job.
	 *
	 * @var string
	 */
	const ACTIVE_OPTION = 'aouwal_active_job';

	/**
	 * Job phase while URLs are being discovered.
	 *
	 * @var string
	 */
	const PHASE_DISCOVER = 'discover';

	/**
	 * Job phase while the queue is being processed.
	 *
	 * @var string
	 */
	const PHASE_CRAWL = 'crawl';

	/**
	 * Job phase while files are written and the ZIP is built.
	 *
	 * @var string
	 */
	const PHASE_FINALIZE = 'finalize';

	/**
	 * Job phase while the queue is paused but resumable.
	 *
	 * @var string
	 */
	const PHASE_PAUSED = 'paused';

	/**
	 * Job phase when the ZIP was built.
	 *
	 * @var string
	 */
	const PHASE_DONE = 'done';

	/**
	 * Job phase when the user stopped the export.
	 *
	 * @var string
	 */
	const PHASE_CANCELLED = 'cancelled';

	/**
	 * Option holding the export lock.
	 *
	 * @var string
	 */
	const LOCK_OPTION = 'aouwal_export_lock';

	/**
	 * Seconds without a heartbeat before a lock is considered stale.
	 *
	 * @var int
	 */
	const LOCK_STALE = 1200;

	/**
	 * Writer.
	 *
	 * @var AOUWAL_Writer
	 */
	protected $writer;

	/**
	 * Constructor.
	 */
	public function __construct() {
		$this->writer = new AOUWAL_Writer();
	}

	/**
	 * Job items table name.
	 *
	 * @return string
	 */
	public function table() {
		global $wpdb;
		return $wpdb->prefix . 'aouwal_job_items';
	}

	/**
	 * Export mode for this run.
	 *
	 * @return string "full" or "changed".
	 */
	public function mode() {
		return ( 'changed' === AOUWAL_Settings::get( 'export_mode', 'full' ) ) ? 'changed' : 'full';
	}

	/**
	 * Absolute base directory for all export artifacts.
	 *
	 * Defaults to a subdirectory of the WordPress uploads directory, in line
	 * with core's own export storage. The `aouwal_export_dir` filter mirrors
	 * `wp_privacy_exports_dir`, so a site can relocate exports outside the web
	 * root (for example on Nginx, where .htaccess does not apply).
	 *
	 * @return string Directory path without a trailing slash, or empty on error.
	 */
	public static function base_dir() {
		$uploads = wp_upload_dir();
		if ( ! empty( $uploads['error'] ) || empty( $uploads['basedir'] ) ) {
			return '';
		}
		$default = trailingslashit( $uploads['basedir'] ) . 'aouwal-static-site-export';

		/**
		 * Filters the directory used to store export files.
		 *
		 * Return an absolute path outside the web root to keep export
		 * artifacts unreachable by direct URL on any web server. The path
		 * must be writable by the web server user.
		 *
		 * @param string $default Default export directory.
		 */
		$dir = apply_filters( 'aouwal_export_dir', $default );
		if ( ! is_string( $dir ) || '' === trim( $dir ) ) {
			return $default;
		}
		return untrailingslashit( $dir );
	}

	/**
	 * Every directory an export may legitimately live in.
	 *
	 * Includes the resolved base and the default uploads location, so jobs
	 * created before an `aouwal_export_dir` filter was added stay
	 * downloadable. Never broadens access beyond these two plugin-owned paths.
	 *
	 * @return string[]
	 */
	public static function storage_dirs() {
		$dirs = array();

		$base = self::base_dir();
		if ( '' !== $base ) {
			$dirs[] = $base;
		}

		$uploads = wp_upload_dir();
		if ( empty( $uploads['error'] ) && ! empty( $uploads['basedir'] ) ) {
			$dirs[] = trailingslashit( $uploads['basedir'] ) . 'aouwal-static-site-export';
		}

		return array_values( array_unique( array_filter( $dirs ) ) );
	}

	/**
	 * Signed, expiring download URL for a job ZIP.
	 *
	 * Served via admin-post with a WP nonce (12-24h lifetime) and a
	 * manage_options capability check. The URL stops working when the
	 * nonce expires or when the job is pruned.
	 *
	 * @param string $job_id Job ID.
	 * @return string
	 */
	public function get_download_url( $job_id ) {
		$job_id = preg_replace( '/[^a-f0-9]/', '', strtolower( (string) $job_id ) );
		$nonce  = wp_create_nonce( 'aouwal_download_' . $job_id );
		return add_query_arg(
			array(
				'action'   => 'aouwal_download',
				'job_id'   => $job_id,
				'_wpnonce' => $nonce,
			),
			admin_url( 'admin-post.php' )
		);
	}

	/**
	 * Drop index.php + .htaccess guards into the export base directory.
	 *
	 * Direct URLs are never advertised in the UI. On Apache these files deny
	 * direct access entirely; on Nginx they are inert, so the signed download
	 * URL is the gate. Relocate with the `aouwal_export_dir` filter to keep
	 * artifacts outside the web root on any server.
	 *
	 * @param string $base Absolute base directory.
	 * @return void
	 */
	protected function protect_base_dir( $base ) {
		if ( '' === $base ) {
			return;
		}
		if ( ! function_exists( 'WP_Filesystem' ) ) {
			require_once ABSPATH . 'wp-admin/includes/file.php';
		}
		global $wp_filesystem;
		if ( ! ( $wp_filesystem instanceof WP_Filesystem_Base ) ) {
			if ( ! function_exists( 'WP_Filesystem' ) || ! WP_Filesystem() ) {
				return;
			}
			global $wp_filesystem;
		}
		if ( ! ( $wp_filesystem instanceof WP_Filesystem_Base ) ) {
			return;
		}
		$index = trailingslashit( $base ) . 'index.php';
		if ( ! $wp_filesystem->exists( $index ) ) {
			$wp_filesystem->put_contents( $index, "<?php\n// Silence is golden.\n", FS_CHMOD_FILE );
		}
		$htaccess = trailingslashit( $base ) . '.htaccess';
		if ( ! $wp_filesystem->exists( $htaccess ) ) {
			$rules = "<IfModule mod_authz_core.c>\n\tRequire all denied\n</IfModule>\n<IfModule !mod_authz_core.c>\n\tOrder deny,allow\n\tDeny from all\n</IfModule>\n";
			$wp_filesystem->put_contents( $htaccess, $rules, FS_CHMOD_FILE );
		}
	}

	/**
	 * Drop cached copies of the export lock.
	 *
	 * The lock option is not autoloaded, so a request that read it while it was
	 * missing keeps a "notoptions" entry. Another request can create the lock
	 * in between, and the stale entry would make the heartbeat believe the lock
	 * is gone.
	 *
	 * @return void
	 */
	protected function forget_lock_cache() {
		$this->forget_option_cache( self::LOCK_OPTION );
	}

	/**
	 * Drop cached copies of one plugin option after a cross-request write.
	 *
	 * The plugin options are stored with autoload off, so deleting the
	 * per-option cache entry (and the "notoptions" entry) is enough. Clearing
	 * alloptions would force the next get_option() call to reload every
	 * autoloaded option on the site. On an install where an older version
	 * left the option autoloaded, the alloptions cache is cleared as well so
	 * the stale copy cannot win.
	 *
	 * @param string $option Option name.
	 * @return void
	 */
	protected function forget_option_cache( $option ) {
		wp_cache_delete( $option, 'options' );
		wp_cache_delete( 'notoptions', 'options' );
		$alloptions = wp_cache_get( 'alloptions', 'options' );
		if ( is_array( $alloptions ) && array_key_exists( $option, $alloptions ) ) {
			wp_cache_delete( 'alloptions', 'options' );
		}
	}

	/**
	 * Current export lock, if it is not stale.
	 *
	 * @return array{job_id:string,time:int,pid:int}|null
	 */
	public function lock_info() {
		$this->forget_lock_cache();
		$lock = get_option( self::LOCK_OPTION, array() );
		if ( ! is_array( $lock ) || empty( $lock['time'] ) ) {
			return null;
		}
		if ( ( time() - (int) $lock['time'] ) > self::LOCK_STALE ) {
			// Delete only the stale value that was just read. An unconditional
			// delete could remove a fresh lock another request acquired in
			// between, which would let two exports run at once.
			if ( $this->delete_lock_if( $lock ) ) {
				return null;
			}

			$lock = get_option( self::LOCK_OPTION, array() );
			if ( ! is_array( $lock ) || empty( $lock['time'] ) || ( time() - (int) $lock['time'] ) > self::LOCK_STALE ) {
				return null;
			}
		}
		return array(
			'job_id' => isset( $lock['job_id'] ) ? (string) $lock['job_id'] : '',
			'time'   => (int) $lock['time'],
			'pid'    => isset( $lock['pid'] ) ? (int) $lock['pid'] : 0,
		);
	}

	/**
	 * Replace the lock only while it still holds an expected value.
	 *
	 * @param array $expected Value that was read before this call.
	 * @param array $data     New lock value.
	 * @return bool True when this request won the compare-and-swap.
	 */
	protected function update_lock_if( array $expected, array $data ) {
		global $wpdb;
		// phpcs:disable WordPress.DB.PreparedSQL.InterpolatedNotPrepared -- Core options table; values are prepared.
		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery,WordPress.DB.DirectDatabaseQuery.NoCaching,WordPress.DB.PreparedSQL.NotPrepared,PluginCheck.Security.DirectDB.UnescapedDBParameter -- Atomic lock compare-and-swap on the options table; values are prepared.
		$updated = $wpdb->query(
			$wpdb->prepare(
				"UPDATE {$wpdb->options} SET option_value = %s WHERE option_name = %s AND option_value = %s",
				maybe_serialize( $data ),
				self::LOCK_OPTION,
				maybe_serialize( $expected )
			)
		);
		// phpcs:enable WordPress.DB.PreparedSQL.InterpolatedNotPrepared
		$this->forget_option_cache( self::LOCK_OPTION );

		if ( 1 === (int) $updated ) {
			return true;
		}

		// An UPDATE that writes the same value reports 0 affected rows. Treat
		// that as success when the stored value is already the intended one.
		$current = get_option( self::LOCK_OPTION, array() );
		return is_array( $current ) && maybe_serialize( $current ) === maybe_serialize( $data );
	}

	/**
	 * Delete the lock only while it still holds an expected value.
	 *
	 * @param array $expected Value that was read before this call.
	 * @return bool True when this request deleted it.
	 */
	protected function delete_lock_if( array $expected ) {
		global $wpdb;
		// phpcs:disable WordPress.DB.PreparedSQL.InterpolatedNotPrepared -- Core options table; values are prepared.
		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery,WordPress.DB.DirectDatabaseQuery.NoCaching,WordPress.DB.PreparedSQL.NotPrepared,PluginCheck.Security.DirectDB.UnescapedDBParameter -- Atomic lock compare-and-delete on the options table; values are prepared.
		$deleted = $wpdb->query(
			$wpdb->prepare(
				"DELETE FROM {$wpdb->options} WHERE option_name = %s AND option_value = %s",
				self::LOCK_OPTION,
				maybe_serialize( $expected )
			)
		);
		// phpcs:enable WordPress.DB.PreparedSQL.InterpolatedNotPrepared
		$this->forget_option_cache( self::LOCK_OPTION );

		if ( 1 === (int) $deleted ) {
			return true;
		}

		// The row may already be gone because another request released it.
		// That is success; a different value means the lock moved on.
		return false === get_option( self::LOCK_OPTION, false );
	}

	/**
	 * Create the lock only when no row exists.
	 *
	 * Core add_option() uses INSERT ... ON DUPLICATE KEY UPDATE, so two
	 * concurrent requests can both "add" the same option and the second one
	 * overwrites the first lock. A plain INSERT fails on the unique
	 * option_name key, which gives exactly one winner.
	 *
	 * @param array $data Lock value.
	 * @return bool True when this request created the row.
	 */
	protected function create_lock( array $data ) {
		global $wpdb;
		$suppress = $wpdb->suppress_errors( true );
		// phpcs:disable WordPress.DB.PreparedSQL.InterpolatedNotPrepared -- Core options table; values are prepared.
		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery,WordPress.DB.DirectDatabaseQuery.NoCaching,WordPress.DB.PreparedSQL.NotPrepared,PluginCheck.Security.DirectDB.UnescapedDBParameter -- Atomic lock insert on the options table; values are prepared.
		$inserted = $wpdb->query(
			$wpdb->prepare(
				"INSERT INTO {$wpdb->options} (option_name, option_value, autoload) VALUES (%s, %s, 'no')",
				self::LOCK_OPTION,
				maybe_serialize( $data )
			)
		);
		// phpcs:enable WordPress.DB.PreparedSQL.InterpolatedNotPrepared
		$wpdb->suppress_errors( $suppress );
		$this->forget_lock_cache();

		return 1 === (int) $inserted;
	}

	/**
	 * Take the export lock for a job.
	 *
	 * A second process gets a WP_Error instead of a second crawl. The same job
	 * may refresh its own lock, which is what resume after pause does.
	 *
	 * @param string $job_id Job ID.
	 * @return true|WP_Error
	 */
	protected function acquire_lock( $job_id ) {
		$data = array(
			'job_id' => (string) $job_id,
			'time'   => time(),
			'pid'    => $this->process_id(),
		);

		// add_option() is not atomic on modern WordPress: it uses INSERT ...
		// ON DUPLICATE KEY UPDATE and overwrites an existing lock. A plain
		// INSERT fails on the unique option_name key instead.
		if ( $this->create_lock( $data ) ) {
			return true;
		}

		$this->forget_lock_cache();
		$current = get_option( self::LOCK_OPTION, array() );
		$stale   = ! is_array( $current ) || empty( $current['time'] ) || ( time() - (int) $current['time'] ) > self::LOCK_STALE;

		if ( ! $stale && isset( $current['job_id'] ) && (string) $current['job_id'] !== (string) $job_id ) {
			return $this->lock_error( $current );
		}

		// Take over a stale lock, or refresh this job's own lock, only when the
		// stored value is still the one just read. A conditional UPDATE closes
		// the read-then-write window between two starting requests.
		if ( $this->update_lock_if( is_array( $current ) ? $current : array(), $data ) ) {
			return true;
		}

		$again = get_option( self::LOCK_OPTION, array() );
		if ( is_array( $again ) && isset( $again['job_id'] ) && (string) $again['job_id'] === (string) $job_id ) {
			return true;
		}

		// The lock disappeared between the read and the swap (another request
		// released a stale lock). Try to create it once more before failing.
		if ( empty( $again ) && $this->create_lock( $data ) ) {
			return true;
		}

		return $this->lock_error( is_array( $again ) ? $again : array() );
	}

	/**
	 * Build the locked-job error.
	 *
	 * @param array $lock Lock row.
	 * @return WP_Error
	 */
	protected function lock_error( array $lock ) {
		return new WP_Error(
			'aouwal_export_locked',
			sprintf(
				/* translators: 1: job ID, 2: human time difference. */
				__( 'Another export is already running (job %1$s, started %2$s ago). Wait for it to finish or cancel it first.', 'aouwal-static-site-export' ),
				isset( $lock['job_id'] ) ? (string) $lock['job_id'] : '',
				human_time_diff( isset( $lock['time'] ) ? (int) $lock['time'] : time(), time() )
			)
		);
	}

	/**
	 * Current process ID when the host allows getmypid().
	 *
	 * Some hosts disable getmypid() through disable_functions; the lock only
	 * uses the PID for diagnostics, so 0 is a safe fallback.
	 *
	 * @return int
	 */
	protected function process_id() {
		return function_exists( 'getmypid' ) ? (int) getmypid() : 0;
	}

	/**
	 * Refresh the lock timestamp while a crawl is making progress.
	 *
	 * The write is conditional on the lock still holding the value that was
	 * read. If another request took the lock over, this returns false and the
	 * caller must stop instead of continuing a second crawl.
	 *
	 * @param string $job_id Job ID.
	 * @return bool True when the lock still belongs to this job.
	 */
	protected function heartbeat_lock( $job_id ) {
		$lock = $this->lock_info();
		if ( ! $lock || $lock['job_id'] !== (string) $job_id ) {
			return false;
		}

		return $this->update_lock_if(
			$lock,
			array(
				'job_id' => (string) $job_id,
				'time'   => time(),
				'pid'    => $this->process_id(),
			)
		);
	}

	/**
	 * Keep the lock for this job, or prove that it cannot be kept.
	 *
	 * A batch or finalize request must own the lock before it writes anything.
	 * When the heartbeat fails because the row is missing or stale, trying to
	 * acquire again restores ownership without stealing a fresh lock from
	 * another job. A fresh lock owned by a different job still refuses.
	 *
	 * @param string $job_id Job ID.
	 * @return bool True when this request owns the lock.
	 */
	protected function ensure_lock( $job_id ) {
		if ( $this->heartbeat_lock( $job_id ) ) {
			return true;
		}

		$lock = $this->acquire_lock( $job_id );
		return ! is_wp_error( $lock );
	}

	/**
	 * Release the lock, optionally only when it belongs to this job.
	 *
	 * The delete is conditional on the value that was read, so a lock acquired
	 * by another request between the read and the delete is left alone.
	 *
	 * @param string $job_id Job ID, or an empty string to force release.
	 * @return bool True when the lock is gone or belonged to another job.
	 */
	public function release_lock( $job_id = '' ) {
		$this->forget_lock_cache();
		$lock = get_option( self::LOCK_OPTION, array() );

		if ( '' !== $job_id ) {
			if ( is_array( $lock ) && isset( $lock['job_id'] ) && (string) $lock['job_id'] !== (string) $job_id ) {
				return false;
			}
		}

		if ( ! is_array( $lock ) ) {
			delete_option( self::LOCK_OPTION );
			return true;
		}

		if ( $this->delete_lock_if( $lock ) ) {
			return true;
		}

		// A concurrent request replaced the lock. Release only if the current
		// value still belongs to this job, otherwise leave it alone.
		$current = get_option( self::LOCK_OPTION, array() );
		if ( ! is_array( $current ) || empty( $current['job_id'] ) ) {
			return true;
		}
		return (string) $current['job_id'] !== (string) $job_id;
	}

	/*
	 * -------------------------------------------------------------------
	 * Job lifecycle
	 * -------------------------------------------------------------------
	 */

	/**
	 * Start a new export job.
	 *
	 * @return array|WP_Error Job data or error.
	 */
	public function start() {
		if ( ! AOUWAL_Zip::available() ) {
			return new WP_Error( 'aouwal_zip_missing', __( 'The PHP zip extension is not available.', 'aouwal-static-site-export' ) );
		}

		$job_id = substr( md5( uniqid( (string) wp_rand(), true ) ), 0, 20 );

		$base = self::base_dir();
		if ( '' === $base ) {
			return new WP_Error( 'aouwal_uploads', __( 'Could not determine the export directory.', 'aouwal-static-site-export' ) );
		}

		$output   = $base . '/' . $job_id . '/site';
		$zip_path = $base . '/' . $job_id . '.zip';

		if ( ! wp_mkdir_p( $output ) ) {
			return new WP_Error( 'aouwal_mkdir', __( 'Could not create the export directory.', 'aouwal-static-site-export' ) );
		}

		$lock = $this->acquire_lock( $job_id );
		if ( is_wp_error( $lock ) ) {
			$this->cleanup_output(
				array(
					'output_dir' => $output,
					'zip_path'   => $zip_path,
				)
			);
			return $lock;
		}
		if ( is_wp_error( $lock ) ) {
			return $lock;
		}

		global $wpdb;
		$wpdb->query( $wpdb->prepare( 'DELETE FROM ' . $this->table() . ' WHERE job_id = %s', $job_id ) ); // phpcs:ignore WordPress.DB.PreparedSQL.NotPrepared,WordPress.DB.DirectDatabaseQuery.DirectQuery,WordPress.DB.DirectDatabaseQuery.NoCaching,PluginCheck.Security.DirectDB.UnescapedDBParameter -- Custom job-queue table ($wpdb->prefix + static name); values are prepared.

		$this->writer->set_output_dir( $output );

		$mode      = $this->mode();
		$signature = AOUWAL_Export_State::signature();
		$baseline  = ( 'changed' === $mode ) ? AOUWAL_Export_State::baseline() : null;
		$reuse     = false;

		// Start from the previous export when it is still valid for this
		// site. A failed copy falls back to a full export, so the result is
		// never a half-populated directory.
		if ( $baseline && $baseline['signature'] === $signature && is_dir( $baseline['output_dir'] ) ) {
			$reuse = $this->writer->copy_dir( $baseline['output_dir'], $output );
		}

		$discovery = new AOUWAL_URL_Discovery();

		$job = array(
			'id'           => $job_id,
			'started'      => current_time( 'mysql' ),
			'environment'  => class_exists( 'AOUWAL_Environment' ) ? AOUWAL_Environment::active() : 'production',
			'public_url'   => (string) AOUWAL_Settings::get( 'public_url', '' ),
			'phase'        => self::PHASE_DISCOVER,
			'output_dir'   => $output,
			'zip_path'     => $zip_path,
			'notice'       => array(),
			'mode'         => $mode,
			'signature'    => $signature,
			'baseline_job' => $reuse ? (string) $baseline['job_id'] : '',
			'reused'       => $reuse ? 1 : 0,
			'heartbeat'    => time(),
			'discover'     => array(
				'tasks'      => $discovery->discovery_tasks(),
				'task'       => 0,
				'cursor'     => 0,
				'urls'       => 0,
				'estimate'   => $discovery->estimate_total(),
				'assets'     => false,
				'done'       => false,
				'rules'      => array(
					'evaluated' => 0,
					'included'  => 0,
					'excluded'  => 0,
					'by_rule'   => array(),
				),
				'duplicates' => 0,
			),
			'finalize'     => array(
				'stage'      => '404',
				'started'    => false,
				'zip_ready'  => false,
				'zip_offset' => 0,
				'zip_total'  => 0,
				'zip_bytes'  => 0,
				'notices'    => array(),
				'failed'     => array(),
				'post_done'  => false,
			),
			'stats'        => array(
				'html_in'          => 0,
				'html_out'         => 0,
				'gzip_files'       => 0,
				'gzip_bytes'       => 0,
				'images_converted' => 0,
				'images_bytes_in'  => 0,
				'images_bytes_out' => 0,
				'images_skipped'   => 0,
				'images_budget'    => 0,
				'images_reasons'   => array(),
			),
		);
		$this->save_job( $job );
		$this->prune_old_jobs( $base, $job_id );
		$this->protect_base_dir( $base );

		do_action( 'aouwal_export_started', $job_id, $job );

		return array(
			'job_id' => $job_id,
			'total'  => 0,
			'counts' => $this->counts( $job_id ),
		);
	}

	/**
	 * Discover URLs in chunks and insert them into the queue.
	 *
	 * @param string $job_id Job ID.
	 * @param array  $job    Job row.
	 * @return array
	 */
	protected function process_discovery_batch( $job_id, array $job ) {
		$state = isset( $job['discover'] ) && is_array( $job['discover'] ) ? $job['discover'] : array();
		$tasks = isset( $state['tasks'] ) && is_array( $state['tasks'] ) ? $state['tasks'] : array();

		if ( empty( $tasks ) ) {
			$state['done']   = true;
			$job['discover'] = $state;
			$job['phase']    = self::PHASE_CRAWL;
			if ( ! $this->save_job_safe( $job_id, $job ) ) {
				return $this->stopped_result( $job_id );
			}
			return array(
				'done'   => false,
				'counts' => $this->counts( $job_id ),
			);
		}

		$task_index = isset( $state['task'] ) ? (int) $state['task'] : 0;
		$cursor     = isset( $state['cursor'] ) ? (int) $state['cursor'] : 0;
		$task       = isset( $tasks[ $task_index ] ) ? (array) $tasks[ $task_index ] : array();
		$chunk_size = (int) apply_filters( 'aouwal_discovery_chunk_size', 200, $job_id, $task );

		$discovery = new AOUWAL_URL_Discovery();
		$chunk     = $discovery->discover_chunk( $task, $cursor, max( 20, $chunk_size ) );
		$items     = isset( $chunk['items'] ) ? (array) $chunk['items'] : array();
		$urls      = array_keys( $items );
		$meta      = array();
		$states    = array();

		if ( 'changed' === ( isset( $job['mode'] ) ? $job['mode'] : 'full' ) && ! empty( $job['baseline_job'] ) && ! empty( $urls ) ) {
			$states = AOUWAL_Export_State::get_many( 'page', $urls );
		}

		foreach ( $items as $url => $item ) {
			$fingerprint  = isset( $item['fingerprint'] ) ? (string) $item['fingerprint'] : '';
			$meta[ $url ] = array(
				'fingerprint' => $fingerprint,
				'skip'        => false,
			);

			if ( empty( $states[ $url ] ) || '' === $fingerprint ) {
				continue;
			}
			if ( (string) $states[ $url ]->fingerprint !== $fingerprint ) {
				continue;
			}
			if ( $this->writer->exists( $this->writer->url_to_local_path( $url, 'page' ) ) ) {
				$meta[ $url ]['skip'] = true;
			}
		}

		$inserted = $this->insert_items( $job_id, $urls, 'page', '', $meta );

		$state['rules']      = $this->merge_rule_stats(
			isset( $state['rules'] ) && is_array( $state['rules'] ) ? $state['rules'] : array(),
			isset( $chunk['rules'] ) && is_array( $chunk['rules'] ) ? $chunk['rules'] : array()
		);
		$state['duplicates'] = ( isset( $state['duplicates'] ) ? (int) $state['duplicates'] : 0 ) + max( 0, count( $urls ) - (int) $inserted );

		$state['urls']   = ( isset( $state['urls'] ) ? (int) $state['urls'] : 0 ) + $inserted;
		$state['cursor'] = (int) $chunk['cursor'];
		$finished        = ! empty( $chunk['done'] );

		if ( $finished ) {
			++$task_index;
			$state['cursor'] = 0;
		}

		$state['task']    = $task_index;
		$job['discover']  = $state;
		$job['heartbeat'] = time();

		if ( $task_index >= count( $tasks ) ) {
			$this->queue_baseline_assets( $job );
			$job['discover']['done']   = true;
			$job['discover']['assets'] = true;
			$job['phase']              = self::PHASE_CRAWL;
		}

		if ( ! $this->save_job_safe( $job_id, $job ) ) {
			return $this->stopped_result( $job_id );
		}

		return array(
			'done'     => false,
			'phase'    => $job['phase'],
			'counts'   => $this->counts( $job_id ),
			'discover' => array(
				'urls'     => (int) $job['discover']['urls'],
				'estimate' => (int) ( isset( $job['discover']['estimate'] ) ? $job['discover']['estimate'] : 0 ),
			),
		);
	}

	/**
	 * Add one discovery chunk's rule counters to the running totals.
	 *
	 * @param array $total Running totals.
	 * @param array $chunk Chunk counters.
	 * @return array
	 */
	protected function merge_rule_stats( array $total, array $chunk ) {
		$total += array(
			'evaluated' => 0,
			'included'  => 0,
			'excluded'  => 0,
			'by_rule'   => array(),
		);

		foreach ( array( 'evaluated', 'included', 'excluded' ) as $key ) {
			if ( isset( $chunk[ $key ] ) ) {
				$total[ $key ] = (int) $total[ $key ] + (int) $chunk[ $key ];
			}
		}

		if ( ! empty( $chunk['by_rule'] ) && is_array( $chunk['by_rule'] ) ) {
			foreach ( $chunk['by_rule'] as $rule => $count ) {
				$total['by_rule'][ $rule ] = ( isset( $total['by_rule'][ $rule ] ) ? (int) $total['by_rule'][ $rule ] : 0 ) + (int) $count;
			}
		}

		return $total;
	}

	/**
	 * Re-queue assets from the baseline export for a changed-only run.
	 *
	 * @param array $job Job row (passed by reference).
	 * @return void
	 */
	protected function queue_baseline_assets( array &$job ) {
		if ( empty( $job['baseline_job'] ) || ! empty( $job['discover']['assets'] ) ) {
			return;
		}

		$assets = array();
		foreach ( AOUWAL_Export_State::rows_for_job( (string) $job['baseline_job'] ) as $row ) {
			if ( 'asset' === $row->item_type ) {
				$assets[] = (string) $row->source_url;
			}
		}
		foreach ( $this->errored_assets( (string) $job['baseline_job'] ) as $url ) {
			$assets[] = $url;
		}
		$this->insert_items( (string) $job['id'], $assets, 'asset' );
	}

	/**
	 * Asset URLs that failed in a finished job.
	 *
	 * @param string $job_id Job ID.
	 * @return string[]
	 */
	protected function errored_assets( $job_id ) {
		global $wpdb;
		$table = $this->table();

		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery,WordPress.DB.DirectDatabaseQuery.NoCaching,PluginCheck.Security.DirectDB.UnescapedDBParameter -- Custom job-queue table; one indexed read per changed-only run. Values are prepared.
		$urls = $wpdb->get_col(
			$wpdb->prepare(
				"SELECT source_url FROM {$table} WHERE job_id = %s AND item_type = 'asset' AND status = 'error'", // phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared
				$job_id
			)
		);

		return array_map( 'strval', (array) $urls );
	}

	/**
	 * Process a batch of pending items.
	 *
	 * @param string $job_id Job ID.
	 * @param int    $limit  Max items.
	 * @return array|WP_Error
	 */
	public function process_batch( $job_id, $limit = 5 ) {
		$job = $this->get_job( $job_id );
		if ( ! $job ) {
			return new WP_Error( 'aouwal_no_job', __( 'Export job not found.', 'aouwal-static-site-export' ) );
		}

		if ( ! $this->ensure_lock( $job_id ) ) {
			return new WP_Error(
				'aouwal_export_lock_lost',
				__( 'This export lost its lock to another request. Reload the Export screen and check the job status before continuing.', 'aouwal-static-site-export' )
			);
		}

		// A pause or cancel arrives in a different request. Honour it before
		// touching the queue, then check again after the batch below.
		if ( self::PHASE_CANCELLED === $job['phase'] ) {
			$counts = $this->counts( $job_id );
			$this->cleanup_output( $job );
			$this->delete_queue( $job_id );
			return array(
				'done'      => true,
				'cancelled' => true,
				'counts'    => $counts,
			);
		}

		if ( self::PHASE_PAUSED === $job['phase'] ) {
			return array(
				'done'   => false,
				'paused' => true,
				'counts' => $this->counts( $job_id ),
			);
		}

		if ( self::PHASE_DISCOVER === $job['phase'] ) {
			return $this->process_discovery_batch( $job_id, $job );
		}

		if ( self::PHASE_FINALIZE === $job['phase'] ) {
			return array(
				'done'   => true,
				'counts' => $this->counts( $job_id ),
			);
		}

		global $wpdb;
		$table = $this->table();

		$this->writer->set_output_dir( $job['output_dir'] );
		$this->writer->reset_stats();
		if ( class_exists( 'AOUWAL_Image_Optimizer' ) ) {
			AOUWAL_Image_Optimizer::reset_stats();
		}

		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery,WordPress.DB.DirectDatabaseQuery.NoCaching,PluginCheck.Security.DirectDB.UnescapedDBParameter -- Custom job-queue table ($wpdb->prefix + static name); queue state changes every batch so caching cannot persist across requests. Values are prepared.
		$items = $wpdb->get_results(
			$wpdb->prepare(
				"SELECT * FROM {$table} WHERE job_id = %s AND status = 'pending' ORDER BY item_type = 'asset' ASC, id ASC LIMIT %d", // phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared
				$job_id,
				$limit
			)
		);

		if ( empty( $items ) ) {
			return array(
				'done'   => true,
				'counts' => $this->counts( $job_id ),
			);
		}

		$log       = array();
		$processed = 0;
		$last_lock = time();
		foreach ( $items as $item ) {
			// A batch can run for minutes when retries and long timeouts are
			// configured. Refresh ownership while it works, not only at entry.
			// The lock was already verified on entry; refresh every five items
			// (after the first) and at least once a minute.
			if ( ( $processed > 0 && 0 === $processed % 5 ) || ( time() - $last_lock ) >= 60 ) {
				if ( ! $this->ensure_lock( $job_id ) ) {
					return new WP_Error(
						'aouwal_export_lock_lost',
						__( 'This export lost its lock to another request. Reload the Export screen and check the job status before continuing.', 'aouwal-static-site-export' )
					);
				}
				$last_lock = time();
			}

			if ( 'page' === $item->item_type ) {
				$this->process_page_item( $job_id, $item, $log );
			} else {
				$this->process_asset_item( $job_id, $item, $log );
			}
			++$processed;
		}

		if ( ! $this->ensure_lock( $job_id ) ) {
			return new WP_Error(
				'aouwal_export_lock_lost',
				__( 'This export lost its lock to another request. Reload the Export screen and check the job status before continuing.', 'aouwal-static-site-export' )
			);
		}

		$writer_delta = $this->writer->get_stats();
		$image_delta  = class_exists( 'AOUWAL_Image_Optimizer' ) ? AOUWAL_Image_Optimizer::stats() : array();

		$counts = $this->counts( $job_id );

		// The pause or cancel may have landed while this batch was running.
		// The jobs option was read earlier in this request, so drop the cached
		// copy to observe the other request's write. Without this an in-flight
		// batch could recreate the output that cancel() just deleted.
		$this->forget_jobs_cache();
		$raw_jobs = get_option( self::JOBS_OPTION, array() );
		$fresh    = ( is_array( $raw_jobs ) && isset( $raw_jobs[ $job_id ] ) ) ? (array) $raw_jobs[ $job_id ] : null;

		if ( $fresh && self::PHASE_CANCELLED === $fresh['phase'] ) {
			$this->cleanup_output( $fresh );
			$this->delete_queue( $job_id );
			return array(
				'done'      => true,
				'cancelled' => true,
				'counts'    => $counts,
			);
		}

		if ( $fresh && self::PHASE_PAUSED === $fresh['phase'] ) {
			// Keep the stats of the work that finished before the pause.
			$fresh = $this->apply_writer_stats( $fresh, $writer_delta );
			$fresh = $this->apply_image_stats( $fresh, $image_delta );
			$this->save_job_safe( $job_id, $fresh );
			$this->reset_batch_stats();
			return array(
				'done'   => false,
				'paused' => true,
				'counts' => $counts,
				'log'    => array_values( array_filter( $log ) ),
			);
		}

		if ( $fresh ) {
			// Merge stats and the heartbeat into one job write instead of two
			// serialized option updates per batch.
			$fresh              = $this->apply_writer_stats( $fresh, $writer_delta );
			$fresh              = $this->apply_image_stats( $fresh, $image_delta );
			$fresh['heartbeat'] = time();
			$this->save_job( $fresh, is_array( $raw_jobs ) ? maybe_serialize( $raw_jobs ) : '' );
		}
		$this->reset_batch_stats();

		return array(
			'done'   => ( $counts['pending'] < 1 ),
			'counts' => $counts,
			'log'    => array_values( array_filter( $log ) ),
		);
	}

	/**
	 * Finalize a job: extras, redirects, sitemap, zip.
	 *
	 * @param string $job_id Job ID.
	 * @return array|WP_Error
	 */
	/**
	 * Finalize a job in resumable stages.
	 *
	 * The ZIP and extras are written in bounded steps. Each call advances at
	 * most one stage or one ZIP chunk, so the admin AJAX loop and WP-CLI can
	 * call this method until it returns done.
	 *
	 * @param string $job_id Job ID.
	 * @return array|WP_Error
	 */
	public function finalize( $job_id ) {
		$job = $this->get_job( $job_id );
		if ( ! $job ) {
			return new WP_Error( 'aouwal_no_job', __( 'Export job not found.', 'aouwal-static-site-export' ) );
		}

		// Never package a stopped job. A paused export still has pending rows
		// and a cancelled one has no output left to zip.
		if ( self::PHASE_CANCELLED === $job['phase'] ) {
			$counts = $this->counts( $job_id );
			$this->cleanup_output( $job );
			$this->delete_queue( $job_id );
			$this->release_lock( $job_id );
			return array(
				'done'      => true,
				'cancelled' => true,
				'counts'    => $counts,
			);
		}

		if ( self::PHASE_PAUSED === $job['phase'] ) {
			$this->release_lock( $job_id );
			return array(
				'done'   => false,
				'paused' => true,
				'counts' => $this->counts( $job_id ),
			);
		}

		$this->writer->set_output_dir( $job['output_dir'] );
		$counts = $this->counts( $job_id );
		if ( $counts['pending'] > 0 ) {
			return array(
				'done'   => false,
				'counts' => $counts,
			);
		}

		if ( self::PHASE_DISCOVER === $job['phase'] && ( empty( $job['discover']['done'] ) ) ) {
			return array(
				'done'   => false,
				'counts' => $counts,
			);
		}

		if ( self::PHASE_DONE === $job['phase'] ) {
			return array(
				'done'   => true,
				'counts' => $counts,
				'zip'    => $this->get_download_url( $job_id ),
				'log'    => isset( $job['notice'] ) ? (array) $job['notice'] : array(),
			);
		}

		$job['finalize'] = $this->finalize_state( $job );

		if ( empty( $job['finalize']['started'] ) ) {
			$this->writer->reset_stats();
			$job['finalize']['started'] = true;
		}

		// ZIP packaging spans many requests. Refresh the lock before the first
		// finalize write and again before every step, otherwise the lock can go
		// stale after 20 minutes and a second export can start while this one is
		// still packing.
		if ( ! $this->ensure_lock( $job_id ) ) {
			return new WP_Error(
				'aouwal_export_lock_lost',
				__( 'This export lost its lock to another request. Reload the Export screen and check the job status before continuing.', 'aouwal-static-site-export' )
			);
		}

		$job['phase']     = self::PHASE_FINALIZE;
		$job['heartbeat'] = time();
		if ( ! $this->save_job_safe( $job_id, $job ) ) {
			// A concurrent request finished the job between the read above and
			// this write. Return its result instead of reporting a pause.
			$fresh = $this->get_job( $job_id );
			if ( $fresh && self::PHASE_DONE === $fresh['phase'] ) {
				return array(
					'done'   => true,
					'counts' => $counts,
					'zip'    => $this->get_download_url( $job_id ),
					'log'    => isset( $fresh['notice'] ) ? (array) $fresh['notice'] : array(),
				);
			}
			return $this->stopped_result( $job_id );
		}

		$budget    = max( 1, (int) apply_filters( 'aouwal_finalize_budget', 15, $job_id ) );
		$deadline  = time() + $budget;
		$last_lock = time();

		do {
			$job = $this->get_job( $job_id );
			if ( ! $job ) {
				return new WP_Error( 'aouwal_no_job', __( 'Export job not found.', 'aouwal-static-site-export' ) );
			}

			if ( self::PHASE_CANCELLED === $job['phase'] ) {
				$counts = $this->counts( $job_id );
				$this->cleanup_output( $job );
				$this->delete_queue( $job_id );
				$this->release_lock( $job_id );
				return array(
					'done'      => true,
					'cancelled' => true,
					'counts'    => $counts,
				);
			}

			if ( self::PHASE_PAUSED === $job['phase'] ) {
				$this->release_lock( $job_id );
				return array(
					'done'   => false,
					'paused' => true,
					'counts' => $this->counts( $job_id ),
				);
			}

			$job['finalize'] = $this->finalize_state( $job );
			if ( ! empty( $job['finalize']['post_done'] ) ) {
				// The post stage already finished, but the stored phase is still
				// finalize: a concurrent request read the row before the post
				// stage wrote PHASE_DONE and saved its own phase back. Repair it
				// instead of breaking here, which used to stall the job forever.
				if ( self::PHASE_DONE !== $job['phase'] ) {
					$job['phase']     = self::PHASE_DONE;
					$job['heartbeat'] = time();
					$this->save_job_safe( $job_id, $job );
				}
				// The request that ran the post stage released the lock itself.
				// Releasing again is idempotent and clears the case where the
				// stale phase save also kept the lock alive.
				$this->release_lock( $job_id );
				break;
			}
			if ( self::PHASE_DONE === $job['phase'] ) {
				break;
			}

			// The lock was refreshed on entry; a finalize request is capped by
			// the budget, so re-check once a minute for unusually slow steps.
			if ( ( time() - $last_lock ) >= 60 ) {
				if ( ! $this->ensure_lock( $job_id ) ) {
					return new WP_Error(
						'aouwal_export_lock_lost',
						__( 'This export lost its lock to another request. Reload the Export screen and check the job status before continuing.', 'aouwal-static-site-export' )
					);
				}
				$last_lock = time();
			}

			$step = $this->finalize_step( $job_id, $job );
			if ( is_wp_error( $step ) ) {
				return $step;
			}
			if ( empty( $step['continue'] ) ) {
				break;
			}
		} while ( time() < $deadline );

		$writer_delta = $this->writer->get_stats();
		$image_delta  = class_exists( 'AOUWAL_Image_Optimizer' ) ? AOUWAL_Image_Optimizer::stats() : array();
		$stats_dirty  = ( ! empty( $writer_delta ) && 0 !== array_sum( $writer_delta ) )
			|| ! empty( $image_delta['converted'] ) || ! empty( $image_delta['skipped'] ) || ! empty( $image_delta['budget'] );

		$job = $this->get_job( $job_id );
		if ( $job && $stats_dirty ) {
			$job = $this->apply_writer_stats( $job, $writer_delta );
			$job = $this->apply_image_stats( $job, $image_delta );
			$this->save_job_safe( $job_id, $job );
			$fresh = $this->get_job( $job_id );
			if ( $fresh ) {
				$job = $fresh;
			}
		}
		$this->reset_batch_stats();

		$counts = $this->counts( $job_id );
		$done   = $job && self::PHASE_DONE === $job['phase'];

		$result = array(
			'done'     => $done,
			'counts'   => $counts,
			'log'      => isset( $job['notice'] ) ? (array) $job['notice'] : array(),
			'finalize' => array(
				'stage'  => isset( $job['finalize']['stage'] ) ? (string) $job['finalize']['stage'] : '',
				'packed' => isset( $job['finalize']['zip_offset'] ) ? (int) $job['finalize']['zip_offset'] : 0,
				'total'  => isset( $job['finalize']['zip_total'] ) ? (int) $job['finalize']['zip_total'] : 0,
				'bytes'  => isset( $job['finalize']['zip_bytes'] ) ? (int) $job['finalize']['zip_bytes'] : 0,
			),
		);

		if ( $done ) {
			$result['zip']    = $this->get_download_url( $job_id );
			$result['health'] = $this->health( $job_id );
			$result['deploy'] = isset( $job['deploy'] ) ? (array) $job['deploy'] : array();
		}

		return $result;
	}

	/**
	 * Default finalize state, merged with whatever the job already has.
	 *
	 * @param array $job Job row.
	 * @return array
	 */
	protected function finalize_state( array $job ) {
		$defaults = array(
			'stage'      => '404',
			'started'    => false,
			'zip_ready'  => false,
			'zip_offset' => 0,
			'zip_total'  => 0,
			'zip_bytes'  => 0,
			'notices'    => array(),
			'failed'     => array(),
			'post_done'  => false,
		);

		return array_merge( $defaults, isset( $job['finalize'] ) && is_array( $job['finalize'] ) ? $job['finalize'] : array() );
	}

	/**
	 * Advance one finalize stage or one ZIP chunk.
	 *
	 * @param string $job_id Job ID.
	 * @param array  $job    Job row.
	 * @return array|WP_Error Step result with a continue flag.
	 */
	protected function finalize_step( $job_id, array $job ) {
		$fin   = $this->finalize_state( $job );
		$stage = (string) $fin['stage'];

		if ( 'post' === $stage ) {
			return $this->finalize_post( $job_id, $job );
		}

		if ( 'zip' === $stage ) {
			return $this->finalize_zip( $job_id, $job );
		}

		$result = $this->finalize_extras_stage( $job_id, $stage );
		if ( is_wp_error( $result ) ) {
			return $result;
		}

		$job = $this->get_job( $job_id );
		if ( ! $job ) {
			return new WP_Error( 'aouwal_no_job', __( 'Export job not found.', 'aouwal-static-site-export' ) );
		}
		$job['finalize'] = $this->finalize_state( $job );

		if ( ! empty( $result['notice'] ) ) {
			$job['finalize']['notices'][] = (string) $result['notice'];
		}
		if ( ! empty( $result['failed'] ) ) {
			$job['finalize']['failed'][] = (string) $result['failed'];
		}
		$job['finalize']['stage'] = $this->next_finalize_stage( $stage );
		$job['heartbeat']         = time();
		if ( ! $this->save_job_safe( $job_id, $job ) ) {
			// A pause or cancel landed during this stage. Leave the row alone;
			// the caller re-reads it and stops.
			return array( 'continue' => true );
		}

		return array( 'continue' => true );
	}

	/**
	 * Next stage after one extras stage.
	 *
	 * @param string $stage Current stage.
	 * @return string
	 */
	protected function next_finalize_stage( $stage ) {
		$stages = array( '404', 'sitemap', 'robots', 'llms', 'search', 'pagefind', 'redirects', 'headers', 'zip', 'post' );
		$index  = array_search( $stage, $stages, true );
		if ( false === $index || ! isset( $stages[ $index + 1 ] ) ) {
			return 'post';
		}
		return $stages[ $index + 1 ];
	}

	/**
	 * Write one generated file.
	 *
	 * @param string $job_id Job ID.
	 * @param string $stage  Stage name.
	 * @return array{notice?:string,failed?:string}|WP_Error
	 */
	protected function finalize_extras_stage( $job_id, $stage ) {
		$result = array();

		if ( '404' === $stage ) {
			$page = $this->build_404( $job_id );
			if ( ! $this->writer->write( '404.html', $page['html'] ) ) {
				$result['failed'] = '404.html';
			}
			if ( ! empty( $page['notice'] ) ) {
				$result['notice'] = (string) $page['notice'];
			}
			return $result;
		}

		if ( 'sitemap' === $stage ) {
			if ( ! AOUWAL_Settings::get( 'generate_sitemap' ) ) {
				return $result;
			}
			$sitemap = $this->write_sitemap( $job_id );
			if ( is_wp_error( $sitemap ) ) {
				$result['failed'] = 'sitemap.xml';
			} elseif ( ! empty( $sitemap['index'] ) ) {
				$result['notice'] = sprintf(
					/* translators: 1: number of child sitemaps, 2: number of URLs. */
					__( 'sitemap.xml is an index for %1$s child sitemaps (%2$s URLs).', 'aouwal-static-site-export' ),
					number_format_i18n( (int) $sitemap['files'] - 1 ),
					number_format_i18n( (int) $sitemap['urls'] )
				);
			}
			return $result;
		}

		if ( 'robots' === $stage ) {
			if ( AOUWAL_Settings::get( 'generate_robots' ) && ! $this->writer->write( 'robots.txt', $this->build_robots() ) ) {
				$result['failed'] = 'robots.txt';
			}
			return $result;
		}

		if ( 'llms' === $stage ) {
			if ( ! AOUWAL_Settings::get( 'generate_llms' ) ) {
				return $result;
			}
			$llms = $this->build_llms( $job_id );
			if ( ! empty( $llms['failed'] ) ) {
				$result['failed'] = 'llms.txt';
			} elseif ( $llms['count'] > 0 ) {
				$result['notice'] = sprintf(
					/* translators: %s: number of links in llms.txt. */
					_n(
						'llms.txt lists %s page for AI crawlers.',
						'llms.txt lists %s pages for AI crawlers.',
						(int) $llms['count'],
						'aouwal-static-site-export'
					),
					number_format_i18n( (int) $llms['count'] )
				);
			}
			return $result;
		}

		if ( 'search' === $stage ) {
			$search_engine = AOUWAL_Settings::search_engine();
			if ( ! in_array( $search_engine, array( 'builtin', 'fuse' ), true ) ) {
				return $result;
			}
			$search = $this->build_search_index( $job_id );
			if ( $search['count'] > 0 ) {
				$result['notice'] = sprintf(
					/* translators: %s: number of pages in the search index. */
					_n(
						'Static search index contains %s page.',
						'Static search index contains %s pages.',
						(int) $search['count'],
						'aouwal-static-site-export'
					),
					number_format_i18n( (int) $search['count'] )
				);
			}
			if ( $search['truncated'] ) {
				$result['notice'] = trim(
					( isset( $result['notice'] ) ? $result['notice'] . ' ' : '' ) . sprintf(
						/* translators: %s: index size limit in megabytes. */
						__( 'The index reached the %s MB limit, so later pages were not indexed.', 'aouwal-static-site-export' ),
						number_format_i18n( (int) AOUWAL_Settings::get( 'search_index_max_mb', 5 ) )
					)
				);
			}
			if ( ! empty( $search['failed'] ) ) {
				$result['failed'] = implode( ', ', $search['failed'] );
			}
			return $result;
		}

		if ( 'pagefind' === $stage ) {
			if ( ! AOUWAL_Pagefind::enabled() ) {
				return $result;
			}
			$job              = $this->get_job( $job_id );
			$output           = isset( $job['output_dir'] ) ? (string) $job['output_dir'] : '';
			$build            = AOUWAL_Pagefind::build( $output );
			$result['notice'] = $build['message'];
			if ( ! empty( $build['ok'] ) ) {
				// The pages normally carry the widget already. Inject again in
				// case the binary only became available after the crawl.
				AOUWAL_Pagefind::inject( $output );
			} elseif ( ! is_file( untrailingslashit( $output ) . '/pagefind/pagefind-ui.js' ) ) {
				// No working bundle exists, so dead asset tags must go. A failed
				// rebuild keeps the previous bundle and its references.
				AOUWAL_Pagefind::strip_references( $output );
			}
			// A missing binary or a failed build never fails the export: the
			// static site is still complete and usable without search.
			return $result;
		}

		if ( 'redirects' === $stage ) {
			if ( AOUWAL_Settings::get( 'preserve_redirects' ) && ! $this->writer->write( '_redirects', $this->build_redirects() ) ) {
				$result['failed'] = '_redirects';
			}
			return $result;
		}

		if ( 'headers' === $stage ) {
			if ( AOUWAL_Settings::get( 'generate_headers' ) && ! $this->writer->write( '_headers', $this->build_headers() ) ) {
				$result['failed'] = '_headers';
			}
			if ( AOUWAL_Settings::get( 'generate_htaccess' ) && ! $this->writer->write( '.htaccess', AOUWAL_Server_Rules::apache() ) ) {
				$result['failed'] = '.htaccess';
			}
			return $result;
		}

		return $result;
	}

	/**
	 * Build search-index.json and copy the local search assets.
	 *
	 * Only exported pages enter the index, so URL rules and post type choices
	 * are already applied. The index is capped; a capped export still finishes.
	 *
	 * @param string $job_id Job ID.
	 * @return array{count:int,truncated:bool,failed:string[]}
	 */
	protected function build_search_index( $job_id ) {
		global $wpdb;
		$table = $this->table();

		$max     = max( 1, min( 50, (int) AOUWAL_Settings::get( 'search_index_max_mb', 5 ) ) ) * MB_IN_BYTES;
		$target  = $this->writer->abs_path( 'search-index.json' );
		$tmp     = $target . '.tmp';
		$failed  = array();
		$count   = 0;
		$bytes   = 0;
		$cursor  = 0;
		$more    = true;
		$trunc   = false;
		$started = false;

		try {
			$out = new SplFileObject( $tmp, 'wb' );
			$out->fwrite( '{"version":1,"pages":[' );
			$bytes  += 21;
			$started = true;
		} catch ( RuntimeException $e ) {
			$out = null;
		}

		if ( $started && $out ) {
			while ( $more ) {
				// phpcs:disable WordPress.DB.PreparedSQL.InterpolatedNotPrepared -- Table name is built from the prefix; values are prepared.
				// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery,WordPress.DB.DirectDatabaseQuery.NoCaching,WordPress.DB.PreparedSQL.NotPrepared,PluginCheck.Security.DirectDB.UnescapedDBParameter -- Custom job-queue table; values are prepared.
				$rows = $wpdb->get_results(
					$wpdb->prepare(
						"SELECT id, source_url, local_path FROM {$table} WHERE job_id = %s AND item_type = 'page' AND status IN ('done','skipped') AND id > %d ORDER BY id ASC LIMIT 200",
						$job_id,
						$cursor
					)
				);
				// phpcs:enable WordPress.DB.PreparedSQL.InterpolatedNotPrepared

				if ( empty( $rows ) ) {
					break;
				}

				foreach ( $rows as $row ) {
					$cursor = (int) $row->id;
					$local  = ltrim( (string) $row->local_path, '/' );
					if ( ! preg_match( '/\.html?$/i', $local ) ) {
						continue;
					}
					$file = $this->writer->abs_path( $local );
					if ( ! is_file( $file ) ) {
						continue;
					}

					$html = file_get_contents( $file ); // phpcs:ignore WordPress.WP.AlternativeFunctions.file_get_contents_file_get_contents -- Local exported page.
					if ( ! is_string( $html ) || '' === trim( $html ) ) {
						continue;
					}

					$entry   = $this->search_page_data( $html, (string) $row->source_url );
					$encoded = (string) wp_json_encode( $entry );
					$length  = strlen( $encoded ) + 1;

					if ( $bytes + $length > $max - 256 ) {
						$trunc = true;
						$more  = false;
						break 2;
					}

					try {
						if ( $count > 0 ) {
							$out->fwrite( ',' );
							++$bytes;
						}
						$out->fwrite( $encoded );
					} catch ( RuntimeException $e ) {
						$started = false;
						break 2;
					}

					$bytes += $length;
					++$count;
				}

				if ( count( $rows ) < 200 ) {
					$more = false;
				}
			}

			if ( $started && $out ) {
				try {
					$out->fwrite( '],"count":' . $count . ',"truncated":' . ( $trunc ? 'true' : 'false' ) . '}' );
				} catch ( RuntimeException $e ) {
					$started = false;
				}
			}
		}

		if ( $started && $out ) {
			$fs = AOUWAL_Writer::filesystem_instance();
			if ( ! $fs || ! $fs->move( $tmp, $target, true ) ) {
				$failed[] = 'search-index.json';
			}
		} else {
			$failed[] = 'search-index.json';
		}
		if ( is_file( $tmp ) ) {
			$fs = AOUWAL_Writer::filesystem_instance();
			if ( $fs ) {
				$fs->delete( $tmp );
			}
		}

		$assets = array(
			'assets/aouwal-search.css' => AOUWAL_PLUGIN_DIR . 'assets/search.css',
		);
		if ( 'fuse' === AOUWAL_Settings::search_engine() ) {
			$assets['assets/aouwal-fuse.js']   = AOUWAL_PLUGIN_DIR . 'assets/vendor/fuse.min.js';
			$assets['assets/aouwal-search.js'] = AOUWAL_PLUGIN_DIR . 'assets/search-fuse.js';
		} else {
			$assets['assets/aouwal-search.js'] = AOUWAL_PLUGIN_DIR . 'assets/search.js';
		}
		foreach ( $assets as $target => $source ) {
			if ( ! is_readable( $source ) ) {
				$failed[] = $target;
				continue;
			}
			$body = file_get_contents( $source ); // phpcs:ignore WordPress.WP.AlternativeFunctions.file_get_contents_file_get_contents -- Local plugin file copied into the export.
			if ( ! is_string( $body ) || ! $this->writer->write( $target, $body ) ) {
				$failed[] = $target;
			}
		}

		return array(
			'count'     => $count,
			'truncated' => $trunc,
			'failed'    => $failed,
		);
	}

	/**
	 * Extract title, URL, excerpt, headings and searchable text from one page.
	 *
	 * @param string $html       Page HTML.
	 * @param string $source_url Source URL.
	 * @return array{url:string,title:string,excerpt:string,headings:string[],text:string}
	 */
	protected function search_page_data( $html, $source_url ) {
		$url = AOUWAL_URL_Rules::relative_path( $source_url );
		if ( '' === $url ) {
			$url = '/';
		}

		$title    = '';
		$excerpt  = '';
		$headings = array();
		$text     = '';

		$dom    = new DOMDocument();
		$libxml = libxml_use_internal_errors( true );
		$loaded = $dom->loadHTML( '<?xml encoding="utf-8" ?>' . $html );
		libxml_clear_errors();
		libxml_use_internal_errors( $libxml );

		if ( $loaded ) {
			$xpath   = new DOMXPath( $dom );
			$title   = trim( (string) $xpath->evaluate( 'string(//title[1])' ) );
			$desc    = trim( (string) $xpath->evaluate( 'string(//meta[translate(@name,"DESCRIPTION","description")="description"]/@content)' ) );
			$excerpt = $desc;

			foreach ( array( 'h1', 'h2', 'h3' ) as $tag ) {
				foreach ( $xpath->query( '//' . $tag ) as $node ) {
					$heading = trim( preg_replace( '/\s+/u', ' ', (string) $node->textContent ) ); // phpcs:ignore WordPress.NamingConventions.ValidVariableName.UsedPropertyNotSnakeCase
					if ( '' !== $heading && ! in_array( $heading, $headings, true ) ) {
						$headings[] = $heading;
					}
					if ( count( $headings ) >= 10 ) {
						break 2;
					}
				}
			}

			$remove = $xpath->query( '//body//*[self::script or self::style or self::noscript or self::svg or self::nav or self::footer or self::header or self::form]' );
			if ( $remove ) {
				foreach ( iterator_to_array( $remove ) as $node ) {
					if ( $node->parentNode ) {
						$node->parentNode->removeChild( $node );
					}
				}
			}

			$body = $xpath->query( '//body[1]' );
			if ( $body->length ) {
				$text = trim( preg_replace( '/\s+/u', ' ', (string) $body->item( 0 )->textContent ) ); // phpcs:ignore WordPress.NamingConventions.ValidVariableName.UsedPropertyNotSnakeCase
			}
		}

		if ( '' === $title ) {
			$path  = (string) wp_parse_url( $source_url, PHP_URL_PATH );
			$title = '' !== trim( $path, '/' ) ? basename( untrailingslashit( $path ) ) : get_bloginfo( 'name' );
		}
		if ( '' === $excerpt ) {
			$excerpt = mb_substr( $text, 0, 200 );
		}

		return array(
			'url'      => $url,
			'title'    => $title,
			'excerpt'  => $excerpt,
			'headings' => $headings,
			'text'     => mb_substr( $text, 0, 1500 ),
			'language' => $this->search_page_language( $source_url ),
		);
	}

	/**
	 * Language code for one indexed page URL.
	 *
	 * Uses the active multilingual plugin when available (path prefix match,
	 * default language fallback) and stays empty on single-language sites.
	 * The aouwal_search_page_language filter can override the value.
	 *
	 * @param string $source_url Source URL.
	 * @return string
	 */
	protected function search_page_language( $source_url ) {
		$language = '';
		if ( class_exists( 'AOUWAL_Multilingual' ) && AOUWAL_Multilingual::is_active() ) {
			$path     = rawurldecode( (string) wp_parse_url( (string) $source_url, PHP_URL_PATH ) );
			$best     = '';
			$best_len = -1;
			foreach ( (array) AOUWAL_Multilingual::languages() as $code => $entry ) {
				$lang_path = isset( $entry['path'] ) ? (string) $entry['path'] : '';
				if ( '' === $lang_path ) {
					$match = ( '' === $best );
					$len   = 0;
				} else {
					$len   = strlen( $lang_path );
					$match = ( $path === $lang_path || 0 === strpos( $path, $lang_path . '/' ) );
				}
				if ( $match && $len > $best_len ) {
					$best     = (string) $code;
					$best_len = $len;
				}
			}
			$language = '' !== $best ? $best : (string) AOUWAL_Multilingual::default_code();
		}

		return (string) apply_filters( 'aouwal_search_page_language', $language, (string) $source_url );
	}

	/**
	 * Advance the ZIP stage by one bounded chunk.
	 *
	 * @param string $job_id Job ID.
	 * @param array  $job    Job row.
	 * @return array|WP_Error
	 */
	protected function finalize_zip( $job_id, array $job ) {
		$fin      = $this->finalize_state( $job );
		$zip      = new AOUWAL_Zip();
		$manifest = dirname( (string) $job['output_dir'] ) . '/zip-manifest.txt';

		if ( empty( $fin['external_restored'] ) ) {
			$failed_external                      = $this->restore_failed_external_assets( $job_id, (string) $job['output_dir'] );
			$job['finalize']                      = $this->finalize_state( $job );
			$job['finalize']['external_restored'] = true;
			$job['finalize']['external_failed']   = (int) $failed_external['count'];
			$job['finalize']['external_hosts']    = (string) $failed_external['hosts'];
			if ( $failed_external['count'] > 0 ) {
				$this->refresh_gzip_sidecars( (string) $job['output_dir'] );
			}
			if ( ! $this->save_job_safe( $job_id, $job ) ) {
				return array( 'continue' => true );
			}
			$fin = $this->finalize_state( $job );
		}

		if ( empty( $fin['images_rewritten'] ) ) {
			$rewritten                                 = $this->apply_image_rewrites( $job_id, (string) $job['output_dir'] );
			$job['finalize']                           = $this->finalize_state( $job );
			$job['finalize']['images_rewritten']       = true;
			$job['finalize']['images_rewritten_count'] = (int) $rewritten;
			if ( $rewritten > 0 ) {
				$this->refresh_gzip_sidecars( (string) $job['output_dir'] );
			}
			if ( ! $this->save_job_safe( $job_id, $job ) ) {
				return array( 'continue' => true );
			}
			$fin = $this->finalize_state( $job );
		}

		if ( empty( $fin['zip_ready'] ) ) {
			$info = $zip->manifest( (string) $job['output_dir'], $manifest );
			if ( is_wp_error( $info ) ) {
				return $info;
			}
			$job['finalize']               = $this->finalize_state( $job );
			$job['finalize']['zip_ready']  = true;
			$job['finalize']['zip_total']  = (int) $info['files'];
			$job['finalize']['zip_bytes']  = (int) $info['bytes'];
			$job['finalize']['zip_offset'] = 0;
			$job['heartbeat']              = time();
			if ( ! $this->save_job_safe( $job_id, $job ) ) {
				return array( 'continue' => true );
			}
			return array( 'continue' => true );
		}

		$chunk = $zip->zip_chunk(
			(string) $job['output_dir'],
			(string) $job['zip_path'],
			$manifest,
			(int) $fin['zip_offset'],
			max( 1, (int) apply_filters( 'aouwal_zip_chunk_limit', 200, $job_id ) ),
			10
		);
		if ( is_wp_error( $chunk ) ) {
			// Do not leave a partial archive that a later request or a user
			// could mistake for the finished export. Reset the packaging state
			// so a retry starts a fresh archive.
			$fs = AOUWAL_Writer::filesystem_instance();
			if ( $fs && $fs->exists( (string) $job['zip_path'] ) ) {
				$fs->delete( (string) $job['zip_path'] );
			}
			$zip->delete_manifest( $manifest );

			$job['finalize']               = $this->finalize_state( $job );
			$job['finalize']['zip_ready']  = false;
			$job['finalize']['zip_offset'] = 0;
			$job['finalize']['zip_total']  = 0;
			$job['notice'][]               = $chunk->get_error_message();
			$this->save_job_safe( $job_id, $job );

			return $chunk;
		}

		$job = $this->get_job( $job_id );
		if ( ! $job ) {
			return new WP_Error( 'aouwal_no_job', __( 'Export job not found.', 'aouwal-static-site-export' ) );
		}
		$job['finalize']               = $this->finalize_state( $job );
		$job['finalize']['zip_offset'] = (int) $chunk['offset'];
		$job['heartbeat']              = time();

		if ( ! empty( $chunk['done'] ) ) {
			if ( ! $zip->verify( (string) $job['zip_path'], (int) $job['finalize']['zip_total'] ) ) {
				return new WP_Error( 'aouwal_zip_verify', __( 'The ZIP archive did not contain every exported file.', 'aouwal-static-site-export' ) );
			}
			$job['finalize']['stage'] = 'post';
			$zip->delete_manifest( $manifest );
		}

		if ( ! $this->save_job_safe( $job_id, $job ) ) {
			return array( 'continue' => true );
		}
		return array( 'continue' => true );
	}

	/**
	 * Rewrite HTML references to converted WebP siblings.
	 *
	 * The original file stays in the export for CSS references and as a
	 * fallback; only img/srcset/picture references in HTML are rewritten, and
	 * only when the .webp file exists.
	 *
	 * @param string $job_id Job ID.
	 * @param string $root   Output directory.
	 * @return int Number of files rewritten.
	 */
	protected function apply_image_rewrites( $job_id, $root ) {
		if ( ! class_exists( 'AOUWAL_Image_Optimizer' ) || 'webp' !== AOUWAL_Image_Optimizer::mode() || ! is_dir( $root ) ) {
			return 0;
		}

		global $wpdb;
		$table = $this->table();
		// phpcs:disable WordPress.DB.PreparedSQL.InterpolatedNotPrepared -- Table name is built from the prefix; the job ID is prepared.
		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery,WordPress.DB.DirectDatabaseQuery.NoCaching,WordPress.DB.PreparedSQL.NotPrepared,PluginCheck.Security.DirectDB.UnescapedDBParameter -- Custom job-queue table; values are prepared.
		$rows = $wpdb->get_results(
			$wpdb->prepare(
				"SELECT local_path FROM {$table} WHERE job_id = %s AND item_type = 'asset' AND status IN ('done','skipped') AND ( local_path LIKE %s OR local_path LIKE %s OR local_path LIKE %s )",
				$job_id,
				'%.jpg',
				'%.jpeg',
				'%.png'
			)
		);
		// phpcs:enable WordPress.DB.PreparedSQL.InterpolatedNotPrepared

		$map = array();
		foreach ( (array) $rows as $row ) {
			$local = ltrim( (string) $row->local_path, '/' );
			$webp  = preg_replace( '/\.(?:jpe?g|png)$/i', '.webp', $local );
			if ( is_string( $webp ) && $webp !== $local && is_file( untrailingslashit( $root ) . '/' . $webp ) ) {
				$map[ $local ] = $webp;
			}
		}

		if ( empty( $map ) ) {
			return 0;
		}

		$count    = 0;
		$iterator = new RecursiveIteratorIterator(
			new RecursiveDirectoryIterator( untrailingslashit( $root ), FilesystemIterator::SKIP_DOTS )
		);

		foreach ( $iterator as $file ) {
			if ( ! $file->isFile() || ! in_array( strtolower( $file->getExtension() ), array( 'html', 'htm' ), true ) ) {
				continue;
			}
			$path = $file->getPathname();
			$text = file_get_contents( $path ); // phpcs:ignore WordPress.WP.AlternativeFunctions.file_get_contents_file_get_contents -- Local exported file.
			if ( ! is_string( $text ) || '' === $text ) {
				continue;
			}
			$before = $text;
			foreach ( $map as $local => $webp ) {
				$pattern = '~(?:(?:\.\.?/)*|/)?' . preg_quote( $local, '~' ) . '~';
				$text    = (string) preg_replace( $pattern, $webp, $text );
			}
			if ( $text !== $before ) {
				file_put_contents( $path, $text ); // phpcs:ignore WordPress.WP.AlternativeFunctions.file_system_operations_file_put_contents -- Local exported file, same path.
				++$count;
			}
		}

		return $count;
	}

	/**
	 * Restore the original URL for failed external assets before packaging.
	 *
	 * Pages are written before an asset is fetched, so a failed external
	 * download would otherwise leave a link to a file that does not exist.
	 *
	 * @param string $job_id Job ID.
	 * @param string $root   Output directory.
	 * @return array{count:int,hosts:string}
	 */
	protected function restore_failed_external_assets( $job_id, $root ) {
		global $wpdb;
		$table = $this->table();

		// phpcs:disable WordPress.DB.PreparedSQL.InterpolatedNotPrepared -- Table name is built from the prefix; the job ID is prepared.
		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery,WordPress.DB.DirectDatabaseQuery.NoCaching,WordPress.DB.PreparedSQL.NotPrepared,PluginCheck.Security.DirectDB.UnescapedDBParameter -- Custom job-queue table; values are prepared.
		$rows = $wpdb->get_results(
			$wpdb->prepare(
				"SELECT source_url, local_path FROM {$table} WHERE job_id = %s AND item_type = 'asset' AND status = 'error'",
				$job_id
			)
		);
		// phpcs:enable WordPress.DB.PreparedSQL.InterpolatedNotPrepared

		$map = array();
		foreach ( (array) $rows as $row ) {
			$url = (string) $row->source_url;
			if ( ! AOUWAL_External_Assets::is_allowed( $url ) ) {
				continue;
			}
			$local = ltrim( (string) $row->local_path, '/' );
			if ( '' !== $local ) {
				$map[ $local ] = $url;
			}
		}

		if ( empty( $map ) || ! is_dir( $root ) ) {
			return array(
				'count' => 0,
				'hosts' => '',
			);
		}

		$hosts = array();
		foreach ( $map as $url ) {
			$host = (string) wp_parse_url( $url, PHP_URL_HOST );
			if ( '' !== $host ) {
				$hosts[ $host ] = true;
			}
		}

		$iterator = new RecursiveIteratorIterator(
			new RecursiveDirectoryIterator( untrailingslashit( $root ), FilesystemIterator::SKIP_DOTS )
		);

		foreach ( $iterator as $file ) {
			if ( ! $file->isFile() || ! in_array( strtolower( $file->getExtension() ), array( 'html', 'htm', 'css' ), true ) ) {
				continue;
			}
			$path = $file->getPathname();
			$text = file_get_contents( $path ); // phpcs:ignore WordPress.WP.AlternativeFunctions.file_get_contents_file_get_contents -- Local exported file.
			if ( ! is_string( $text ) || '' === $text ) {
				continue;
			}
			$before = $text;
			foreach ( $map as $local => $url ) {
				$pattern = '~(?:(?:\.\.?/)*|/)?' . preg_quote( $local, '~' ) . '~';
				$text    = (string) preg_replace( $pattern, $url, $text );
			}
			if ( $text !== $before ) {
				file_put_contents( $path, $text ); // phpcs:ignore WordPress.WP.AlternativeFunctions.file_system_operations_file_put_contents -- Local exported file, same path.
			}
		}

		return array(
			'count' => count( $map ),
			'hosts' => implode( ', ', array_keys( $hosts ) ),
		);
	}

	/**
	 * Finish notices, state, baseline, deployment and mark the job done.
	 *
	 * @param string $job_id Job ID.
	 * @param array  $job    Job row.
	 * @return array|WP_Error
	 */
	protected function finalize_post( $job_id, array $job ) {
		$fin     = $this->finalize_state( $job );
		$counts  = $this->counts( $job_id );
		$health  = $this->health( $job_id );
		$notices = isset( $fin['notices'] ) ? (array) $fin['notices'] : array();

		if ( 0 === $counts['done'] ) {
			$notices[] = __( 'No pages were exported. Check your post type settings.', 'aouwal-static-site-export' );
		}

		if ( $counts['error'] > 0 ) {
			$reasons = array();
			foreach ( $health['reasons'] as $reason => $number ) {
				/* translators: 1: number of failed items, 2: failure reason such as "HTTP 503" or "timeout". */
				$reasons[] = sprintf( __( '%1$d× %2$s', 'aouwal-static-site-export' ), (int) $number, (string) $reason );
			}
			$notices[] = sprintf(
				/* translators: 1: number of failed pages or assets, 2: comma-separated list of failure reasons. */
				_n(
					'%1$s item could not be exported (%2$s). See the health report on the Export screen for each URL.',
					'%1$s items could not be exported (%2$s). See the health report on the Export screen for each URL.',
					$counts['error'],
					'aouwal-static-site-export'
				),
				number_format_i18n( $counts['error'] ),
				implode( ', ', $reasons )
			);
		}

		if ( ! empty( $fin['external_failed'] ) ) {
			$notices[] = sprintf(
				/* translators: 1: number of failed external assets, 2: comma-separated hosts. */
				_n(
					'%1$s external asset could not be mirrored (%2$s). Its original URL was kept.',
					'%1$s external assets could not be mirrored (%2$s). Their original URLs were kept.',
					(int) $fin['external_failed'],
					'aouwal-static-site-export'
				),
				number_format_i18n( (int) $fin['external_failed'] ),
				(string) ( isset( $fin['external_hosts'] ) ? $fin['external_hosts'] : '' )
			);
		}

		$image_stats = isset( $job['stats'] ) && is_array( $job['stats'] ) ? $job['stats'] : array();
		if ( ! empty( $image_stats['images_converted'] ) ) {
			$in        = isset( $image_stats['images_bytes_in'] ) ? (int) $image_stats['images_bytes_in'] : 0;
			$out       = isset( $image_stats['images_bytes_out'] ) ? (int) $image_stats['images_bytes_out'] : 0;
			$saved     = $in > 0 ? max( 0, (int) round( ( ( $in - $out ) / $in ) * 100 ) ) : 0;
			$notices[] = sprintf(
				/* translators: 1: number of images, 2: original size, 3: new size, 4: percentage saved. */
				__( 'Images: %1$d optimized, %2$s to %3$s (%4$d%% smaller).', 'aouwal-static-site-export' ),
				(int) $image_stats['images_converted'],
				size_format( $in ),
				size_format( $out ),
				$saved
			);
		}
		if ( ! empty( $image_stats['images_skipped'] ) ) {
			$notices[] = sprintf(
				/* translators: 1: number of skipped images, 2: comma-separated reasons. */
				__( 'Images: %1$d skipped (%2$s); the originals were kept.', 'aouwal-static-site-export' ),
				(int) $image_stats['images_skipped'],
				implode( ', ', array_keys( (array) ( isset( $image_stats['images_reasons'] ) ? $image_stats['images_reasons'] : array() ) ) )
			);
		}
		if ( ! empty( $image_stats['images_budget'] ) ) {
			$notices[] = __( 'Image optimization stopped early to stay within the request time or memory budget. Remaining images kept their originals.', 'aouwal-static-site-export' );
		}

		if ( ! empty( $fin['failed'] ) ) {
			$notices[] = sprintf(
				/* translators: %s: comma-separated list of file names. */
				__( 'These files could not be written: %s', 'aouwal-static-site-export' ),
				implode( ', ', array_unique( (array) $fin['failed'] ) )
			);
		}

		$removed = $this->cleanup_orphans( $job_id, $job );
		if ( $removed > 0 ) {
			$notices[] = sprintf(
				/* translators: %s: number of removed files. */
				_n(
					'%s file from the previous export is no longer part of the site and was removed.',
					'%s files from the previous export are no longer part of the site and were removed.',
					$removed,
					'aouwal-static-site-export'
				),
				number_format_i18n( $removed )
			);
		}

		AOUWAL_Export_State::adopt( $job_id, $this->table() );
		AOUWAL_Export_State::set_baseline(
			$job_id,
			$job['output_dir'],
			isset( $job['signature'] ) ? (string) $job['signature'] : AOUWAL_Export_State::signature()
		);

		$this->merge_writer_stats( $job_id );
		$this->merge_image_stats( $job_id );
		$stored       = $this->get_job( $job_id );
		$stats        = ( $stored && isset( $stored['stats'] ) && is_array( $stored['stats'] ) ) ? $stored['stats'] : array();
		$job['stats'] = $stats;

		if ( ! empty( $stats['html_in'] ) && AOUWAL_Settings::get( 'minify_html' ) ) {
			$saved     = max( 0, (int) $stats['html_in'] - (int) $stats['html_out'] );
			$percent   = (int) round( ( $saved / max( 1, (int) $stats['html_in'] ) ) * 100 );
			$notices[] = sprintf(
				/* translators: 1: original HTML size, 2: minified size, 3: percentage saved. */
				__( 'HTML minified: %1$s → %2$s (%3$d%% smaller).', 'aouwal-static-site-export' ),
				size_format( (int) $stats['html_in'] ),
				size_format( (int) $stats['html_out'] ),
				$percent
			);
		}
		if ( AOUWAL_Settings::get( 'gzip_static' ) && ! empty( $stats['gzip_files'] ) ) {
			$notices[] = sprintf(
				/* translators: 1: number of .gz files, 2: total compressed size. */
				__( 'Pre-compressed: %1$d .gz file(s) (%2$s).', 'aouwal-static-site-export' ),
				(int) $stats['gzip_files'],
				size_format( (int) $stats['gzip_bytes'] )
			);
		}

		$rules_stats = isset( $job['discover']['rules'] ) && is_array( $job['discover']['rules'] ) ? $job['discover']['rules'] : array();
		$duplicates  = isset( $job['discover']['duplicates'] ) ? (int) $job['discover']['duplicates'] : 0;
		if ( ! empty( $rules_stats['evaluated'] ) ) {
			$notices[] = AOUWAL_URL_Rules::summary_text( $rules_stats, $duplicates );
		}

		$job['finalize']              = $this->finalize_state( $job );
		$job['finalize']['post_done'] = true;
		$job['phase']                 = self::PHASE_DONE;
		$job['notice']                = $notices;
		$job['finished']              = current_time( 'mysql' );
		if ( ! $this->save_job_safe( $job_id, $job ) ) {
			return $this->stopped_result( $job_id );
		}
		delete_option( self::ACTIVE_OPTION );

		$deploy = array();
		$auto   = AOUWAL_Deploy::auto_targets();
		if ( ! empty( $auto ) ) {
			$deploy = AOUWAL_Deploy::deploy_job( $job_id, $auto );
			if ( ! empty( $deploy ) ) {
				foreach ( $deploy as $row ) {
					$notices[] = (string) $row['message'];
				}
				$stored = $this->get_job( $job_id );
				if ( $stored ) {
					$stored['notice'] = $notices;
					$this->save_job_safe( $job_id, $stored );
				}
				// An automatic deployment is a publication like any other: it
				// has to reach the history, which is also what tells the deploy
				// screen which commit is live.
				$this->record_deploy( $job_id, $deploy );
			}
		}

		$this->release_lock( $job_id );
		$zip = new AOUWAL_Zip();
		$zip->delete_manifest( dirname( (string) $job['output_dir'] ) . '/zip-manifest.txt' );

		do_action( 'aouwal_export_finished', $job_id, $job, $deploy );

		return array(
			'continue'   => false,
			'done'       => true,
			'counts'     => $counts,
			'zip'        => $this->get_download_url( $job_id ),
			'log'        => $notices,
			'health'     => $health,
			'deploy'     => $deploy,
			'rules'      => $rules_stats,
			'duplicates' => $duplicates,
		);
	}


	/**
	 * Add a writer statistics delta to a job array without saving it.
	 *
	 * @param array $job   Job data.
	 * @param array $delta Writer counters from the current request.
	 * @return array Job data with the merged counters.
	 */
	protected function apply_writer_stats( array $job, array $delta ) {
		if ( empty( $delta ) || 0 === array_sum( $delta ) ) {
			return $job;
		}

		$stats = isset( $job['stats'] ) && is_array( $job['stats'] ) ? $job['stats'] : array(
			'html_in'    => 0,
			'html_out'   => 0,
			'gzip_files' => 0,
			'gzip_bytes' => 0,
		);
		foreach ( array( 'html_in', 'html_out', 'gzip_files', 'gzip_bytes' ) as $key ) {
			$stats[ $key ] = ( isset( $stats[ $key ] ) ? (int) $stats[ $key ] : 0 ) + ( isset( $delta[ $key ] ) ? (int) $delta[ $key ] : 0 );
		}
		$job['stats'] = $stats;
		return $job;
	}

	/**
	 * Merge the writer's per-request statistics into the job row.
	 *
	 * The exporter runs one batch per request, so totals have to live on the
	 * job to survive AJAX requests. Called in finalize(); process_batch()
	 * applies the delta before its single end-of-batch job write.
	 *
	 * @param string $job_id Job ID.
	 * @return void
	 */
	protected function merge_writer_stats( $job_id ) {
		$delta = $this->writer->get_stats();
		if ( empty( $delta ) || 0 === array_sum( $delta ) ) {
			return;
		}

		$job = $this->get_job( $job_id );
		if ( ! $job ) {
			return;
		}

		$job = $this->apply_writer_stats( $job, $delta );
		$this->save_job_safe( $job_id, $job );
		$this->writer->reset_stats();
	}

	/**
	 * Reset the per-batch writer and image counters.
	 *
	 * @return void
	 */
	protected function reset_batch_stats() {
		$this->writer->reset_stats();
		if ( class_exists( 'AOUWAL_Image_Optimizer' ) ) {
			AOUWAL_Image_Optimizer::reset_stats();
		}
	}

	/**
	 * Add an image optimizer statistics delta to a job array without saving it.
	 *
	 * @param array $job   Job data.
	 * @param array $delta Image optimizer counters from the current request.
	 * @return array Job data with the merged counters.
	 */
	protected function apply_image_stats( array $job, array $delta ) {
		if ( empty( $delta['converted'] ) && empty( $delta['skipped'] ) && empty( $delta['budget'] ) ) {
			return $job;
		}

		$stats  = isset( $job['stats'] ) && is_array( $job['stats'] ) ? $job['stats'] : array();
		$stats += array(
			'images_converted' => 0,
			'images_bytes_in'  => 0,
			'images_bytes_out' => 0,
			'images_skipped'   => 0,
			'images_budget'    => 0,
			'images_reasons'   => array(),
		);

		$stats['images_converted'] += (int) $delta['converted'];
		$stats['images_bytes_in']  += (int) $delta['bytes_in'];
		$stats['images_bytes_out'] += (int) $delta['bytes_out'];
		$stats['images_skipped']   += (int) $delta['skipped'];
		if ( ! empty( $delta['budget'] ) ) {
			$stats['images_budget'] = 1;
		}
		foreach ( (array) $delta['reasons'] as $reason => $count ) {
			$stats['images_reasons'][ $reason ] = ( isset( $stats['images_reasons'][ $reason ] ) ? (int) $stats['images_reasons'][ $reason ] : 0 ) + (int) $count;
		}

		$job['stats'] = $stats;
		return $job;
	}

	/**
	 * Merge the image optimizer counters into the job row.
	 *
	 * @param string $job_id Job ID.
	 * @return void
	 */
	protected function merge_image_stats( $job_id ) {
		if ( ! class_exists( 'AOUWAL_Image_Optimizer' ) ) {
			return;
		}

		$delta = AOUWAL_Image_Optimizer::stats();
		if ( empty( $delta['converted'] ) && empty( $delta['skipped'] ) && empty( $delta['budget'] ) ) {
			return;
		}

		$job = $this->get_job( $job_id );
		if ( ! $job ) {
			return;
		}

		$job = $this->apply_image_stats( $job, $delta );
		$this->save_job_safe( $job_id, $job );
		AOUWAL_Image_Optimizer::reset_stats();
	}

	/**
	 * Get progress counts.
	 *
	 * @param string $job_id Job ID.
	 * @return array
	 */
	public function counts( $job_id ) {
		global $wpdb;
		$table = $this->table();
		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery,WordPress.DB.DirectDatabaseQuery.NoCaching,PluginCheck.Security.DirectDB.UnescapedDBParameter -- Custom job-queue table ($wpdb->prefix + static name); counts change every batch so caching cannot persist across requests. Values are prepared.
		$rows = $wpdb->get_results(
			$wpdb->prepare( "SELECT status, COUNT(*) AS n FROM {$table} WHERE job_id = %s GROUP BY status", $job_id ), // phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared
			ARRAY_A
		);

		$counts = $this->empty_counts();
		foreach ( (array) $rows as $row ) {
			$status = $row['status'];
			if ( isset( $counts[ $status ] ) ) {
				$counts[ $status ] = (int) $row['n'];
			}
			$counts['total'] += (int) $row['n'];
		}
		return $counts;
	}

	/**
	 * Counts with every bucket at zero.
	 *
	 * @return array
	 */
	protected function empty_counts() {
		return array(
			'pending' => 0,
			'done'    => 0,
			'error'   => 0,
			'skipped' => 0,
			'total'   => 0,
		);
	}

	/*
	 * -------------------------------------------------------------------
	 * Run control: cancel, pause, resume, status
	 * -------------------------------------------------------------------
	 */

	/**
	 * Cancel a running or paused export.
	 *
	 * The queue runs one batch per request, so this cannot abort a batch that
	 * is already in flight. It flips the phase instead, and the next request
	 * acts on it: process_batch() and finalize() both refuse a cancelled job
	 * and repeat the cleanup, which also catches files an in-flight batch
	 * wrote after the first delete.
	 *
	 * Partial output is removed. The job row stays, with a log line naming the
	 * last processed URL, so the reason survives a page reload.
	 *
	 * @param string $job_id Job ID.
	 * @return array|WP_Error
	 */
	public function cancel( $job_id ) {
		$job = $this->get_job( $job_id );
		if ( ! $job ) {
			return new WP_Error( 'aouwal_no_job', __( 'Export job not found.', 'aouwal-static-site-export' ) );
		}

		// Count before the queue is deleted so the response can still show how
		// far the export got.
		$counts = $this->counts( $job_id );

		if ( self::PHASE_CANCELLED === $job['phase'] ) {
			return array(
				'cancelled' => true,
				'phase'     => self::PHASE_CANCELLED,
				'counts'    => $counts,
				'log'       => array(),
			);
		}

		if ( self::PHASE_DONE === $job['phase'] ) {
			return new WP_Error( 'aouwal_job_finished', __( 'This export already finished, so there is nothing to cancel.', 'aouwal-static-site-export' ) );
		}

		$last = $this->last_processed_url( $job_id );
		$line = '' !== $last
			? sprintf(
				/* translators: 1: last processed URL, 2: number of processed items, 3: total number of items. */
				__( 'Export cancelled after %1$s (%2$s of %3$s items processed).', 'aouwal-static-site-export' ),
				$last,
				number_format_i18n( $counts['done'] + $counts['error'] ),
				number_format_i18n( $counts['total'] )
			)
			: __( 'Export cancelled before any item was processed.', 'aouwal-static-site-export' );

		$this->cleanup_output( $job );
		$this->delete_queue( $job_id );
		$this->release_lock( $job_id );

		$job['phase']    = self::PHASE_CANCELLED;
		$job['zip_path'] = '';
		$job['notice']   = array( $line );
		$job['finished'] = current_time( 'mysql' );
		$this->save_job( $job );

		do_action( 'aouwal_export_cancelled', $job_id );

		return array(
			'cancelled' => true,
			'phase'     => self::PHASE_CANCELLED,
			'counts'    => $counts,
			'log'       => array( $line ),
		);
	}

	/**
	 * Promote a finished staging build to production without crawling again.
	 *
	 * The page tree, the ZIP and the queue rows are copied to a new job, and
	 * the staging noindex marker is removed from the HTML. The copy can then be
	 * deployed with the production targets.
	 *
	 * @param string $job_id Source staging job.
	 * @param bool   $deploy Deploy the promoted build to production targets.
	 * @return array|WP_Error
	 */
	public function promote( $job_id, $deploy = false ) {
		if ( ! class_exists( 'AOUWAL_Environment' ) || ! AOUWAL_Environment::is_enabled() ) {
			return new WP_Error( 'aouwal_promote_disabled', __( 'Enable staging and production environments before promoting a build.', 'aouwal-static-site-export' ) );
		}

		$source = $this->get_job( $job_id );
		if ( ! $source || empty( $source['output_dir'] ) ) {
			return new WP_Error( 'aouwal_no_job', __( 'Export job not found.', 'aouwal-static-site-export' ) );
		}
		if ( self::PHASE_DONE !== $source['phase'] ) {
			return new WP_Error( 'aouwal_not_done', __( 'Only a finished export can be promoted.', 'aouwal-static-site-export' ) );
		}
		if ( 'staging' !== AOUWAL_Environment::job_environment( (array) $source ) ) {
			return new WP_Error( 'aouwal_not_staging', __( 'Only a staging build can be promoted to production.', 'aouwal-static-site-export' ) );
		}

		$new_id = substr( md5( uniqid( (string) wp_rand(), true ) ), 0, 20 );
		$base   = self::base_dir();
		if ( '' === $base ) {
			return new WP_Error( 'aouwal_uploads', __( 'Could not determine the export directory.', 'aouwal-static-site-export' ) );
		}

		$output   = $base . '/' . $new_id . '/site';
		$zip_path = $base . '/' . $new_id . '.zip';
		$writer   = new AOUWAL_Writer();
		$writer->set_output_dir( $output );

		if ( ! $writer->copy_dir( (string) $source['output_dir'], $output ) ) {
			return new WP_Error( 'aouwal_promote_copy', __( 'The staging pages could not be copied. Check the export folder permissions.', 'aouwal-static-site-export' ) );
		}

		$from_url   = isset( $source['public_url'] ) ? (string) $source['public_url'] : '';
		$production = AOUWAL_Environment::base_settings();
		$to_url     = isset( $production['public_url'] ) && '' !== (string) $production['public_url'] ? (string) $production['public_url'] : home_url( '/' );
		if ( '' !== $from_url && untrailingslashit( $from_url ) !== untrailingslashit( $to_url ) ) {
			$this->rewrite_public_url( $output, $from_url, $to_url );
		}

		$this->strip_staging_noindex( $output );
		$this->refresh_gzip_sidecars( $output );

		$zip    = new AOUWAL_Zip();
		$zipped = $zip->zip_dir( $output, $zip_path );
		if ( is_wp_error( $zipped ) || ! $zipped ) {
			$this->cleanup_output(
				array(
					'output_dir' => $output,
					'zip_path'   => $zip_path,
				)
			);
			return new WP_Error(
				'aouwal_promote_zip',
				is_wp_error( $zipped ) ? $zipped->get_error_message() : __( 'The promoted ZIP could not be built.', 'aouwal-static-site-export' )
			);
		}

		$counts                   = $this->counts( $job_id );
		$new_job                  = $source;
		$new_job['id']            = $new_id;
		$new_job['environment']   = 'production';
		$new_job['promoted_from'] = (string) $job_id;
		$new_job['output_dir']    = $output;
		$new_job['zip_path']      = $zip_path;
		$new_job['started']       = current_time( 'mysql' );
		$new_job['finished']      = current_time( 'mysql' );
		$new_job['phase']         = self::PHASE_DONE;
		$new_job['active']        = 0;
		$new_job['notice']        = array_merge(
			array(
				sprintf(
					/* translators: %s: source job ID. */
					__( 'Promoted from staging build %s without a new crawl.', 'aouwal-static-site-export' ),
					(string) $job_id
				),
			),
			isset( $source['notice'] ) && is_array( $source['notice'] ) ? $source['notice'] : array()
		);

		$this->copy_queue_rows( $new_id, (string) $job_id );
		$this->save_job( $new_job );

		$deploy_results = array();
		if ( $deploy ) {
			$deploy_results = AOUWAL_Environment::with_deploy_environment(
				'production',
				static function () use ( $new_id ) {
					return AOUWAL_Deploy::deploy_job( $new_id, AOUWAL_Deploy::enabled_targets() );
				}
			);
			if ( ! empty( $deploy_results ) ) {
				$this->record_deploy( $new_id, $deploy_results );
			}
		}

		$message = sprintf(
			/* translators: 1: new job ID, 2: number of pages. */
			__( 'Promoted to production build %1$s with %2$d pages.', 'aouwal-static-site-export' ),
			$new_id,
			(int) $counts['total']
		);

		foreach ( $deploy_results as $row ) {
			$message .= ' ' . (string) $row['message'];
		}

		return array(
			'job_id'  => $new_id,
			'deploy'  => $deploy_results,
			'message' => $message,
		);
	}

	/**
	 * Copy the queue rows to a promoted job so counts and health stay real.
	 *
	 * @param string $new_id    New job ID.
	 * @param string $source_id Source job ID.
	 * @return void
	 */
	protected function copy_queue_rows( $new_id, $source_id ) {
		global $wpdb;
		$table = $this->table();

		// phpcs:disable WordPress.DB.PreparedSQL.InterpolatedNotPrepared -- Table name is built from the prefix; both IDs are prepared.
		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery,WordPress.DB.DirectDatabaseQuery.NoCaching,WordPress.DB.PreparedSQL.NotPrepared,PluginCheck.Security.DirectDB.UnescapedDBParameter -- Custom job-queue table; both IDs are prepared and the column list is static.
		$wpdb->query(
			$wpdb->prepare(
				"INSERT INTO {$table} (job_id, item_type, source_url, url_hash, local_path, status, http_status, message, origin_url, attempts, fingerprint, created_at)
				SELECT %s, item_type, source_url, url_hash, local_path, status, http_status, message, origin_url, attempts, fingerprint, created_at
				FROM {$table} WHERE job_id = %s",
				$new_id,
				$source_id
			)
		);
		// phpcs:enable WordPress.DB.PreparedSQL.InterpolatedNotPrepared
	}

	/**
	 * Add the staging noindex marker and meta to one page.
	 *
	 * @param string $html Page HTML.
	 * @return string
	 */
	protected function staging_noindex_html( $html ) {
		$html = (string) $html;
		if ( false !== strpos( $html, 'aouwal-staging' ) ) {
			return $html;
		}

		$tag = '<!-- aouwal-staging -->' . "\n" . '<meta name="robots" content="noindex, nofollow" />' . "\n";

		if ( preg_match( '/<\/head>/i', $html ) ) {
			return (string) preg_replace( '/<\/head>/i', $tag . '</head>', $html, 1 );
		}

		return $tag . $html;
	}

	/**
	 * Replace the staging public URL with the production URL in a copied tree.
	 *
	 * @param string $root Output directory.
	 * @param string $from Source base URL.
	 * @param string $to   Destination base URL.
	 * @return void
	 */
	protected function rewrite_public_url( $root, $from, $to ) {
		$root = untrailingslashit( (string) $root );
		$from = untrailingslashit( (string) $from );
		$to   = untrailingslashit( (string) $to );
		if ( ! is_dir( $root ) || '' === $from || $from === $to ) {
			return;
		}

		$extensions = array( 'html', 'htm', 'xml', 'txt', 'json', 'css', 'js', 'mjs', 'svg', 'webmanifest', 'csv' );
		$pairs      = array(
			array( $from, $to ),
			array( str_replace( '/', '\\/', $from ), str_replace( '/', '\\/', $to ) ),
		);

		$iterator = new RecursiveIteratorIterator(
			new RecursiveDirectoryIterator( $root, FilesystemIterator::SKIP_DOTS )
		);

		foreach ( $iterator as $file ) {
			if ( ! $file->isFile() || ! in_array( strtolower( $file->getExtension() ), $extensions, true ) ) {
				continue;
			}
			$path = $file->getPathname();
			$text = file_get_contents( $path ); // phpcs:ignore WordPress.WP.AlternativeFunctions.file_get_contents_file_get_contents -- Local promoted export file.
			if ( ! is_string( $text ) || ( false === strpos( $text, $from ) && false === strpos( $text, str_replace( '/', '\\/', $from ) ) ) ) {
				continue;
			}
			foreach ( $pairs as $pair ) {
				$text = str_replace( $pair[0], $pair[1], $text );
			}
			file_put_contents( $path, $text ); // phpcs:ignore WordPress.WP.AlternativeFunctions.file_system_operations_file_put_contents -- Local promoted export file, same path.
		}
	}

	/**
	 * Rebuild gzip sidecars after a promotion changed the plain files.
	 *
	 * @param string $root Output directory.
	 * @return void
	 */
	protected function refresh_gzip_sidecars( $root ) {
		if ( ! function_exists( 'gzencode' ) ) {
			return;
		}

		$root = untrailingslashit( (string) $root );
		if ( ! is_dir( $root ) ) {
			return;
		}

		$iterator = new RecursiveIteratorIterator(
			new RecursiveDirectoryIterator( $root, FilesystemIterator::SKIP_DOTS )
		);

		foreach ( $iterator as $file ) {
			if ( ! $file->isFile() || 'gz' !== strtolower( $file->getExtension() ) ) {
				continue;
			}
			$path = $file->getPathname();
			$base = substr( $path, 0, -3 );
			if ( ! is_file( $base ) ) {
				continue;
			}
			$data = file_get_contents( $base ); // phpcs:ignore WordPress.WP.AlternativeFunctions.file_get_contents_file_get_contents -- Local promoted export file.
			$gz   = is_string( $data ) ? gzencode( $data, 9 ) : false;
			if ( false !== $gz ) {
				file_put_contents( $path, $gz ); // phpcs:ignore WordPress.WP.AlternativeFunctions.file_system_operations_file_put_contents -- Local promoted export sidecar.
			}
		}
	}

	/**
	 * Remove the staging noindex marker from an exported tree.
	 *
	 * @param string $root Output directory.
	 * @return void
	 */
	protected function strip_staging_noindex( $root ) {
		$root = untrailingslashit( (string) $root );
		if ( ! is_dir( $root ) ) {
			return;
		}

		$iterator = new RecursiveIteratorIterator(
			new RecursiveDirectoryIterator( $root, FilesystemIterator::SKIP_DOTS )
		);

		foreach ( $iterator as $file ) {
			if ( ! $file->isFile() || 'html' !== strtolower( $file->getExtension() ) ) {
				continue;
			}
			$path = $file->getPathname();
			$html = file_get_contents( $path ); // phpcs:ignore WordPress.WP.AlternativeFunctions.file_get_contents_file_get_contents -- Local promoted export file.
			if ( ! is_string( $html ) || false === strpos( $html, 'aouwal-staging' ) ) {
				continue;
			}
			$html = (string) preg_replace( '/<!-- aouwal-staging -->\s*<meta[^>]*name=["\']robots["\'][^>]*>\s*/i', '', $html );
			$html = str_replace( '<!-- aouwal-staging -->', '', $html );
			file_put_contents( $path, $html ); // phpcs:ignore WordPress.WP.AlternativeFunctions.file_system_operations_file_put_contents -- Local promoted export file, same path.
		}
	}

	/**
	 * Delete one stored export and its files.
	 *
	 * @param string $job_id Job ID.
	 * @param bool   $force  Delete even when the export is a rollback candidate.
	 * @return array|WP_Error
	 */
	public function delete_job( $job_id, $force = false ) {
		$job = $this->get_job( $job_id );
		if ( ! $job ) {
			return new WP_Error( 'aouwal_no_job', __( 'Export job not found.', 'aouwal-static-site-export' ) );
		}

		if ( in_array( (string) $job['phase'], array( self::PHASE_DISCOVER, self::PHASE_CRAWL, self::PHASE_FINALIZE, self::PHASE_PAUSED ), true ) ) {
			return new WP_Error( 'aouwal_job_active', __( 'Cancel the running or paused export before deleting it.', 'aouwal-static-site-export' ) );
		}

		$publications = 0;
		if ( class_exists( 'AOUWAL_Deploy' ) ) {
			foreach ( AOUWAL_Deploy::publications() as $publication ) {
				if ( isset( $publication['job_id'] ) && (string) $publication['job_id'] === (string) $job_id ) {
					++$publications;
				}
			}
		}
		if ( $publications > 0 && ! $force ) {
			return new WP_Error( 'aouwal_job_published', __( 'This export is a rollback candidate. Confirm the force delete to remove it and its publication history.', 'aouwal-static-site-export' ) );
		}

		$active    = get_option( self::ACTIVE_OPTION, array() );
		$is_active = is_array( $active ) && ! empty( $active['job_id'] ) && (string) $active['job_id'] === (string) $job_id;

		$baseline    = class_exists( 'AOUWAL_Export_State' ) ? AOUWAL_Export_State::baseline() : null;
		$is_baseline = is_array( $baseline ) && ! empty( $baseline['job_id'] ) && (string) $baseline['job_id'] === (string) $job_id;

		if ( ! $this->cleanup_output( $job ) ) {
			return new WP_Error( 'aouwal_delete_files', __( 'Some export files could not be deleted. Check the folder permissions and try again.', 'aouwal-static-site-export' ) );
		}

		$this->delete_queue( $job_id );
		$this->release_lock( $job_id );

		if ( $is_active ) {
			delete_option( self::ACTIVE_OPTION );
		}

		if ( $is_baseline ) {
			AOUWAL_Export_State::clear_baseline();
			$hashes = wp_list_pluck( AOUWAL_Export_State::rows_for_job( $job_id ), 'url_hash' );
			AOUWAL_Export_State::delete( array_filter( (array) $hashes ) );
		}

		if ( $publications > 0 && class_exists( 'AOUWAL_Deploy' ) ) {
			AOUWAL_Deploy::forget_job( $job_id );
		}

		$jobs = get_option( self::JOBS_OPTION, array() );
		if ( is_array( $jobs ) && isset( $jobs[ $job_id ] ) ) {
			unset( $jobs[ $job_id ] );
			update_option( self::JOBS_OPTION, $jobs, false );
		}

		return array(
			'job_id'       => (string) $job_id,
			'deleted'      => true,
			'active'       => $is_active,
			'baseline'     => $is_baseline,
			'publications' => $publications,
		);
	}

	/**
	 * Delete every stored export except the active one.
	 *
	 * @param bool $force Delete rollback candidates too.
	 * @return array{deleted:int,kept:string,failed:string[]}
	 */
	public function delete_all_except_active( $force = true ) {
		$active = self::active_job();
		if ( $active ) {
			$keep = (string) $active['id'];
		} else {
			$latest = self::latest_done_job();
			$keep   = $latest ? (string) $latest['id'] : '';
		}

		$jobs    = get_option( self::JOBS_OPTION, array() );
		$deleted = 0;
		$failed  = array();

		if ( is_array( $jobs ) ) {
			foreach ( array_keys( $jobs ) as $id ) {
				if ( (string) $id === $keep ) {
					continue;
				}
				$result = $this->delete_job( (string) $id, $force );
				if ( is_wp_error( $result ) ) {
					$failed[] = (string) $id;
					continue;
				}
				++$deleted;
			}
		}

		return array(
			'deleted' => $deleted,
			'kept'    => $keep,
			'failed'  => $failed,
		);
	}

	/**
	 * Pause a running export without losing progress.
	 *
	 * Queue rows and the output directory are kept, so resume() continues where
	 * this stopped and finalize() can still package the complete site.
	 *
	 * @param string $job_id Job ID.
	 * @return array|WP_Error
	 */
	public function pause( $job_id ) {
		$job = $this->get_job( $job_id );
		if ( ! $job ) {
			return new WP_Error( 'aouwal_no_job', __( 'Export job not found.', 'aouwal-static-site-export' ) );
		}

		if ( self::PHASE_CANCELLED === $job['phase'] ) {
			return new WP_Error( 'aouwal_job_cancelled', __( 'This export was cancelled. Start a new export.', 'aouwal-static-site-export' ) );
		}

		if ( self::PHASE_DONE === $job['phase'] ) {
			return new WP_Error( 'aouwal_job_finished', __( 'This export already finished.', 'aouwal-static-site-export' ) );
		}

		if ( self::PHASE_PAUSED !== $job['phase'] ) {
			$job['paused_phase'] = $job['phase'];
			$job['phase']        = self::PHASE_PAUSED;
			$job['paused_at']    = current_time( 'mysql' );
			if ( ! $this->save_job_safe( $job_id, $job ) ) {
				// A cancel landed between the read above and this write.
				// Never turn a cancelled job into a resumable one.
				$this->release_lock( $job_id );
				$this->forget_jobs_cache();
				$fresh = $this->get_job( $job_id );
				if ( $fresh && self::PHASE_CANCELLED === $fresh['phase'] ) {
					return new WP_Error( 'aouwal_job_cancelled', __( 'This export was cancelled. Start a new export.', 'aouwal-static-site-export' ) );
				}
				return new WP_Error( 'aouwal_job_changed', __( 'The export changed while this request was running. Reload the Export screen and try again.', 'aouwal-static-site-export' ) );
			}
		}

		$this->release_lock( $job_id );

		do_action( 'aouwal_export_paused', $job_id );

		return array(
			'paused' => true,
			'phase'  => self::PHASE_PAUSED,
			'counts' => $this->counts( $job_id ),
		);
	}

	/**
	 * Resume a paused export.
	 *
	 * @param string $job_id Job ID.
	 * @return array|WP_Error
	 */
	public function resume( $job_id ) {
		$job = $this->get_job( $job_id );
		if ( ! $job ) {
			return new WP_Error( 'aouwal_no_job', __( 'Export job not found.', 'aouwal-static-site-export' ) );
		}

		if ( self::PHASE_CANCELLED === $job['phase'] ) {
			return new WP_Error( 'aouwal_job_cancelled', __( 'This export was cancelled. Start a new export.', 'aouwal-static-site-export' ) );
		}

		if ( self::PHASE_DONE === $job['phase'] ) {
			return new WP_Error( 'aouwal_job_finished', __( 'This export already finished.', 'aouwal-static-site-export' ) );
		}

		$lock = $this->acquire_lock( $job_id );
		if ( is_wp_error( $lock ) ) {
			return $lock;
		}

		if ( self::PHASE_PAUSED === $job['phase'] ) {
			$resume = isset( $job['paused_phase'] ) ? (string) $job['paused_phase'] : self::PHASE_CRAWL;
			if ( ! in_array( $resume, array( self::PHASE_DISCOVER, self::PHASE_CRAWL, self::PHASE_FINALIZE ), true ) ) {
				$resume = self::PHASE_CRAWL;
			}
			$job['phase'] = $resume;
			unset( $job['paused_at'], $job['paused_phase'] );
			if ( ! $this->save_job_safe( $job_id, $job, true ) ) {
				// A cancel landed between the read above and this write.
				$this->release_lock( $job_id );
				$this->forget_jobs_cache();
				$fresh = $this->get_job( $job_id );
				if ( $fresh && self::PHASE_CANCELLED === $fresh['phase'] ) {
					return new WP_Error( 'aouwal_job_cancelled', __( 'This export was cancelled. Start a new export.', 'aouwal-static-site-export' ) );
				}
				return new WP_Error( 'aouwal_job_changed', __( 'The export changed while this request was running. Reload the Export screen and try again.', 'aouwal-static-site-export' ) );
			}
		}

		$counts = $this->counts( $job_id );

		return array(
			'paused' => false,
			'phase'  => $job['phase'],
			'counts' => $counts,
			'total'  => $counts['total'],
		);
	}

	/**
	 * Requeue only the failed items of a finished export.
	 *
	 * Already-written files are kept: the same job and output directory are
	 * reused, and finalize() rebuilds the ZIP in place. Transient failures
	 * (timeouts, 429, 5xx) usually succeed on the next attempt.
	 *
	 * @param string $job_id Job ID.
	 * @return array|WP_Error
	 */
	public function retry_failed( $job_id ) {
		$job = $this->get_job( $job_id );
		if ( ! $job ) {
			return new WP_Error( 'aouwal_no_job', __( 'Export job not found.', 'aouwal-static-site-export' ) );
		}

		if ( self::PHASE_DONE !== $job['phase'] ) {
			return new WP_Error( 'aouwal_retry_phase', __( 'Only a finished export can retry its failed items.', 'aouwal-static-site-export' ) );
		}

		$counts = $this->counts( $job_id );
		if ( $counts['error'] < 1 ) {
			return new WP_Error( 'aouwal_retry_nothing', __( 'There are no failed items to retry.', 'aouwal-static-site-export' ) );
		}

		$lock = $this->acquire_lock( $job_id );
		if ( is_wp_error( $lock ) ) {
			return $lock;
		}

		global $wpdb;
		$table = $this->table();
		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery,WordPress.DB.DirectDatabaseQuery.NoCaching,PluginCheck.Security.DirectDB.UnescapedDBParameter -- Custom job-queue table ($wpdb->prefix + static name); values are prepared. No caching applies to writes.
		$wpdb->query(
			$wpdb->prepare(
				"UPDATE {$table} SET status = 'pending', http_status = 0, message = '', attempts = 0 WHERE job_id = %s AND status = 'error'", // phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared
				$job_id
			)
		);

		$job['phase'] = self::PHASE_CRAWL;
		unset( $job['finished'] );
		$job['notice'] = array();
		$this->save_job( $job );

		$fresh = $this->counts( $job_id );

		return array(
			'phase'   => self::PHASE_CRAWL,
			'counts'  => $fresh,
			'total'   => $fresh['total'],
			'retried' => $counts['error'],
		);
	}

	/**
	 * Crawl health for one job: summary, failure reasons and each failed URL.
	 *
	 * Reads the queue rows the export already stores, so no extra tracking is
	 * needed. The origin URL is the page or stylesheet that referenced an
	 * asset, which is what makes a 404 or 403 actionable.
	 *
	 * @param string $job_id Job ID.
	 * @return array{summary:array,reasons:array,failed:array}
	 */
	public function health( $job_id ) {
		global $wpdb;
		$table = $this->table();

		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery,WordPress.DB.DirectDatabaseQuery.NoCaching,PluginCheck.Security.DirectDB.UnescapedDBParameter -- Custom job-queue table; one-shot report read. Values are prepared.
		$rows = $wpdb->get_results(
			$wpdb->prepare(
				"SELECT item_type, source_url, http_status, message, attempts, origin_url FROM {$table} WHERE job_id = %s AND status = 'error' ORDER BY id ASC", // phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared
				$job_id
			)
		);

		$counts  = $this->counts( $job_id );
		$reasons = array();
		$failed  = array();

		foreach ( (array) $rows as $row ) {
			$reason = $this->failure_reason( (int) $row->http_status, (string) $row->message );

			if ( ! isset( $reasons[ $reason ] ) ) {
				$reasons[ $reason ] = 0;
			}
			++$reasons[ $reason ];

			$failed[] = array(
				'url'      => (string) $row->source_url,
				'type'     => (string) $row->item_type,
				'status'   => (int) $row->http_status,
				'reason'   => $reason,
				'message'  => (string) $row->message,
				'attempts' => (int) $row->attempts,
				'origin'   => (string) $row->origin_url,
			);
		}

		arsort( $reasons );

		return array(
			'summary' => array(
				'exported' => $counts['done'],
				'skipped'  => $counts['skipped'],
				'failed'   => $counts['error'],
				'total'    => $counts['total'],
			),
			'reasons' => $reasons,
			'failed'  => $failed,
		);
	}

	/**
	 * Normalize a failure to a short, human-readable reason.
	 *
	 * @param int    $status  HTTP status, 0 for transport errors.
	 * @param string $message Stored error message.
	 * @return string
	 */
	protected function failure_reason( $status, $message ) {
		$text = strtolower( $message );
		if ( '' !== $text && ( false !== strpos( $text, 'timed out' ) || false !== strpos( $text, 'timeout' ) ) ) {
			return __( 'timeout', 'aouwal-static-site-export' );
		}
		if ( $status > 0 ) {
			return 'HTTP ' . (int) $status;
		}
		if ( '' !== $text ) {
			return __( 'network error', 'aouwal-static-site-export' );
		}
		return __( 'failed', 'aouwal-static-site-export' );
	}

	/**
	 * Current export state, for the admin screen and WP-CLI.
	 *
	 * Only the newest job is reported: the UI runs one export at a time and
	 * start() always creates a new job id.
	 *
	 * @return array
	 */
	public function status() {
		$jobs = get_option( self::JOBS_OPTION, array() );
		if ( ! is_array( $jobs ) || empty( $jobs ) ) {
			return array(
				'job_id'      => '',
				'phase'       => '',
				'running'     => false,
				'paused'      => false,
				'stale'       => false,
				'counts'      => $this->empty_counts(),
				'current_url' => '',
				'zip'         => '',
				'notice'      => array(),
				'started'     => '',
				'finished'    => '',
				'mode'        => 'full',
				'reused'      => false,
				'discover'    => null,
				'finalize'    => null,
				'active_job'  => '',
				'active_at'   => 0,
			);
		}

		$environment = class_exists( 'AOUWAL_Environment' ) ? AOUWAL_Environment::active() : 'production';
		$jobs        = array_filter(
			$jobs,
			static function ( $row ) use ( $environment ) {
				return is_array( $row ) && AOUWAL_Environment::job_environment( $row ) === $environment;
			}
		);
		if ( empty( $jobs ) ) {
			return array(
				'job_id'      => '',
				'phase'       => '',
				'running'     => false,
				'paused'      => false,
				'stale'       => false,
				'counts'      => $this->empty_counts(),
				'current_url' => '',
				'zip'         => '',
				'notice'      => array(),
				'started'     => '',
				'finished'    => '',
				'mode'        => 'full',
				'reused'      => false,
				'discover'    => null,
				'finalize'    => null,
				'active_job'  => '',
				'active_at'   => 0,
				'environment' => $environment,
			);
		}

		$key    = array_key_last( $jobs );
		$job    = ( is_array( $jobs[ $key ] ) ) ? $jobs[ $key ] : array();
		$job_id = isset( $job['id'] ) ? (string) $job['id'] : (string) $key;
		$phase  = isset( $job['phase'] ) ? (string) $job['phase'] : '';
		$counts = $this->counts( $job_id );

		$running = in_array( $phase, array( self::PHASE_DISCOVER, self::PHASE_CRAWL, self::PHASE_FINALIZE ), true );
		$paused  = ( self::PHASE_PAUSED === $phase );
		$active  = self::active_job();
		if ( $active && AOUWAL_Environment::job_environment( (array) $active ) !== $environment ) {
			$active = null;
		}

		$discover = null;
		if ( isset( $job['discover'] ) && is_array( $job['discover'] ) ) {
			$discover = array(
				'urls'     => (int) ( isset( $job['discover']['urls'] ) ? $job['discover']['urls'] : 0 ),
				'estimate' => (int) ( isset( $job['discover']['estimate'] ) ? $job['discover']['estimate'] : 0 ),
				'done'     => ! empty( $job['discover']['done'] ),
			);
		}

		$finalize = null;
		if ( isset( $job['finalize'] ) && is_array( $job['finalize'] ) ) {
			$finalize = array(
				'stage'  => (string) ( isset( $job['finalize']['stage'] ) ? $job['finalize']['stage'] : '' ),
				'packed' => (int) ( isset( $job['finalize']['zip_offset'] ) ? $job['finalize']['zip_offset'] : 0 ),
				'total'  => (int) ( isset( $job['finalize']['zip_total'] ) ? $job['finalize']['zip_total'] : 0 ),
				'bytes'  => (int) ( isset( $job['finalize']['zip_bytes'] ) ? $job['finalize']['zip_bytes'] : 0 ),
			);
		}

		return array(
			'job_id'      => $job_id,
			'phase'       => $phase,
			'running'     => $running,
			'paused'      => $paused,
			'stale'       => $running && $this->is_stale( $job ),
			'counts'      => $counts,
			'current_url' => ( self::PHASE_CRAWL === $phase || ( $paused && isset( $job['paused_phase'] ) && self::PHASE_CRAWL === $job['paused_phase'] ) ) ? $this->last_processed_url( $job_id ) : '',
			'zip'         => ( self::PHASE_DONE === $phase && ! empty( $job['zip_path'] ) ) ? $this->get_download_url( $job_id ) : '',
			'notice'      => isset( $job['notice'] ) ? (array) $job['notice'] : array(),
			'started'     => isset( $job['started'] ) ? (string) $job['started'] : '',
			'finished'    => isset( $job['finished'] ) ? (string) $job['finished'] : '',
			'mode'        => isset( $job['mode'] ) ? (string) $job['mode'] : 'full',
			'reused'      => ! empty( $job['reused'] ),
			'discover'    => $discover,
			'finalize'    => $finalize,
			'active_job'  => $active ? (string) $active['id'] : '',
			'active_at'   => $active ? (int) $active['restored_at'] : 0,
			'environment' => $environment,
		);
	}

	/**
	 * Whether a running job stopped making progress.
	 *
	 * A closed browser tab leaves a job in the crawl phase forever. Every
	 * written page touches the output directory, so its mtime is a free
	 * heartbeat: no extra option write per batch.
	 *
	 * @param array $job Job data.
	 * @return bool
	 */
	protected function is_stale( array $job ) {
		// A deployment runs inside the post stage and can outlast the heartbeat
		// window by itself. The deployment lock proves the run is still working.
		if ( ! empty( $job['id'] ) && class_exists( 'AOUWAL_Deploy' ) && AOUWAL_Deploy::is_deploying( (string) $job['id'] ) ) {
			return false;
		}

		if ( ! empty( $job['heartbeat'] ) ) {
			return ( time() - (int) $job['heartbeat'] ) > 300;
		}
		if ( empty( $job['output_dir'] ) ) {
			return true;
		}
		$dir = (string) $job['output_dir'];
		if ( ! is_dir( $dir ) ) {
			return true;
		}
		$touched = filemtime( $dir );
		if ( false === $touched ) {
			return true;
		}
		return ( time() - (int) $touched ) > 300;
	}

	/**
	 * Delete the partial output directory and ZIP of a stopped job.
	 *
	 * Paths come from the stored job, never from the request, and each one is
	 * checked against storage_dirs() before anything is removed. Deletion goes
	 * through WP_Filesystem like every other write in the plugin.
	 *
	 * @param array $job Job data.
	 * @return bool True when every path that existed was removed.
	 */
	protected function cleanup_output( array $job ) {
		$paths = array();
		if ( ! empty( $job['output_dir'] ) ) {
			// Remove the job folder too, so no empty shell is left behind.
			$paths[] = dirname( (string) $job['output_dir'] );
			$paths[] = (string) $job['output_dir'];
		}
		if ( ! empty( $job['zip_path'] ) ) {
			$paths[] = (string) $job['zip_path'];
		}

		$fs = AOUWAL_Writer::filesystem_instance();
		if ( ! $fs ) {
			return false;
		}

		$ok = true;
		foreach ( $paths as $path ) {
			$path = wp_normalize_path( $path );
			if ( '' === $path || ! $this->is_inside_storage( $path ) ) {
				continue;
			}
			if ( $fs->is_dir( $path ) ) {
				if ( ! $fs->rmdir( $path, true ) ) {
					$ok = false;
				}
				continue;
			}
			if ( $fs->exists( $path ) && ! $fs->delete( $path ) ) {
				$ok = false;
			}
		}
		return $ok;
	}

	/**
	 * Whether an absolute path sits inside an export storage directory.
	 *
	 * @param string $path Absolute path.
	 * @return bool
	 */
	protected function is_inside_storage( $path ) {
		$path = wp_normalize_path( $path );
		foreach ( self::storage_dirs() as $dir ) {
			$dir = untrailingslashit( wp_normalize_path( $dir ) );
			if ( '' !== $dir && 0 === strpos( $path, $dir . '/' ) ) {
				return true;
			}
		}
		return false;
	}

	/**
	 * Delete files a changed-only export carried forward for removed URLs.
	 *
	 * A row is an orphan when the state table knows it but the current job
	 * never queued it, in any status. A URL that merely failed is still in
	 * the queue, so its previous file is kept and the next run retries it.
	 *
	 * Only runs when the job actually reused a previous export: a full export
	 * starts from an empty directory, so it cannot leave stale files behind.
	 *
	 * @param string $job_id Job ID.
	 * @param array  $job    Job data.
	 * @return int Number of removed files.
	 */
	protected function cleanup_orphans( $job_id, array $job ) {
		if ( empty( $job['reused'] ) || 'changed' !== ( isset( $job['mode'] ) ? $job['mode'] : '' ) ) {
			return 0;
		}

		global $wpdb;
		$state = AOUWAL_Export_State::table();
		$items = $this->table();

		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery,WordPress.DB.DirectDatabaseQuery.NoCaching,PluginCheck.Security.DirectDB.UnescapedDBParameter -- Custom tables; one set-based read per changed-only run. Values are prepared.
		$orphans = $wpdb->get_results(
			$wpdb->prepare(
				"SELECT s.url_hash, s.local_path FROM {$state} s LEFT JOIN {$items} i ON i.url_hash = s.url_hash AND i.job_id = %s WHERE i.id IS NULL", // phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared
				$job_id
			)
		);

		if ( empty( $orphans ) ) {
			return 0;
		}

		$hashes  = array();
		$removed = 0;
		foreach ( $orphans as $orphan ) {
			$hashes[] = (string) $orphan->url_hash;
			if ( '' !== (string) $orphan->local_path && $this->writer->delete_local( (string) $orphan->local_path ) ) {
				++$removed;
			}
		}

		AOUWAL_Export_State::delete( $hashes );

		return $removed;
	}

	/**
	 * Delete every queue row of a job.
	 *
	 * A cancelled job never resumes, so its rows have no further use and would
	 * otherwise stay in the table.
	 *
	 * @param string $job_id Job ID.
	 * @return void
	 */
	protected function delete_queue( $job_id ) {
		global $wpdb;
		$wpdb->query( $wpdb->prepare( 'DELETE FROM ' . $this->table() . ' WHERE job_id = %s', $job_id ) ); // phpcs:ignore WordPress.DB.PreparedSQL.NotPrepared,WordPress.DB.DirectDatabaseQuery.DirectQuery,WordPress.DB.DirectDatabaseQuery.NoCaching,PluginCheck.Security.DirectDB.UnescapedDBParameter -- Custom job-queue table ($wpdb->prefix + static name); values are prepared.
	}

	/**
	 * Last processed page URL, or an empty string.
	 *
	 * Pages are queued before assets and the table has no processed timestamp,
	 * so the highest row id is the most recent item.
	 *
	 * @param string $job_id Job ID.
	 * @return string
	 */
	protected function last_processed_url( $job_id ) {
		global $wpdb;
		$table = $this->table();

		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery,WordPress.DB.DirectDatabaseQuery.NoCaching,PluginCheck.Security.DirectDB.UnescapedDBParameter -- Custom job-queue table ($wpdb->prefix + static name); values are prepared.
		$url = $wpdb->get_var(
			$wpdb->prepare(
				"SELECT source_url FROM {$table} WHERE job_id = %s AND item_type = 'page' AND status IN ('done', 'error') ORDER BY id DESC LIMIT 1", // phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared
				$job_id
			)
		);

		if ( null === $url || '' === $url ) {
			// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery,WordPress.DB.DirectDatabaseQuery.NoCaching,PluginCheck.Security.DirectDB.UnescapedDBParameter -- Custom job-queue table ($wpdb->prefix + static name); values are prepared.
			$url = $wpdb->get_var(
				$wpdb->prepare(
					"SELECT source_url FROM {$table} WHERE job_id = %s AND status IN ('done', 'error') ORDER BY id DESC LIMIT 1", // phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared
					$job_id
				)
			);
		}

		return (string) $url;
	}

	/*
	 * -------------------------------------------------------------------
	 * Item processing
	 * -------------------------------------------------------------------
	 */

	/**
	 * Process a page item.
	 *
	 * Transient failures are retried by the crawler and the attempt count is
	 * stored so the crawl health report can show how many tries a URL needed.
	 *
	 * @param string $job_id Job ID.
	 * @param object $item   Row.
	 * @param array  $log    Log lines, appended by reference.
	 * @return void
	 */
	protected function process_page_item( $job_id, $item, array &$log ) {
		$crawler = new AOUWAL_Crawler();

		// Pages are not revalidated with a conditional request: a page whose
		// fingerprint changed must be rebuilt from a real response, and a
		// cached 304 from a stale Last-Modified would keep old markup. Only
		// static assets, whose validators describe the file exactly, use
		// conditional GET.
		$result = $crawler->fetch_with_retry( $item->source_url, false );

		foreach ( (array) $result['retries'] as $line ) {
			$log[] = $line;
		}

		if ( ! empty( $result['not_modified'] ) && $this->writer->exists( $item->local_path ) ) {
			$this->mark( $item->id, 'skipped', 304, '', $result['attempts'] );
			$log[] = sprintf( '[page skipped] %s (not modified)', $item->source_url );
			return;
		}

		if ( '' !== $result['error'] || $result['status'] >= 400 || '' === $result['body'] ) {
			$this->mark( $item->id, 'error', $result['status'], '' !== $result['error'] ? $result['error'] : 'HTTP ' . $result['status'], $result['attempts'] );
			$log[] = sprintf( '[error] %s (%s)', $item->source_url, $result['status'] );
			return;
		}

		$processor = new AOUWAL_HTML_Processor( $this->writer );

		if ( $this->is_non_html( $item->local_path, $result['headers'] ) ) {
			$body = $this->rewrite_absolute_urls( $result['body'] );
			if ( AOUWAL_Brand::should_include() ) {
				$body = $this->inject_xml_comment( $body );
			}
			if ( ! $this->writer->write( $item->local_path, $body ) ) {
				$log[] = $this->write_failure( $item, $result['status'], $result['attempts'] );
				return;
			}
			$this->mark( $item->id, 'done', $result['status'], '', $result['attempts'] );
			$this->save_state( $job_id, 'page', $item, $result );
			$log[] = sprintf( '[feed] %s -> %s', $item->source_url, $item->local_path );
			return;
		}

		$processed = $processor->process( $result['body'], $item->source_url, $item->local_path, $job_id );

		if ( class_exists( 'AOUWAL_Environment' ) && AOUWAL_Environment::should_noindex() ) {
			$processed['html'] = $this->staging_noindex_html( $processed['html'] );
		}

		if ( ! $this->writer->write( $item->local_path, $processed['html'] ) ) {
			$log[] = $this->write_failure( $item, $result['status'], $result['attempts'] );
			return;
		}

		if ( ! empty( $processed['assets'] ) ) {
			$this->insert_items( $job_id, $processed['assets'], 'asset', $item->source_url );
		}

		$this->mark( $item->id, 'done', $result['status'], '', $result['attempts'] );
		$this->save_state( $job_id, 'page', $item, $result );
		$log[] = sprintf( '[page] %s -> %s', $item->source_url, $item->local_path );
	}

	/**
	 * Store the fingerprint and validators for a fetched item.
	 *
	 * The fingerprint comes from the queue row, which carries what discovery
	 * computed. It is what the next changed-only run compares against.
	 *
	 * @param string $job_id Job ID.
	 * @param string $type   "page" or "asset".
	 * @param object $item   Queue row.
	 * @param array  $result Fetch result.
	 * @return void
	 */
	protected function save_state( $job_id, $type, $item, array $result ) {
		$headers = isset( $result['headers'] ) && is_array( $result['headers'] ) ? $result['headers'] : array();

		AOUWAL_Export_State::save(
			$job_id,
			$type,
			$item->source_url,
			$item->local_path,
			array(
				'fingerprint'   => isset( $item->fingerprint ) ? (string) $item->fingerprint : '',
				'etag'          => $this->header_value( $headers, 'etag' ),
				'last_modified' => $this->header_value( $headers, 'last-modified' ),
				'bytes'         => isset( $result['bytes'] ) ? (int) $result['bytes'] : ( isset( $result['body'] ) ? strlen( (string) $result['body'] ) : 0 ),
			)
		);
	}

	/**
	 * Read a response header as a string.
	 *
	 * @param array  $headers Lower-cased header map.
	 * @param string $key     Header name.
	 * @return string
	 */
	protected function header_value( array $headers, $key ) {
		if ( ! isset( $headers[ $key ] ) ) {
			return '';
		}
		$value = $headers[ $key ];
		if ( is_array( $value ) ) {
			$value = reset( $value );
		}
		return trim( (string) $value );
	}

	/**
	 * Mark an item as failed because its file could not be written.
	 *
	 * The item is not marked "done", so the failure shows up in the final
	 * counts and in the notice shown when the export finishes.
	 *
	 * @param object $item        Row.
	 * @param int    $http_status HTTP status of the fetched response.
	 * @param int    $attempts    Number of fetch attempts made.
	 * @return string Log line.
	 */
	protected function write_failure( $item, $http_status, $attempts = 1 ) {
		/* translators: %s: local file path. */
		$message = sprintf( __( 'Could not write %s', 'aouwal-static-site-export' ), $item->local_path );
		$this->mark( $item->id, 'error', $http_status, $message, $attempts );
		return sprintf( '[error] %s (%s)', $item->source_url, $message );
	}

	/**
	 * Process an asset item.
	 *
	 * @param string $job_id Job ID.
	 * @param object $item   Row.
	 * @param array  $log    Log lines, appended by reference.
	 * @return void
	 */
	protected function process_asset_item( $job_id, $item, array &$log ) {
		$state  = AOUWAL_Export_State::get( 'asset', $item->source_url );
		$exists = $this->writer->exists( $item->local_path );

		// With stored validators a copied-forward file can be revalidated
		// instead of downloaded again. Without them the old "already there"
		// shortcut still applies.
		$conditional = ( $state && $exists )
			? array(
				'etag'          => (string) $state->etag,
				'last_modified' => (string) $state->last_modified,
			)
			: array();

		if ( empty( $conditional ) && $exists ) {
			$this->mark( $item->id, 'skipped', 0, 'already downloaded' );
			return;
		}

		$processor = new AOUWAL_Asset_Processor( $this->writer, new AOUWAL_Crawler() );
		$result    = $processor->process( $item->source_url, $item->local_path, $conditional );

		foreach ( (array) $result['retries'] as $line ) {
			$log[] = $line;
		}

		if ( ! empty( $result['not_modified'] ) && $exists ) {
			$this->mark( $item->id, 'skipped', 304, 'not modified', $result['attempts'] );
			$log[] = sprintf( '[asset skipped] %s (not modified)', $item->source_url );
			return;
		}

		if ( '' !== $result['error'] ) {
			$this->mark( $item->id, 'error', $result['status'], $result['error'], $result['attempts'] );
			$log[] = sprintf( '[asset error] %s (%s)', $item->source_url, $result['error'] );
			return;
		}

		if ( ! empty( $result['assets'] ) ) {
			$this->insert_items( $job_id, $result['assets'], 'asset', $item->source_url );
		}

		$this->mark( $item->id, 'done', $result['status'], '', $result['attempts'] );
		$this->save_state( $job_id, 'asset', $item, $result );
		$log[] = sprintf( '[asset] %s', $item->source_url );
	}

	/**
	 * Insert items (deduplicated).
	 *
	 * @param string   $job_id Job ID.
	 * @param string[] $urls   URLs.
	 * @param string   $type   "page" or "asset".
	 * @param string   $origin URL of the page or stylesheet that referenced the item.
	 * @param array    $meta   Per-URL fingerprint and skip flag, keyed by URL.
	 * @return int
	 */
	protected function insert_items( $job_id, $urls, $type, $origin = '', array $meta = array() ) {
		global $wpdb;
		$table = $this->table();
		$now   = current_time( 'mysql' );
		$count = 0;
		$chunk = array();

		foreach ( (array) $urls as $url ) {
			$url = trim( (string) $url );
			if ( '' === $url ) {
				continue;
			}
			$hash = md5( $type . '|' . $url );
			$path = ( 'page' === $type )
				? $this->writer->url_to_local_path( $url, 'page' )
				: $this->writer->url_to_local_path( $url, 'asset' );

			$info        = isset( $meta[ $url ] ) ? (array) $meta[ $url ] : array();
			$status      = ! empty( $info['skip'] ) ? 'skipped' : 'pending';
			$fingerprint = isset( $info['fingerprint'] ) ? substr( (string) $info['fingerprint'], 0, 64 ) : '';

			$chunk[] = $wpdb->prepare( '(%s, %s, %s, %s, %s, %s, %s, %s, %s)', $job_id, $type, $url, $hash, $path, $status, $now, (string) $origin, $fingerprint );

			if ( count( $chunk ) >= 100 ) {
				$count += $this->flush_insert( $chunk );
				$chunk  = array();
			}
		}

		if ( ! empty( $chunk ) ) {
			$count += $this->flush_insert( $chunk );
		}

		return $count;
	}

	/**
	 * Flush a chunk of prepared value tuples via INSERT IGNORE.
	 *
	 * @param array $chunk Prepared tuples.
	 * @return int
	 */
	protected function flush_insert( array $chunk ) {
		global $wpdb;
		$table  = $this->table();
		$sql    = "INSERT IGNORE INTO {$table} (job_id, item_type, source_url, url_hash, local_path, status, created_at, origin_url, fingerprint) VALUES " . implode( ', ', $chunk );
		$result = $wpdb->query( $sql ); // phpcs:ignore WordPress.DB.PreparedSQL.NotPrepared,WordPress.DB.DirectDatabaseQuery.DirectQuery,WordPress.DB.DirectDatabaseQuery.NoCaching,PluginCheck.Security.DirectDB.UnescapedDBParameter -- Custom job-queue table; bulk insert of pre-escaped tuples. No caching applies to writes.
		return false === $result ? 0 : (int) $result;
	}

	/**
	 * Mark an item status.
	 *
	 * @param int    $id          Item ID.
	 * @param string $status      Status.
	 * @param int    $http_status HTTP status.
	 * @param string $message     Message.
	 * @param int    $attempts    Number of fetch attempts made.
	 * @return void
	 */
	protected function mark( $id, $status, $http_status, $message, $attempts = 0 ) {
		global $wpdb;
		$table = $this->table();
		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery,WordPress.DB.DirectDatabaseQuery.NoCaching,PluginCheck.Security.DirectDB.UnescapedDBParameter -- Custom job-queue table; a prepared UPDATE avoids wpdb::update()'s per-table SHOW FULL COLUMNS query on every item. No caching applies to writes.
		$wpdb->query(
			$wpdb->prepare(
				"UPDATE {$table} SET status = %s, http_status = %d, message = %s, attempts = %d WHERE id = %d", // phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared
				(string) $status,
				(int) $http_status,
				(string) $message,
				max( 0, (int) $attempts ),
				(int) $id
			)
		);
	}

	/*
	 * -------------------------------------------------------------------
	 * Job storage
	 * -------------------------------------------------------------------
	 */

	/**
	 * Save job data.
	 *
	 * @param array       $job      Job data.
	 * @param string|null $expected Serialized jobs option read before a
	 *                              conditional write, or null for a normal write.
	 * @return bool True when the job was stored.
	 */
	protected function save_job( array $job, $expected = null ) {
		$jobs = get_option( self::JOBS_OPTION, array() );
		if ( ! is_array( $jobs ) ) {
			$jobs = array();
		}
		$jobs[ $job['id'] ] = $job;

		$keep_count = max( 1, min( 50, (int) AOUWAL_Settings::get( 'keep_exports', 5 ) ) );
		if ( count( $jobs ) > $keep_count ) {
			$recent = array_keys( array_slice( $jobs, -$keep_count, $keep_count, true ) );
			$pubs   = class_exists( 'AOUWAL_Deploy' ) ? AOUWAL_Deploy::publication_job_ids() : array();
			$active = get_option( self::ACTIVE_OPTION, array() );
			if ( is_array( $active ) && ! empty( $active['job_id'] ) ) {
				$pubs[] = (string) $active['job_id'];
			}
			$keep = array();

			// Keep the newest five plus every job a publication can roll back
			// to. Rebuilding in the original order matters: status() treats
			// the last key as the newest job.
			foreach ( $jobs as $id => $data ) {
				if ( in_array( $id, $recent, true ) || in_array( (string) $id, $pubs, true ) ) {
					$keep[ $id ] = $data;
				}
			}
			$jobs = $keep;
		}
		if ( null !== $expected ) {
			global $wpdb;
			// phpcs:disable WordPress.DB.PreparedSQL.InterpolatedNotPrepared -- Core options table; values are prepared.
			// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery,WordPress.DB.DirectDatabaseQuery.NoCaching,WordPress.DB.PreparedSQL.NotPrepared,PluginCheck.Security.DirectDB.UnescapedDBParameter -- Conditional job write; values are prepared.
			$updated = $wpdb->query(
				$wpdb->prepare(
					"UPDATE {$wpdb->options} SET option_value = %s WHERE option_name = %s AND option_value = %s",
					maybe_serialize( $jobs ),
					self::JOBS_OPTION,
					$expected
				)
			);
			// phpcs:enable WordPress.DB.PreparedSQL.InterpolatedNotPrepared

			// Cache the value that was just written (what update_option() does)
			// so the next get_job() in this request is a cache hit instead of
			// another SELECT. A lost race falls through to a fresh read below.
			if ( 1 === (int) $updated ) {
				wp_cache_set( self::JOBS_OPTION, $jobs, 'options' );
				return true;
			}

			$this->forget_jobs_cache();

			// MySQL reports 0 affected rows when the new value is identical to
			// the stored one. That is still a successful write, so compare the
			// values instead of reporting a lost race.
			$current = get_option( self::JOBS_OPTION, array() );
			if ( is_array( $current ) && maybe_serialize( $current ) === maybe_serialize( $jobs ) ) {
				wp_cache_set( self::JOBS_OPTION, $jobs, 'options' );
				return true;
			}
			return false;
		}

		update_option( self::JOBS_OPTION, $jobs, false );
		return true;
	}

	/**
	 * Save a job unless a pause or cancel landed while the step was running.
	 *
	 * Finalize steps span several requests and read the job at the start. An
	 * unconditional write at the end would put a stopped job back into crawl
	 * or finalize and lose the stop. This re-reads the row, refuses to
	 * overwrite a stopped phase, and writes with a compare-and-swap so a
	 * concurrent stop is never replaced.
	 *
	 * Cancel is terminal: no later write may turn a cancelled job back into a
	 * pause or an active phase. A pause is resumable, so callers that
	 * intentionally resume pass $allow_resume.
	 *
	 * @param string $job_id       Job ID.
	 * @param array  $job          Job data.
	 * @param bool   $allow_resume Allow a paused job to become active again.
	 * @return bool True when the row was written.
	 */
	protected function save_job_safe( $job_id, array $job, $allow_resume = false ) {
		$this->forget_jobs_cache();
		$raw = get_option( self::JOBS_OPTION, array() );
		if ( ! is_array( $raw ) || ! isset( $raw[ $job_id ] ) ) {
			return false;
		}

		$current = (array) $raw[ $job_id ];
		$stopped = array( self::PHASE_PAUSED, self::PHASE_CANCELLED );
		$now     = isset( $current['phase'] ) ? (string) $current['phase'] : '';
		$next    = isset( $job['phase'] ) ? (string) $job['phase'] : '';

		if ( self::PHASE_CANCELLED === $now && self::PHASE_CANCELLED !== $next ) {
			return false;
		}

		// Never move a finished job back into finalize. A second request that
		// read the row before the post stage completed used to overwrite
		// PHASE_DONE this way and leave the job stuck at the post stage.
		if ( self::PHASE_DONE === $now && self::PHASE_FINALIZE === $next ) {
			return false;
		}

		if ( ! $allow_resume && in_array( $now, $stopped, true ) && ! in_array( $next, $stopped, true ) ) {
			return false;
		}

		return $this->save_job( $job, maybe_serialize( $raw ) );
	}

	/**
	 * Drop the cached jobs option before a cross-request re-read.
	 *
	 * The option is stored with autoload off, so get_option() also keeps a
	 * per-option cache entry that deleting alloptions does not touch. A
	 * long-running request that read the option before a pause or cancel
	 * would otherwise compare against its own stale copy.
	 *
	 * @return void
	 */
	protected function forget_jobs_cache() {
		$this->forget_option_cache( self::JOBS_OPTION );
	}

	/**
	 * Result for a finalize step that lost to a pause or cancel.
	 *
	 * @param string $job_id Job ID.
	 * @return array
	 */
	protected function stopped_result( $job_id ) {
		$this->forget_jobs_cache();
		$fresh = $this->get_job( $job_id );
		if ( $fresh && self::PHASE_CANCELLED === $fresh['phase'] ) {
			$counts = $this->counts( $job_id );
			$this->cleanup_output( $fresh );
			$this->delete_queue( $job_id );
			$this->release_lock( $job_id );
			return array(
				'done'      => true,
				'cancelled' => true,
				'counts'    => $counts,
			);
		}

		$this->release_lock( $job_id );
		return array(
			'done'   => false,
			'paused' => true,
			'counts' => $this->counts( $job_id ),
		);
	}

	/**
	 * Store deployment results on a job.
	 *
	 * Kept apart from the export phase so a manual deploy can update the
	 * Deploy screen without touching the export state machine.
	 *
	 * @param string $job_id  Job ID.
	 * @param array  $results Result rows from AOUWAL_Deploy.
	 * @return bool Whether the job existed.
	 */
	public function record_deploy( $job_id, array $results ) {
		$job = $this->get_job( $job_id );
		if ( ! $job ) {
			return false;
		}

		$by_target = array();
		foreach ( (array) ( isset( $job['deploy'] ) ? $job['deploy'] : array() ) as $row ) {
			if ( isset( $row['target'] ) ) {
				$by_target[ (string) $row['target'] ] = $row;
			}
		}
		foreach ( $results as $row ) {
			if ( isset( $row['target'] ) ) {
				$by_target[ (string) $row['target'] ] = $row;
			}
		}

		$job['deploy']   = array_values( $by_target );
		$job['deployed'] = current_time( 'mysql' );

		if ( class_exists( 'AOUWAL_Deploy' ) ) {
			AOUWAL_Deploy::record_publications( $job_id, $results );
		}

		$this->save_job( $job );
		return true;
	}

	/**
	 * Store the last integrity check on a job.
	 *
	 * @param string $job_id Job ID.
	 * @param array  $result Inspector result.
	 * @return bool Whether the job existed.
	 */
	public function record_verify( $job_id, array $result ) {
		$job = $this->get_job( $job_id );
		if ( ! $job ) {
			return false;
		}
		$result['checked_at'] = current_time( 'mysql' );
		$job['verify']        = $result;
		$this->save_job( $job );
		return true;
	}

	/**
	 * Store the last health audit on a job.
	 *
	 * @param string $job_id Job ID.
	 * @param array  $result Inspector result.
	 * @return bool Whether the job existed.
	 */
	public function record_audit( $job_id, array $result ) {
		$job = $this->get_job( $job_id );
		if ( ! $job ) {
			return false;
		}
		$result['checked_at'] = current_time( 'mysql' );
		$job['audit']         = $result;
		$this->save_job( $job );
		return true;
	}

	/**
	 * Get job data.
	 *
	 * @param string $job_id Job ID.
	 * @return array|null
	 */
	public function get_job( $job_id ) {
		$jobs = get_option( self::JOBS_OPTION, array() );
		return ( is_array( $jobs ) && isset( $jobs[ $job_id ] ) ) ? $jobs[ $job_id ] : null;
	}

	/**
	 * Active restored job, when it is still valid.
	 *
	 * @return array|null
	 */
	public static function active_job() {
		$state = get_option( self::ACTIVE_OPTION, array() );
		if ( ! is_array( $state ) || empty( $state['job_id'] ) ) {
			return null;
		}

		$jobs = get_option( self::JOBS_OPTION, array() );
		$id   = (string) $state['job_id'];
		if ( ! is_array( $jobs ) || ! isset( $jobs[ $id ] ) || ! is_array( $jobs[ $id ] ) ) {
			delete_option( self::ACTIVE_OPTION );
			return null;
		}

		$job = $jobs[ $id ];
		if (
			! isset( $job['phase'], $job['output_dir'] )
			|| self::PHASE_DONE !== $job['phase']
			|| '' === (string) $job['output_dir']
			|| ! is_dir( (string) $job['output_dir'] )
		) {
			delete_option( self::ACTIVE_OPTION );
			return null;
		}

		$job['restored_at'] = isset( $state['restored_at'] ) ? (int) $state['restored_at'] : 0;
		$job['active']      = true;
		return $job;
	}

	/**
	 * Make a finished job the active snapshot.
	 *
	 * @param string $job_id Job ID.
	 * @return array|WP_Error
	 */
	public static function restore( $job_id ) {
		$jobs = get_option( self::JOBS_OPTION, array() );
		$id   = (string) $job_id;
		if ( ! is_array( $jobs ) || ! isset( $jobs[ $id ] ) || ! is_array( $jobs[ $id ] ) ) {
			return new WP_Error( 'aouwal_no_job', __( 'Export job not found.', 'aouwal-static-site-export' ) );
		}

		$job = $jobs[ $id ];
		if ( self::PHASE_DONE !== ( isset( $job['phase'] ) ? $job['phase'] : '' ) ) {
			return new WP_Error( 'aouwal_job_not_done', __( 'Only a finished export can be restored.', 'aouwal-static-site-export' ) );
		}
		if ( empty( $job['output_dir'] ) || ! is_dir( (string) $job['output_dir'] ) ) {
			return new WP_Error( 'aouwal_job_missing', __( 'The export folder for this job no longer exists.', 'aouwal-static-site-export' ) );
		}

		$state = array(
			'job_id'      => $id,
			'restored_at' => time(),
		);
		update_option( self::ACTIVE_OPTION, $state, false );

		$job['restored_at'] = $state['restored_at'];
		$job['active']      = true;
		return $job;
	}

	/**
	 * Clear the restored active job.
	 *
	 * @return void
	 */
	public static function clear_active() {
		delete_option( self::ACTIVE_OPTION );
	}

	/**
	 * Newest finished job, or the restored active job.
	 *
	 * The caller checks whether output_dir still exists. This deliberately does
	 * not walk back to older exports: after a purge a stale previous export must
	 * never be served.
	 *
	 * @param string|null $environment Environment to match, or null for any.
	 * @return array|null
	 */
	public static function latest_done_job( $environment = null ) {
		$active = self::active_job();
		if ( $active && ( null === $environment || AOUWAL_Environment::job_environment( (array) $active ) === $environment ) ) {
			return $active;
		}

		$jobs = get_option( self::JOBS_OPTION, array() );
		if ( ! is_array( $jobs ) ) {
			return null;
		}
		foreach ( array_reverse( $jobs ) as $job ) {
			if (
				is_array( $job )
				&& isset( $job['phase'], $job['output_dir'] )
				&& self::PHASE_DONE === $job['phase']
				&& '' !== (string) $job['output_dir']
				&& ( null === $environment || AOUWAL_Environment::job_environment( $job ) === $environment )
			) {
				return $job;
			}
		}
		return null;
	}

	/**
	 * Delete export directories and ZIPs that no longer have a stored job.
	 *
	 * Export output is kept only for the jobs retained via save_job() (5).
	 * Removal uses WP_Filesystem and never touches paths outside $base.
	 *
	 * @param string $base   Absolute base directory for exports.
	 * @param string $job_id Current job ID (always kept).
	 * @return void
	 */
	protected function prune_old_jobs( $base, $job_id ) {
		$jobs = get_option( self::JOBS_OPTION, array() );
		if ( ! is_array( $jobs ) ) {
			$jobs = array();
		}
		$keep = array( $job_id );

		// The copy-forward baseline is read by the next changed-only run even
		// after its job row has been pruned from the option list.
		$baseline = AOUWAL_Export_State::baseline();
		if ( $baseline ) {
			$keep[] = (string) $baseline['job_id'];
		}

		$active = get_option( self::ACTIVE_OPTION, array() );
		if ( is_array( $active ) && ! empty( $active['job_id'] ) ) {
			$keep[] = (string) $active['job_id'];
		}

		// Every publication can be rolled back to, so its export directory and
		// ZIP must survive the normal five-job retention window.
		if ( class_exists( 'AOUWAL_Deploy' ) ) {
			foreach ( AOUWAL_Deploy::publication_job_ids() as $published ) {
				$keep[] = (string) $published;
			}
		}

		foreach ( $jobs as $id => $stored ) {
			// A cancelled job keeps its row for the log but owns no files.
			// Skipping it means a batch that was still in flight when the user
			// cancelled cannot leave a directory that is then kept forever.
			if ( isset( $stored['phase'] ) && self::PHASE_CANCELLED === $stored['phase'] ) {
				continue;
			}
			$keep[] = (string) $id;
		}

		if ( ! function_exists( 'WP_Filesystem' ) ) {
			require_once ABSPATH . 'wp-admin/includes/file.php';
		}
		global $wp_filesystem;
		if ( ! ( $wp_filesystem instanceof WP_Filesystem_Base ) ) {
			if ( ! function_exists( 'WP_Filesystem' ) || ! WP_Filesystem() ) {
				return;
			}
			global $wp_filesystem;
		}
		if ( ! ( $wp_filesystem instanceof WP_Filesystem_Base ) ) {
			return;
		}

		$entries = $wp_filesystem->dirlist( $base );
		if ( ! is_array( $entries ) ) {
			return;
		}
		foreach ( $entries as $name => $info ) {
			$name = (string) $name;
			if ( '.' === $name || '..' === $name ) {
				continue;
			}
			if ( '.' === $name[0] || 'index.php' === $name ) {
				continue;
			}
			$id = preg_replace( '/\.zip$/', '', $name );
			if ( in_array( $id, $keep, true ) ) {
				continue;
			}
			$path = trailingslashit( $base ) . $name;
			if ( ! empty( $info['type'] ) && 'd' === $info['type'] ) {
				$wp_filesystem->rmdir( $path, true );
			} else {
				$wp_filesystem->delete( $path );
			}
		}
	}

	/*
	 * -------------------------------------------------------------------
	 * Static extras
	 * -------------------------------------------------------------------
	 */

	/**
	 * Whether a response should be stored without HTML processing.
	 *
	 * @param string $local_path Local path.
	 * @param array  $headers    Response headers.
	 * @return bool
	 */
	protected function is_non_html( $local_path, array $headers ) {
		if ( preg_match( '~\.(?:xml|json|txt|rss|atom|xsl)$~i', $local_path ) ) {
			return true;
		}

		$ct = '';
		if ( isset( $headers['content-type'] ) ) {
			$ct = is_array( $headers['content-type'] ) ? reset( $headers['content-type'] ) : $headers['content-type'];
		}
		$ct = strtolower( (string) $ct );
		if ( '' === $ct || false !== strpos( $ct, 'html' ) ) {
			return false;
		}
		foreach ( array( 'xml', 'rss', 'atom', 'json', 'plain' ) as $needle ) {
			if ( false !== strpos( $ct, $needle ) ) {
				return true;
			}
		}
		return false;
	}

	/**
	 * Replace local origin URLs with the configured public URL in raw text.
	 *
	 * @param string $body Raw content.
	 * @return string
	 */
	protected function rewrite_absolute_urls( $body ) {
		$public = AOUWAL_Settings::get( 'public_url' );
		$target = $public ? untrailingslashit( $public ) : untrailingslashit( home_url() );

		$body = str_replace( untrailingslashit( home_url() ), $target, $body );
		$body = str_replace( untrailingslashit( site_url() ), $target, $body );

		return $body;
	}

	/**
	 * Place the export credit after the XML declaration.
	 *
	 * @param string $body Raw XML.
	 * @return string
	 */
	protected function inject_xml_comment( $body ) {
		$comment = AOUWAL_Brand::xml_comment();
		$trimmed = ltrim( $body );
		if ( 0 === strpos( $trimmed, '<?xml' ) ) {
			$offset = strpos( $body, '<?xml' );
			$end    = strpos( $body, '?>', $offset );
			if ( false !== $end ) {
				return substr( $body, 0, $end + 2 ) . "\n" . $comment . substr( $body, $end + 2 );
			}
		}
		return $comment . "\n" . $body;
	}

	/**
	 * Build a static 404 page.
	 *
	 * The theme's 404 template is only used when WordPress actually answers
	 * the synthetic URL with a 404. Sites that redirect unknown URLs to the
	 * front page (or answer 200 with the homepage) would otherwise export a
	 * copy of the homepage as 404.html. A 200 response is still accepted when
	 * its body differs from the homepage, which covers setups that render the
	 * 404 template with a 200 status (soft 404).
	 *
	 * @param string $job_id Export job ID.
	 * @return array{html:string,notice:string} Page HTML and an optional notice.
	 */
	protected function build_404( $job_id ) {
		if ( 'builtin' === AOUWAL_Settings::get( 'page_404', 'theme' ) ) {
			return array(
				'html'   => $this->add_404_base( $this->add_404_noindex( $this->fallback_404_html() ) ),
				'notice' => '',
			);
		}

		$url     = home_url( '/aouwal-404-' . wp_generate_password( 10, false ) . '/' );
		$crawler = new AOUWAL_Crawler();
		$result  = $crawler->fetch( $url, false );

		$status   = (int) $result['status'];
		$use_body = '' !== $result['body'] && 404 === $status;
		$notice   = '';

		if ( ! $use_body && '' !== $result['body'] && 200 === $status ) {
			$home = $crawler->fetch( home_url( '/' ), false );
			if ( '' !== $home['body'] ) {
				$use_body = $this->page_fingerprint( $result['body'] ) !== $this->page_fingerprint( $home['body'] );
			} else {
				$use_body = true;
			}
		}

		if ( ! $use_body ) {
			$notice = __( 'The site did not return a 404 for unknown URLs, so a generic 404 page was generated instead of the theme template.', 'aouwal-static-site-export' );
			$html   = $this->fallback_404_html();
		} else {
			$processor = new AOUWAL_HTML_Processor( $this->writer );
			$processed = $processor->process( $result['body'], $url, '404.html', $job_id );

			$this->download_recursive( $processed['assets'] );
			$html = $processed['html'];
		}

		return array(
			'html'   => $this->add_404_base( $this->add_404_noindex( $html ) ),
			'notice' => $notice,
		);
	}

	/**
	 * Build a self-contained 404 page.
	 *
	 * Used when the site answers unknown URLs with a redirect or a copy of
	 * the homepage. It has no external assets, no search form and no links to
	 * archives that may not be part of the export.
	 *
	 * @return string
	 */
	protected function fallback_404_html() {
		$name = (string) get_bloginfo( 'name' );
		if ( '' === $name ) {
			$name = (string) wp_parse_url( home_url( '/' ), PHP_URL_HOST );
		}

		$lang = (string) get_bloginfo( 'language' );

		$title = sprintf(
			/* translators: %s: site name. */
			__( 'Page not found – %s', 'aouwal-static-site-export' ),
			$name
		);

		$html = '<!DOCTYPE html><html lang="' . esc_attr( $lang ) . '"><head><meta charset="utf-8">'
			. '<meta name="viewport" content="width=device-width, initial-scale=1">'
			. '<meta name="robots" content="noindex, follow">'
			. '<title>' . esc_html( $title ) . '</title>'
			. '<style>'
			. '*{box-sizing:border-box}body{margin:0;min-height:100vh;display:flex;align-items:center;justify-content:center;'
			. 'padding:2rem;background:#0f172a;color:#e2e8f0;font-family:Inter,system-ui,-apple-system,"Segoe UI",Roboto,Arial,sans-serif;line-height:1.6}'
			. 'main{width:100%;max-width:34rem;text-align:center}'
			. '.code{margin:0;font-size:clamp(4rem,18vw,7rem);font-weight:800;line-height:1;letter-spacing:-.04em;color:#6366f1}'
			. 'h1{margin:1rem 0 .5rem;font-size:clamp(1.5rem,4vw,2rem);color:#f8fafc}'
			. 'p{margin:0 0 2rem;color:#94a3b8}'
			. 'a{display:inline-block;padding:.85rem 1.5rem;border-radius:.6rem;background:#4f46e5;color:#fff;font-weight:600;text-decoration:none}'
			. 'a:hover,a:focus{background:#6366f1}'
			. 'a:focus{outline:3px solid #a5b4fc;outline-offset:3px}'
			. '</style></head><body><main>'
			. '<p class="code" aria-hidden="true">404</p>'
			. '<h1>' . esc_html__( 'Page not found', 'aouwal-static-site-export' ) . '</h1>'
			. '<p>' . esc_html__( 'The page you are looking for does not exist or has moved.', 'aouwal-static-site-export' ) . '</p>'
			. '<a href="./">'
			. esc_html(
				sprintf(
					/* translators: %s: site name. */
					__( 'Back to %s', 'aouwal-static-site-export' ),
					$name
				)
			)
			. '</a></main></body></html>';

		if ( AOUWAL_Brand::should_include() ) {
			$html = AOUWAL_Brand::html_comment() . "\n" . $html;
		}

		return $html;
	}

	/**
	 * Add a noindex robots meta tag to a themed 404 page when it has none.
	 *
	 * @param string $html Page HTML.
	 * @return string
	 */
	protected function add_404_noindex( $html ) {
		if ( preg_match( '/<meta[^>]+name=["\']robots["\']/i', (string) $html ) ) {
			return $html;
		}
		$tag = '<meta name="robots" content="noindex, follow">';
		if ( false !== stripos( $html, '</head>' ) ) {
			return (string) preg_replace( '/<\/head>/i', $tag . '</head>', $html, 1 );
		}
		return $html;
	}

	/**
	 * Add a base URL to the 404 page.
	 *
	 * A static 404 is served at whatever path the visitor requested, such as
	 * /2026/11/. Relative theme assets would then resolve inside that folder
	 * and the stylesheet would 404. A <base> element pointing at the site root
	 * keeps CSS, JS and menu links working at any depth, including a subfolder
	 * install.
	 *
	 * @param string $html Page HTML.
	 * @return string
	 */
	protected function add_404_base( $html ) {
		$html = (string) $html;

		// Keep the 404 page out of the Pagefind index without changing how the
		// page renders.
		if ( AOUWAL_Pagefind::enabled() && false === stripos( $html, 'data-pagefind-ignore' ) ) {
			$html = (string) preg_replace( '/<body\b/i', '<body data-pagefind-ignore', $html, 1 );
		}

		if ( preg_match( '/<base\b/i', $html ) ) {
			return $html;
		}

		$public = (string) AOUWAL_Settings::get( 'public_url' );
		$path   = '/';
		if ( '' !== $public ) {
			$path = (string) wp_parse_url( $public, PHP_URL_PATH );
			if ( '' === $path ) {
				$path = '/';
			}
		}
		$tag = '<base href="' . esc_url( trailingslashit( $path ) ) . '">';

		if ( preg_match( '/<head\b[^>]*>/i', $html, $match ) ) {
			return (string) preg_replace( '/<head\b[^>]*>/i', $match[0] . $tag, $html, 1 );
		}

		return $tag . $html;
	}

	/**
	 * Reduce a page body to a comparable fingerprint.
	 *
	 * Used to tell a real 404 template from the homepage served for an
	 * unknown URL. Markup, scripts, styles and whitespace are ignored.
	 *
	 * @param string $html Raw HTML.
	 * @return string
	 */
	protected function page_fingerprint( $html ) {
		$html = (string) preg_replace( '~<(script|style)\b.*?</\1>~is', ' ', (string) $html );
		$text = wp_strip_all_tags( $html );
		$text = (string) preg_replace( '~\s+~u', ' ', $text );
		return trim( $text );
	}

	/**
	 * Download a set of assets (and their references), skipping existing files.
	 *
	 * @param string[] $urls URLs.
	 * @return void
	 */
	protected function download_recursive( array $urls ) {
		$processor = new AOUWAL_Asset_Processor( $this->writer, new AOUWAL_Crawler() );
		$queue     = array_values( array_unique( $urls ) );
		$seen      = array();
		$guard     = 0;

		while ( ! empty( $queue ) && $guard < 500 ) {
			++$guard;
			$url = array_shift( $queue );
			if ( isset( $seen[ $url ] ) ) {
				continue;
			}
			$seen[ $url ] = true;

			$local = $this->writer->url_to_local_path( $url, 'asset' );
			if ( $this->writer->exists( $local ) ) {
				continue;
			}
			$res = $processor->process( $url, $local );
			foreach ( (array) $res['assets'] as $new ) {
				if ( ! isset( $seen[ $new ] ) ) {
					$queue[] = $new;
				}
			}
		}
	}

	/**
	 * Write sitemap.xml, splitting into child sitemaps at protocol limits.
	 *
	 * A single sitemap is kept while the export fits in 50,000 URLs and 50 MB
	 * uncompressed. Larger exports get sitemap-1.xml, sitemap-2.xml and so on,
	 * and sitemap.xml becomes a sitemapindex. Rows are read in bounded batches
	 * and each child is written before the next one is built, so memory does
	 * not grow with the site.
	 *
	 * @param string $job_id Job ID.
	 * @return array{files:int,urls:int,index:bool}|WP_Error
	 */
	protected function write_sitemap( $job_id ) {
		global $wpdb;
		$table = $this->table();

		$public = AOUWAL_Settings::get( 'public_url' );
		$public = $public ? untrailingslashit( $public ) : untrailingslashit( home_url() );
		$base   = (string) wp_parse_url( home_url(), PHP_URL_PATH );
		$base   = '/' === $base ? '' : untrailingslashit( $base );

		global $wp_rewrite;
		$pagination_base = ( $wp_rewrite instanceof WP_Rewrite && ! empty( $wp_rewrite->pagination_base ) )
			? $wp_rewrite->pagination_base
			: 'page';

		$home_path  = (string) wp_parse_url( home_url( '/' ), PHP_URL_PATH );
		$posts_page = (int) get_option( 'page_for_posts' );
		$posts_path = $posts_page ? (string) wp_parse_url( get_permalink( $posts_page ), PHP_URL_PATH ) : '';
		$newest     = $this->sitemap_newest();

		$max_urls  = max( 1, (int) apply_filters( 'aouwal_sitemap_max_urls', 50000, $job_id ) );
		$max_bytes = max( 1024, (int) apply_filters( 'aouwal_sitemap_max_bytes', 50 * MB_IN_BYTES, $job_id ) );

		$this->delete_sitemap_children();

		$children = array();
		$buffer   = array();
		$overhead = strlen( $this->sitemap_urlset( array() ) );
		$bytes    = $overhead;
		$seen     = array();
		$total    = 0;
		$cursor   = 0;

		$flush = function () use ( &$buffer, &$bytes, &$children, &$seen, $overhead ) {
			if ( empty( $buffer ) ) {
				return true;
			}
			$index = count( $children ) + 1;
			$file  = 'sitemap-' . $index . '.xml';
			if ( ! $this->writer->write( $file, $this->sitemap_urlset( $buffer ) ) ) {
				return false;
			}
			$children[ $file ] = $this->sitemap_lastmod( $buffer );
			$buffer            = array();
			$bytes             = $overhead;
			// Deduplicate inside one child only, so the map is bounded by the
			// child limit instead of the whole site. A URL that appears in two
			// query variants across a file boundary stays in both files, which
			// the protocol allows.
			$seen = array();
			return true;
		};

		do {
			// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery,WordPress.DB.DirectDatabaseQuery.NoCaching,PluginCheck.Security.DirectDB.UnescapedDBParameter -- Custom job-queue table; bounded chunk, values prepared.
			$rows = $wpdb->get_results(
				$wpdb->prepare(
					"SELECT id, source_url, fingerprint FROM {$table} WHERE job_id = %s AND item_type = 'page' AND status IN ('done','skipped') AND id > %d ORDER BY id ASC LIMIT 2000", // phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared
					$job_id,
					$cursor
				)
			);

			foreach ( (array) $rows as $row ) {
				$cursor = (int) $row->id;
				$entry  = $this->sitemap_entry( $row, $public, $base, $pagination_base, $home_path, $posts_path, $newest );
				if ( null === $entry || isset( $seen[ $entry['loc'] ] ) ) {
					continue;
				}
				$seen[ $entry['loc'] ] = true;

				$line = $this->sitemap_url_xml( $entry );
				$len  = strlen( $line );
				if ( ! empty( $buffer ) && ( count( $buffer ) >= $max_urls || ( $bytes + $len ) > $max_bytes ) ) {
					if ( ! $flush() ) {
						return new WP_Error( 'aouwal_sitemap', __( 'Could not write a sitemap file.', 'aouwal-static-site-export' ) );
					}
				}

				$buffer[] = $entry;
				$bytes   += $len;
				++$total;
			}

			$got = count( (array) $rows );
		} while ( 2000 === $got );

		if ( ! $flush() ) {
			return new WP_Error( 'aouwal_sitemap', __( 'Could not write a sitemap file.', 'aouwal-static-site-export' ) );
		}

		if ( empty( $children ) ) {
			if ( ! $this->writer->write( 'sitemap.xml', $this->sitemap_urlset( array() ) ) ) {
				return new WP_Error( 'aouwal_sitemap', __( 'Could not write sitemap.xml.', 'aouwal-static-site-export' ) );
			}
			return array(
				'files' => 1,
				'urls'  => 0,
				'index' => false,
			);
		}

		if ( 1 === count( $children ) ) {
			$file = (string) array_key_first( $children );
			$fs   = AOUWAL_Writer::filesystem_instance();
			$body = $fs ? $fs->get_contents( $this->writer->abs_path( $file ) ) : false;
			if ( ! is_string( $body ) || ! $this->writer->write( 'sitemap.xml', $body ) ) {
				return new WP_Error( 'aouwal_sitemap', __( 'Could not write sitemap.xml.', 'aouwal-static-site-export' ) );
			}
			$this->writer->delete_local( $file );
			return array(
				'files' => 1,
				'urls'  => $total,
				'index' => false,
			);
		}

		$xml = '<?xml version="1.0" encoding="UTF-8"?>' . "\n";
		if ( AOUWAL_Brand::should_include() ) {
			$xml .= AOUWAL_Brand::xml_comment() . "\n";
		}
		$xml .= '<sitemapindex xmlns="http://www.sitemaps.org/schemas/sitemap/0.9">' . "\n";
		foreach ( $children as $file => $lastmod ) {
			$xml .= "\t<sitemap><loc>" . esc_url( $public . '/' . $file ) . '</loc>';
			if ( '' !== $lastmod ) {
				$xml .= '<lastmod>' . esc_html( $lastmod ) . '</lastmod>';
			}
			$xml .= "</sitemap>\n";
		}
		$xml .= '</sitemapindex>' . "\n";

		if ( ! $this->writer->write( 'sitemap.xml', $xml ) ) {
			return new WP_Error( 'aouwal_sitemap', __( 'Could not write sitemap.xml.', 'aouwal-static-site-export' ) );
		}

		return array(
			'files' => count( $children ) + 1,
			'urls'  => $total,
			'index' => true,
		);
	}

	/**
	 * One sitemap URL entry, or null when the row is excluded.
	 *
	 * @param object $row             Queue row.
	 * @param string $public_base     Public base URL.
	 * @param string $base            Site path prefix.
	 * @param string $pagination_base Pagination slug.
	 * @param string $home_path       Home path.
	 * @param string $posts_path      Posts page path.
	 * @param string $newest          Newest modification date.
	 * @return array{loc:string,lastmod:string}|null
	 */
	protected function sitemap_entry( $row, $public_base, $base, $pagination_base, $home_path, $posts_path, $newest ) {
		if ( preg_match( '~[?&]feed=~i', (string) $row->source_url ) ) {
			return null;
		}

		$full = (string) wp_parse_url( $row->source_url, PHP_URL_PATH );
		$path = $full;
		if ( '' !== $base ) {
			$path = AOUWAL_Writer::strip_path_base( $path, $base );
		}
		$path = '/' . ltrim( $path, '/' );
		if ( preg_match( '~/feed/?$~', $path ) || preg_match( '~\.(?:xml|json|txt)$~i', $path ) ) {
			return null;
		}
		if ( preg_match( '~/' . preg_quote( $pagination_base, '~' ) . '/\d+/?$~', $path ) ) {
			return null;
		}

		$lastmod = $this->fingerprint_date( isset( $row->fingerprint ) ? (string) $row->fingerprint : '' );
		if ( '' === $lastmod && ( $full === $home_path || ( '' !== $posts_path && $full === $posts_path ) ) ) {
			$lastmod = $newest;
		}

		return array(
			'loc'     => $public_base . $path,
			'lastmod' => $lastmod,
		);
	}

	/**
	 * XML for one sitemap URL entry.
	 *
	 * @param array{loc:string,lastmod:string} $entry Entry.
	 * @return string
	 */
	protected function sitemap_url_xml( array $entry ) {
		$xml = "\t<url><loc>" . esc_url( $entry['loc'] ) . '</loc>';
		if ( '' !== $entry['lastmod'] ) {
			$xml .= '<lastmod>' . esc_html( $entry['lastmod'] ) . '</lastmod>';
		}
		return $xml . "</url>\n";
	}

	/**
	 * Complete urlset document for a bounded list of entries.
	 *
	 * @param array[] $entries Entries.
	 * @return string
	 */
	protected function sitemap_urlset( array $entries ) {
		$xml = '<?xml version="1.0" encoding="UTF-8"?>' . "\n";
		if ( AOUWAL_Brand::should_include() ) {
			$xml .= AOUWAL_Brand::xml_comment() . "\n";
		}
		$xml .= '<urlset xmlns="http://www.sitemaps.org/schemas/sitemap/0.9">' . "\n";
		foreach ( $entries as $entry ) {
			$xml .= $this->sitemap_url_xml( $entry );
		}
		return $xml . '</urlset>' . "\n";
	}

	/**
	 * Newest lastmod in a chunk, for the sitemap index entry.
	 *
	 * @param array[] $entries Entries.
	 * @return string
	 */
	protected function sitemap_lastmod( array $entries ) {
		$newest = '';
		foreach ( $entries as $entry ) {
			if ( '' !== $entry['lastmod'] && strcmp( $entry['lastmod'], $newest ) > 0 ) {
				$newest = $entry['lastmod'];
			}
		}
		return $newest;
	}

	/**
	 * Remove child sitemaps from a previous export in this folder.
	 *
	 * @return void
	 */
	protected function delete_sitemap_children() {
		$fs = AOUWAL_Writer::filesystem_instance();
		if ( ! $fs ) {
			return;
		}

		$list = $fs->dirlist( $this->writer->abs_path( '' ) );
		if ( ! is_array( $list ) ) {
			return;
		}

		foreach ( array_keys( $list ) as $name ) {
			if ( preg_match( '~^sitemap-\d+\.xml$~', (string) $name ) ) {
				$this->writer->delete_local( (string) $name );
			}
		}
	}

	/**
	 * Newest included post modification, in sitemap form.
	 *
	 * @return string W3C datetime, or an empty string.
	 */
	protected function sitemap_newest() {
		global $wpdb;

		$types = array_values( array_filter( array_map( 'sanitize_key', (array) AOUWAL_Settings::get( 'post_types', array( 'post' ) ) ) ) );
		if ( empty( $types ) ) {
			return '';
		}

		$placeholders = implode( ',', array_fill( 0, count( $types ), '%s' ) );
		// phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared -- Core posts table and a placeholder list generated from the type count.
		$sql = "SELECT DATE_FORMAT(MAX(post_modified_gmt), '%%Y%%m%%d%%H%%i%%s') FROM {$wpdb->posts} WHERE post_status = 'publish' AND post_type IN ({$placeholders})";
		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery,WordPress.DB.DirectDatabaseQuery.NoCaching,PluginCheck.Security.DirectDB.UnescapedDBParameter,WordPress.DB.PreparedSQL.NotPrepared,WordPress.DB.PreparedSQLPlaceholders.UnfinishedPrepare -- One aggregate read over core posts; placeholders are generated from the type count and values are passed to prepare().
		$value = $wpdb->get_var( $wpdb->prepare( $sql, $types ) );

		return $this->sitemap_date( (string) $value );
	}

	/**
	 * Last modification for a queue fingerprint.
	 *
	 * Singular rows store post_modified_gmt. Archive rows store
	 * "count:sum:YmdHis". Anything else gets no lastmod.
	 *
	 * @param string $fingerprint Queue fingerprint.
	 * @return string W3C datetime, or an empty string.
	 */
	protected function fingerprint_date( $fingerprint ) {
		$fingerprint = trim( (string) $fingerprint );

		if ( preg_match( '/^\d+:\d+:(\d{14})$/', $fingerprint, $m ) ) {
			return $this->sitemap_date( $m[1] );
		}

		return $this->sitemap_date( $fingerprint );
	}

	/**
	 * Convert a GMT timestamp to a W3C datetime.
	 *
	 * Accepts "Y-m-d H:i:s" and "YmdHis". The value is already GMT, so no
	 * timezone conversion is applied.
	 *
	 * @param string $value Timestamp.
	 * @return string W3C datetime, or an empty string.
	 */
	protected function sitemap_date( $value ) {
		$value = trim( (string) $value );

		if ( preg_match( '/^(\d{4})-(\d{2})-(\d{2}) (\d{2}):(\d{2}):(\d{2})$/', $value, $m )
			|| preg_match( '/^(\d{4})(\d{2})(\d{2})(\d{2})(\d{2})(\d{2})$/', $value, $m ) ) {
			if ( '0000' === $m[1] ) {
				return '';
			}
			return $m[1] . '-' . $m[2] . '-' . $m[3] . 'T' . $m[4] . ':' . $m[5] . ':' . $m[6] . '+00:00';
		}

		return '';
	}

	/**
	 * Build robots.txt.
	 *
	 * @return string
	 */
	protected function build_robots() {
		$public = AOUWAL_Settings::get( 'public_url' );
		$public = $public ? untrailingslashit( $public ) : untrailingslashit( home_url() );

		$out = '';
		if ( AOUWAL_Brand::should_include() ) {
			$out .= AOUWAL_Brand::text_comment() . "\n";
		}
		$out .= "User-agent: *\n";
		$out .= "Allow: /\n\n";
		if ( AOUWAL_Settings::get( 'generate_sitemap' ) ) {
			$out .= "Sitemap: {$public}/sitemap.xml\n";
		}
		return $out;
	}

	/**
	 * Build llms.txt.
	 *
	 * Lists only URLs that were actually exported (done or skipped), grouped by
	 * post type. Absolute URLs use the configured public URL when present, so a
	 * staged export does not advertise localhost.
	 *
	 * @param string $job_id Job ID.
	 * @return array{content:string,count:int}
	 */
	protected function build_llms( $job_id ) {
		global $wpdb;
		$table = $this->table();

		$public = AOUWAL_Settings::get( 'public_url' );
		$public = $public ? untrailingslashit( (string) $public ) : untrailingslashit( home_url() );

		$target = $this->writer->abs_path( 'llms.txt' );
		$tmp    = $target . '.tmp';
		$count  = 0;
		$failed = false;

		try {
			$out = new SplFileObject( $tmp, 'wb' );
		} catch ( RuntimeException $e ) {
			return array(
				'count'  => 0,
				'failed' => true,
			);
		}

		$write = static function ( $text ) use ( $out ) {
			$out->fwrite( $text );
		};

		try {
			$write( '# ' . wp_strip_all_tags( (string) get_bloginfo( 'name', 'display' ) ) . "\n\n" );
			$tagline = wp_strip_all_tags( (string) get_bloginfo( 'description', 'display' ) );
			if ( '' !== $tagline ) {
				$write( '> ' . $tagline . "\n\n" );
			}

			$types = array_values( array_filter( (array) AOUWAL_Settings::get( 'post_types', array( 'post', 'page' ) ) ) );
			$order = array();
			foreach ( array( 'page', 'post' ) as $preferred ) {
				if ( in_array( $preferred, $types, true ) ) {
					$order[] = $preferred;
				}
			}
			$rest = array_values( array_diff( $types, $order ) );
			sort( $rest );
			$order = array_merge( $order, $rest );

			foreach ( $order as $type ) {
				$offset  = 0;
				$section = false;

				do {
					$ids     = get_posts(
						array(
							'post_type'        => $type,
							'post_status'      => 'publish',
							// phpcs:ignore WordPress.WP.PostsPerPage.posts_per_page_numberposts -- Bounded chunk; the loop advances by the returned count.
							'numberposts'      => 200,
							'offset'           => $offset,
							'orderby'          => 'menu_order title',
							'order'            => 'ASC',
							'suppress_filters' => false,
							'no_found_rows'    => true,
							'fields'           => 'ids',
						)
					);
					$ids     = array_map( 'intval', (array) $ids );
					$got     = count( $ids );
					$offset += $got;

					$links = array();
					foreach ( $ids as $id ) {
						$link = get_permalink( $id );
						if ( is_string( $link ) && '' !== $link ) {
							$links[ $id ] = $link;
						}
					}

					if ( ! empty( $links ) ) {
						$placeholders = implode( ',', array_fill( 0, count( $links ), '%s' ) );
						$args         = array_merge( array( $job_id ), array_values( $links ) );

						// phpcs:disable WordPress.DB.PreparedSQL.InterpolatedNotPrepared -- Table name is built from the prefix; values are prepared.
						// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery,WordPress.DB.DirectDatabaseQuery.NoCaching,WordPress.DB.PreparedSQL.NotPrepared,PluginCheck.Security.DirectDB.UnescapedDBParameter -- Custom job-queue table; values are prepared.
						$rows = $wpdb->get_col(
							$wpdb->prepare(
								"SELECT source_url FROM {$table} WHERE job_id = %s AND item_type = 'page' AND status IN ('done','skipped') AND source_url IN ({$placeholders})",
								$args
							)
						);
						// phpcs:enable WordPress.DB.PreparedSQL.InterpolatedNotPrepared

						$exported = array();
						foreach ( (array) $rows as $url ) {
							$exported[ $this->llms_url_key( (string) $url ) ] = true;
						}

						foreach ( $links as $id => $permalink ) {
							if ( ! isset( $exported[ $this->llms_url_key( $permalink ) ] ) ) {
								continue;
							}

							$post = get_post( $id );
							if ( ! $post instanceof WP_Post ) {
								continue;
							}

							if ( ! $section ) {
								$object = get_post_type_object( $type );
								$label  = ( $object && isset( $object->labels->name ) && '' !== (string) $object->labels->name )
									? (string) $object->labels->name
									: ucfirst( $type );
								$write( '## ' . $label . "\n\n" );
								$section = true;
							}

							$title = wp_strip_all_tags( (string) get_the_title( $post ) );
							$title = wp_specialchars_decode( $title, ENT_QUOTES );
							$title = str_replace( array( '[', ']' ), array( '\\[', '\\]' ), $title );
							if ( '' === $title ) {
								$title = __( '(no title)', 'aouwal-static-site-export' );
							}

							$description = wp_strip_all_tags( (string) get_the_excerpt( $post ) );
							$description = html_entity_decode( $description, ENT_QUOTES, 'UTF-8' );
							$description = trim( (string) preg_replace( '/\s+/u', ' ', $description ) );
							if ( '' !== $description ) {
								$description = wp_trim_words( $description, 30, '…' );
							}

							$url = $permalink;
							if ( untrailingslashit( home_url() ) !== $public ) {
								$url = str_replace( untrailingslashit( home_url() ), $public, $url );
							}

							$line = '- [' . $title . '](' . esc_url_raw( $url ) . ')';
							if ( '' !== $description ) {
								$line .= ': ' . $description;
							}

							$write( $line . "\n" );
							++$count;
						}
					}
				} while ( $got >= 200 );

				if ( $section ) {
					$write( "\n" );
				}
			}

			if ( AOUWAL_Brand::should_include() ) {
				$write( AOUWAL_Brand::html_comment() . "\n" );
			}
		} catch ( RuntimeException $e ) {
			$failed = true;
		}

		$out = null;
		unset( $write );
		$fs = AOUWAL_Writer::filesystem_instance();
		if ( ! $failed && $fs && $fs->move( $tmp, $target, true ) ) {
			return array(
				'count'  => $count,
				'failed' => false,
			);
		}

		if ( $fs && is_file( $tmp ) ) {
			$fs->delete( $tmp );
		}

		return array(
			'count'  => $count,
			'failed' => true,
		);
	}
	/**
	 * Normalised path key used to match exported URLs and permalinks.
	 *
	 * @param string $url URL.
	 * @return string
	 */
	protected function llms_url_key( $url ) {
		$path  = (string) wp_parse_url( $url, PHP_URL_PATH );
		$query = (string) wp_parse_url( $url, PHP_URL_QUERY );
		$base  = (string) wp_parse_url( home_url(), PHP_URL_PATH );
		$base  = ( '' === $base || '/' === $base ) ? '' : untrailingslashit( $base );

		if ( '' !== $base ) {
			$path = AOUWAL_Writer::strip_path_base( $path, $base );
		}

		$path = untrailingslashit( '/' . ltrim( $path, '/' ) );
		if ( '' === $path ) {
			$path = '/';
		}

		return $path . ( '' !== $query ? '?' . $query : '' );
	}

	/**
	 * Build the Cloudflare Pages _redirects file.
	 *
	 * @return string
	 */
	protected function build_redirects() {
		$lines = array();
		if ( AOUWAL_Brand::should_include() ) {
			$lines[] = AOUWAL_Brand::text_comment();
		}

		if ( ! AOUWAL_Settings::get( 'disable_builtin_redirects', 0 ) ) {
			$lines[] = '/index.php / 301';
			$lines[] = '/wp-login.php / 301';
			$lines[] = '/wp-admin/* / 301';
			$lines[] = '/xmlrpc.php / 301';

			// When media moves, old /wp-content/uploads/ URLs keep working.
			$uploads = AOUWAL_Settings::uploads_target();
			if ( '' !== $uploads ) {
				$lines[] = '/wp-content/uploads/* /' . $uploads . '/:splat 301';
			}

			if ( AOUWAL_Settings::get( 'include_feeds' ) ) {
				$lines[] = '/feed/ /feed/index.xml 200';
				$lines[] = '/feed /feed/index.xml 200';
				$lines[] = '/*/feed/ /:splat/feed/index.xml 200';
			}
		}

		$extra = AOUWAL_Redirects::cloudflare_extra_lines();
		if ( ! empty( $extra ) ) {
			$lines = array_merge( $lines, $extra );
		}

		return implode( "\n", $lines ) . "\n";
	}

	/**
	 * Build the Cloudflare Pages _headers file.
	 *
	 * @return string
	 */
	protected function build_headers() {
		$lines = array();
		if ( AOUWAL_Brand::should_include() ) {
			$lines[] = AOUWAL_Brand::text_comment();
		}
		$custom = trim( (string) AOUWAL_Settings::get( 'custom_headers', '' ) );
		if ( '' !== $custom ) {
			$lines[] = $custom;
			$lines[] = '';
		}
		$lines[] = '/*.css';
		$lines[] = '  Cache-Control: public, max-age=2592000';
		$lines[] = '/*.js';
		$lines[] = '  Cache-Control: public, max-age=2592000';
		$uploads = AOUWAL_Settings::uploads_target();
		$lines[] = '/' . ( '' !== $uploads ? $uploads : 'wp-content/uploads' ) . '/*';
		$lines[] = '  Cache-Control: public, max-age=31536000, immutable';
		$lines[] = '/assets/*';
		$lines[] = '  Cache-Control: public, max-age=31536000, immutable';
		$lines[] = '/index.html';
		$lines[] = '  Cache-Control: public, max-age=0, must-revalidate';
		return implode( "\n", $lines ) . "\n";
	}
}
