<?php
/**
 * Admin UI, menus and AJAX endpoints.
 *
 * @package Aouwal_Static_Export
 */

defined( 'ABSPATH' ) || exit;

/**
 * Class AOUWAL_Admin
 */
class AOUWAL_Admin {

	/**
	 * Page hook suffix.
	 *
	 * @var string
	 */
	protected $hook = '';

	/**
	 * Constructor.
	 */
	public function __construct() {
		add_action( 'admin_menu', array( $this, 'menu' ) );
		add_action( 'admin_init', array( $this, 'register_settings' ) );
		add_action( 'admin_enqueue_scripts', array( $this, 'assets' ) );

		add_action( 'wp_ajax_aouwal_start', array( $this, 'ajax_start' ) );
		add_action( 'wp_ajax_aouwal_batch', array( $this, 'ajax_batch' ) );
		add_action( 'wp_ajax_aouwal_finalize', array( $this, 'ajax_finalize' ) );
		add_action( 'wp_ajax_aouwal_pause', array( $this, 'ajax_pause' ) );
		add_action( 'wp_ajax_aouwal_resume', array( $this, 'ajax_resume' ) );
		add_action( 'wp_ajax_aouwal_cancel', array( $this, 'ajax_cancel' ) );
		add_action( 'wp_ajax_aouwal_status', array( $this, 'ajax_status' ) );
		add_action( 'wp_ajax_aouwal_retry', array( $this, 'ajax_retry' ) );
		add_action( 'wp_ajax_aouwal_test_url_rules', array( $this, 'ajax_test_url_rules' ) );
		add_action( 'wp_ajax_aouwal_deploy_test', array( $this, 'ajax_deploy_test' ) );
		add_action( 'wp_ajax_aouwal_deploy_github_account', array( $this, 'ajax_deploy_github_account' ) );
		add_action( 'wp_ajax_aouwal_deploy_cloudflare_account', array( $this, 'ajax_deploy_cloudflare_account' ) );
		add_action( 'wp_ajax_aouwal_deploy_netlify_account', array( $this, 'ajax_deploy_netlify_account' ) );
		add_action( 'wp_ajax_aouwal_deploy_run', array( $this, 'ajax_deploy_run' ) );
		add_action( 'wp_ajax_aouwal_deploy_progress', array( $this, 'ajax_deploy_progress' ) );
		add_action( 'admin_post_aouwal_purge_static', array( $this, 'purge_static_cache' ) );
		add_action( 'admin_post_aouwal_download', array( $this, 'download_zip' ) );
		add_action( 'admin_post_aouwal_environment_switch', array( $this, 'switch_environment' ) );
		add_action( 'admin_post_aouwal_promote', array( $this, 'promote_export' ) );
		add_action( 'admin_post_aouwal_webhooks_save', array( $this, 'save_webhooks' ) );
		add_action( 'admin_post_aouwal_webhook_test', array( $this, 'test_webhook' ) );
		add_action( 'admin_post_aouwal_webhook_delete', array( $this, 'delete_webhook' ) );

		// A deployment target may only be saved once its connection test passed.
		// The check runs for the production option and the staging option,
		// because only one of them is the active form target at a time.
		add_filter( 'pre_update_option_' . AOUWAL_Deploy::OPTION, array( 'AOUWAL_Deploy', 'guard_save' ), 10, 2 );
		add_filter( 'pre_update_option_' . AOUWAL_Environment::STAGING_DEPLOY_OPTION, array( 'AOUWAL_Deploy', 'guard_save' ), 10, 2 );
	}

	/**
	 * Register the admin menu.
	 *
	 * @return void
	 */
	public function menu() {
		$this->hook = add_menu_page(
			__( 'Static Export', 'aouwal-static-site-export' ),
			__( 'Static Export', 'aouwal-static-site-export' ),
			'manage_options',
			'aouwal-static-site-export',
			array( $this, 'render' ),
			'dashicons-download',
			81
		);
	}

	/**
	 * Register settings.
	 *
	 * @return void
	 */
	public function register_settings() {
		register_setting(
			'aouwal_settings_group',
			AOUWAL_Settings::OPTION,
			array(
				'type'              => 'array',
				'sanitize_callback' => array( 'AOUWAL_Settings', 'sanitize' ),
				'default'           => AOUWAL_Settings::defaults(),
			)
		);

		register_setting(
			'aouwal_deploy_group',
			AOUWAL_Deploy::option_name(),
			array(
				'type'              => 'array',
				'sanitize_callback' => array( 'AOUWAL_Deploy', 'sanitize' ),
				'default'           => AOUWAL_Deploy::defaults(),
			)
		);

		register_setting(
			'aouwal_environments_group',
			AOUWAL_Environment::OPTION,
			array(
				'type'              => 'array',
				'sanitize_callback' => array( 'AOUWAL_Environment', 'sanitize' ),
				'default'           => AOUWAL_Environment::defaults(),
			)
		);
	}

