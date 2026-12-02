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

$aouwal_jobs = get_option( AOUWAL_Exporter::JOBS_OPTION, array() );
$aouwal_last = null;
if ( is_array( $aouwal_jobs ) && ! empty( $aouwal_jobs ) ) {
	$aouwal_last = end( $aouwal_jobs );
}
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
$aouwal_is_nginx = false !== stripos( isset( $_SERVER['SERVER_SOFTWARE'] ) ? sanitize_text_field( wp_unslash( $_SERVER['SERVER_SOFTWARE'] ) ) : '', 'nginx' );

$aouwal_deploy       = AOUWAL_Deploy::all();
$aouwal_targets_map  = AOUWAL_Deploy::targets();
$aouwal_targets      = AOUWAL_Deploy::enabled_targets();
$aouwal_deploy_rows  = ( $aouwal_last && is_array( $aouwal_last ) ) ? AOUWAL_Deploy::last_results( $aouwal_last ) : array();
$aouwal_can_deploy   = $aouwal_last && isset( $aouwal_last['phase'] ) && AOUWAL_Exporter::PHASE_DONE === $aouwal_last['phase'];
$aouwal_publications = AOUWAL_Deploy::publications();

$aouwal_deploy_url = add_query_arg(
	array(
		'page' => 'aouwal-static-site-export',
		'tab'  => 'deploy',
	),
	admin_url( 'admin.php' )
);
$aouwal_help_url   = add_query_arg(
	array(
		'page' => 'aouwal-static-site-export',
		'tab'  => 'help',
	),
	admin_url( 'admin.php' )
);

