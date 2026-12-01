<?php
/**
 * Export view.
 *
 * @package Aouwal_Static_Export
 */

defined( 'ABSPATH' ) || exit;

$aouwal_zip_available = AOUWAL_Zip::available();

$aouwal_exporter  = new AOUWAL_Exporter();
$aouwal_state     = $aouwal_exporter->status();
$aouwal_health    = ( '' !== $aouwal_state['job_id'] )
	? $aouwal_exporter->health( $aouwal_state['job_id'] )
	: array(
		'summary' => array(
			'exported' => 0,
			'skipped'  => 0,
			'failed'   => 0,
			'total'    => 0,
		),
		'reasons' => array(),
		'failed'  => array(),
	);
$aouwal_is_done   = ( 'done' === $aouwal_state['phase'] );
$aouwal_jobs      = AOUWAL_Export_Inspector::jobs();
$aouwal_done      = array_values(
	array_filter(
		$aouwal_jobs,
		function ( $job ) {
			return 'done' === $job['phase'] && ! empty( $job['output_ok'] );
		}
	)
);
$aouwal_active_id = isset( $aouwal_state['active_job'] ) ? (string) $aouwal_state['active_job'] : '';
?>
<div class="aouwal-export">
	<?php if ( ! $aouwal_zip_available ) : ?>
		<div class="notice notice-error">
			<p><?php esc_html_e( 'The PHP zip extension is not available. The export is disabled because Aouwal Static Site Export – Static Site Generator cannot package the exported files without it. Ask your host to enable the zip extension, then reload this page.', 'aouwal-static-site-export' ); ?></p>
		</div>
	<?php endif; ?>

	<section class="aouwal-card aouwal-run-card">
		<div class="aouwal-card-head">
			<div>
				<p class="aouwal-eyebrow"><?php esc_html_e( 'Build', 'aouwal-static-site-export' ); ?></p>
				<h2><?php esc_html_e( 'Run export', 'aouwal-static-site-export' ); ?></h2>
			</div>
		</div>

		<p class="aouwal-intro">
		<?php esc_html_e( 'Generate a static copy of your site. The plugin crawls every page, downloads and localizes all assets, then packages everything into a ZIP you can push to GitHub and deploy on Cloudflare Pages.', 'aouwal-static-site-export' ); ?>
	</p>

	<p class="description">
		<?php if ( 'changed' === AOUWAL_Settings::get( 'export_mode', 'full' ) ) : ?>
			<?php esc_html_e( 'Changed-only export is on: the next export starts from the last one and re-exports only what changed.', 'aouwal-static-site-export' ); ?>
		<?php else : ?>
			<?php esc_html_e( 'Full export is on: every page and asset is crawled again on each run.', 'aouwal-static-site-export' ); ?>
		<?php endif; ?>
	</p>

	<p>
		<button type="button" class="button button-primary button-hero" id="aouwal-start" <?php disabled( ! $aouwal_zip_available ); ?>>
			<?php esc_html_e( 'Start static export', 'aouwal-static-site-export' ); ?>
		</button>
		<button type="button" class="button" id="aouwal-pause" hidden>
			<?php esc_html_e( 'Pause export', 'aouwal-static-site-export' ); ?>
		</button>
		<button type="button" class="button" id="aouwal-resume" hidden>
			<?php esc_html_e( 'Resume export', 'aouwal-static-site-export' ); ?>
		</button>
		<button type="button" class="button" id="aouwal-cancel" hidden>
			<?php esc_html_e( 'Cancel export', 'aouwal-static-site-export' ); ?>
		</button>
		<span class="spinner aouwal-spinner" id="aouwal-spinner"></span>
	</p>

	<div class="aouwal-progress" id="aouwal-progress" hidden>
		<div class="aouwal-bar"><span id="aouwal-bar-fill"></span></div>
		<div class="aouwal-stats">
			<span><strong><?php esc_html_e( 'Phase:', 'aouwal-static-site-export' ); ?></strong> <em id="aouwal-phase">—</em></span>
			<span><strong><?php esc_html_e( 'Processed:', 'aouwal-static-site-export' ); ?></strong> <em id="aouwal-processed">0</em></span>
			<span><strong><?php esc_html_e( 'Total:', 'aouwal-static-site-export' ); ?></strong> <em id="aouwal-total">0</em></span>
			<span><strong><?php esc_html_e( 'Errors:', 'aouwal-static-site-export' ); ?></strong> <em id="aouwal-errors">0</em></span>
		</div>
	</div>

	<div class="aouwal-result" id="aouwal-result" hidden></div>
	</section>

	<?php if ( $aouwal_is_done ) : ?>
	<section class="aouwal-card aouwal-health-card">
		<h2><?php esc_html_e( 'Crawl health', 'aouwal-static-site-export' ); ?></h2>
		<div class="aouwal-health">
			<p>
				<?php
				printf(
					/* translators: 1: number of exported items, 2: number of skipped items, 3: number of failed items. */
					esc_html__( '%1$s exported, %2$s skipped, %3$s failed.', 'aouwal-static-site-export' ),
					esc_html( number_format_i18n( $aouwal_health['summary']['exported'] ) ),
					esc_html( number_format_i18n( $aouwal_health['summary']['skipped'] ) ),
					esc_html( number_format_i18n( $aouwal_health['summary']['failed'] ) )
				);
				?>
			</p>

			<?php if ( $aouwal_health['summary']['failed'] > 0 ) : ?>
				<p>
					<?php
					$aouwal_reasons = array();
					foreach ( $aouwal_health['reasons'] as $aouwal_reason => $aouwal_count ) {
						/* translators: 1: number of failed items, 2: failure reason such as "HTTP 503" or "timeout". */
						$aouwal_reasons[] = sprintf( __( '%1$d× %2$s', 'aouwal-static-site-export' ), (int) $aouwal_count, (string) $aouwal_reason );
					}
					echo esc_html( implode( ', ', $aouwal_reasons ) );
					?>
				</p>

				<table class="widefat striped">
					<thead>
						<tr>
							<th scope="col"><?php esc_html_e( 'URL', 'aouwal-static-site-export' ); ?></th>
							<th scope="col"><?php esc_html_e( 'Type', 'aouwal-static-site-export' ); ?></th>
							<th scope="col"><?php esc_html_e( 'Reason', 'aouwal-static-site-export' ); ?></th>
							<th scope="col"><?php esc_html_e( 'Tries', 'aouwal-static-site-export' ); ?></th>
							<th scope="col"><?php esc_html_e( 'Found on', 'aouwal-static-site-export' ); ?></th>
						</tr>
					</thead>
					<tbody>
						<?php foreach ( $aouwal_health['failed'] as $aouwal_failure ) : ?>
							<tr>
								<td><code><?php echo esc_html( $aouwal_failure['url'] ); ?></code></td>
								<td><?php echo 'page' === $aouwal_failure['type'] ? esc_html__( 'Page', 'aouwal-static-site-export' ) : esc_html__( 'Asset', 'aouwal-static-site-export' ); ?></td>
								<td>
									<?php echo esc_html( $aouwal_failure['reason'] ); ?>
									<?php if ( '' !== $aouwal_failure['message'] && $aouwal_failure['message'] !== $aouwal_failure['reason'] ) : ?>
										<br /><small><?php echo esc_html( $aouwal_failure['message'] ); ?></small>
									<?php endif; ?>
								</td>
								<td><?php echo esc_html( number_format_i18n( max( 1, (int) $aouwal_failure['attempts'] ) ) ); ?></td>
								<td>
									<?php if ( '' !== $aouwal_failure['origin'] ) : ?>
										<code><?php echo esc_html( $aouwal_failure['origin'] ); ?></code>
									<?php else : ?>
										&mdash;
									<?php endif; ?>
								</td>
							</tr>
						<?php endforeach; ?>
					</tbody>
				</table>

				<p>
					<button type="button" class="button" id="aouwal-retry" data-job="<?php echo esc_attr( $aouwal_state['job_id'] ); ?>">
						<?php
						printf(
							/* translators: %s: number of failed items. */
							esc_html__( 'Retry failed (%s)', 'aouwal-static-site-export' ),
							esc_html( number_format_i18n( $aouwal_health['summary']['failed'] ) )
						);
						?>
					</button>
				</p>
			<?php endif; ?>
		</div>
	</section>
	<?php endif; ?>

	<section class="aouwal-card aouwal-history-card">
	<h2><?php esc_html_e( 'Previous exports', 'aouwal-static-site-export' ); ?></h2>
	<p class="description">
		<?php
		if ( '' !== $aouwal_active_id ) {
			printf(
				/* translators: 1: export ID, 2: restore date. */
				esc_html__( 'Active snapshot: %1$s (restored %2$s). Static mode serves it and Deploy publishes it.', 'aouwal-static-site-export' ),
				'<code>#' . esc_html( substr( $aouwal_active_id, 0, 8 ) ) . '</code>',
				esc_html( wp_date( 'Y-m-d H:i', (int) $aouwal_state['active_at'] ) )
			);
			?>
			<button type="button" class="button button-small" id="aouwal-restore-latest"><?php esc_html_e( 'Use newest export', 'aouwal-static-site-export' ); ?></button>
			<?php
		} else {
			esc_html_e( 'The newest finished export is active. Restore an older export to serve it again without crawling the site.', 'aouwal-static-site-export' );
		}
		?>
	</p>

	<div class="aouwal-table-scroll">
	<table class="widefat striped aouwal-history">
		<thead>
			<tr>
				<th scope="col"><?php esc_html_e( 'Export', 'aouwal-static-site-export' ); ?></th>
				<th scope="col"><?php esc_html_e( 'Finished', 'aouwal-static-site-export' ); ?></th>
				<th scope="col"><?php esc_html_e( 'Mode', 'aouwal-static-site-export' ); ?></th>
				<th scope="col"><?php esc_html_e( 'Pages', 'aouwal-static-site-export' ); ?></th>
				<th scope="col"><?php esc_html_e( 'Size', 'aouwal-static-site-export' ); ?></th>
				<th scope="col"><?php esc_html_e( 'Status', 'aouwal-static-site-export' ); ?></th>
				<th scope="col"><?php esc_html_e( 'Actions', 'aouwal-static-site-export' ); ?></th>
			</tr>
		</thead>
		<tbody>
			<?php if ( empty( $aouwal_jobs ) ) : ?>
				<tr><td colspan="7"><?php esc_html_e( 'No exports yet.', 'aouwal-static-site-export' ); ?></td></tr>
			<?php else : ?>
				<?php foreach ( $aouwal_jobs as $aouwal_job ) : ?>
					<?php
					$aouwal_id        = (string) $aouwal_job['id'];
					$aouwal_finished  = '' !== $aouwal_job['finished'] ? $aouwal_job['finished'] : $aouwal_job['started'];
					$aouwal_done_job  = ( 'done' === $aouwal_job['phase'] && ! empty( $aouwal_job['output_ok'] ) );
					$aouwal_counts    = $aouwal_job['counts'];
					$aouwal_is_active = ( $aouwal_id === $aouwal_active_id );
					?>
					<tr>
						<td><code>#<?php echo esc_html( substr( $aouwal_id, 0, 8 ) ); ?></code></td>
						<td><?php echo esc_html( '' !== $aouwal_finished ? $aouwal_finished : '—' ); ?></td>
						<td><?php echo esc_html( 'changed' === $aouwal_job['mode'] ? __( 'Changed', 'aouwal-static-site-export' ) : __( 'Full', 'aouwal-static-site-export' ) ); ?></td>
						<td>
							<?php
							printf(
								/* translators: 1: exported pages, 2: failed items. */
								esc_html__( '%1$s done, %2$s failed', 'aouwal-static-site-export' ),
								esc_html( number_format_i18n( (int) $aouwal_counts['done'] + (int) $aouwal_counts['skipped'] ) ),
								esc_html( number_format_i18n( (int) $aouwal_counts['error'] ) )
							);
							?>
						</td>
						<td><?php echo esc_html( size_format( (int) $aouwal_job['bytes'] ) ); ?></td>
						<td>
							<?php if ( $aouwal_is_active ) : ?>
								<span class="aouwal-badge aouwal-badge-active"><?php esc_html_e( 'Active', 'aouwal-static-site-export' ); ?></span>
							<?php else : ?>
								<span class="aouwal-badge aouwal-badge-<?php echo esc_attr( $aouwal_job['phase'] ); ?>"><?php echo esc_html( $aouwal_job['phase'] ); ?></span>
							<?php endif; ?>
						</td>
						<td class="aouwal-actions">
							<?php if ( ! empty( $aouwal_job['zip_ok'] ) ) : ?>
								<a class="button button-small" href="<?php echo esc_url( $aouwal_exporter->get_download_url( $aouwal_id ) ); ?>"><?php esc_html_e( 'ZIP', 'aouwal-static-site-export' ); ?></a>
							<?php endif; ?>

							<?php if ( $aouwal_done_job ) : ?>
								<?php if ( ! $aouwal_is_active ) : ?>
									<button type="button" class="button button-small aouwal-restore" data-job="<?php echo esc_attr( $aouwal_id ); ?>"><?php esc_html_e( 'Restore', 'aouwal-static-site-export' ); ?></button>
								<?php endif; ?>
								<button type="button" class="button button-small aouwal-verify" data-job="<?php echo esc_attr( $aouwal_id ); ?>"><?php esc_html_e( 'Verify', 'aouwal-static-site-export' ); ?></button>
								<button type="button" class="button button-small aouwal-audit" data-job="<?php echo esc_attr( $aouwal_id ); ?>"><?php esc_html_e( 'Audit', 'aouwal-static-site-export' ); ?></button>
								<a class="button button-small" href="
								<?php
								echo esc_url(
									wp_nonce_url(
										add_query_arg(
											array(
												'action' => 'aouwal_report',
												'job_id' => $aouwal_id,
												'format' => 'csv',
											),
											admin_url( 'admin-post.php' )
										),
										'aouwal_report_' . $aouwal_id
									)
								);
								?>
																		"><?php esc_html_e( 'CSV', 'aouwal-static-site-export' ); ?></a>
								<a class="button button-small" href="
								<?php
								echo esc_url(
									wp_nonce_url(
										add_query_arg(
											array(
												'action' => 'aouwal_report',
												'job_id' => $aouwal_id,
												'format' => 'json',
											),
											admin_url( 'admin-post.php' )
										),
										'aouwal_report_' . $aouwal_id
									)
								);
								?>
																		"><?php esc_html_e( 'JSON', 'aouwal-static-site-export' ); ?></a>
							<?php endif; ?>
						</td>
					</tr>
				<?php endforeach; ?>
			<?php endif; ?>
		</tbody>
	</table>
	</div>

	<div class="aouwal-inspect" id="aouwal-inspect" hidden></div>
	</section>

	<details class="aouwal-card aouwal-accordion" open>
		<summary><?php esc_html_e( 'Compare and preview exports', 'aouwal-static-site-export' ); ?></summary>
		<div class="aouwal-accordion-body">
	<p class="description"><?php esc_html_e( 'Compare the files of two finished exports, or open the same page from both side by side at a chosen viewport width.', 'aouwal-static-site-export' ); ?></p>
	<p class="description"><?php esc_html_e( 'The side-by-side preview works on every host. A pixel screenshot diff needs a headless browser on the server, so it is not bundled and is not required for the preview.', 'aouwal-static-site-export' ); ?></p>

	<div class="aouwal-compare-controls">
		<label>
			<span><?php esc_html_e( 'Export A', 'aouwal-static-site-export' ); ?></span>
			<select id="aouwal-compare-a">
				<?php foreach ( $aouwal_done as $aouwal_index => $aouwal_job ) : ?>
					<option value="<?php echo esc_attr( $aouwal_job['id'] ); ?>" <?php selected( 0, $aouwal_index ); ?>><?php echo esc_html( '#' . substr( $aouwal_job['id'], 0, 8 ) . ' — ' . ( '' !== $aouwal_job['finished'] ? $aouwal_job['finished'] : $aouwal_job['started'] ) ); ?></option>
				<?php endforeach; ?>
			</select>
		</label>
		<label>
			<span><?php esc_html_e( 'Export B', 'aouwal-static-site-export' ); ?></span>
			<select id="aouwal-compare-b">
				<?php foreach ( $aouwal_done as $aouwal_index => $aouwal_job ) : ?>
					<option value="<?php echo esc_attr( $aouwal_job['id'] ); ?>" <?php selected( 1, $aouwal_index ); ?>><?php echo esc_html( '#' . substr( $aouwal_job['id'], 0, 8 ) . ' — ' . ( '' !== $aouwal_job['finished'] ? $aouwal_job['finished'] : $aouwal_job['started'] ) ); ?></option>
				<?php endforeach; ?>
			</select>
		</label>
		<label>
			<span><?php esc_html_e( 'Page', 'aouwal-static-site-export' ); ?></span>
			<input type="text" id="aouwal-page-path" list="aouwal-page-list" placeholder="index.html" />
			<datalist id="aouwal-page-list"></datalist>
		</label>
		<label>
			<span><?php esc_html_e( 'Width', 'aouwal-static-site-export' ); ?></span>
			<select id="aouwal-preview-width">
				<option value="1280"><?php esc_html_e( 'Desktop (1280)', 'aouwal-static-site-export' ); ?></option>
				<option value="782"><?php esc_html_e( 'Tablet (782)', 'aouwal-static-site-export' ); ?></option>
				<option value="390"><?php esc_html_e( 'Mobile (390)', 'aouwal-static-site-export' ); ?></option>
			</select>
		</label>
		<button type="button" class="button" id="aouwal-compare"><?php esc_html_e( 'Compare files', 'aouwal-static-site-export' ); ?></button>
		<button type="button" class="button" id="aouwal-preview"><?php esc_html_e( 'Preview side by side', 'aouwal-static-site-export' ); ?></button>
		<span class="spinner aouwal-spinner" id="aouwal-compare-spinner"></span>
	</div>

	<p id="aouwal-compare-downloads" hidden>
		<a class="button button-small" id="aouwal-compare-json" href="#"><?php esc_html_e( 'Download JSON', 'aouwal-static-site-export' ); ?></a>
		<a class="button button-small" id="aouwal-compare-csv" href="#"><?php esc_html_e( 'Download CSV', 'aouwal-static-site-export' ); ?></a>
	</p>

	<div id="aouwal-compare-result"></div>

	<div class="aouwal-preview" id="aouwal-preview-panel" hidden>
		<div class="aouwal-preview-toolbar">
			<span><strong><?php esc_html_e( 'A:', 'aouwal-static-site-export' ); ?></strong> <span id="aouwal-preview-a-label"></span></span>
			<span><strong><?php esc_html_e( 'B:', 'aouwal-static-site-export' ); ?></strong> <span id="aouwal-preview-b-label"></span></span>
			<label><input type="checkbox" id="aouwal-preview-sync" checked /> <?php esc_html_e( 'Sync scroll', 'aouwal-static-site-export' ); ?></label>
			<label><input type="checkbox" id="aouwal-preview-overlay" /> <?php esc_html_e( 'Overlay', 'aouwal-static-site-export' ); ?></label>
		</div>
		<div class="aouwal-preview-stage" id="aouwal-preview-stage">
			<div class="aouwal-preview-frame aouwal-preview-a"><iframe id="aouwal-preview-a-frame" title="<?php esc_attr_e( 'Export A preview', 'aouwal-static-site-export' ); ?>"></iframe></div>
			<div class="aouwal-preview-frame aouwal-preview-b"><iframe id="aouwal-preview-b-frame" title="<?php esc_attr_e( 'Export B preview', 'aouwal-static-site-export' ); ?>"></iframe></div>
		</div>
	</div>

		</div>
	</details>

	<details class="aouwal-card aouwal-accordion">
		<summary><?php esc_html_e( 'Log', 'aouwal-static-site-export' ); ?></summary>
		<div class="aouwal-accordion-body">
	<pre class="aouwal-log" id="aouwal-log"></pre>
		</div>
	</details>
</div>
