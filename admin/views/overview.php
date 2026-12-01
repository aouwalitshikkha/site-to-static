<?php
/**
 * Overview view.
 *
 * @package Aouwal_Static_Export
 */

defined( 'ABSPATH' ) || exit;

$aouwal_exporter   = new AOUWAL_Exporter();
$aouwal_state      = $aouwal_exporter->status();
$aouwal_jobs       = AOUWAL_Export_Inspector::jobs();
$aouwal_done_jobs  = array_values(
	array_filter(
		$aouwal_jobs,
		function ( $job ) {
			return 'done' === $job['phase'] && ! empty( $job['output_ok'] );
		}
	)
);
$aouwal_last       = $aouwal_done_jobs ? $aouwal_done_jobs[0] : null;
$aouwal_active_id  = isset( $aouwal_state['active_job'] ) ? (string) $aouwal_state['active_job'] : '';
$aouwal_active_job = null;
foreach ( $aouwal_jobs as $aouwal_job ) {
	if ( (string) $aouwal_job['id'] === $aouwal_active_id ) {
		$aouwal_active_job = $aouwal_job;
		break;
	}
}
$aouwal_next_run     = wp_next_scheduled( AOUWAL_Scheduler::RECURRING_HOOK );
$aouwal_schedule     = (string) AOUWAL_Settings::get( 'schedule_mode', 'off' );
$aouwal_static_on    = (bool) AOUWAL_Settings::get( 'serve_static', 0 );
$aouwal_static_ttl   = (int) AOUWAL_Settings::get( 'serve_static_ttl', 24 );
$aouwal_targets      = AOUWAL_Deploy::enabled_targets();
$aouwal_export_url   = add_query_arg(
	array(
		'page' => 'aouwal-static-site-export',
		'tab'  => 'export',
	),
	admin_url( 'admin.php' )
);
$aouwal_settings_url = add_query_arg(
	array(
		'page' => 'aouwal-static-site-export',
		'tab'  => 'settings',
	),
	admin_url( 'admin.php' )
);
$aouwal_deploy_url   = add_query_arg(
	array(
		'page' => 'aouwal-static-site-export',
		'tab'  => 'deploy',
	),
	admin_url( 'admin.php' )
);