	/**
	 * Enqueue admin assets on the plugin page.
	 *
	 * @param string $hook_suffix Current admin page.
	 * @return void
	 */
	public function assets( $hook_suffix ) {
		if ( $hook_suffix !== $this->hook ) {
			return;
		}

		wp_enqueue_style( 'aouwal-admin', AOUWAL_PLUGIN_URL . 'admin/assets/admin.css', array(), aouwal_asset_version( 'admin/assets/admin.css' ) );
		wp_enqueue_script( 'aouwal-rules', AOUWAL_PLUGIN_URL . 'admin/assets/rules.js', array(), aouwal_asset_version( 'admin/assets/rules.js' ), true );
		wp_localize_script(
			'aouwal-rules',
			'AOUWAL_RULES',
			array(
				'ajaxUrl' => admin_url( 'admin-ajax.php' ),
				'nonce'   => wp_create_nonce( 'aouwal_ajax' ),
				'i18n'    => array(
					'testing'  => __( 'Testing URL rules...', 'aouwal-static-site-export' ),
					'enterUrl' => __( 'Enter a URL to test first.', 'aouwal-static-site-export' ),
					'failed'   => __( 'The rules could not be tested. Try again.', 'aouwal-static-site-export' ),
				),
			)
		);
		wp_enqueue_script( 'aouwal-admin', AOUWAL_PLUGIN_URL . 'admin/assets/export.js', array( 'jquery' ), aouwal_asset_version( 'admin/assets/export.js' ), true );
		wp_localize_script(
			'aouwal-admin',
			'AOUWAL',
			array(
				'ajaxUrl' => admin_url( 'admin-ajax.php' ),
				'nonce'   => wp_create_nonce( 'aouwal_ajax' ),
				'i18n'    => array(
					'starting'          => __( 'Discovering URLs…', 'aouwal-static-site-export' ),
					'crawling'          => __( 'Processing', 'aouwal-static-site-export' ),
					'finalizing'        => __( 'Packaging export…', 'aouwal-static-site-export' ),
					/* translators: 1: files packed, 2: total files. */
					'packing'           => __( 'Packing %1$s of %2$s files…', 'aouwal-static-site-export' ),
					'done'              => __( 'Export complete.', 'aouwal-static-site-export' ),
					'done_with_errors'  => __( 'Export finished with errors.', 'aouwal-static-site-export' ),
					'error'             => __( 'An error occurred.', 'aouwal-static-site-export' ),
					'confirm'           => __( 'Start a new static export?', 'aouwal-static-site-export' ),
					'download'          => __( 'Download export ZIP', 'aouwal-static-site-export' ),
					/* translators: %s: number of discovered URLs. */
					'discovered'        => __( 'Discovered %s URLs.', 'aouwal-static-site-export' ),
					'pause'             => __( 'Pause export', 'aouwal-static-site-export' ),
					'resume'            => __( 'Resume export', 'aouwal-static-site-export' ),
					'cancel'            => __( 'Cancel export', 'aouwal-static-site-export' ),
					'cancel_confirm'    => __( 'Cancel this export? Partial files will be deleted.', 'aouwal-static-site-export' ),
					'cancelling'        => __( 'Cancelling…', 'aouwal-static-site-export' ),
					'cancelled'         => __( 'Export cancelled.', 'aouwal-static-site-export' ),
					'cancel_failed'     => __( 'The cancel request did not reach the server. Try again.', 'aouwal-static-site-export' ),
					'paused'            => __( 'Export paused.', 'aouwal-static-site-export' ),
					'resuming'          => __( 'Resuming…', 'aouwal-static-site-export' ),
					'running_elsewhere' => __( 'An export is running in another tab.', 'aouwal-static-site-export' ),
					'interrupted'       => __( 'The previous export was interrupted.', 'aouwal-static-site-export' ),
					'download_last'     => __( 'Download the last export', 'aouwal-static-site-export' ),
					'retrying'          => __( 'Retrying failed items…', 'aouwal-static-site-export' ),
					'retry'             => __( 'Retry failed', 'aouwal-static-site-export' ),
				),
			)
		);

		wp_enqueue_script( 'aouwal-deploy', AOUWAL_PLUGIN_URL . 'admin/assets/deploy.js', array( 'jquery' ), aouwal_asset_version( 'admin/assets/deploy.js' ), true );
		wp_localize_script(
			'aouwal-deploy',
			'AOUWAL_DEPLOY',
			array(
				'ajaxUrl'      => admin_url( 'admin-ajax.php' ),
				'nonce'        => wp_create_nonce( 'aouwal_ajax' ),
				'deployUrl'    => add_query_arg(
					array(
						'page' => 'aouwal-static-site-export',
						'tab'  => 'deploy',
					),
					admin_url( 'admin.php' )
				),
				'activeTarget' => isset( $_GET['target'] ) ? sanitize_key( wp_unslash( $_GET['target'] ) ) : '', // phpcs:ignore WordPress.Security.NonceVerification.Recommended
				'i18n'         => array(
					'testing'        => __( 'Testing connection…', 'aouwal-static-site-export' ),
					'checking'       => __( 'Checking your GitHub account…', 'aouwal-static-site-export' ),
					/* translators: %s: GitHub account name. */
					'accountOk'      => __( 'Connected as @%s.', 'aouwal-static-site-export' ),
					/* translators: %s: number of repositories. */
					'reposFound'     => __( '%s repositories loaded.', 'aouwal-static-site-export' ),
					/* translators: %s: repository name, such as owner/repository. */
					'verifying'      => __( 'Verifying %s…', 'aouwal-static-site-export' ),
					'ready'          => __( 'Ready to save.', 'aouwal-static-site-export' ),
					'noRepos'        => __( 'No repository found for this token. Check the token scopes and try again.', 'aouwal-static-site-export' ),
					'checkingCf'     => __( 'Checking your Cloudflare account…', 'aouwal-static-site-export' ),
					/* translators: %s: Cloudflare account name. */
					'cfOk'           => __( 'Connected to %s.', 'aouwal-static-site-export' ),
					/* translators: %s: number of Pages projects. */
					'projectsFound'  => __( '%s projects loaded.', 'aouwal-static-site-export' ),
					'noProjects'     => __( 'No Pages project found for this token. Check the token permissions and try again.', 'aouwal-static-site-export' ),
					'projectGit'     => __( 'connected to Git', 'aouwal-static-site-export' ),
					'projectMissing' => __( 'not in this account', 'aouwal-static-site-export' ),
					'checkingNf'     => __( 'Checking your Netlify account…', 'aouwal-static-site-export' ),
					/* translators: %s: number of Netlify sites. */
					'sitesFound'     => __( '%s sites loaded.', 'aouwal-static-site-export' ),
					'noSites'        => __( 'No Netlify site found for this token. Check the token and try again.', 'aouwal-static-site-export' ),
					'siteMissing'    => __( 'not in this account', 'aouwal-static-site-export' ),
					'typeSite'       => __( 'Type the site name or ID instead', 'aouwal-static-site-export' ),
					'siteIdNeeded'   => __( 'Enter the Site ID or the full domain, not the site name. Netlify shows the Site ID under Site configuration > General, labelled Project ID.', 'aouwal-static-site-export' ),
					'repoPrivate'    => __( 'private', 'aouwal-static-site-export' ),
					'repoReadOnly'   => __( 'read only', 'aouwal-static-site-export' ),
					'repoMissing'    => __( 'not in this account', 'aouwal-static-site-export' ),
					'typeName'       => __( 'Type the repository name instead', 'aouwal-static-site-export' ),
					'useList'        => __( 'Choose from the list', 'aouwal-static-site-export' ),
					'enabled'        => __( 'Enabled', 'aouwal-static-site-export' ),
					'off'            => __( 'Off', 'aouwal-static-site-export' ),
					'locked'         => __( 'Run Test connection to enable saving.', 'aouwal-static-site-export' ),
					'tested'         => __( 'Connection verified. Save the settings to keep these values.', 'aouwal-static-site-export' ),
					'testFail'       => __( 'The connection test failed. Fix the values and test again.', 'aouwal-static-site-export' ),
					'deploying'      => __( 'Deploying…', 'aouwal-static-site-export' ),
					'starting'       => __( 'Starting deployment…', 'aouwal-static-site-export' ),
					'complete'       => __( 'Deployment complete', 'aouwal-static-site-export' ),
					'deployFailed'   => __( 'Deployment failed', 'aouwal-static-site-export' ),
					'viewCommit'     => __( 'View commit', 'aouwal-static-site-export' ),
					'confirm'        => __( 'Deploy the last export to every enabled target now?', 'aouwal-static-site-export' ),
					'error'          => __( 'The request did not reach the server. Try again.', 'aouwal-static-site-export' ),
					'done'           => __( 'Deployment finished.', 'aouwal-static-site-export' ),
					'failed'         => __( 'Deployment failed.', 'aouwal-static-site-export' ),
					'copy'           => __( 'Copy', 'aouwal-static-site-export' ),
					'copied'         => __( 'Copied', 'aouwal-static-site-export' ),
				),
			)
		);

		wp_enqueue_script( 'aouwal-ui', AOUWAL_PLUGIN_URL . 'admin/assets/ui.js', array( 'jquery' ), aouwal_asset_version( 'admin/assets/ui.js' ), true );
		wp_localize_script(
			'aouwal-ui',
			'AOUWAL_UI',
			array(
				'dismiss'        => __( 'Dismiss this notice.', 'aouwal-static-site-export' ),
				'expandAll'      => __( 'Expand all', 'aouwal-static-site-export' ),
				'collapseAll'    => __( 'Collapse all', 'aouwal-static-site-export' ),
				'unsaved'        => __( 'Unsaved changes', 'aouwal-static-site-export' ),
				'searchSettings' => __( 'Search settings…', 'aouwal-static-site-export' ),
			)
		);
	}

