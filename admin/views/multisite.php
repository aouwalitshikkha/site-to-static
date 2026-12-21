<?php
/**
 * Multisite network admin view.
 *
 * @package Aouwal_Static_Export
 */

defined( 'ABSPATH' ) || exit;

$aouwal_ms_sites         = AOUWAL_Multisite::sites();
$aouwal_ms_state         = AOUWAL_Multisite::network_state();
$aouwal_ms_can_network   = current_user_can( 'manage_network' );
$aouwal_ms_state_summary = AOUWAL_Multisite::network_summary( $aouwal_ms_state );
?>
<div class="wrap aouwal-wrap aouwal-multisite">
	<h1>
		<?php esc_html_e( 'Static Export', 'aouwal-static-site-export' ); ?>
		<span class="aouwal-badge"><?php esc_html_e( 'Multisite', 'aouwal-static-site-export' ); ?></span>
	</h1>
	<p class="aouwal-intro">
		<?php esc_html_e( 'Export any site in this network to static HTML, or run a network export that exports every site into its own folder with a combined log.', 'aouwal-static-site-export' ); ?>
	</p>

	<section class="aouwal-card" id="aouwal-ms-panel" hidden>
		<div class="aouwal-deploy-progress" id="aouwal-ms-progress">
			<div class="aouwal-deploy-progress-bar" id="aouwal-ms-progress-bar"></div>
		</div>
		<p class="aouwal-deploy-progress-label" id="aouwal-ms-progress-label" role="status" aria-live="polite"></p>
		<div id="aouwal-ms-result" role="status" aria-live="polite"></div>
	</section>

	<section class="aouwal-card">
		<div class="aouwal-card-head">
			<div>
				<p class="aouwal-eyebrow"><?php esc_html_e( 'Sites', 'aouwal-static-site-export' ); ?></p>
				<h2><?php esc_html_e( 'Network sites', 'aouwal-static-site-export' ); ?></h2>
			</div>
		</div>
		<p class="aouwal-card-lead">
			<?php esc_html_e( 'Each site uses its own Static Export settings, uploads folder and export history. Exporting a single site needs the manage_options capability on that site; a network export needs manage_network.', 'aouwal-static-site-export' ); ?>
		</p>
		<?php if ( empty( $aouwal_ms_sites ) ) : ?>
			<p><?php esc_html_e( 'No sites were found in this network.', 'aouwal-static-site-export' ); ?></p>
		<?php else : ?>
			<table class="widefat striped aouwal-table">
				<thead>
					<tr>
						<th scope="col"><?php esc_html_e( 'Site', 'aouwal-static-site-export' ); ?></th>
						<th scope="col"><?php esc_html_e( 'URL', 'aouwal-static-site-export' ); ?></th>
						<th scope="col"><?php esc_html_e( 'Blog ID', 'aouwal-static-site-export' ); ?></th>
						<th scope="col"><?php esc_html_e( 'Action', 'aouwal-static-site-export' ); ?></th>
					</tr>
				</thead>
				<tbody>
				<?php foreach ( $aouwal_ms_sites as $aouwal_ms_site ) : ?>
					<?php
					$aouwal_ms_blog_id    = (int) $aouwal_ms_site['blog_id'];
					$aouwal_ms_can_export = AOUWAL_Multisite::can_export_site( $aouwal_ms_blog_id );
					$aouwal_ms_export_url = get_admin_url( $aouwal_ms_blog_id, 'admin.php?page=aouwal-static-site-export&tab=export' );
					?>
					<tr>
						<td>
							<strong><?php echo esc_html( '' !== $aouwal_ms_site['name'] ? $aouwal_ms_site['name'] : '#' . $aouwal_ms_blog_id ); ?></strong>
							<br>
							<a href="<?php echo esc_url( $aouwal_ms_export_url ); ?>"><?php esc_html_e( 'Open Static Export', 'aouwal-static-site-export' ); ?></a>
						</td>
						<td><a href="<?php echo esc_url( $aouwal_ms_site['url'] ); ?>" target="_blank" rel="noopener noreferrer"><?php echo esc_html( $aouwal_ms_site['url'] ); ?></a></td>
						<td><code><?php echo esc_html( (string) $aouwal_ms_blog_id ); ?></code></td>
						<td>
							<?php if ( $aouwal_ms_can_export ) : ?>
								<button type="button" class="button button-primary aouwal-ms-site-export"
									data-blog-id="<?php echo esc_attr( (string) $aouwal_ms_blog_id ); ?>"
									data-site-label="<?php echo esc_attr( '' !== $aouwal_ms_site['name'] ? $aouwal_ms_site['name'] : '#' . $aouwal_ms_blog_id ); ?>"
									data-export-url="<?php echo esc_url( $aouwal_ms_export_url ); ?>">
									<?php esc_html_e( 'Export this site', 'aouwal-static-site-export' ); ?>
								</button>
							<?php else : ?>
								<span class="description"><?php esc_html_e( 'manage_options required on this site', 'aouwal-static-site-export' ); ?></span>
							<?php endif; ?>
						</td>
					</tr>
				<?php endforeach; ?>
				</tbody>
			</table>
		<?php endif; ?>
	</section>

	<section class="aouwal-card">
		<div class="aouwal-card-head">
			<div>
				<p class="aouwal-eyebrow"><?php esc_html_e( 'Network', 'aouwal-static-site-export' ); ?></p>
				<h2><?php esc_html_e( 'Network export', 'aouwal-static-site-export' ); ?></h2>
			</div>
		</div>
		<p class="aouwal-card-lead">
			<?php esc_html_e( 'Runs a full export for every site in the network. Each site is copied into its own folder (site-<blog id>) inside one network folder, with a combined export-log.txt and export-log.json and one downloadable ZIP. Site errors are logged and the remaining sites continue.', 'aouwal-static-site-export' ); ?>
		</p>
		<p class="aouwal-card-actions">
			<?php if ( $aouwal_ms_can_network ) : ?>
				<button type="button" class="button button-primary aouwal-ms-network-export" data-sites="<?php echo esc_attr( (string) count( $aouwal_ms_sites ) ); ?>" <?php disabled( empty( $aouwal_ms_sites ) ); ?>>
					<?php
					printf(
						/* translators: %d: number of sites. */
						esc_html__( 'Export all %d sites', 'aouwal-static-site-export' ),
						count( $aouwal_ms_sites )
					);
					?>
				</button>
			<?php else : ?>
				<span class="description"><?php esc_html_e( 'The manage_network capability is required for a network export.', 'aouwal-static-site-export' ); ?></span>
			<?php endif; ?>
		</p>
		<?php if ( ! empty( $aouwal_ms_state_summary['id'] ) ) : ?>
			<p class="aouwal-deploy-last <?php echo 'done' === $aouwal_ms_state_summary['status'] ? 'is-ok' : ( 'error' === $aouwal_ms_state_summary['status'] ? 'is-error' : '' ); ?>">
				<span class="aouwal-deploy-last-label"><?php esc_html_e( 'Last network export', 'aouwal-static-site-export' ); ?></span>
				<span class="aouwal-deploy-last-message">
					<?php
					echo esc_html(
						sprintf(
							/* translators: 1: status, 2: completed sites, 3: total sites, 4: start time. */
							__( '%1$s: %2$d of %3$d sites, started %4$s', 'aouwal-static-site-export' ),
							(string) $aouwal_ms_state_summary['status'],
							(int) $aouwal_ms_state_summary['completed_count'],
							(int) $aouwal_ms_state_summary['total'],
							(string) $aouwal_ms_state_summary['started']
						)
					);
					?>
				</span>
				<?php if ( 'done' === $aouwal_ms_state_summary['status'] ) : ?>
					<a href="<?php echo esc_url( $aouwal_ms_state_summary['download_url'] ); ?>"><?php esc_html_e( 'Download network ZIP', 'aouwal-static-site-export' ); ?></a>
					<a href="<?php echo esc_url( $aouwal_ms_state_summary['log_url'] ); ?>"><?php esc_html_e( 'Download combined log', 'aouwal-static-site-export' ); ?></a>
				<?php elseif ( ! empty( $aouwal_ms_state_summary['error'] ) ) : ?>
					<span><?php echo esc_html( $aouwal_ms_state_summary['error'] ); ?></span>
				<?php endif; ?>
			</p>
		<?php endif; ?>
	</section>
</div>