$aouwal_warnings = array();
if ( ! $aouwal_done_jobs ) {
	$aouwal_warnings[] = __( 'No finished export yet. Run the first export to create a static copy.', 'aouwal-static-site-export' );
}
if ( ! empty( $aouwal_state['counts']['error'] ) ) {
	$aouwal_warnings[] = sprintf(
		/* translators: %s: number of failed items. */
		_n( '%s item failed during the last export. Open the export screen to retry it.', '%s items failed during the last export. Open the export screen to retry them.', (int) $aouwal_state['counts']['error'], 'aouwal-static-site-export' ),
		number_format_i18n( (int) $aouwal_state['counts']['error'] )
	);
}
if ( 'off' !== $aouwal_schedule && ! $aouwal_next_run ) {
	$aouwal_warnings[] = __( 'Automatic exports are enabled but no next run is scheduled. Check that WP-Cron is working on this host.', 'aouwal-static-site-export' );
}
if ( $aouwal_static_on && ! $aouwal_done_jobs ) {
	$aouwal_warnings[] = __( 'Static mode is on but there is no finished export to serve. WordPress will render pages until the first export finishes.', 'aouwal-static-site-export' );
}
?>
<div class="aouwal-overview">
	<div class="aouwal-grid aouwal-grid-main">
		<section class="aouwal-card aouwal-card-primary">
			<div class="aouwal-card-head">
				<div>
					<p class="aouwal-eyebrow"><?php esc_html_e( 'Current status', 'aouwal-static-site-export' ); ?></p>
					<h2>
						<?php
						if ( $aouwal_state['running'] ) {
							esc_html_e( 'Export in progress', 'aouwal-static-site-export' );
						} elseif ( $aouwal_state['paused'] ) {
							esc_html_e( 'Export paused', 'aouwal-static-site-export' );
						} elseif ( $aouwal_last ) {
							esc_html_e( 'Last export', 'aouwal-static-site-export' );
						} else {
							esc_html_e( 'Create your first static export', 'aouwal-static-site-export' );
						}
						?>
					</h2>
				</div>
				<?php if ( $aouwal_last ) : ?>
					<span class="aouwal-badge <?php echo ! empty( $aouwal_last['counts']['error'] ) ? 'aouwal-badge-warning' : 'aouwal-badge-active'; ?>">
						<?php echo ! empty( $aouwal_last['counts']['error'] ) ? esc_html__( 'Done with errors', 'aouwal-static-site-export' ) : esc_html__( 'Ready', 'aouwal-static-site-export' ); ?>
					</span>
				<?php endif; ?>
			</div>

			<?php if ( $aouwal_state['running'] || $aouwal_state['paused'] ) : ?>
				<p class="aouwal-card-lead">
					<?php
					printf(
						/* translators: 1: processed items, 2: total items, 3: phase name. */
						esc_html__( '%1$s of %2$s items processed. Current phase: %3$s.', 'aouwal-static-site-export' ),
						esc_html( number_format_i18n( (int) $aouwal_state['counts']['done'] + (int) $aouwal_state['counts']['error'] ) ),
						esc_html( number_format_i18n( (int) $aouwal_state['counts']['total'] ) ),
						esc_html( (string) $aouwal_state['phase'] )
					);
					?>
				</p>
				<div class="aouwal-bar aouwal-bar-large"><span style="width:<?php echo esc_attr( (int) $aouwal_state['counts']['total'] > 0 ? min( 100, round( ( (int) $aouwal_state['counts']['done'] + (int) $aouwal_state['counts']['error'] ) / (int) $aouwal_state['counts']['total'] * 100 ) ) : 0 ); ?>%"></span></div>
			<?php elseif ( $aouwal_last ) : ?>
				<p class="aouwal-card-lead">
					<?php
					printf(
						/* translators: 1: finish date, 2: number of pages, 3: size on disk, 4: number of failed items. */
						esc_html__( 'Finished %1$s with %2$s pages, %3$s on disk and %4$s failed items.', 'aouwal-static-site-export' ),
						esc_html( '' !== $aouwal_last['finished'] ? $aouwal_last['finished'] : $aouwal_last['started'] ),
						esc_html( number_format_i18n( (int) $aouwal_last['counts']['done'] + (int) $aouwal_last['counts']['skipped'] ) ),
						esc_html( size_format( (int) $aouwal_last['bytes'] ) ),
						esc_html( number_format_i18n( (int) $aouwal_last['counts']['error'] ) )
					);
					?>
				</p>
			<?php else : ?>
				<p class="aouwal-card-lead"><?php esc_html_e( 'The plugin crawls your site, localizes assets and packages everything into a ZIP. The first export is the only step needed to get started.', 'aouwal-static-site-export' ); ?></p>
			<?php endif; ?>

			<div class="aouwal-card-actions">
				<a class="button button-primary" href="<?php echo esc_url( $aouwal_export_url ); ?>">
					<?php echo $aouwal_state['running'] ? esc_html__( 'View progress', 'aouwal-static-site-export' ) : esc_html__( 'Open export controls', 'aouwal-static-site-export' ); ?>
				</a>
				<?php if ( $aouwal_last && ! empty( $aouwal_last['zip_ok'] ) ) : ?>
					<a class="button" href="<?php echo esc_url( $aouwal_exporter->get_download_url( $aouwal_last['id'] ) ); ?>"><?php esc_html_e( 'Download ZIP', 'aouwal-static-site-export' ); ?></a>
				<?php endif; ?>
				<a class="button-link" href="<?php echo esc_url( $aouwal_settings_url ); ?>"><?php esc_html_e( 'Settings', 'aouwal-static-site-export' ); ?></a>
			</div>
		</section>

		<section class="aouwal-card">
			<div class="aouwal-card-head">
				<div>
					<p class="aouwal-eyebrow"><?php esc_html_e( 'Active snapshot', 'aouwal-static-site-export' ); ?></p>
					<h2><?php echo $aouwal_active_job ? '#' . esc_html( substr( (string) $aouwal_active_job['id'], 0, 8 ) ) : esc_html__( 'Newest finished export', 'aouwal-static-site-export' ); ?></h2>
				</div>
			</div>
			<?php if ( $aouwal_active_job ) : ?>
				<p class="aouwal-card-lead">
					<?php
					printf(
						/* translators: %s: restore date. */
						esc_html__( 'Restored %s. Static mode serves this snapshot and Deploy publishes it.', 'aouwal-static-site-export' ),
						esc_html( wp_date( 'Y-m-d H:i', (int) $aouwal_state['active_at'] ) )
					);
					?>
				</p>
			<?php elseif ( $aouwal_last ) : ?>
				<p class="aouwal-card-lead"><?php esc_html_e( 'The newest finished export is active. Restore an older build from the export history when you need to roll back.', 'aouwal-static-site-export' ); ?></p>
			<?php else : ?>
				<p class="aouwal-card-lead"><?php esc_html_e( 'No active snapshot yet.', 'aouwal-static-site-export' ); ?></p>
			<?php endif; ?>
			<p><a class="button" href="<?php echo esc_url( $aouwal_export_url ); ?>"><?php esc_html_e( 'Open export history', 'aouwal-static-site-export' ); ?></a></p>
		</section>
	</div>

	<div class="aouwal-grid aouwal-grid-stats">
		<div class="aouwal-stat">
			<span class="aouwal-stat-label"><?php esc_html_e( 'Next scheduled run', 'aouwal-static-site-export' ); ?></span>
			<strong><?php echo $aouwal_next_run ? esc_html( wp_date( get_option( 'date_format' ) . ' ' . get_option( 'time_format' ), (int) $aouwal_next_run ) ) : esc_html__( 'Not scheduled', 'aouwal-static-site-export' ); ?></strong>
			<span class="aouwal-stat-hint"><?php echo 'off' === $aouwal_schedule ? esc_html__( 'Automatic exports are off.', 'aouwal-static-site-export' ) : esc_html__( 'Automatic exports are on.', 'aouwal-static-site-export' ); ?></span>
		</div>
		<div class="aouwal-stat">
			<span class="aouwal-stat-label"><?php esc_html_e( 'Static mode', 'aouwal-static-site-export' ); ?></span>
			<strong><?php echo $aouwal_static_on ? esc_html__( 'On', 'aouwal-static-site-export' ) : esc_html__( 'Off', 'aouwal-static-site-export' ); ?></strong>
			<span class="aouwal-stat-hint"><?php echo $aouwal_static_on ? esc_html( sprintf( /* translators: %d: hours. */ __( 'Files older than %d hours fall back to WordPress.', 'aouwal-static-site-export' ), $aouwal_static_ttl ) ) : esc_html__( 'WordPress renders every request.', 'aouwal-static-site-export' ); ?></span>
		</div>
		<div class="aouwal-stat">
			<span class="aouwal-stat-label"><?php esc_html_e( 'Deployment', 'aouwal-static-site-export' ); ?></span>
			<strong><?php echo $aouwal_targets ? esc_html( sprintf( /* translators: %d: number of deployment targets. */ _n( '%d target ready', '%d targets ready', count( $aouwal_targets ), 'aouwal-static-site-export' ), count( $aouwal_targets ) ) ) : esc_html__( 'None enabled', 'aouwal-static-site-export' ); ?></strong>
			<span class="aouwal-stat-hint"><a href="<?php echo esc_url( $aouwal_deploy_url ); ?>"><?php esc_html_e( 'Open deployment settings', 'aouwal-static-site-export' ); ?></a></span>
		</div>
		<div class="aouwal-stat">
			<span class="aouwal-stat-label"><?php esc_html_e( 'Stored exports', 'aouwal-static-site-export' ); ?></span>
			<strong><?php echo esc_html( number_format_i18n( count( $aouwal_jobs ) ) ); ?></strong>
			<span class="aouwal-stat-hint"><?php esc_html_e( 'The newest five are kept, plus rollback candidates.', 'aouwal-static-site-export' ); ?></span>
		</div>
	</div>

	<?php if ( $aouwal_warnings ) : ?>
		<section class="aouwal-card aouwal-card-warning">
			<div class="aouwal-card-head">
				<div>
					<p class="aouwal-eyebrow"><?php esc_html_e( 'Needs attention', 'aouwal-static-site-export' ); ?></p>
					<h2><?php esc_html_e( 'Before the next export', 'aouwal-static-site-export' ); ?></h2>
				</div>
			</div>
			<ul class="aouwal-checklist">
				<?php foreach ( $aouwal_warnings as $aouwal_warning ) : ?>
					<li><?php echo esc_html( $aouwal_warning ); ?></li>
				<?php endforeach; ?>
			</ul>
		</section>
	<?php endif; ?>

	<section class="aouwal-card">
		<div class="aouwal-card-head">
			<div>
				<p class="aouwal-eyebrow"><?php esc_html_e( 'Recent builds', 'aouwal-static-site-export' ); ?></p>
				<h2><?php esc_html_e( 'Latest exports', 'aouwal-static-site-export' ); ?></h2>
			</div>
			<a class="button button-small" href="<?php echo esc_url( $aouwal_export_url ); ?>"><?php esc_html_e( 'View all', 'aouwal-static-site-export' ); ?></a>
		</div>
		<?php if ( $aouwal_jobs ) : ?>
			<div class="aouwal-table-scroll">
				<table class="widefat striped aouwal-table">
					<thead>
						<tr>
							<th scope="col"><?php esc_html_e( 'Export', 'aouwal-static-site-export' ); ?></th>
							<th scope="col"><?php esc_html_e( 'Finished', 'aouwal-static-site-export' ); ?></th>
							<th scope="col"><?php esc_html_e( 'Pages', 'aouwal-static-site-export' ); ?></th>
							<th scope="col"><?php esc_html_e( 'Status', 'aouwal-static-site-export' ); ?></th>
							<th scope="col"><?php esc_html_e( 'Actions', 'aouwal-static-site-export' ); ?></th>
						</tr>
					</thead>
					<tbody>
						<?php foreach ( array_slice( $aouwal_jobs, 0, 3 ) as $aouwal_job ) : ?>
							<tr>
								<td><code>#<?php echo esc_html( substr( (string) $aouwal_job['id'], 0, 8 ) ); ?></code></td>
								<td><?php echo esc_html( '' !== $aouwal_job['finished'] ? $aouwal_job['finished'] : $aouwal_job['started'] ); ?></td>
								<td><?php echo esc_html( number_format_i18n( (int) $aouwal_job['counts']['done'] + (int) $aouwal_job['counts']['skipped'] ) ); ?></td>
								<td>
									<?php if ( ! empty( $aouwal_job['active'] ) ) : ?>
										<span class="aouwal-badge aouwal-badge-active"><?php esc_html_e( 'Active', 'aouwal-static-site-export' ); ?></span>
									<?php else : ?>
										<span class="aouwal-badge aouwal-badge-<?php echo esc_attr( $aouwal_job['phase'] ); ?>"><?php echo esc_html( $aouwal_job['phase'] ); ?></span>
									<?php endif; ?>
								</td>
								<td>
									<?php if ( ! empty( $aouwal_job['zip_ok'] ) ) : ?>
										<a class="button button-small" href="<?php echo esc_url( $aouwal_exporter->get_download_url( $aouwal_job['id'] ) ); ?>"><?php esc_html_e( 'ZIP', 'aouwal-static-site-export' ); ?></a>
									<?php endif; ?>
								</td>
							</tr>
						<?php endforeach; ?>
					</tbody>
				</table>
			</div>
		<?php else : ?>
			<p class="aouwal-empty"><?php esc_html_e( 'No exports yet. The first build will appear here.', 'aouwal-static-site-export' ); ?></p>
		<?php endif; ?>
	</section>
</div>