	/**
	 * Render the admin page.
	 *
	 * @return void
	 */
	public function render() {
		if ( ! current_user_can( 'manage_options' ) ) {
			wp_die( esc_html__( 'You do not have permission to access this page.', 'aouwal-static-site-export' ) );
		}

		$tab  = isset( $_GET['tab'] ) ? sanitize_key( wp_unslash( $_GET['tab'] ) ) : 'overview'; // phpcs:ignore WordPress.Security.NonceVerification.Recommended
		$tabs = array(
			'overview'    => __( 'Overview', 'aouwal-static-site-export' ),
			'export'      => __( 'Export', 'aouwal-static-site-export' ),
			'compare'     => __( 'Compare', 'aouwal-static-site-export' ),
			'log'         => __( 'Log', 'aouwal-static-site-export' ),
			'history'     => __( 'History', 'aouwal-static-site-export' ),
			'settings'    => __( 'Settings', 'aouwal-static-site-export' ),
			'deploy'      => __( 'Deploy', 'aouwal-static-site-export' ),
			'diagnostics' => __( 'Diagnostics', 'aouwal-static-site-export' ),
			'help'        => __( 'Help', 'aouwal-static-site-export' ),
		);
		if ( ! isset( $tabs[ $tab ] ) ) {
			$tab = 'overview';
		}

		$descriptions = array(
			'overview'    => __( 'A quick view of your static site, the active snapshot and anything that needs attention.', 'aouwal-static-site-export' ),
			'export'      => __( 'Run an export, follow its progress and inspect finished builds.', 'aouwal-static-site-export' ),
			'compare'     => __( 'Compare two finished exports as files or side by side in the browser.', 'aouwal-static-site-export' ),
			'log'         => __( 'Read the last export log, notices and per-URL build report.', 'aouwal-static-site-export' ),
			'history'     => __( 'Every stored export and every publication the plugin still keeps.', 'aouwal-static-site-export' ),
			'settings'    => __( 'Choose what to export, how to crawl it and how the static site behaves.', 'aouwal-static-site-export' ),
			'deploy'      => __( 'Publish the finished export and roll back a previous publication.', 'aouwal-static-site-export' ),
			'diagnostics' => __( 'Check loopback, permalinks, uploads, PHP limits and plugin conflicts before an export.', 'aouwal-static-site-export' ),
			'help'        => __( 'Server rules, hosting guides and setup notes for the exported site.', 'aouwal-static-site-export' ),
		);

		$exporter     = new AOUWAL_Exporter();
		$state        = $exporter->status();
		$pill         = $this->status_pill( $state );
		$export_url   = add_query_arg(
			array(
				'page' => 'aouwal-static-site-export',
				'tab'  => 'export',
			),
			admin_url( 'admin.php' )
		);
		$action_label = $state['running'] ? __( 'View progress', 'aouwal-static-site-export' ) : __( 'Go to export', 'aouwal-static-site-export' );

		echo '<div class="wrap aouwal-wrap">';
		echo '<header class="aouwal-brand aouwal-app-header">';
		echo '<span class="aouwal-brand-mark" aria-hidden="true">&lt;/&gt;</span>';
		echo '<span class="aouwal-brand-text">';
		echo '<span class="aouwal-brand-title">' . esc_html__( 'Aouwal Static Site Export – Static Site Generator', 'aouwal-static-site-export' ) . '</span>';
		printf(
			'<span class="aouwal-brand-sub">%1$s <a href="https://abdulaouwal.com" target="_blank" rel="noopener noreferrer">%2$s</a></span>',
			esc_html__( 'by', 'aouwal-static-site-export' ),
			esc_html__( 'Abdul Aouwal', 'aouwal-static-site-export' )
		);
		echo '</span>';
		echo '<span class="aouwal-app-meta">';
		echo '<span class="aouwal-pill ' . esc_attr( $pill['class'] ) . '">' . esc_html( $pill['label'] ) . '</span>';
		echo '<a class="aouwal-brand-site" href="https://abdulaouwal.com" target="_blank" rel="noopener noreferrer">abdulaouwal.com</a>';
		echo '</span>';
		echo '</header>';

		// options.php stores "Settings saved." as a success settings error. Show
		// that one as a toast; keep real errors inline where they need reading.
		$aouwal_flash  = '';
		$aouwal_errors = get_settings_errors();
		if ( ! empty( $aouwal_errors ) ) {
			$aouwal_only_success = true;
			foreach ( $aouwal_errors as $aouwal_error ) {
				if ( ! isset( $aouwal_error['type'] ) || 'success' !== $aouwal_error['type'] ) {
					$aouwal_only_success = false;
					break;
				}
			}

			if ( $aouwal_only_success ) {
				$aouwal_flash = (string) $aouwal_errors[0]['message'];
				delete_transient( 'settings_errors' );
			} else {
				settings_errors();
			}
		}

		if ( '' !== $aouwal_flash ) {
			echo '<span class="aouwal-flash" id="aouwal-flash" data-message="' . esc_attr( $aouwal_flash ) . '" data-type="success" hidden></span>';
		}

		echo '<nav class="nav-tab-wrapper aouwal-tabs" aria-label="' . esc_attr__( 'Static export screens', 'aouwal-static-site-export' ) . '">';
		foreach ( $tabs as $key => $label ) {
			$url   = add_query_arg(
				array(
					'page' => 'aouwal-static-site-export',
					'tab'  => $key,
				),
				admin_url( 'admin.php' )
			);
			$class = 'nav-tab' . ( $tab === $key ? ' nav-tab-active' : '' );
			echo '<a class="' . esc_attr( $class ) . '" href="' . esc_url( $url ) . '"' . ( $tab === $key ? ' aria-current="page"' : '' ) . '>' . esc_html( $label ) . '</a>';
		}
		echo '</nav>';

		if ( class_exists( 'AOUWAL_Environment' ) && AOUWAL_Environment::is_enabled() ) {
			$aouwal_active_env = AOUWAL_Environment::active();
			echo '<div class="aouwal-environment-bar">';
			echo '<span class="aouwal-environment-bar-label">' . esc_html__( 'Environment', 'aouwal-static-site-export' ) . '</span>';
			foreach ( array( 'production', 'staging' ) as $aouwal_env_key ) {
				if ( $aouwal_env_key === $aouwal_active_env ) {
					echo '<span class="aouwal-environment-pill is-active">' . esc_html( AOUWAL_Environment::label( $aouwal_env_key ) ) . '</span>';
					continue;
				}
				$aouwal_env_url = wp_nonce_url(
					add_query_arg(
						array(
							'action'      => 'aouwal_environment_switch',
							'environment' => $aouwal_env_key,
						),
						admin_url( 'admin-post.php' )
					),
					'aouwal_environment_switch'
				);
				echo '<a class="aouwal-environment-pill" href="' . esc_url( $aouwal_env_url ) . '">' . esc_html( AOUWAL_Environment::label( $aouwal_env_key ) ) . '</a>';
			}
			if ( AOUWAL_Environment::is_staging() ) {
				echo '<span class="aouwal-environment-hint">' . esc_html__( 'Staging builds carry noindex and use the staging deployment targets.', 'aouwal-static-site-export' ) . '</span>';
			}
			echo '</div>';
		}

		echo '<div class="aouwal-page">';
		echo '<div class="aouwal-page-head">';
		echo '<div>';
		echo '<h1>' . esc_html( $tabs[ $tab ] ) . '</h1>';
		echo '<p class="aouwal-page-description">' . esc_html( $descriptions[ $tab ] ) . '</p>';
		echo '</div>';
		if ( 'export' !== $tab ) {
			echo '<a class="button button-primary" href="' . esc_url( $export_url ) . '">' . esc_html( $action_label ) . '</a>';
		}
		echo '</div>';

		switch ( $tab ) {
			case 'export':
				require AOUWAL_PLUGIN_DIR . 'admin/views/export.php';
				break;
			case 'compare':
				require AOUWAL_PLUGIN_DIR . 'admin/views/compare.php';
				break;
			case 'log':
				require AOUWAL_PLUGIN_DIR . 'admin/views/log.php';
				break;
			case 'history':
				require AOUWAL_PLUGIN_DIR . 'admin/views/history.php';
				break;
			case 'deploy':
				require AOUWAL_PLUGIN_DIR . 'admin/views/deploy.php';
				break;
			case 'diagnostics':
				require AOUWAL_PLUGIN_DIR . 'admin/views/diagnostics.php';
				break;
			case 'help':
				require AOUWAL_PLUGIN_DIR . 'admin/views/help.php';
				break;
			case 'settings':
				require AOUWAL_PLUGIN_DIR . 'admin/views/settings.php';
				break;
			default:
				require AOUWAL_PLUGIN_DIR . 'admin/views/overview.php';
				break;
		}

		echo '</div>';
		echo '<div id="aouwal-toasts" class="aouwal-toasts" role="status" aria-live="polite" aria-atomic="false"></div>';
		echo '</div>';
	}

