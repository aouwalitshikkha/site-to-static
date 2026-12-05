<?php
/**
 * Compare view.
 *
 * @package Aouwal_Static_Export
 */

defined( 'ABSPATH' ) || exit;

$aouwal_jobs   = AOUWAL_Export_Inspector::jobs();
$aouwal_env_on = AOUWAL_Environment::is_enabled();
$aouwal_done   = array_values(
	array_filter(
		$aouwal_jobs,
		function ( $job ) {
			return 'done' === $job['phase'] && ! empty( $job['output_ok'] );
		}
	)
);
?>
<div class="aouwal-compare">
	<section class="aouwal-card">
		<div class="aouwal-card-head">
			<div>
				<p class="aouwal-eyebrow"><?php esc_html_e( 'Compare', 'aouwal-static-site-export' ); ?></p>
				<h2><?php esc_html_e( 'Choose two finished exports', 'aouwal-static-site-export' ); ?></h2>
			</div>
		</div>
		<p class="description"><?php esc_html_e( 'Compare the files of two finished exports, or open the same page from both side by side at a chosen viewport width.', 'aouwal-static-site-export' ); ?></p>
		<p class="description"><?php esc_html_e( 'The side-by-side preview works on every host. A pixel screenshot diff needs a headless browser on the server, so it is not bundled and is not required for the preview.', 'aouwal-static-site-export' ); ?></p>

		<div class="aouwal-compare-controls">
			<label>
				<span><?php esc_html_e( 'Export A', 'aouwal-static-site-export' ); ?></span>
				<select id="aouwal-compare-a">
					<?php foreach ( $aouwal_done as $aouwal_index => $aouwal_job ) : ?>
						<option value="<?php echo esc_attr( $aouwal_job['id'] ); ?>" <?php selected( 0, $aouwal_index ); ?>><?php echo esc_html( '#' . substr( $aouwal_job['id'], 0, 8 ) . ' — ' . ( '' !== $aouwal_job['finished'] ? $aouwal_job['finished'] : $aouwal_job['started'] ) . ( $aouwal_env_on ? ' [' . AOUWAL_Environment::label( $aouwal_job['environment'] ) . ']' : '' ) ); ?></option>
					<?php endforeach; ?>
				</select>
			</label>
			<label>
				<span><?php esc_html_e( 'Export B', 'aouwal-static-site-export' ); ?></span>
				<select id="aouwal-compare-b">
					<?php foreach ( $aouwal_done as $aouwal_index => $aouwal_job ) : ?>
						<option value="<?php echo esc_attr( $aouwal_job['id'] ); ?>" <?php selected( 1, $aouwal_index ); ?>><?php echo esc_html( '#' . substr( $aouwal_job['id'], 0, 8 ) . ' — ' . ( '' !== $aouwal_job['finished'] ? $aouwal_job['finished'] : $aouwal_job['started'] ) . ( $aouwal_env_on ? ' [' . AOUWAL_Environment::label( $aouwal_job['environment'] ) . ']' : '' ) ); ?></option>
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
	</section>

	<section class="aouwal-card">
		<div class="aouwal-card-head">
			<div>
				<p class="aouwal-eyebrow"><?php esc_html_e( 'Files', 'aouwal-static-site-export' ); ?></p>
				<h2><?php esc_html_e( 'File changes', 'aouwal-static-site-export' ); ?></h2>
			</div>
		</div>
		<div id="aouwal-compare-result"></div>
	</section>

	<section class="aouwal-card">
		<div class="aouwal-card-head">
			<div>
				<p class="aouwal-eyebrow"><?php esc_html_e( 'Visual', 'aouwal-static-site-export' ); ?></p>
				<h2><?php esc_html_e( 'Side-by-side preview', 'aouwal-static-site-export' ); ?></h2>
			</div>
		</div>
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
		<p class="description" id="aouwal-preview-empty"><?php esc_html_e( 'Choose two exports and a page, then use "Preview side by side".', 'aouwal-static-site-export' ); ?></p>
	</section>
</div>
