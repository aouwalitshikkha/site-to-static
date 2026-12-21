<?php
/**
 * Deploy view.
 *
 * Shows one summary card per registered deployment target. A card links to its
 * own configuration screen (this tab with ?target=<key>), where the target has
 * its fields, a real connection test and the save button together.
 *
 * @package Aouwal_Static_Export
 */

defined( 'ABSPATH' ) || exit;

$aouwal_last         = AOUWAL_Exporter::latest_done_job( AOUWAL_Environment::active() );
$aouwal_download_url = '';
if ( $aouwal_last && ! empty( $aouwal_last['id'] ) ) {
	$aouwal_exporter     = new AOUWAL_Exporter();
	$aouwal_download_url = $aouwal_exporter->get_download_url( $aouwal_last['id'] );
}

$aouwal_uploads       = wp_upload_dir();
$aouwal_under_uploads = false;
$aouwal_export_rel    = '';
if ( empty( $aouwal_uploads['error'] ) && ! empty( $aouwal_uploads['baseurl'] ) ) {
	$aouwal_default_base = trailingslashit( $aouwal_uploads['basedir'] ) . 'aouwal-static-site-export';
	if ( untrailingslashit( AOUWAL_Exporter::base_dir() ) === untrailingslashit( $aouwal_default_base ) ) {
		$aouwal_under_uploads = true;
		$aouwal_export_rel    = trailingslashit( (string) wp_parse_url( $aouwal_uploads['baseurl'], PHP_URL_PATH ) ) . 'aouwal-static-site-export/';
	}
}
$aouwal_deploy      = AOUWAL_Deploy::all();
$aouwal_targets_map = AOUWAL_Deploy::targets();
$aouwal_targets     = AOUWAL_Deploy::enabled_targets();
$aouwal_can_deploy  = (bool) $aouwal_last;

$aouwal_deploy_url = add_query_arg(
	array(
		'page' => 'aouwal-static-site-export',
		'tab'  => 'deploy',
	),
	admin_url( 'admin.php' )
);

$aouwal_active_target = isset( $_GET['target'] ) ? sanitize_key( wp_unslash( $_GET['target'] ) ) : ''; // phpcs:ignore WordPress.Security.NonceVerification.Recommended
if ( '' !== $aouwal_active_target && ! isset( $aouwal_targets_map[ $aouwal_active_target ] ) ) {
	$aouwal_active_target = '';
}

$aouwal_screen = isset( $_GET['screen'] ) ? sanitize_key( wp_unslash( $_GET['screen'] ) ) : ''; // phpcs:ignore WordPress.Security.NonceVerification.Recommended
if ( 'webhooks' === $aouwal_screen ) {
	require AOUWAL_PLUGIN_DIR . 'admin/views/webhooks.php';
	return;
}