	/**
	 * Status label and class for the shell header.
	 *
	 * @param array $state Exporter status.
	 * @return array{label:string,class:string}
	 */
	protected function status_pill( array $state ) {
		if ( ! empty( $state['running'] ) ) {
			return array(
				'label' => __( 'Exporting', 'aouwal-static-site-export' ),
				'class' => 'is-running',
			);
		}
		if ( ! empty( $state['paused'] ) ) {
			return array(
				'label' => __( 'Paused', 'aouwal-static-site-export' ),
				'class' => 'is-paused',
			);
		}
		if ( ! empty( $state['active_job'] ) ) {
			return array(
				'label' => __( 'Restored snapshot', 'aouwal-static-site-export' ),
				'class' => 'is-info',
			);
		}
		if ( '' === $state['job_id'] ) {
			return array(
				'label' => __( 'No export yet', 'aouwal-static-site-export' ),
				'class' => 'is-idle',
			);
		}
		if ( 'done' === $state['phase'] && ! empty( $state['counts']['error'] ) ) {
			return array(
				'label' => __( 'Needs attention', 'aouwal-static-site-export' ),
				'class' => 'is-warning',
			);
		}
		if ( 'cancelled' === $state['phase'] ) {
			return array(
				'label' => __( 'Cancelled', 'aouwal-static-site-export' ),
				'class' => 'is-warning',
			);
		}
		if ( 'done' === $state['phase'] ) {
			return array(
				'label' => __( 'Ready', 'aouwal-static-site-export' ),
				'class' => 'is-ready',
			);
		}
		return array(
			'label' => __( 'Ready', 'aouwal-static-site-export' ),
			'class' => 'is-idle',
		);
	}

	/**
	 * AJAX: start export.
	 *
	 * @return void
	 */
	public function ajax_start() {
		check_ajax_referer( 'aouwal_ajax', 'nonce' );
		if ( ! current_user_can( 'manage_options' ) ) {
			wp_send_json_error( array( 'message' => __( 'Permission denied.', 'aouwal-static-site-export' ) ), 403 );
		}
		$exporter = new AOUWAL_Exporter();
		$result   = $exporter->start();
		if ( is_wp_error( $result ) ) {
			wp_send_json_error( array( 'message' => $result->get_error_message() ) );
		}
		wp_send_json_success( $result );
	}

	/**
	 * AJAX: process a batch.
	 *
	 * @return void
	 */
	public function ajax_batch() {
		check_ajax_referer( 'aouwal_ajax', 'nonce' );
		if ( ! current_user_can( 'manage_options' ) ) {
			wp_send_json_error( array( 'message' => __( 'Permission denied.', 'aouwal-static-site-export' ) ), 403 );
		}
		$job_id = isset( $_REQUEST['job_id'] ) ? sanitize_text_field( wp_unslash( $_REQUEST['job_id'] ) ) : ''; // phpcs:ignore WordPress.Security.NonceVerification.Recommended -- The nonce is checked above.
		$batch  = (int) AOUWAL_Settings::get( 'batch_size', 5 );

		$exporter = new AOUWAL_Exporter();
		$result   = $exporter->process_batch( $job_id, max( 1, $batch ) );
		if ( is_wp_error( $result ) ) {
			wp_send_json_error( array( 'message' => $result->get_error_message() ) );
		}
		wp_send_json_success( $result );
	}

	/**
	 * AJAX: finalize export.
	 *
	 * @return void
	 */
	public function ajax_finalize() {
		check_ajax_referer( 'aouwal_ajax', 'nonce' );
		if ( ! current_user_can( 'manage_options' ) ) {
			wp_send_json_error( array( 'message' => __( 'Permission denied.', 'aouwal-static-site-export' ) ), 403 );
		}
		$job_id = isset( $_REQUEST['job_id'] ) ? sanitize_text_field( wp_unslash( $_REQUEST['job_id'] ) ) : ''; // phpcs:ignore WordPress.Security.NonceVerification.Recommended -- The nonce is checked above.

		$exporter = new AOUWAL_Exporter();
		$result   = $exporter->finalize( $job_id );
		if ( is_wp_error( $result ) ) {
			wp_send_json_error( array( 'message' => $result->get_error_message() ) );
		}
		wp_send_json_success( $result );
	}