$aouwal_active_target = isset( $_GET['target'] ) ? sanitize_key( wp_unslash( $_GET['target'] ) ) : ''; // phpcs:ignore WordPress.Security.NonceVerification.Recommended
if ( '' !== $aouwal_active_target && ! isset( $aouwal_targets_map[ $aouwal_active_target ] ) ) {
	$aouwal_active_target = '';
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
			<p class="description"><?php esc_html_e( 'No export yet. Run an export from the Export tab first.', 'aouwal-static-site-export' ); ?></p>
		<?php endif; ?>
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

		<div class="aouwal-deploy-targets-grid">
			<?php foreach ( $aouwal_targets_map as $aouwal_key => $aouwal_target ) : ?>
				<?php
				$aouwal_status     = AOUWAL_Deploy::status( $aouwal_key );
				$aouwal_summary    = AOUWAL_Deploy::summary( $aouwal_key );
				$aouwal_target_url = add_query_arg( 'target', $aouwal_key, $aouwal_deploy_url );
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
					</div>
				</section>
			<?php endforeach; ?>
		</div>
	</section>

	<section class="aouwal-card">
		<div class="aouwal-card-head">
			<div>
				<p class="aouwal-eyebrow"><?php esc_html_e( 'Results', 'aouwal-static-site-export' ); ?></p>
				<h2><?php esc_html_e( 'Deployment results', 'aouwal-static-site-export' ); ?></h2>
			</div>
			<span class="spinner" id="aouwal-deploy-spinner" aria-hidden="true"></span>
		</div>
		<div id="aouwal-deploy-result" role="status" aria-live="polite"></div>

		<?php if ( empty( $aouwal_deploy_rows ) ) : ?>
			<p class="description"><?php esc_html_e( 'Deploy the latest export from a target card. The result of each deployment appears here.', 'aouwal-static-site-export' ); ?></p>
		<?php else : ?>
			<div class="aouwal-table-scroll">
			<table class="widefat striped aouwal-deploy-results">
				<thead>
					<tr>
						<th scope="col"><?php esc_html_e( 'Target', 'aouwal-static-site-export' ); ?></th>
						<th scope="col"><?php esc_html_e( 'Result', 'aouwal-static-site-export' ); ?></th>
						<th scope="col"><?php esc_html_e( 'Time', 'aouwal-static-site-export' ); ?></th>
					</tr>
				</thead>
				<tbody>
					<?php foreach ( $aouwal_deploy_rows as $aouwal_row ) : ?>
						<tr>
							<td><?php echo esc_html( AOUWAL_Deploy::target_label( isset( $aouwal_row['target'] ) ? (string) $aouwal_row['target'] : '' ) ); ?></td>
							<td>
								<?php echo ! empty( $aouwal_row['ok'] ) ? esc_html__( 'Succeeded', 'aouwal-static-site-export' ) : esc_html__( 'Failed', 'aouwal-static-site-export' ); ?>:
								<?php echo esc_html( isset( $aouwal_row['message'] ) ? $aouwal_row['message'] : '' ); ?>
								<?php if ( ! empty( $aouwal_row['url'] ) ) : ?>
									<a href="<?php echo esc_url( $aouwal_row['url'] ); ?>" target="_blank" rel="noopener noreferrer"><?php esc_html_e( 'View commit', 'aouwal-static-site-export' ); ?></a>
								<?php endif; ?>
							</td>
							<td><?php echo esc_html( isset( $aouwal_row['time'] ) ? $aouwal_row['time'] : '' ); ?></td>
						</tr>
					<?php endforeach; ?>
				</tbody>
			</table>
			</div>
		<?php endif; ?>
	</section>

	<section class="aouwal-card">
		<div class="aouwal-card-head">
			<div>
				<p class="aouwal-eyebrow"><?php esc_html_e( 'History', 'aouwal-static-site-export' ); ?></p>
				<h2><?php esc_html_e( 'Publication history', 'aouwal-static-site-export' ); ?></h2>
			</div>
		</div>
		<p class="description"><?php esc_html_e( 'The five most recent publications, newest first. Rollback restores an earlier publication without crawling the site again.', 'aouwal-static-site-export' ); ?></p>

		<?php if ( empty( $aouwal_publications ) ) : ?>
			<p><?php esc_html_e( 'No publication yet. Deploy an export to create the first entry.', 'aouwal-static-site-export' ); ?></p>
		<?php else : ?>
			<div class="aouwal-table-scroll">
			<table class="widefat striped">
				<thead>
					<tr>
						<th scope="col"><?php esc_html_e( 'Published', 'aouwal-static-site-export' ); ?></th>
						<th scope="col"><?php esc_html_e( 'Host', 'aouwal-static-site-export' ); ?></th>
						<th scope="col"><?php esc_html_e( 'Export', 'aouwal-static-site-export' ); ?></th>
						<th scope="col"><?php esc_html_e( 'Reference', 'aouwal-static-site-export' ); ?></th>
						<th scope="col"><?php esc_html_e( 'Status', 'aouwal-static-site-export' ); ?></th>
						<th scope="col"><?php esc_html_e( 'Action', 'aouwal-static-site-export' ); ?></th>
					</tr>
				</thead>
				<tbody>
					<?php foreach ( array_slice( $aouwal_publications, 0, 5 ) as $aouwal_pub ) : ?>
						<?php
						$aouwal_live = ( isset( $aouwal_pub['status'] ) && 'live' === $aouwal_pub['status'] );

						$aouwal_status = isset( $aouwal_pub['status'] ) ? (string) $aouwal_pub['status'] : '';
						$aouwal_labels = array(
							'live'        => __( 'Live', 'aouwal-static-site-export' ),
							'superseded'  => __( 'Superseded', 'aouwal-static-site-export' ),
							'rolled_back' => __( 'Rolled back', 'aouwal-static-site-export' ),
						);
						$aouwal_label  = isset( $aouwal_labels[ $aouwal_status ] ) ? $aouwal_labels[ $aouwal_status ] : ucfirst( str_replace( '_', ' ', $aouwal_status ) );
						?>
						<tr>
							<td><?php echo esc_html( isset( $aouwal_pub['time'] ) ? $aouwal_pub['time'] : '' ); ?></td>
							<td><?php echo esc_html( AOUWAL_Deploy::target_label( isset( $aouwal_pub['target'] ) ? (string) $aouwal_pub['target'] : '' ) ); ?></td>
							<td><code>#<?php echo esc_html( substr( (string) $aouwal_pub['job_id'], 0, 8 ) ); ?></code></td>
							<td>
								<?php if ( ! empty( $aouwal_pub['url'] ) ) : ?>
									<a href="<?php echo esc_url( $aouwal_pub['url'] ); ?>" target="_blank" rel="noopener noreferrer"><code><?php echo esc_html( substr( (string) $aouwal_pub['reference'], 0, 12 ) ); ?></code></a>
								<?php else : ?>
									<code><?php echo esc_html( substr( (string) $aouwal_pub['reference'], 0, 12 ) ); ?></code>
								<?php endif; ?>
							</td>
							<td>
								<?php if ( $aouwal_live ) : ?>
									<span class="aouwal-badge aouwal-badge-active"><?php esc_html_e( 'Live', 'aouwal-static-site-export' ); ?></span>
								<?php else : ?>
									<span class="aouwal-badge aouwal-badge-<?php echo esc_attr( $aouwal_status ); ?>"><?php echo esc_html( $aouwal_label ); ?></span>
								<?php endif; ?>
							</td>
							<td>
								<?php if ( ! $aouwal_live ) : ?>
									<button type="button" class="button button-small aouwal-rollback" data-target="<?php echo esc_attr( isset( $aouwal_pub['target'] ) ? $aouwal_pub['target'] : '' ); ?>" data-publication="<?php echo esc_attr( $aouwal_pub['id'] ); ?>"><?php esc_html_e( 'Rollback', 'aouwal-static-site-export' ); ?></button>
								<?php else : ?>
									&mdash;
								<?php endif; ?>
							</td>
						</tr>
					<?php endforeach; ?>
				</tbody>
			</table>
			</div>
		<?php endif; ?>
	</section>

	<section class="aouwal-card">
		<div class="aouwal-card-head">
			<div>
				<p class="aouwal-eyebrow"><?php esc_html_e( 'Help', 'aouwal-static-site-export' ); ?></p>
				<h2><?php esc_html_e( 'Server rules and hosting guides', 'aouwal-static-site-export' ); ?></h2>
			</div>
			<a class="button" href="<?php echo esc_url( $aouwal_help_url ); ?>"><?php esc_html_e( 'Open help', 'aouwal-static-site-export' ); ?></a>
		</div>
		<p class="description"><?php esc_html_e( 'Apache and nginx rules, the Cloudflare Pages guide and hosting notes are on the Help tab.', 'aouwal-static-site-export' ); ?></p>
	</section>
</div>
