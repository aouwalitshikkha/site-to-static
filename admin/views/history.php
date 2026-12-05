<?php
/**
 * History view: every stored export and every publication.
 *
 * Overview shows a short list controlled by the display settings; this screen
 * is the place that lists everything still kept.
 *
 * @package Aouwal_Static_Export
 */

defined( 'ABSPATH' ) || exit;

$aouwal_history_exporter = new AOUWAL_Exporter();
$aouwal_history_jobs     = AOUWAL_Export_Inspector::jobs();
$aouwal_history_pubs     = AOUWAL_Deploy::publications();
$aouwal_history_export   = add_query_arg(
	array(
		'page' => 'aouwal-static-site-export',
		'tab'  => 'export',
	),
	admin_url( 'admin.php' )
);
$aouwal_history_deploy   = add_query_arg(
	array(
		'page' => 'aouwal-static-site-export',
		'tab'  => 'deploy',
	),
	admin_url( 'admin.php' )
);
?>
<div class="aouwal-history">
	<section class="aouwal-card" id="exports">
		<div class="aouwal-card-head">
			<div>
				<p class="aouwal-eyebrow"><?php esc_html_e( 'Exports', 'aouwal-static-site-export' ); ?></p>
				<h2><?php esc_html_e( 'All exports', 'aouwal-static-site-export' ); ?></h2>
			</div>
			<a class="button button-small" href="<?php echo esc_url( $aouwal_history_export ); ?>"><?php esc_html_e( 'Run an export', 'aouwal-static-site-export' ); ?></a>
		</div>
		<p class="description">
			<?php
			printf(
				/* translators: %d: number of stored exports. */
				esc_html( _n( '%d export is stored.', '%d exports are stored.', count( $aouwal_history_jobs ), 'aouwal-static-site-export' ) ),
				esc_html( number_format_i18n( count( $aouwal_history_jobs ) ) )
			);
			?>
			<?php
			printf(
				/* translators: %d: retention limit. */
				esc_html__( 'The %d newest are kept; change that under Settings > Retention.', 'aouwal-static-site-export' ),
				esc_html( number_format_i18n( (int) AOUWAL_Settings::get( 'keep_exports', 5 ) ) )
			);
			?>
		</p>

		<?php if ( $aouwal_history_jobs ) : ?>
			<?php $aouwal_env_on = AOUWAL_Environment::is_enabled(); ?>
			<div class="aouwal-table-scroll">
				<table class="widefat striped aouwal-table">
					<thead>
						<tr>
							<th scope="col"><?php esc_html_e( 'Export', 'aouwal-static-site-export' ); ?></th>
							<th scope="col"><?php esc_html_e( 'Finished', 'aouwal-static-site-export' ); ?></th>
							<th scope="col"><?php esc_html_e( 'Mode', 'aouwal-static-site-export' ); ?></th>
							<?php if ( $aouwal_env_on ) : ?>
								<th scope="col"><?php esc_html_e( 'Environment', 'aouwal-static-site-export' ); ?></th>
							<?php endif; ?>
							<th scope="col"><?php esc_html_e( 'Pages', 'aouwal-static-site-export' ); ?></th>
							<th scope="col"><?php esc_html_e( 'Size', 'aouwal-static-site-export' ); ?></th>
							<th scope="col"><?php esc_html_e( 'Status', 'aouwal-static-site-export' ); ?></th>
							<th scope="col"><?php esc_html_e( 'Actions', 'aouwal-static-site-export' ); ?></th>
						</tr>
					</thead>
					<tbody>
						<?php foreach ( $aouwal_history_jobs as $aouwal_job ) : ?>
							<tr>
								<td><code>#<?php echo esc_html( substr( (string) $aouwal_job['id'], 0, 8 ) ); ?></code></td>
								<td><?php echo esc_html( '' !== (string) $aouwal_job['finished'] ? (string) $aouwal_job['finished'] : (string) $aouwal_job['started'] ); ?></td>
								<td><?php echo esc_html( 'changed' === $aouwal_job['mode'] ? __( 'Changed', 'aouwal-static-site-export' ) : __( 'Full', 'aouwal-static-site-export' ) ); ?></td>
								<?php if ( $aouwal_env_on ) : ?>
									<td><span class="aouwal-badge aouwal-env-<?php echo esc_attr( $aouwal_job['environment'] ); ?>"><?php echo esc_html( AOUWAL_Environment::label( $aouwal_job['environment'] ) ); ?></span></td>
								<?php endif; ?>
								<td>
									<?php
									printf(
										/* translators: 1: finished pages, 2: failed pages. */
										esc_html__( '%1$s done, %2$s failed', 'aouwal-static-site-export' ),
										esc_html( number_format_i18n( (int) $aouwal_job['counts']['done'] + (int) $aouwal_job['counts']['skipped'] ) ),
										esc_html( number_format_i18n( (int) $aouwal_job['counts']['error'] ) )
									);
									?>
								</td>
								<td><?php echo esc_html( size_format( (int) $aouwal_job['bytes'] ) ); ?></td>
								<td><span class="aouwal-badge aouwal-badge-<?php echo esc_attr( $aouwal_job['phase'] ); ?>"><?php echo esc_html( strtoupper( (string) $aouwal_job['phase'] ) ); ?></span></td>
								<td>
									<?php if ( ! empty( $aouwal_job['zip_ok'] ) ) : ?>
										<a class="button button-small" href="<?php echo esc_url( $aouwal_history_exporter->get_download_url( $aouwal_job['id'] ) ); ?>"><?php esc_html_e( 'ZIP', 'aouwal-static-site-export' ); ?></a>
									<?php endif; ?>
									<?php if ( ! empty( $aouwal_job['output_ok'] ) && 'done' === $aouwal_job['phase'] ) : ?>
										<button type="button" class="button button-small aouwal-restore" data-job="<?php echo esc_attr( $aouwal_job['id'] ); ?>"><?php esc_html_e( 'Restore', 'aouwal-static-site-export' ); ?></button>
									<?php endif; ?>
								</td>
							</tr>
						<?php endforeach; ?>
					</tbody>
				</table>
			</div>
		<?php else : ?>
			<p class="description"><?php esc_html_e( 'No export has been stored yet.', 'aouwal-static-site-export' ); ?></p>
		<?php endif; ?>
	</section>

	<section class="aouwal-card" id="publications">
		<div class="aouwal-card-head">
			<div>
				<p class="aouwal-eyebrow"><?php esc_html_e( 'Deployments', 'aouwal-static-site-export' ); ?></p>
				<h2><?php esc_html_e( 'All publications', 'aouwal-static-site-export' ); ?></h2>
			</div>
			<a class="button button-small" href="<?php echo esc_url( $aouwal_history_deploy ); ?>"><?php esc_html_e( 'Deployment settings', 'aouwal-static-site-export' ); ?></a>
		</div>
		<p class="description">
			<?php
			printf(
				/* translators: %d: number of publications kept. */
				esc_html( _n( '%d publication is kept.', '%d publications are kept.', count( $aouwal_history_pubs ), 'aouwal-static-site-export' ) ),
				esc_html( number_format_i18n( count( $aouwal_history_pubs ) ) )
			);
			?>
		</p>

		<?php if ( $aouwal_history_pubs ) : ?>
			<div class="aouwal-table-scroll">
				<table class="widefat striped aouwal-table">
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
						<?php foreach ( $aouwal_history_pubs as $aouwal_pub ) : ?>
							<?php
							$aouwal_live   = isset( $aouwal_pub['status'] ) && 'live' === $aouwal_pub['status'];
							$aouwal_status = isset( $aouwal_pub['status'] ) ? (string) $aouwal_pub['status'] : '';
							$aouwal_labels = array(
								'live'        => __( 'Live', 'aouwal-static-site-export' ),
								'superseded'  => __( 'Superseded', 'aouwal-static-site-export' ),
								'rolled_back' => __( 'Rolled back', 'aouwal-static-site-export' ),
							);
							?>
							<tr>
								<td><?php echo esc_html( isset( $aouwal_pub['time'] ) ? (string) $aouwal_pub['time'] : '' ); ?></td>
								<td>
									<?php echo esc_html( AOUWAL_Deploy::target_label( isset( $aouwal_pub['target'] ) ? (string) $aouwal_pub['target'] : '' ) ); ?>
									<?php if ( AOUWAL_Environment::is_enabled() && ! empty( $aouwal_pub['environment'] ) ) : ?>
										<span class="aouwal-badge aouwal-env-<?php echo esc_attr( (string) $aouwal_pub['environment'] ); ?>"><?php echo esc_html( AOUWAL_Environment::label( (string) $aouwal_pub['environment'] ) ); ?></span>
									<?php endif; ?>
								</td>
								<td><code>#<?php echo esc_html( substr( (string) $aouwal_pub['job_id'], 0, 8 ) ); ?></code></td>
								<td>
									<?php if ( ! empty( $aouwal_pub['url'] ) ) : ?>
										<a href="<?php echo esc_url( $aouwal_pub['url'] ); ?>" target="_blank" rel="noopener noreferrer"><code><?php echo esc_html( substr( (string) $aouwal_pub['reference'], 0, 12 ) ); ?></code></a>
									<?php else : ?>
										<code><?php echo esc_html( substr( (string) $aouwal_pub['reference'], 0, 12 ) ); ?></code>
									<?php endif; ?>
									<?php if ( isset( $aouwal_pub['target'] ) && 'github' === (string) $aouwal_pub['target'] ) : ?>
										<br />
										<span class="description">
											<?php
											if ( ! isset( $aouwal_pub['path'] ) ) {
												esc_html_e( 'Folder not recorded', 'aouwal-static-site-export' );
											} elseif ( '' === (string) $aouwal_pub['path'] ) {
												esc_html_e( 'Repository root', 'aouwal-static-site-export' );
											} else {
												printf(
													/* translators: %s: repository folder used by the deployment. */
													esc_html__( 'Folder: %s', 'aouwal-static-site-export' ),
													'<code>' . esc_html( (string) $aouwal_pub['path'] ) . '</code>'
												);
											}
											?>
										</span>
									<?php endif; ?>
								</td>
								<td>
									<span class="aouwal-badge aouwal-badge-<?php echo esc_attr( $aouwal_live ? 'active' : $aouwal_status ); ?>">
										<?php echo esc_html( isset( $aouwal_labels[ $aouwal_status ] ) ? $aouwal_labels[ $aouwal_status ] : ucfirst( str_replace( '_', ' ', $aouwal_status ) ) ); ?>
									</span>
								</td>
								<td>
									<?php if ( ! $aouwal_live ) : ?>
										<button type="button" class="button button-small aouwal-rollback" data-target="<?php echo esc_attr( isset( $aouwal_pub['target'] ) ? (string) $aouwal_pub['target'] : '' ); ?>" data-publication="<?php echo esc_attr( $aouwal_pub['id'] ); ?>"><?php esc_html_e( 'Rollback', 'aouwal-static-site-export' ); ?></button>
									<?php else : ?>
										&mdash;
									<?php endif; ?>
								</td>
							</tr>
						<?php endforeach; ?>
					</tbody>
				</table>
			</div>
		<?php else : ?>
			<p class="description"><?php esc_html_e( 'No publication yet. Deploy an export to create the first entry.', 'aouwal-static-site-export' ); ?></p>
		<?php endif; ?>
	</section>
</div>