	/**
	 * AJAX: pause a running export.
	 *
	 * @return void
	 */
	public function ajax_pause() {
		check_ajax_referer( 'aouwal_ajax', 'nonce' );
		if ( ! current_user_can( 'manage_options' ) ) {
			wp_send_json_error( array( 'message' => __( 'Permission denied.', 'aouwal-static-site-export' ) ), 403 );
		}
		$job_id = isset( $_REQUEST['job_id'] ) ? sanitize_text_field( wp_unslash( $_REQUEST['job_id'] ) ) : ''; // phpcs:ignore WordPress.Security.NonceVerification.Recommended -- The nonce is checked above.
		if ( 1 !== preg_match( '/^[a-f0-9]{20}$/', $job_id ) ) {
			wp_send_json_error( array( 'message' => __( 'Export job not found.', 'aouwal-static-site-export' ) ), 404 );
		}

		$exporter = new AOUWAL_Exporter();
		$result   = $exporter->pause( $job_id );
		if ( is_wp_error( $result ) ) {
			wp_send_json_error( array( 'message' => $result->get_error_message() ) );
		}
		wp_send_json_success( $result );
	}

	/**
	 * AJAX: resume a paused export.
	 *
	 * @return void
	 */
	public function ajax_resume() {
		check_ajax_referer( 'aouwal_ajax', 'nonce' );
		if ( ! current_user_can( 'manage_options' ) ) {
			wp_send_json_error( array( 'message' => __( 'Permission denied.', 'aouwal-static-site-export' ) ), 403 );
		}
		$job_id = isset( $_REQUEST['job_id'] ) ? sanitize_text_field( wp_unslash( $_REQUEST['job_id'] ) ) : ''; // phpcs:ignore WordPress.Security.NonceVerification.Recommended -- The nonce is checked above.
		if ( 1 !== preg_match( '/^[a-f0-9]{20}$/', $job_id ) ) {
			wp_send_json_error( array( 'message' => __( 'Export job not found.', 'aouwal-static-site-export' ) ), 404 );
		}

		$exporter = new AOUWAL_Exporter();
		$result   = $exporter->resume( $job_id );
		if ( is_wp_error( $result ) ) {
			wp_send_json_error( array( 'message' => $result->get_error_message() ) );
		}
		wp_send_json_success( $result );
	}

	/**
	 * AJAX: cancel a running or paused export.
	 *
	 * @return void
	 */
	public function ajax_cancel() {
		check_ajax_referer( 'aouwal_ajax', 'nonce' );
		if ( ! current_user_can( 'manage_options' ) ) {
			wp_send_json_error( array( 'message' => __( 'Permission denied.', 'aouwal-static-site-export' ) ), 403 );
		}
		$job_id = isset( $_REQUEST['job_id'] ) ? sanitize_text_field( wp_unslash( $_REQUEST['job_id'] ) ) : ''; // phpcs:ignore WordPress.Security.NonceVerification.Recommended -- The nonce is checked above.
		if ( 1 !== preg_match( '/^[a-f0-9]{20}$/', $job_id ) ) {
			wp_send_json_error( array( 'message' => __( 'Export job not found.', 'aouwal-static-site-export' ) ), 404 );
		}

		$exporter = new AOUWAL_Exporter();
		$result   = $exporter->cancel( $job_id );
		if ( is_wp_error( $result ) ) {
			wp_send_json_error( array( 'message' => $result->get_error_message() ) );
		}
		wp_send_json_success( $result );
	}

	/**
	 * AJAX: current export state.
	 *
	 * @return void
	 */
	public function ajax_status() {
		check_ajax_referer( 'aouwal_ajax', 'nonce' );
		if ( ! current_user_can( 'manage_options' ) ) {
			wp_send_json_error( array( 'message' => __( 'Permission denied.', 'aouwal-static-site-export' ) ), 403 );
		}

		$exporter = new AOUWAL_Exporter();
		wp_send_json_success( $exporter->status() );
	}

	/**
	 * AJAX: retry the failed items of the last finished export.
	 *
	 * @return void
	 */
	public function ajax_retry() {
		check_ajax_referer( 'aouwal_ajax', 'nonce' );
		if ( ! current_user_can( 'manage_options' ) ) {
			wp_send_json_error( array( 'message' => __( 'Permission denied.', 'aouwal-static-site-export' ) ), 403 );
		}
		$job_id = isset( $_REQUEST['job_id'] ) ? sanitize_text_field( wp_unslash( $_REQUEST['job_id'] ) ) : ''; // phpcs:ignore WordPress.Security.NonceVerification.Recommended -- The nonce is checked above.
		if ( 1 !== preg_match( '/^[a-f0-9]{20}$/', $job_id ) ) {
			wp_send_json_error( array( 'message' => __( 'Export job not found.', 'aouwal-static-site-export' ) ), 404 );
		}

		$exporter = new AOUWAL_Exporter();
		$result   = $exporter->retry_failed( $job_id );
		if ( is_wp_error( $result ) ) {
			wp_send_json_error( array( 'message' => $result->get_error_message() ) );
		}
		wp_send_json_success( $result );
	}

	/**
	 * Raw deployment values posted by a target form.
	 *
	 * The per-target screens post their whole form, so the same parsing is
	 * shared by the connection test and the GitHub account check.
	 *
	 * @return array|null
	 */
	protected function posted_deploy_values() {
		// phpcs:ignore WordPress.Security.NonceVerification.Missing -- Both callers verify the aouwal_ajax nonce before reading the form.
		if ( ! isset( $_POST['form'] ) ) {
			return null;
		}

		$parsed = array();
		// phpcs:ignore WordPress.Security.NonceVerification.Missing,WordPress.Security.ValidatedSanitizedInput.InputNotSanitized -- Nonce verified by the caller; parsed into an array and sanitized by AOUWAL_Deploy::sanitize().
		wp_parse_str( (string) wp_unslash( $_POST['form'] ), $parsed );

		return ( isset( $parsed['aouwal_deploy'] ) && is_array( $parsed['aouwal_deploy'] ) ) ? $parsed['aouwal_deploy'] : null;
	}

	/**
	 * AJAX: verify a GitHub account and list the repositories it can use.
	 *
	 * This is the first step of the GitHub connection form, before a
	 * repository is chosen.
	 *
	 * @return void
	 */
	public function ajax_deploy_github_account() {
		check_ajax_referer( 'aouwal_ajax', 'nonce' );
		if ( ! current_user_can( 'manage_options' ) ) {
			wp_send_json_error( array( 'message' => __( 'Permission denied.', 'aouwal-static-site-export' ) ), 403 );
		}

		$values = $this->posted_deploy_values();
		$result = AOUWAL_Deploy::github_account( is_array( $values ) ? $values : array() );

		if ( is_wp_error( $result ) ) {
			wp_send_json_error( array( 'message' => $result->get_error_message() ) );
		}

		wp_send_json_success(
			array(
				'login' => isset( $result['login'] ) ? (string) $result['login'] : '',
				'repos' => isset( $result['repos'] ) ? (array) $result['repos'] : array(),
				'count' => isset( $result['repos'] ) ? count( (array) $result['repos'] ) : 0,
			)
		);
	}

