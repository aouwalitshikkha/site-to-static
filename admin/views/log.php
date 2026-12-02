<?php
/**
 * Log view.
 *
 * @package Aouwal_Static_Export
 */

defined( 'ABSPATH' ) || exit;

$aouwal_exporter   = new AOUWAL_Exporter();
$aouwal_state      = $aouwal_exporter->status();
$aouwal_job        = '' !== $aouwal_state['job_id'] ? $aouwal_exporter->get_job( $aouwal_state['job_id'] ) : null;
$aouwal_rows       = '' !== $aouwal_state['job_id'] ? AOUWAL_Export_Inspector::report_rows( $aouwal_state['job_id'] ) : array();
$aouwal_notices    = ( $aouwal_job && ! empty( $aouwal_job['notice'] ) ) ? (array) $aouwal_job['notice'] : array();
$aouwal_export_url = add_query_arg(
	array(
		'page' => 'aouwal-static-site-export',
		'tab'  => 'export',
	),
	admin_url( 'admin.php' )
);
?>
<div class="aouwal-log-page">
	<section class="aouwal-card">
		<div class="aouwal-card-head">
			<div>
				<p class="aouwal-eyebrow"><?php esc_html_e( 'Live output', 'aouwal-static-site-export' ); ?></p>
				<h2><?php esc_html_e( 'Export log', 'aouwal-static-site-export' ); ?></h2>
			</div>
			<?php if ( '' !== $aouwal_state['job_id'] ) : ?>
				<code>#<?php echo esc_html( substr( (string) $aouwal_state['job_id'], 0, 8 ) ); ?></code>
			<?php endif; ?>
		</div>
		<p class="description"><?php esc_html_e( 'Log lines from the current browser session appear here. Start an export from the Export tab and return to this tab to read the captured output.', 'aouwal-static-site-export' ); ?></p>
		<pre class="aouwal-log" id="aouwal-log"></pre>
		<?php if ( $aouwal_state['running'] ) : ?>
			<p class="description"><?php esc_html_e( 'An export is running. Keep the Export tab open so the browser can drive the batches; this tab shows the log captured so far.', 'aouwal-static-site-export' ); ?></p>
		<?php endif; ?>
	</section>

	<section class="aouwal-card">
		<div class="aouwal-card-head">
			<div>
				<p class="aouwal-eyebrow"><?php esc_html_e( 'Notices', 'aouwal-static-site-export' ); ?></p>
				<h2><?php esc_html_e( 'Last export notices', 'aouwal-static-site-export' ); ?></h2>
			</div>
		</div>
		<?php if ( $aouwal_notices ) : ?>
			<ul class="aouwal-log-notices">
				<?php foreach ( $aouwal_notices as $aouwal_notice ) : ?>
					<li><?php echo esc_html( (string) $aouwal_notice ); ?></li>
				<?php endforeach; ?>
			</ul>
		<?php else : ?>
			<p class="aouwal-empty"><?php esc_html_e( 'No notices for the current export.', 'aouwal-static-site-export' ); ?></p>
		<?php endif; ?>
	</section>

	<section class="aouwal-card">
		<div class="aouwal-card-head">
			<div>
				<p class="aouwal-eyebrow"><?php esc_html_e( 'Build report', 'aouwal-static-site-export' ); ?></p>
				<h2><?php esc_html_e( 'Per-URL results', 'aouwal-static-site-export' ); ?></h2>
			</div>
			<?php if ( '' !== $aouwal_state['job_id'] ) : ?>
				<p class="aouwal-card-actions">
					<a class="button button-small" href="
					<?php
					echo esc_url(
						wp_nonce_url(
							add_query_arg(
								array(
									'action' => 'aouwal_report',
									'job_id' => $aouwal_state['job_id'],
									'format' => 'csv',
								),
								admin_url( 'admin-post.php' )
							),
							'aouwal_report_' . $aouwal_state['job_id']
						)
					);
					?>
															"><?php esc_html_e( 'Download CSV', 'aouwal-static-site-export' ); ?></a>
					<a class="button button-small" href="
					<?php
					echo esc_url(
						wp_nonce_url(
							add_query_arg(
								array(
									'action' => 'aouwal_report',
									'job_id' => $aouwal_state['job_id'],
									'format' => 'json',
								),
								admin_url( 'admin-post.php' )
							),
							'aouwal_report_' . $aouwal_state['job_id']
						)
					);
					?>
															"><?php esc_html_e( 'Download JSON', 'aouwal-static-site-export' ); ?></a>
				</p>
			<?php endif; ?>
		</div>

		<?php if ( $aouwal_rows ) : ?>
			<div class="aouwal-table-scroll">
				<table class="widefat striped aouwal-table">
					<thead>
						<tr>
							<th scope="col"><?php esc_html_e( 'URL', 'aouwal-static-site-export' ); ?></th>
							<th scope="col"><?php esc_html_e( 'Type', 'aouwal-static-site-export' ); ?></th>
							<th scope="col"><?php esc_html_e( 'Status', 'aouwal-static-site-export' ); ?></th>
							<th scope="col"><?php esc_html_e( 'HTTP', 'aouwal-static-site-export' ); ?></th>
							<th scope="col"><?php esc_html_e( 'Message', 'aouwal-static-site-export' ); ?></th>
							<th scope="col"><?php esc_html_e( 'Tries', 'aouwal-static-site-export' ); ?></th>
						</tr>
					</thead>
					<tbody>
						<?php foreach ( array_slice( $aouwal_rows, 0, 200 ) as $aouwal_row ) : ?>
							<tr>
								<td><code><?php echo esc_html( (string) $aouwal_row['source_url'] ); ?></code></td>
								<td><?php echo esc_html( (string) $aouwal_row['item_type'] ); ?></td>
								<td><span class="aouwal-badge aouwal-badge-<?php echo esc_attr( (string) $aouwal_row['status'] ); ?>"><?php echo esc_html( (string) $aouwal_row['status'] ); ?></span></td>
								<td><?php echo esc_html( (string) $aouwal_row['http_status'] ); ?></td>
								<td><?php echo esc_html( (string) $aouwal_row['message'] ); ?></td>
								<td><?php echo esc_html( number_format_i18n( (int) $aouwal_row['attempts'] ) ); ?></td>
							</tr>
						<?php endforeach; ?>
					</tbody>
				</table>
			</div>
			<?php if ( count( $aouwal_rows ) > 200 ) : ?>
				<p class="description"><?php esc_html_e( 'Showing the first 200 rows. Download the report for the complete list.', 'aouwal-static-site-export' ); ?></p>
			<?php endif; ?>
		<?php else : ?>
			<p class="aouwal-empty"><?php esc_html_e( 'No build report yet. Run an export first.', 'aouwal-static-site-export' ); ?></p>
		<?php endif; ?>
	</section>
</div>