if ( '' !== $aouwal_active_target ) {
	require AOUWAL_PLUGIN_DIR . 'admin/views/deploy-target.php';
	return;
}
?>
<div class="aouwal-deploy">
	<section class="aouwal-card">
		<div class="aouwal-card-head">
			<div>
				<p class="aouwal-eyebrow"><?php esc_html_e( 'Latest build', 'aouwal-static-site-export' ); ?></p>
				<h2><?php esc_html_e( 'Your last export', 'aouwal-static-site-export' ); ?></h2>
			</div>
			<?php if ( $aouwal_can_deploy ) : ?>
				<span class="aouwal-badge aouwal-badge-active"><?php esc_html_e( 'Ready to deploy', 'aouwal-static-site-export' ); ?></span>
			<?php endif; ?>
		</div>
		<?php if ( $aouwal_download_url ) : ?>
			<p>
				<a class="button button-primary" href="<?php echo esc_url( $aouwal_download_url ); ?>" download>
					<?php esc_html_e( 'Download export ZIP', 'aouwal-static-site-export' ); ?>
				</a>
				<code><?php echo esc_html( $aouwal_last['id'] ); ?></code>
			</p>
		<?php else : ?>
			<p class="description"><?php esc_html_e( 'No finished export for this environment yet. Run an export from the Export tab first.', 'aouwal-static-site-export' ); ?></p>
		<?php endif; ?>
	</section>

	<section class="aouwal-card" id="aouwal-deploy-progress-panel" hidden>
		<div class="aouwal-card-head">
			<div>
				<p class="aouwal-eyebrow"><?php esc_html_e( 'Deployment', 'aouwal-static-site-export' ); ?></p>
				<h2><?php esc_html_e( 'Deploying', 'aouwal-static-site-export' ); ?></h2>
			</div>
		</div>
		<div class="aouwal-deploy-progress" id="aouwal-deploy-progress" hidden>
			<div class="aouwal-deploy-progress-bar" id="aouwal-deploy-progress-bar"></div>
		</div>
		<p class="aouwal-deploy-progress-label" id="aouwal-deploy-progress-label" role="status" aria-live="polite"></p>
		<div id="aouwal-deploy-result" role="status" aria-live="polite"></div>
	</section>

	<section class="aouwal-deploy-settings-wrap">
		<div class="aouwal-card-head">
			<div>
				<p class="aouwal-eyebrow"><?php esc_html_e( 'Hosts', 'aouwal-static-site-export' ); ?></p>
				<h2><?php esc_html_e( 'Deployment targets', 'aouwal-static-site-export' ); ?></h2>
			</div>
		</div>
		<p class="description">
			<?php esc_html_e( 'Push the finished export to a host from this screen. Deployment targets are off by default, so nothing is sent anywhere until you enable one, test the connection and save a token.', 'aouwal-static-site-export' ); ?>
		</p>
		<?php if ( AOUWAL_Environment::is_enabled() ) : ?>
			<p class="description aouwal-deploy-environment">
				<span class="aouwal-badge aouwal-env-<?php echo esc_attr( AOUWAL_Environment::active() ); ?>"><?php echo esc_html( AOUWAL_Environment::label( AOUWAL_Environment::active() ) ); ?></span>
				<?php
				printf(
					/* translators: %s: active environment name. */
					esc_html__( 'These credentials and enabled targets belong to %s only. A build from the other environment is refused until it is promoted.', 'aouwal-static-site-export' ),
					esc_html( AOUWAL_Environment::label( AOUWAL_Environment::active() ) )
				);
				?>
			</p>
		<?php endif; ?>

		<div class="aouwal-deploy-targets-grid">
			<?php
			$aouwal_last_results = $aouwal_last ? AOUWAL_Deploy::last_results( $aouwal_last ) : array();
			$aouwal_results_map  = array();
			foreach ( $aouwal_last_results as $aouwal_result_row ) {
				if ( is_array( $aouwal_result_row ) && isset( $aouwal_result_row['target'] ) ) {
					$aouwal_results_map[ (string) $aouwal_result_row['target'] ] = $aouwal_result_row;
				}
			}
			?>
			<?php foreach ( $aouwal_targets_map as $aouwal_key => $aouwal_target ) : ?>
				<?php
				$aouwal_status     = AOUWAL_Deploy::status( $aouwal_key );
				$aouwal_summary    = AOUWAL_Deploy::summary( $aouwal_key );
				$aouwal_target_url = add_query_arg( 'target', $aouwal_key, $aouwal_deploy_url );
				$aouwal_result     = isset( $aouwal_results_map[ $aouwal_key ] ) ? $aouwal_results_map[ $aouwal_key ] : null;
				?>
				<section class="aouwal-card aouwal-deploy-target-card">
					<div class="aouwal-card-head">
						<div>
							<p class="aouwal-eyebrow"><?php esc_html_e( 'Host', 'aouwal-static-site-export' ); ?></p>
							<h2><?php echo esc_html( $aouwal_target['label'] ); ?></h2>
						</div>
						<span class="aouwal-deploy-status is-<?php echo esc_attr( $aouwal_status['state'] ); ?>"><?php echo esc_html( $aouwal_status['label'] ); ?></span>
					</div>
					<div class="aouwal-deploy-target-body">
						<p class="description"><?php echo esc_html( $aouwal_target['description'] ); ?></p>
						<?php if ( '' !== $aouwal_summary ) : ?>
							<p class="aouwal-deploy-target-meta"><code><?php echo esc_html( $aouwal_summary ); ?></code></p>
						<?php endif; ?>
						<div class="aouwal-deploy-target-actions">
							<a class="button button-primary" href="<?php echo esc_url( $aouwal_target_url ); ?>">
								<?php
								printf(
									/* translators: %s: deployment target name, such as GitHub or Netlify. */
									esc_html__( 'Configure %s', 'aouwal-static-site-export' ),
									esc_html( $aouwal_target['label'] )
								);
								?>
							</a>
							<?php if ( $aouwal_can_deploy && 'on' === $aouwal_status['state'] ) : ?>
								<button type="button" class="button aouwal-deploy-target" data-target="<?php echo esc_attr( $aouwal_key ); ?>" data-job="<?php echo esc_attr( $aouwal_last['id'] ); ?>">
									<?php
									printf(
										/* translators: %s: deployment target name, such as GitHub or Netlify. */
										esc_html__( 'Deploy to %s', 'aouwal-static-site-export' ),
										esc_html( $aouwal_target['label'] )
									);
									?>
								</button>
							<?php endif; ?>
						</div>
						<?php if ( is_array( $aouwal_result ) ) : ?>
							<p class="aouwal-deploy-last <?php echo ! empty( $aouwal_result['ok'] ) ? 'is-ok' : 'is-error'; ?>">
								<span class="aouwal-deploy-last-label"><?php esc_html_e( 'Last deploy', 'aouwal-static-site-export' ); ?></span>
								<span class="aouwal-deploy-last-message"><?php echo esc_html( isset( $aouwal_result['message'] ) ? (string) $aouwal_result['message'] : '' ); ?></span>
								<?php if ( ! empty( $aouwal_result['url'] ) ) : ?>
									<a href="<?php echo esc_url( (string) $aouwal_result['url'] ); ?>" target="_blank" rel="noopener noreferrer"><?php esc_html_e( 'View commit', 'aouwal-static-site-export' ); ?></a>
								<?php endif; ?>
								<?php if ( ! empty( $aouwal_result['time'] ) ) : ?>
									<span class="aouwal-deploy-last-time"><?php echo esc_html( (string) $aouwal_result['time'] ); ?></span>
								<?php endif; ?>
							</p>
						<?php endif; ?>
					</div>
				</section>
			<?php endforeach; ?>

			<?php $aouwal_hook_count = count( AOUWAL_Webhooks::all() ); ?>
			<section class="aouwal-card aouwal-deploy-target-card">
				<div class="aouwal-card-head">
					<div>
						<p class="aouwal-eyebrow"><?php esc_html_e( 'Automation', 'aouwal-static-site-export' ); ?></p>
						<h2><?php esc_html_e( 'Webhooks', 'aouwal-static-site-export' ); ?></h2>
					</div>
					<span class="aouwal-deploy-status is-<?php echo $aouwal_hook_count ? 'on' : 'off'; ?>">
						<?php
						echo esc_html(
							sprintf(
								/* translators: %d: number of webhook endpoints. */
								_n( '%d endpoint', '%d endpoints', $aouwal_hook_count, 'aouwal-static-site-export' ),
								$aouwal_hook_count
							)
						);
						?>
					</span>
				</div>
				<div class="aouwal-deploy-target-body">
					<p class="description"><?php esc_html_e( 'Send a signed JSON message to your own service when an export or a deployment succeeds or fails.', 'aouwal-static-site-export' ); ?></p>
					<div class="aouwal-deploy-target-actions">
						<a class="button button-primary" href="<?php echo esc_url( add_query_arg( 'screen', 'webhooks', $aouwal_deploy_url ) ); ?>">
							<?php esc_html_e( 'Configure webhooks', 'aouwal-static-site-export' ); ?>
						</a>
					</div>
				</div>
			</section>
		</div>

		<?php $aouwal_planned = AOUWAL_Deploy::planned_targets(); ?>
		<?php if ( ! empty( $aouwal_planned ) ) : ?>
			<div class="aouwal-deploy-planned">
				<div class="aouwal-card-head">
					<div>
						<p class="aouwal-eyebrow"><?php esc_html_e( 'Planned', 'aouwal-static-site-export' ); ?></p>
						<h2><?php esc_html_e( 'More hosts, coming soon', 'aouwal-static-site-export' ); ?></h2>
					</div>
				</div>
				<p class="description"><?php esc_html_e( 'These targets are planned and not available yet, so no credentials are accepted and nothing can be sent to them.', 'aouwal-static-site-export' ); ?></p>
				<div class="aouwal-deploy-targets-grid">
					<?php foreach ( $aouwal_planned as $aouwal_planned_key => $aouwal_planned_target ) : ?>
						<section class="aouwal-card aouwal-deploy-target-card is-planned">
							<div class="aouwal-card-head">
								<div>
									<p class="aouwal-eyebrow"><?php esc_html_e( 'Host', 'aouwal-static-site-export' ); ?></p>
									<h2><?php echo esc_html( $aouwal_planned_target['label'] ); ?></h2>
								</div>
								<span class="aouwal-badge aouwal-badge-planned"><?php esc_html_e( 'Coming soon', 'aouwal-static-site-export' ); ?></span>
							</div>
							<div class="aouwal-deploy-target-body">
								<p class="description"><?php echo esc_html( $aouwal_planned_target['description'] ); ?></p>
								<div class="aouwal-deploy-target-actions">
									<button type="button" class="button" disabled><?php esc_html_e( 'Coming soon', 'aouwal-static-site-export' ); ?></button>
								</div>
							</div>
						</section>
					<?php endforeach; ?>
				</div>
			</div>
		<?php endif; ?>
	</section>

</div>