	/**
	 * AJAX: verify a Cloudflare account and list its Pages projects.
	 *
	 * This is the first step of the Cloudflare connection form, before a
	 * project is chosen.
	 *
	 * @return void
	 */
	public function ajax_deploy_cloudflare_account() {
		check_ajax_referer( 'aouwal_ajax', 'nonce' );
		if ( ! current_user_can( 'manage_options' ) ) {
			wp_send_json_error( array( 'message' => __( 'Permission denied.', 'aouwal-static-site-export' ) ), 403 );
		}

		$values = $this->posted_deploy_values();
		$result = AOUWAL_Deploy::cloudflare_account( is_array( $values ) ? $values : array() );

		if ( is_wp_error( $result ) ) {
			wp_send_json_error( array( 'message' => $result->get_error_message() ) );
		}

		wp_send_json_success(
			array(
				'account'  => isset( $result['account'] ) ? (string) $result['account'] : '',
				'projects' => isset( $result['projects'] ) ? (array) $result['projects'] : array(),
				'count'    => isset( $result['projects'] ) ? count( (array) $result['projects'] ) : 0,
			)
		);
	}

	/**
	 * AJAX: verify a Netlify token and list the sites it can publish to.
	 *
	 * @return void
	 */
	public function ajax_deploy_netlify_account() {
		check_ajax_referer( 'aouwal_ajax', 'nonce' );
		if ( ! current_user_can( 'manage_options' ) ) {
			wp_send_json_error( array( 'message' => __( 'Permission denied.', 'aouwal-static-site-export' ) ), 403 );
		}

		$values = $this->posted_deploy_values();
		$result = AOUWAL_Deploy::netlify_account( is_array( $values ) ? $values : array() );

		if ( is_wp_error( $result ) ) {
			wp_send_json_error( array( 'message' => $result->get_error_message() ) );
		}

		wp_send_json_success(
			array(
				'sites' => isset( $result['sites'] ) ? (array) $result['sites'] : array(),
				'count' => isset( $result['sites'] ) ? count( (array) $result['sites'] ) : 0,
			)
		);
	}

	/**
	 * AJAX: test a deployment connection.
	 *
	 * The per-target screen posts its whole form, so the test checks the values
	 * in the form rather than the saved ones. That is what lets a new token be
	 * verified before it is stored.
	 *
	 * @return void
	 */
	public function ajax_deploy_test() {
		check_ajax_referer( 'aouwal_ajax', 'nonce' );
		if ( ! current_user_can( 'manage_options' ) ) {
			wp_send_json_error( array( 'message' => __( 'Permission denied.', 'aouwal-static-site-export' ) ), 403 );
		}

		$target = isset( $_POST['target'] ) ? sanitize_key( wp_unslash( $_POST['target'] ) ) : '';
		if ( '' !== $target ) {
			$result = AOUWAL_Deploy::test_target( $target, $this->posted_deploy_values() );
			wp_send_json_success(
				array(
					'ok'      => ! empty( $result['ok'] ),
					'results' => array( $result ),
					'status'  => isset( $result['status'] ) ? $result['status'] : AOUWAL_Deploy::status( $target ),
				)
			);
		}

		$results = AOUWAL_Deploy::test_targets();
		if ( empty( $results ) ) {
			wp_send_json_error( array( 'message' => __( 'No deployment target is enabled. Enable a target and save its settings first.', 'aouwal-static-site-export' ) ) );
		}

		$ok = true;
		foreach ( $results as $row ) {
			if ( empty( $row['ok'] ) ) {
				$ok = false;
			}
		}

		wp_send_json_success(
			array(
				'ok'      => $ok,
				'results' => $results,
			)
		);
	}

	/**
	 * AJAX: deploy a finished export to every enabled target.
	 *
	 * @return void
	 */
	public function ajax_deploy_run() {
		check_ajax_referer( 'aouwal_ajax', 'nonce' );
		if ( ! current_user_can( 'manage_options' ) ) {
			wp_send_json_error( array( 'message' => __( 'Permission denied.', 'aouwal-static-site-export' ) ), 403 );
		}
		$job_id = isset( $_REQUEST['job_id'] ) ? sanitize_text_field( wp_unslash( $_REQUEST['job_id'] ) ) : ''; // phpcs:ignore WordPress.Security.NonceVerification.Recommended -- The nonce is checked above.
		if ( 1 !== preg_match( '/^[a-f0-9]{20}$/', $job_id ) ) {
			wp_send_json_error( array( 'message' => __( 'Export job not found.', 'aouwal-static-site-export' ) ), 404 );
		}

		$target = isset( $_POST['target'] ) ? sanitize_key( wp_unslash( $_POST['target'] ) ) : '';
		if ( '' !== $target && ! in_array( $target, AOUWAL_Deploy::enabled_targets(), true ) ) {
			wp_send_json_error( array( 'message' => __( 'That deployment target is not enabled.', 'aouwal-static-site-export' ) ) );
		}

		$exporter = new AOUWAL_Exporter();
		$job      = $exporter->get_job( $job_id );
		if ( ! $job || AOUWAL_Exporter::PHASE_DONE !== $job['phase'] ) {
			wp_send_json_error( array( 'message' => __( 'Run the export first, then deploy the finished result.', 'aouwal-static-site-export' ) ) );
		}

		$results = AOUWAL_Deploy::deploy_job( $job_id, '' !== $target ? array( $target ) : null );
		if ( empty( $results ) ) {
			wp_send_json_error( array( 'message' => __( 'No deployment target is enabled. Enable a target and save its settings first.', 'aouwal-static-site-export' ) ) );
		}

		$exporter->record_deploy( $job_id, $results );

		$ok = true;
		foreach ( $results as $row ) {
			if ( empty( $row['ok'] ) ) {
				$ok = false;
			}
		}

		wp_send_json_success(
			array(
				'ok'      => $ok,
				'results' => $results,
				// Lets the card label change from Enabled to Bad configuration
				// without a reload when the host rejects the credentials.
				'status'  => '' !== $target ? AOUWAL_Deploy::status( $target ) : null,
			)
		);
	}

	/**
	 * AJAX: latest progress of a running deployment.
	 *
	 * The deployment request runs in its own PHP request; the Deploy screen
	 * polls this endpoint to paint the progress bar and status line while the
	 * upload is still in flight.
	 *
	 * @return void
	 */
	public function ajax_deploy_progress() {
		check_ajax_referer( 'aouwal_ajax', 'nonce' );
		if ( ! current_user_can( 'manage_options' ) ) {
			wp_send_json_error( array( 'message' => __( 'Permission denied.', 'aouwal-static-site-export' ) ), 403 );
		}
		$job_id = isset( $_REQUEST['job_id'] ) ? sanitize_text_field( wp_unslash( $_REQUEST['job_id'] ) ) : ''; // phpcs:ignore WordPress.Security.NonceVerification.Recommended -- The nonce is checked above.
		if ( 1 !== preg_match( '/^[a-f0-9]{20}$/', $job_id ) ) {
			wp_send_json_error( array( 'message' => __( 'Export job not found.', 'aouwal-static-site-export' ) ), 404 );
		}

		wp_send_json_success(
			array(
				'progress'  => AOUWAL_Deploy::get_progress( $job_id ),
				'deploying' => AOUWAL_Deploy::is_deploying( $job_id ),
			)
		);
	}

	/**
	 * Admin-post: purge the served static copy and schedule a rebuild.
	 *
	 * @return void
	 */
	public function purge_static_cache() {
		check_admin_referer( 'aouwal_purge_static' );
		if ( ! current_user_can( 'manage_options' ) ) {
			wp_die( esc_html__( 'You do not have permission to do this.', 'aouwal-static-site-export' ), 403 );
		}

		$ok       = AOUWAL_Static_Server::purge_cache();
		$redirect = add_query_arg(
			array(
				'page'          => 'aouwal-static-site-export',
				'tab'           => 'settings',
				'aouwal_purged' => $ok ? '1' : '0',
			),
			admin_url( 'admin.php' )
		);
		wp_safe_redirect( $redirect );
		exit;
	}

	/**
	 * Explain whether a URL passes the rules currently in the settings box.
	 *
	 * @return void
	 */
	public function ajax_test_url_rules() {
		check_ajax_referer( 'aouwal_ajax', 'nonce' );
		if ( ! current_user_can( 'manage_options' ) ) {
			wp_send_json_error( array( 'message' => __( 'You do not have permission to do this.', 'aouwal-static-site-export' ) ), 403 );
		}

		$url = isset( $_POST['url'] ) ? sanitize_text_field( wp_unslash( (string) $_POST['url'] ) ) : '';
		if ( '' === $url || ! wp_parse_url( $url ) ) {
			wp_send_json_error( array( 'message' => __( 'Enter a URL to test first.', 'aouwal-static-site-export' ) ), 400 );
		}

		// Unsaved rule text is parsed and validated by the rule engine.
		$raw   = isset( $_POST['rules'] ) ? wp_unslash( (string) $_POST['rules'] ) : ''; // phpcs:ignore WordPress.Security.ValidatedSanitizedInput.InputNotSanitized
		$rules = new AOUWAL_URL_Rules( wp_check_invalid_utf8( $raw ) );
		$match = $rules->evaluate( $url );

		if ( 'default' === $match['action'] ) {
			$message = __( 'Included: no rule matched this URL.', 'aouwal-static-site-export' );
		} elseif ( 'include' === $match['action'] ) {
			$message = sprintf(
				/* translators: 1: rule number, 2: rule text. */
				__( 'Included by rule %1$d: %2$s', 'aouwal-static-site-export' ),
				(int) $match['index'],
				$match['line']
			);
		} else {
			$message = sprintf(
				/* translators: 1: rule number, 2: rule text. */
				__( 'Excluded by rule %1$d: %2$s', 'aouwal-static-site-export' ),
				(int) $match['index'],
				$match['line']
			);
		}

		$match['message'] = $message;
		wp_send_json_success( $match );
	}

	/**
	 * Switch the active environment.
	 *
	 * @return void
	 */
	public function switch_environment() {
		check_admin_referer( 'aouwal_environment_switch' );
		if ( ! current_user_can( 'manage_options' ) ) {
			wp_die( esc_html__( 'You do not have permission to do this.', 'aouwal-static-site-export' ), 403 );
		}

		$environment = isset( $_GET['environment'] ) ? sanitize_key( wp_unslash( $_GET['environment'] ) ) : '';
		if ( ! in_array( $environment, array( 'staging', 'production' ), true ) ) {
			wp_die( esc_html__( 'Unknown environment.', 'aouwal-static-site-export' ), 400 );
		}

		$all = AOUWAL_Environment::all();
		if ( ! empty( $all['enabled'] ) ) {
			$all['active'] = $environment;
			update_option( AOUWAL_Environment::OPTION, $all, false );
		}

		$redirect = wp_get_referer();
		if ( ! $redirect ) {
			$redirect = add_query_arg(
				array(
					'page' => 'aouwal-static-site-export',
					'tab'  => 'settings',
				),
				admin_url( 'admin.php' )
			);
		}

		wp_safe_redirect( $redirect );
		exit;
	}

	/**
	 * Promote a finished staging build to production without crawling again.
	 *
	 * @return void
	 */
	public function promote_export() {
		check_admin_referer( 'aouwal_promote' );
		if ( ! current_user_can( 'manage_options' ) ) {
			wp_die( esc_html__( 'You do not have permission to do this.', 'aouwal-static-site-export' ), 403 );
		}

		$job_id = isset( $_REQUEST['job_id'] ) ? sanitize_text_field( wp_unslash( $_REQUEST['job_id'] ) ) : ''; // phpcs:ignore WordPress.Security.NonceVerification.Recommended -- The nonce is checked above.
		if ( 1 !== preg_match( '/^[a-f0-9]{20}$/', $job_id ) ) {
			wp_die( esc_html__( 'Export job not found.', 'aouwal-static-site-export' ), 404 );
		}

		$exporter = new AOUWAL_Exporter();
		$result   = $exporter->promote( $job_id, ! empty( $_REQUEST['deploy'] ) );

		set_transient(
			'aouwal_promote_notice_' . get_current_user_id(),
			is_wp_error( $result )
				? array(
					'ok'      => false,
					'message' => $result->get_error_message(),
				)
				: array(
					'ok'      => true,
					'message' => isset( $result['message'] ) ? (string) $result['message'] : __( 'Build promoted to production.', 'aouwal-static-site-export' ),
				),
			60
		);

		wp_safe_redirect(
			add_query_arg(
				array(
					'page' => 'aouwal-static-site-export',
					'tab'  => 'export',
				),
				admin_url( 'admin.php' )
			)
		);
		exit;
	}

	/**
	 * Save the webhook endpoints from the Deploy screen.
	 *
	 * @return void
	 */
	public function save_webhooks() {
		check_admin_referer( 'aouwal_webhooks' );
		if ( ! current_user_can( 'manage_options' ) ) {
			wp_die( esc_html__( 'You do not have permission to do this.', 'aouwal-static-site-export' ), 403 );
		}

		$rows   = isset( $_POST['aouwal_webhooks'] ) && is_array( $_POST['aouwal_webhooks'] ) ? wp_unslash( $_POST['aouwal_webhooks'] ) : array(); // phpcs:ignore WordPress.Security.ValidatedSanitizedInput.InputNotSanitized -- Each field is sanitized by AOUWAL_Webhooks::sanitize().
		$stored = AOUWAL_Webhooks::all();
		$kept   = array();
		$remove = array();

		foreach ( $rows as $row ) {
			if ( ! is_array( $row ) ) {
				continue;
			}

			$id = isset( $row['id'] ) ? sanitize_key( (string) $row['id'] ) : '';

			if ( ! empty( $row['delete'] ) ) {
				if ( '' !== $id ) {
					$remove[] = $id;
				}
				continue;
			}

			if ( '' !== $id && isset( $stored[ $id ]['secret'] ) ) {
				$row['secret_stored'] = (string) $stored[ $id ]['secret'];
			}
			$kept[] = $row;
		}

		// One screen edits one endpoint, so merge instead of replacing the list.
		$merged = $stored;
		foreach ( $remove as $id ) {
			unset( $merged[ $id ] );
		}
		foreach ( AOUWAL_Webhooks::sanitize( $kept ) as $id => $row ) {
			$merged[ $id ] = $row;
		}

		update_option( AOUWAL_Webhooks::OPTION, $merged, false );

		wp_safe_redirect(
			add_query_arg(
				array(
					'page'         => 'aouwal-static-site-export',
					'tab'          => 'deploy',
					'screen'       => 'webhooks',
					'aouwal_hooks' => '1',
				),
				admin_url( 'admin.php' )
			)
		);
		exit;
	}

	/**
	 * Delete one webhook endpoint from the list screen.
	 *
	 * @return void
	 */
	public function delete_webhook() {
		check_admin_referer( 'aouwal_webhook_delete' );
		if ( ! current_user_can( 'manage_options' ) ) {
			wp_die( esc_html__( 'You do not have permission to do this.', 'aouwal-static-site-export' ), 403 );
		}

		$id = isset( $_GET['endpoint'] ) ? sanitize_key( wp_unslash( $_GET['endpoint'] ) ) : '';
		if ( 1 !== preg_match( '/^[a-f0-9]{20}$/', $id ) ) {
			wp_die( esc_html__( 'Webhook endpoint not found.', 'aouwal-static-site-export' ), 404 );
		}

		$rows = AOUWAL_Webhooks::all();
		unset( $rows[ $id ] );
		update_option( AOUWAL_Webhooks::OPTION, $rows, false );

		wp_safe_redirect(
			add_query_arg(
				array(
					'page'         => 'aouwal-static-site-export',
					'tab'          => 'deploy',
					'screen'       => 'webhooks',
					'aouwal_hooks' => '3',
				),
				admin_url( 'admin.php' )
			)
		);
		exit;
	}

	/**
	 * Send one test event to a saved webhook endpoint.
	 *
	 * @return void
	 */
	public function test_webhook() {
		check_admin_referer( 'aouwal_webhook_test' );
		if ( ! current_user_can( 'manage_options' ) ) {
			wp_die( esc_html__( 'You do not have permission to do this.', 'aouwal-static-site-export' ), 403 );
		}

		$id = isset( $_GET['endpoint'] ) ? sanitize_key( wp_unslash( $_GET['endpoint'] ) ) : '';
		if ( 1 !== preg_match( '/^[a-f0-9]{20}$/', $id ) ) {
			wp_die( esc_html__( 'Webhook endpoint not found.', 'aouwal-static-site-export' ), 404 );
		}

		$result = AOUWAL_Webhooks::test( $id );
		set_transient(
			'aouwal_webhook_test_' . get_current_user_id(),
			array(
				'ok'      => ! empty( $result['ok'] ),
				'message' => isset( $result['message'] ) ? (string) $result['message'] : '',
			),
			60
		);

		wp_safe_redirect(
			add_query_arg(
				array(
					'page'         => 'aouwal-static-site-export',
					'tab'          => 'deploy',
					'screen'       => 'webhooks',
					'aouwal_hooks' => '2',
				),
				admin_url( 'admin.php' )
			)
		);
		exit;
	}

	/**
	 * Serve a job ZIP through an authenticated, expiring URL.
	 *
	 * URL format: admin-post.php?action=aouwal_download&job_id=<id>&_wpnonce=<nonce>.
	 * The nonce expires on the default WordPress tick and the file is
	 * removed when old jobs are pruned, so leaked URLs stop working.
	 *
	 * @return void
	 */
	public function download_zip() {
		$job_id = isset( $_GET['job_id'] ) ? sanitize_text_field( wp_unslash( $_GET['job_id'] ) ) : ''; // phpcs:ignore WordPress.Security.NonceVerification.Recommended
		check_admin_referer( 'aouwal_download_' . $job_id );
		if ( ! current_user_can( 'manage_options' ) ) {
			wp_die( esc_html__( 'You do not have permission to access this page.', 'aouwal-static-site-export' ), 403 );
		}
		if ( 1 !== preg_match( '/^[a-f0-9]{20}$/', $job_id ) ) {
			wp_die( esc_html__( 'Export job not found.', 'aouwal-static-site-export' ), 404 );
		}

		$exporter = new AOUWAL_Exporter();
		$job      = $exporter->get_job( $job_id );
		if ( ! $job || empty( $job['zip_path'] ) ) {
			wp_die( esc_html__( 'Export job not found.', 'aouwal-static-site-export' ), 404 );
		}

		$path    = wp_normalize_path( (string) $job['zip_path'] );
		$allowed = false;
		foreach ( AOUWAL_Exporter::storage_dirs() as $dir ) {
			$dir = wp_normalize_path( $dir );
			if ( $path === $dir || 0 === strpos( $path, rtrim( $dir, '/' ) . '/' ) ) {
				$allowed = true;
				break;
			}
		}
		if ( ! $allowed || basename( $path ) !== $job_id . '.zip' ) {
			wp_die( esc_html__( 'Export job not found.', 'aouwal-static-site-export' ), 404 );
		}
		if ( ! file_exists( $path ) ) {
			wp_die( esc_html__( 'Export file not found. Run a new export.', 'aouwal-static-site-export' ), 404 );
		}

		nocache_headers();
		header( 'X-Robots-Tag: noindex, nofollow', true );
		header( 'Content-Type: application/zip' );
		header( 'Content-Disposition: attachment; filename="static-export-' . $job_id . '.zip"' );
		header( 'Content-Length: ' . filesize( $path ) );

		$handle = fopen( $path, 'rb' ); // phpcs:ignore WordPress.WP.AlternativeFunctions.file_system_operations_fopen -- Local export ZIP streaming; not a remote fetch.
		if ( ! $handle ) {
			wp_die( esc_html__( 'Could not read the export file.', 'aouwal-static-site-export' ), 500 );
		}
		while ( ! feof( $handle ) ) {
			echo fread( $handle, 262144 ); // phpcs:ignore WordPress.WP.AlternativeFunctions.file_system_operations_fread,WordPress.Security.EscapeOutput.OutputNotEscaped -- Chunked local ZIP streaming avoids loading the whole archive via WP_Filesystem; binary output.
			if ( function_exists( 'flush' ) ) {
				flush();
			}
		}
		fclose( $handle ); // phpcs:ignore WordPress.WP.AlternativeFunctions.file_system_operations_fclose -- Local stream close.
		exit;
	}
}

new AOUWAL_Admin();
