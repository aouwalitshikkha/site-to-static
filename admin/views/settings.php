<?php
/**
 * Settings view.
 *
 * @package Aouwal_Static_Export
 */

defined( 'ABSPATH' ) || exit;

$aouwal            = AOUWAL_Settings::all();
$aouwal_static_job = AOUWAL_Exporter::latest_done_job( AOUWAL_Environment::active() );

$aouwal_post_types = get_post_types( array( 'public' => true ), 'objects' );
unset( $aouwal_post_types['attachment'] );

$aouwal_environment        = AOUWAL_Environment::all();
$aouwal_environment_on     = ! empty( $aouwal_environment['enabled'] );
$aouwal_active_environment = AOUWAL_Environment::active();
?>
<section class="aouwal-card aouwal-environments-card">
	<div class="aouwal-card-head">
		<div>
			<p class="aouwal-eyebrow"><?php esc_html_e( 'Environments', 'aouwal-static-site-export' ); ?></p>
			<h2><?php esc_html_e( 'Staging and production', 'aouwal-static-site-export' ); ?></h2>
		</div>
		<span class="aouwal-badge <?php echo $aouwal_environment_on ? 'aouwal-badge-active' : ''; ?>">
			<?php echo $aouwal_environment_on ? esc_html( AOUWAL_Environment::label( $aouwal_active_environment ) ) : esc_html__( 'Off', 'aouwal-static-site-export' ); ?>
		</span>
	</div>
	<p class="description">
		<?php esc_html_e( 'Keep one WordPress install and one settings page, with separate staging and production values for the public URL, crawl origin, network and auth, Static mode and deployment targets. The active environment decides which values an export uses. Deployment credentials are stored separately, so a staging build cannot be pushed to a production target without an explicit promotion.', 'aouwal-static-site-export' ); ?>
	</p>
	<form method="post" action="options.php" class="aouwal-environments-form">
		<?php settings_fields( 'aouwal_environments_group' ); ?>
		<table class="form-table" role="presentation">
			<tr>
				<th scope="row"><?php esc_html_e( 'Enable environments', 'aouwal-static-site-export' ); ?></th>
				<td>
					<label class="aouwal-inline"><input type="checkbox" name="aouwal_environments[enabled]" value="1" <?php checked( $aouwal_environment_on ); ?> /> <?php esc_html_e( 'Use staging and production profiles', 'aouwal-static-site-export' ); ?></label>
				</td>
			</tr>
			<tr>
				<th scope="row"><?php esc_html_e( 'Active environment', 'aouwal-static-site-export' ); ?></th>
				<td>
					<select name="aouwal_environments[active]">
						<option value="production" <?php selected( $aouwal_active_environment, 'production' ); ?>><?php esc_html_e( 'Production', 'aouwal-static-site-export' ); ?></option>
						<option value="staging" <?php selected( $aouwal_active_environment, 'staging' ); ?>><?php esc_html_e( 'Staging', 'aouwal-static-site-export' ); ?></option>
					</select>
					<p class="description"><?php esc_html_e( 'The Settings fields for the public URL, crawl origin, network, auth and Static mode edit this environment. Switch to Production to edit production values.', 'aouwal-static-site-export' ); ?></p>
				</td>
			</tr>
			<tr>
				<th scope="row"><?php esc_html_e( 'Staging noindex', 'aouwal-static-site-export' ); ?></th>
				<td>
					<label class="aouwal-inline"><input type="checkbox" name="aouwal_environments[staging_noindex]" value="1" <?php checked( ! empty( $aouwal_environment['staging_noindex'] ) ); ?> /> <?php esc_html_e( 'Add a noindex meta tag to every staging page', 'aouwal-static-site-export' ); ?></label>
					<p class="description"><?php esc_html_e( 'The tag is removed when a build is promoted to production.', 'aouwal-static-site-export' ); ?></p>
				</td>
			</tr>
		</table>
		<?php submit_button( __( 'Save environments', 'aouwal-static-site-export' ), 'secondary', 'aouwal-environments-submit', false ); ?>
	</form>
</section>
<?php if ( $aouwal_environment_on ) : ?>
	<div class="notice notice-info inline aouwal-environment-notice">
		<p>
			<?php
			printf(
				/* translators: %s: active environment name. */
				esc_html__( 'Editing %s values. Exports, Static mode and deployment targets use this environment until you switch.', 'aouwal-static-site-export' ),
				esc_html( AOUWAL_Environment::label( $aouwal_active_environment ) )
			);
			?>
		</p>
	</div>
<?php endif; ?>
<?php if ( isset( $_GET['aouwal_purged'] ) ) : // phpcs:ignore WordPress.Security.NonceVerification.Recommended -- Read-only notice after an admin-post action that was nonce-checked. ?>
	<?php $aouwal_purged = sanitize_key( wp_unslash( $_GET['aouwal_purged'] ) ); // phpcs:ignore WordPress.Security.NonceVerification.Recommended -- Read-only notice after an admin-post action that was nonce-checked. ?>
	<div class="notice <?php echo '1' === $aouwal_purged ? 'notice-success' : 'notice-error'; ?> is-dismissible">
		<p><?php echo '1' === $aouwal_purged ? esc_html__( 'Static cache purged. A background rebuild was scheduled.', 'aouwal-static-site-export' ) : esc_html__( 'The static cache could not be purged. There may be no finished export, or the folder is not writable.', 'aouwal-static-site-export' ); ?></p>
	</div>
<?php endif; ?>
<form method="post" action="options.php" class="aouwal-settings">
	<?php settings_fields( 'aouwal_settings_group' ); ?>

	<h2><?php esc_html_e( 'Export mode', 'aouwal-static-site-export' ); ?></h2>
	<table class="form-table" role="presentation">
		<tr>
			<th scope="row"><?php esc_html_e( 'What to export', 'aouwal-static-site-export' ); ?></th>
			<td>
				<fieldset>
					<label class="aouwal-inline"><input type="radio" name="aouwal_settings[export_mode]" value="full" <?php checked( $aouwal['export_mode'], 'full' ); ?> /> <?php esc_html_e( 'Full export (every page and asset, every run)', 'aouwal-static-site-export' ); ?></label><br />
					<label class="aouwal-inline"><input type="radio" name="aouwal_settings[export_mode]" value="changed" <?php checked( $aouwal['export_mode'], 'changed' ); ?> /> <?php esc_html_e( 'Changed-only export (reuse the previous export, re-export what changed)', 'aouwal-static-site-export' ); ?></label>
				</fieldset>
				<p class="description"><?php esc_html_e( 'A changed-only export starts from the last export and re-exports edited posts, the archives that contain them, the homepage, and assets whose ETag or Last-Modified changed. It falls back to a full export automatically after a plugin or WordPress update, a theme change, a permalink change, or any setting that affects the output.', 'aouwal-static-site-export' ); ?></p>
			</td>
		</tr>
	</table>

	<h2><?php esc_html_e( 'Content', 'aouwal-static-site-export' ); ?></h2>
	<table class="form-table" role="presentation">
		<tr>
			<th scope="row"><?php esc_html_e( 'Post types', 'aouwal-static-site-export' ); ?></th>
			<td>
				<fieldset>
					<?php foreach ( $aouwal_post_types as $aouwal_pt ) : ?>
						<label class="aouwal-inline">
							<input type="checkbox" name="aouwal_settings[post_types][]" value="<?php echo esc_attr( $aouwal_pt->name ); ?>" <?php checked( in_array( $aouwal_pt->name, (array) $aouwal['post_types'], true ) ); ?> />
							<?php echo esc_html( $aouwal_pt->labels->name ); ?> <code><?php echo esc_html( $aouwal_pt->name ); ?></code>
						</label><br />
					<?php endforeach; ?>
				</fieldset>
			</td>
		</tr>
		<tr>
			<th scope="row"><?php esc_html_e( 'Archives', 'aouwal-static-site-export' ); ?></th>
			<td>
				<fieldset>
					<label class="aouwal-inline"><input type="checkbox" name="aouwal_settings[include_taxonomies]" value="1" <?php checked( $aouwal['include_taxonomies'] ); ?> /> <?php esc_html_e( 'Category / tag / taxonomy archives', 'aouwal-static-site-export' ); ?></label><br />
					<label class="aouwal-inline"><input type="checkbox" name="aouwal_settings[include_authors]" value="1" <?php checked( $aouwal['include_authors'] ); ?> /> <?php esc_html_e( 'Author archives', 'aouwal-static-site-export' ); ?></label><br />
					<label class="aouwal-inline"><input type="checkbox" name="aouwal_settings[include_dates]" value="1" <?php checked( $aouwal['include_dates'] ); ?> /> <?php esc_html_e( 'Date archives (year / month)', 'aouwal-static-site-export' ); ?></label><br />
					<label class="aouwal-inline"><input type="checkbox" name="aouwal_settings[include_feeds]" value="1" <?php checked( $aouwal['include_feeds'] ); ?> /> <?php esc_html_e( 'RSS feeds (feed/index.xml)', 'aouwal-static-site-export' ); ?></label><br />
					<label class="aouwal-inline"><input type="checkbox" name="aouwal_settings[include_attachments]" value="1" <?php checked( $aouwal['include_attachments'] ); ?> /> <?php esc_html_e( 'Attachment pages', 'aouwal-static-site-export' ); ?></label>
				</fieldset>
				<p class="description"><?php esc_html_e( 'Uncheck RSS feeds to remove feed/index.xml, the feed directory and every feed link from the export. Date archives and taxonomy/author archives are removed the same way when unchecked.', 'aouwal-static-site-export' ); ?></p>
			</td>
		</tr>
	</table>

	<h2><?php esc_html_e( 'Assets &amp; URLs', 'aouwal-static-site-export' ); ?></h2>
	<table class="form-table" role="presentation">
		<tr>
			<th scope="row"><?php esc_html_e( 'Asset handling', 'aouwal-static-site-export' ); ?></th>
			<td>
				<label class="aouwal-inline"><input type="checkbox" name="aouwal_settings[download_assets]" value="1" <?php checked( $aouwal['download_assets'] ); ?> /> <?php esc_html_e( 'Download &amp; localize all assets (CSS, JS, images, fonts)', 'aouwal-static-site-export' ); ?></label>
			</td>
		</tr>
		<tr>
			<th scope="row"><label for="aouwal_max_asset_mb"><?php esc_html_e( 'Maximum asset size', 'aouwal-static-site-export' ); ?></label></th>
			<td>
				<input type="number" min="1" max="1024" id="aouwal_max_asset_mb" name="aouwal_settings[max_asset_mb]" value="<?php echo esc_attr( $aouwal['max_asset_mb'] ); ?>" class="small-text" /> <?php esc_html_e( 'MB', 'aouwal-static-site-export' ); ?>
				<p class="description"><?php esc_html_e( 'Assets larger than this are skipped with an error in the log, so one large video or archive cannot run the export out of memory. Raise it if you need to export big media files.', 'aouwal-static-site-export' ); ?></p>
			</td>
		</tr>
		<tr>
			<th scope="row"><?php esc_html_e( 'URL style', 'aouwal-static-site-export' ); ?></th>
			<td>
				<fieldset>
					<label class="aouwal-inline"><input type="radio" name="aouwal_settings[url_style]" value="relative" <?php checked( $aouwal['url_style'], 'relative' ); ?> /> <?php esc_html_e( 'Relative (portable, works in a subdirectory)', 'aouwal-static-site-export' ); ?></label><br />
					<label class="aouwal-inline"><input type="radio" name="aouwal_settings[url_style]" value="root" <?php checked( $aouwal['url_style'], 'root' ); ?> /> <?php esc_html_e( 'Root-absolute (/, best for Cloudflare Pages root domain)', 'aouwal-static-site-export' ); ?></label>
				</fieldset>
			</td>
		</tr>
		<tr>
			<th scope="row"><label for="aouwal_public_url"><?php esc_html_e( 'Public site URL', 'aouwal-static-site-export' ); ?></label></th>
			<td>
				<input type="url" class="regular-text" id="aouwal_public_url" name="aouwal_settings[public_url]" value="<?php echo esc_attr( $aouwal['public_url'] ); ?>" placeholder="<?php echo esc_attr( untrailingslashit( home_url() ) ); ?>" />
				<p class="description"><?php esc_html_e( 'Where the static site will live (used for sitemap.xml). Leave blank to use the current site URL.', 'aouwal-static-site-export' ); ?></p>
			</td>
		</tr>
		<tr>
			<th scope="row"><label for="aouwal_additional_urls"><?php esc_html_e( 'Additional URLs', 'aouwal-static-site-export' ); ?></label></th>
			<td>
				<textarea class="large-text code" rows="3" id="aouwal_additional_urls" name="aouwal_settings[additional_urls]"><?php echo esc_textarea( $aouwal['additional_urls'] ); ?></textarea>
				<p class="description"><?php esc_html_e( 'One URL per line. These will be exported in addition to discovered content.', 'aouwal-static-site-export' ); ?></p>
			</td>
		</tr>
		<tr>
			<th scope="row"><label for="aouwal_exclude_urls"><?php esc_html_e( 'Exclude URLs', 'aouwal-static-site-export' ); ?></label></th>
			<td>
				<textarea class="large-text code" rows="3" id="aouwal_exclude_urls" name="aouwal_settings[exclude_urls]"><?php echo esc_textarea( $aouwal['exclude_urls'] ); ?></textarea>
				<p class="description"><?php esc_html_e( 'One pattern per line. Plain text matches a substring; wrap in slashes (/regex/) for a regular expression.', 'aouwal-static-site-export' ); ?></p>
				<?php if ( AOUWAL_WooCommerce::active() && ! AOUWAL_WooCommerce::applied() ) : ?>
					<p class="description"><a class="button button-secondary" href="<?php echo esc_url( wp_nonce_url( admin_url( 'admin-post.php?action=aouwal_woocommerce_preset' ), 'aouwal_woocommerce_preset' ) ); ?>"><?php esc_html_e( 'Apply recommended WooCommerce exclusions', 'aouwal-static-site-export' ); ?></a></p>
				<?php endif; ?>
			</td>
		</tr>
		<tr>
			<th scope="row"><label for="aouwal_url_rules"><?php esc_html_e( 'URL rules', 'aouwal-static-site-export' ); ?></label></th>
			<td>
				<?php
				$aouwal_jobs       = get_option( AOUWAL_Exporter::JOBS_OPTION, array() );
				$aouwal_last_job   = is_array( $aouwal_jobs ) && ! empty( $aouwal_jobs ) ? end( $aouwal_jobs ) : null;
				$aouwal_rule_stats = ( $aouwal_last_job && isset( $aouwal_last_job['discover']['rules'] ) && is_array( $aouwal_last_job['discover']['rules'] ) ) ? $aouwal_last_job['discover']['rules'] : array();
				$aouwal_rule_dupes = ( $aouwal_last_job && isset( $aouwal_last_job['discover']['duplicates'] ) ) ? (int) $aouwal_last_job['discover']['duplicates'] : 0;
				?>
				<textarea class="large-text code" rows="7" id="aouwal_url_rules" name="aouwal_settings[url_rules]" placeholder="exclude prefix /private/&#10;exclude query utm_*&#10;include exact /about/"><?php echo esc_textarea( $aouwal['url_rules'] ); ?></textarea>
				<p class="description">
					<?php esc_html_e( 'One rule per line. The first matching rule wins; a URL that matches no rule is exported. Format: include or exclude, then a type, then a value. The old Additional URLs and Exclude URLs lists are converted into rules on the first save.', 'aouwal-static-site-export' ); ?>
				</p>
				<details class="aouwal-rule-help">
					<summary><?php esc_html_e( 'Rule types and examples', 'aouwal-static-site-export' ); ?></summary>
					<ul>
						<li><code>exclude exact /about/</code> <?php esc_html_e( 'one path, with or without the trailing slash.', 'aouwal-static-site-export' ); ?></li>
						<li><code>exclude prefix /private/</code> <?php esc_html_e( 'every path under a folder.', 'aouwal-static-site-export' ); ?></li>
						<li><code>exclude glob /docs/draft-*</code> <?php esc_html_e( 'a path pattern; * and ? are supported.', 'aouwal-static-site-export' ); ?></li>
						<li><code>exclude regex #^/tag/#i</code> <?php esc_html_e( 'a full regular expression with delimiters.', 'aouwal-static-site-export' ); ?></li>
						<li><code>exclude query utm_*</code> <?php esc_html_e( 'a query key pattern, a bare key, or key=value.', 'aouwal-static-site-export' ); ?></li>
						<li><code>exclude ext .pdf</code> <?php esc_html_e( 'a file extension.', 'aouwal-static-site-export' ); ?></li>
						<li><code>exclude host cdn.example.com</code> <?php esc_html_e( 'a host, exact or with a leading *.', 'aouwal-static-site-export' ); ?></li>
						<li><code>include contains /kept/</code> <?php esc_html_e( 'a plain substring, for an exception under an excluded folder.', 'aouwal-static-site-export' ); ?></li>
					</ul>
				</details>

				<div class="aouwal-rule-test">
					<label for="aouwal_rule_test_url"><?php esc_html_e( 'Test rules', 'aouwal-static-site-export' ); ?></label>
					<div class="aouwal-rule-test-row">
						<input type="text" id="aouwal_rule_test_url" class="regular-text code" placeholder="<?php echo esc_attr( home_url( '/sample-page/' ) ); ?>" />
						<button type="button" class="button" id="aouwal_rule_test_button"><?php esc_html_e( 'Test URL', 'aouwal-static-site-export' ); ?></button>
					</div>
					<p class="description"><?php esc_html_e( 'Uses the rules currently in the box, including unsaved edits.', 'aouwal-static-site-export' ); ?></p>
					<div id="aouwal_rule_test_result" class="aouwal-rule-result" aria-live="polite"></div>
				</div>

				<?php if ( ! empty( $aouwal_rule_stats['evaluated'] ) ) : ?>
					<div class="aouwal-rule-summary">
						<p>
							<strong><?php esc_html_e( 'Last export', 'aouwal-static-site-export' ); ?></strong>
							<?php
							printf(
								/* translators: 1: included URLs, 2: excluded URLs, 3: duplicate URLs. */
								esc_html__( '%1$d included, %2$d excluded, %3$d duplicate(s).', 'aouwal-static-site-export' ),
								(int) $aouwal_rule_stats['included'],
								(int) $aouwal_rule_stats['excluded'],
								(int) $aouwal_rule_dupes
							);
							?>
						</p>
						<?php if ( ! empty( $aouwal_rule_stats['by_rule'] ) ) : ?>
							<ul>
								<?php foreach ( $aouwal_rule_stats['by_rule'] as $aouwal_rule_line => $aouwal_rule_count ) : ?>
									<li><code><?php echo esc_html( (string) $aouwal_rule_line ); ?></code> <?php echo esc_html( sprintf( /* translators: %d: number of URLs removed by a rule. */ _n( 'removed %d URL', 'removed %d URLs', (int) $aouwal_rule_count, 'aouwal-static-site-export' ), (int) $aouwal_rule_count ) ); ?></li>
								<?php endforeach; ?>
							</ul>
						<?php endif; ?>
					</div>
				<?php endif; ?>
			</td>
		</tr>
		<tr>
			<th scope="row"><?php esc_html_e( 'External assets', 'aouwal-static-site-export' ); ?></th>
			<td>
				<label class="aouwal-inline">
					<input type="checkbox" name="aouwal_settings[mirror_external_assets]" value="1" <?php checked( $aouwal['mirror_external_assets'] ); ?> />
					<?php esc_html_e( 'Mirror allowlisted external assets (Google Fonts, CDNs, Gravatars)', 'aouwal-static-site-export' ); ?>
				</label>
				<p class="description">
					<?php esc_html_e( 'Off by default. When on, CSS, JS, images and fonts from the hosts below are downloaded, rewritten to local files and their CSS @import and url() references are followed. Every request uses the same timeout, HTTP API, SSRF guard and maximum asset size as the rest of the export. A host outside the list is never fetched.', 'aouwal-static-site-export' ); ?>
				</p>
				<p>
					<label for="aouwal_external_asset_hosts"><strong><?php esc_html_e( 'Allowed hosts', 'aouwal-static-site-export' ); ?></strong></label><br />
					<textarea class="large-text code" rows="5" id="aouwal_external_asset_hosts" name="aouwal_settings[external_asset_hosts]" placeholder="<?php echo esc_attr( AOUWAL_External_Assets::defaults_text() ); ?>"><?php echo esc_textarea( $aouwal['external_asset_hosts'] ); ?></textarea>
				</p>
				<p class="description">
					<?php esc_html_e( 'One host per line. Leave blank to use the default list. Gravatar images are cached at export time, so a changed avatar appears after the next export; this is the privacy and cache-freshness trade-off of mirroring them. A failed download leaves a warning in the crawl health report with the asset host.', 'aouwal-static-site-export' ); ?>
				</p>
			</td>
		</tr>
	</table>

	<h2><?php esc_html_e( 'Paths', 'aouwal-static-site-export' ); ?></h2>
	<table class="form-table" role="presentation">
		<tr>
			<th scope="row"><?php esc_html_e( 'Rewrite uploads path', 'aouwal-static-site-export' ); ?></th>
			<td>
				<label class="aouwal-inline"><input type="checkbox" name="aouwal_settings[rewrite_uploads_path]" value="1" <?php checked( $aouwal['rewrite_uploads_path'] ); ?> /> <?php esc_html_e( 'Move /wp-content/uploads/ to a shorter folder in the export', 'aouwal-static-site-export' ); ?></label>
				<p class="description"><?php esc_html_e( 'Off by default: the export keeps the live /wp-content/uploads/ structure. When enabled, every reference and file is written under the folder below instead. This changes URLs only and does not remove other WordPress fingerprints. Old /wp-content/uploads/ links are redirected to the new folder when _redirects, .htaccess or the nginx rules are enabled.', 'aouwal-static-site-export' ); ?></p>
			</td>
		</tr>
		<tr>
			<th scope="row"><label for="aouwal_uploads_path"><?php esc_html_e( 'Uploads folder', 'aouwal-static-site-export' ); ?></label></th>
			<td>
				<input type="text" class="regular-text code" id="aouwal_uploads_path" name="aouwal_settings[uploads_path]" value="<?php echo esc_attr( $aouwal['uploads_path'] ); ?>" placeholder="uploads" />
				<p class="description"><?php esc_html_e( 'Target folder for uploaded media, relative to the export root (for example "uploads" or "media"). Letters, numbers, dashes, underscores and slashes only. Leave as "wp-content/uploads" to keep the original path.', 'aouwal-static-site-export' ); ?></p>
			</td>
		</tr>
	</table>

	<h2><?php esc_html_e( 'Network', 'aouwal-static-site-export' ); ?></h2>
	<table class="form-table" role="presentation">
		<tr>
			<th scope="row"><label for="aouwal_request_timeout"><?php esc_html_e( 'Request timeout', 'aouwal-static-site-export' ); ?></label></th>
			<td>
				<input type="number" min="1" max="120" step="1" id="aouwal_request_timeout" name="aouwal_settings[request_timeout]" value="<?php echo esc_attr( $aouwal['request_timeout'] ); ?>" class="small-text" />
				<?php esc_html_e( 'seconds', 'aouwal-static-site-export' ); ?>
				<p class="description"><?php esc_html_e( 'How long one request may take before it is abandoned. Raise it if slow pages or large files time out during export.', 'aouwal-static-site-export' ); ?></p>
			</td>
		</tr>
		<tr>
			<th scope="row"><label for="aouwal_request_delay"><?php esc_html_e( 'Delay between requests', 'aouwal-static-site-export' ); ?></label></th>
			<td>
				<input type="number" min="0" max="3000" step="50" id="aouwal_request_delay" name="aouwal_settings[request_delay]" value="<?php echo esc_attr( $aouwal['request_delay'] ); ?>" class="small-text" />
				<?php esc_html_e( 'milliseconds', 'aouwal-static-site-export' ); ?>
				<p class="description"><?php esc_html_e( 'Pause between two crawl requests. Use it on shared hosting or when the export triggers rate limiting. Zero means no pause.', 'aouwal-static-site-export' ); ?></p>
			</td>
		</tr>
		<tr>
			<th scope="row"><label for="aouwal_retry_count"><?php esc_html_e( 'Retries for transient failures', 'aouwal-static-site-export' ); ?></label></th>
			<td>
				<input type="number" min="0" max="5" step="1" id="aouwal_retry_count" name="aouwal_settings[retry_count]" value="<?php echo esc_attr( $aouwal['retry_count'] ); ?>" class="small-text" />
				<p class="description"><?php esc_html_e( 'How many times a request is retried after a timeout, an HTTP 429 or a server error (5xx). Backoff is short (0.25 s, 0.5 s, 1 s…), and permanent errors such as 404 or 401 are never retried. Zero disables retries.', 'aouwal-static-site-export' ); ?></p>
			</td>
		</tr>
		<tr>
			<th scope="row"><label for="aouwal_batch_size"><?php esc_html_e( 'Batch size (concurrency)', 'aouwal-static-site-export' ); ?></label></th>
			<td>
				<input type="number" min="1" max="50" id="aouwal_batch_size" name="aouwal_settings[batch_size]" value="<?php echo esc_attr( $aouwal['batch_size'] ); ?>" class="small-text" />
				<p class="description"><?php esc_html_e( 'URLs processed per request during the crawl. Discovery and ZIP packaging are separate and chunked automatically, so this is not a per-site limit. Lower it if your server limits PHP execution time or the origin rate-limits the export.', 'aouwal-static-site-export' ); ?></p>
			</td>
		</tr>
		<tr>
			<th scope="row"><label for="aouwal_crawl_origin"><?php esc_html_e( 'Custom crawl origin', 'aouwal-static-site-export' ); ?></label></th>
			<td>
				<input type="url" id="aouwal_crawl_origin" name="aouwal_settings[crawl_origin]" value="<?php echo esc_attr( $aouwal['crawl_origin'] ); ?>" class="regular-text code" placeholder="http://wordpress:8080" />
				<p class="description"><?php esc_html_e( 'Optional. Send crawl requests to this URL instead of the site URL, for example an internal container name or a reverse-proxied host. Links in the export still use the site URL. The host is trusted like the site host, but link-local and cloud metadata addresses are refused.', 'aouwal-static-site-export' ); ?></p>
			</td>
		</tr>
		<tr>
			<th scope="row"><label for="aouwal_tls_mode"><?php esc_html_e( 'TLS verification', 'aouwal-static-site-export' ); ?></label></th>
			<td>
				<select id="aouwal_tls_mode" name="aouwal_settings[tls_mode]">
					<option value="auto" <?php selected( $aouwal['tls_mode'], 'auto' ); ?>><?php esc_html_e( 'Verify, except on local hosts (default)', 'aouwal-static-site-export' ); ?></option>
					<option value="strict" <?php selected( $aouwal['tls_mode'], 'strict' ); ?>><?php esc_html_e( 'Always verify certificates', 'aouwal-static-site-export' ); ?></option>
					<option value="ca" <?php selected( $aouwal['tls_mode'], 'ca' ); ?>><?php esc_html_e( 'Verify against a custom CA bundle', 'aouwal-static-site-export' ); ?></option>
				</select>
			</td>
		</tr>
		<tr>
			<th scope="row"><label for="aouwal_tls_ca_file"><?php esc_html_e( 'CA bundle path', 'aouwal-static-site-export' ); ?></label></th>
			<td>
				<input type="text" id="aouwal_tls_ca_file" name="aouwal_settings[tls_ca_file]" value="<?php echo esc_attr( $aouwal['tls_ca_file'] ); ?>" class="regular-text code" placeholder="/var/www/certs/root-ca.pem" />
				<p class="description"><?php esc_html_e( 'Absolute path on the server to a PEM bundle with one or more CA certificates. Only used when "Verify against a custom CA bundle" is selected; an unreadable path falls back to the system bundle.', 'aouwal-static-site-export' ); ?></p>
			</td>
		</tr>
		<tr>
			<th scope="row"><?php esc_html_e( 'HTTP Basic Auth', 'aouwal-static-site-export' ); ?></th>
			<td>
				<p>
					<label for="aouwal_auth_user"><?php esc_html_e( 'Username', 'aouwal-static-site-export' ); ?></label><br />
					<input type="text" id="aouwal_auth_user" name="aouwal_settings[auth_user]" value="<?php echo esc_attr( $aouwal['auth_user'] ); ?>" class="regular-text" autocomplete="off" />
				</p>
				<p>
					<label for="aouwal_auth_pass"><?php esc_html_e( 'Password', 'aouwal-static-site-export' ); ?></label><br />
					<input type="password" id="aouwal_auth_pass" name="aouwal_settings[auth_pass]" value="" class="regular-text" autocomplete="new-password" placeholder="<?php echo AOUWAL_Network::has_password() ? esc_attr__( 'Saved', 'aouwal-static-site-export' ) : ''; ?>" />
				</p>
				<p class="description"><?php esc_html_e( 'Sent only to this site\'s own hosts, never to external asset hosts or after a redirect to another domain. The password is stored encrypted and never shown again; leave it blank to keep the saved one.', 'aouwal-static-site-export' ); ?></p>
				<?php if ( AOUWAL_Network::has_credentials() ) : ?>
					<p>
						<label class="aouwal-inline"><input type="checkbox" name="aouwal_settings[auth_clear]" value="1" /> <?php esc_html_e( 'Remove stored credentials', 'aouwal-static-site-export' ); ?></label>
					</p>
				<?php endif; ?>
				<p class="description"><?php esc_html_e( 'Basic Auth only. Cookie-based protection and WordPress "site password" plugins are not supported.', 'aouwal-static-site-export' ); ?></p>
			</td>
		</tr>
	</table>

	<h2><?php esc_html_e( 'Performance', 'aouwal-static-site-export' ); ?></h2>
	<table class="form-table" role="presentation">
		<tr>
			<th scope="row"><?php esc_html_e( 'HTML minification', 'aouwal-static-site-export' ); ?></th>
			<td>
				<label class="aouwal-inline"><input type="checkbox" name="aouwal_settings[minify_html]" value="1" <?php checked( $aouwal['minify_html'] ); ?> /> <?php esc_html_e( 'Minify HTML output', 'aouwal-static-site-export' ); ?></label>
				<p class="description"><?php esc_html_e( 'Removes whitespace between tags and normal HTML comments. Text spacing, conditional comments, the credit comment and the contents of pre, textarea, script and style are left byte-identical.', 'aouwal-static-site-export' ); ?></p>
			</td>
		</tr>
		<tr>
			<th scope="row"><?php esc_html_e( 'Pre-compressed files', 'aouwal-static-site-export' ); ?></th>
			<td>
				<?php $aouwal_gzip = AOUWAL_Writer::gzip_available(); ?>
				<label class="aouwal-inline"><input type="checkbox" name="aouwal_settings[gzip_static]" value="1" <?php checked( $aouwal['gzip_static'] ); ?> <?php disabled( ! $aouwal_gzip ); ?> /> <?php esc_html_e( 'Write .gz copies of HTML, CSS, JS, JSON, SVG and XML files', 'aouwal-static-site-export' ); ?></label>
				<?php if ( $aouwal_gzip ) : ?>
					<p class="description"><?php esc_html_e( 'Adds file.ext.gz next to the original for nginx gzip_static. Cloudflare Pages and Netlify compress on the fly and may ignore these files; GitHub Pages does too. The ZIP includes them.', 'aouwal-static-site-export' ); ?></p>
				<?php else : ?>
					<p class="description"><?php esc_html_e( 'Unavailable: this server has no PHP zlib extension, so .gz files cannot be written.', 'aouwal-static-site-export' ); ?></p>
				<?php endif; ?>
			</td>
		</tr>
	</table>

	<h2><?php esc_html_e( 'Cleanup &amp; output', 'aouwal-static-site-export' ); ?></h2>
	<table class="form-table" role="presentation">
		<tr>
			<th scope="row"><?php esc_html_e( 'Remove dynamic features', 'aouwal-static-site-export' ); ?></th>
			<td>
				<label class="aouwal-inline"><input type="checkbox" name="aouwal_settings[strip_comments]" value="1" <?php checked( $aouwal['strip_comments'] ); ?> /> <?php esc_html_e( 'Remove comment forms and comment sections', 'aouwal-static-site-export' ); ?></label><br />
				<label class="aouwal-inline"><input type="checkbox" name="aouwal_settings[strip_search]" value="1" <?php checked( $aouwal['strip_search'] ); ?> /> <?php esc_html_e( 'Remove search forms', 'aouwal-static-site-export' ); ?></label>
				<p class="description"><?php esc_html_e( 'Server-side search and comments cannot work on a static host, so they are removed.', 'aouwal-static-site-export' ); ?></p>
			</td>
		</tr>
		<tr>
			<th scope="row"><?php esc_html_e( 'Image optimization', 'aouwal-static-site-export' ); ?></th>
			<td>
				<label for="aouwal_image_optimization"><?php esc_html_e( 'Mode', 'aouwal-static-site-export' ); ?></label>
				<select id="aouwal_image_optimization" name="aouwal_settings[image_optimization]">
					<option value="off" <?php selected( $aouwal['image_optimization'], 'off' ); ?>><?php esc_html_e( 'Off (original files, byte-identical)', 'aouwal-static-site-export' ); ?></option>
					<option value="compress" <?php selected( $aouwal['image_optimization'], 'compress' ); ?>><?php esc_html_e( 'Compress JPEG and PNG in place', 'aouwal-static-site-export' ); ?></option>
					<option value="webp" <?php selected( $aouwal['image_optimization'], 'webp' ); ?>><?php esc_html_e( 'Write WebP siblings and rewrite img, srcset and picture', 'aouwal-static-site-export' ); ?></option>
				</select>
				<p>
					<label><?php esc_html_e( 'Quality', 'aouwal-static-site-export' ); ?> <input type="number" min="30" max="100" class="small-text" name="aouwal_settings[image_quality]" value="<?php echo esc_attr( (int) $aouwal['image_quality'] ); ?>" /></label>
					<label><?php esc_html_e( 'Largest file (MB)', 'aouwal-static-site-export' ); ?> <input type="number" min="1" max="100" class="small-text" name="aouwal_settings[image_max_mb]" value="<?php echo esc_attr( (int) $aouwal['image_max_mb'] ); ?>" /></label>
					<label><?php esc_html_e( 'Time budget per request (seconds)', 'aouwal-static-site-export' ); ?> <input type="number" min="5" max="120" class="small-text" name="aouwal_settings[image_budget]" value="<?php echo esc_attr( (int) $aouwal['image_budget'] ); ?>" /></label>
				</p>
				<p class="description">
					<?php esc_html_e( 'Off by default. Uses the WordPress image editor, so GD or Imagick, WebP support and quality handling come from the server. Compression keeps the file name and format. WebP writes a sibling file and rewrites img, srcset and picture sources; the original stays in the ZIP as a fallback for CSS and older browsers. SVG, GIF, PDF, video and already-WebP files are skipped. CSS url() images are not converted in this version. If the editor, WebP support or the time or memory budget stops a file, the original is kept and the export report lists the reason.', 'aouwal-static-site-export' ); ?>
				</p>
			</td>
		</tr>
		<tr>
			<th scope="row"><?php esc_html_e( 'Search', 'aouwal-static-site-export' ); ?></th>
			<td>
				<?php $aouwal_search_engine = AOUWAL_Settings::search_engine(); ?>
				<fieldset class="aouwal-search-engine" data-aouwal-search-engine>
					<label class="aouwal-inline"><input type="radio" name="aouwal_settings[search_engine]" value="none" <?php checked( $aouwal_search_engine, 'none' ); ?> /> <?php esc_html_e( 'No search box (remove search forms)', 'aouwal-static-site-export' ); ?></label><br />
					<label class="aouwal-inline"><input type="radio" name="aouwal_settings[search_engine]" value="builtin" <?php checked( $aouwal_search_engine, 'builtin' ); ?> /> <?php esc_html_e( 'Built-in JSON index (no dependencies)', 'aouwal-static-site-export' ); ?></label><br />
					<label class="aouwal-inline"><input type="radio" name="aouwal_settings[search_engine]" value="fuse" <?php checked( $aouwal_search_engine, 'fuse' ); ?> /> <?php esc_html_e( 'Fuse.js (fuzzy search, runtime bundled in the ZIP)', 'aouwal-static-site-export' ); ?></label><br />
					<label class="aouwal-inline"><input type="radio" name="aouwal_settings[search_engine]" value="pagefind" <?php checked( $aouwal_search_engine, 'pagefind' ); ?> /> <?php esc_html_e( 'Pagefind (separate binary, smaller index)', 'aouwal-static-site-export' ); ?></label>
				</fieldset>

				<div class="aouwal-search-engine-options" data-search-engine="builtin">
					<p>
						<label><?php esc_html_e( 'Index size limit (MB)', 'aouwal-static-site-export' ); ?> <input type="number" min="1" max="50" class="small-text" name="aouwal_settings[search_index_max_mb]" value="<?php echo esc_attr( (int) $aouwal['search_index_max_mb'] ); ?>" /></label>
					</p>
					<p class="description">
						<?php esc_html_e( 'Writes search-index.json from the exported pages only, so URL rules, excluded post types and unpublished content stay out. A dependency-free script and stylesheet are added to the ZIP and injected into the pages; everything works offline with no external requests. When the index reaches the size limit, the export finishes with the first pages indexed and a log note instead of failing.', 'aouwal-static-site-export' ); ?>
					</p>
				</div>

				<div class="aouwal-search-engine-options" data-search-engine="fuse">
					<p>
						<label><?php esc_html_e( 'Index size limit (MB)', 'aouwal-static-site-export' ); ?> <input type="number" min="1" max="50" class="small-text" name="aouwal_settings[search_index_max_mb]" value="<?php echo esc_attr( (int) $aouwal['search_index_max_mb'] ); ?>" /></label>
					</p>
					<p class="description">
						<?php esc_html_e( 'Writes search-index.json with URL, title, excerpt, headings, text and language for each exported page, then bundles a pinned Fuse.js runtime and a small search UI inside the ZIP. Nothing is loaded from a CDN and no external request is made. The same size limit applies: when the index reaches it, the export finishes with the first pages indexed and a log note instead of failing. Fuse.js and Pagefind cannot be active at the same time.', 'aouwal-static-site-export' ); ?>
					</p>
				</div>

				<div class="aouwal-search-engine-options" data-search-engine="pagefind">
					<p>
						<label><?php esc_html_e( 'Pagefind binary', 'aouwal-static-site-export' ); ?> <input type="text" class="regular-text code" name="aouwal_settings[pagefind_binary]" value="<?php echo esc_attr( $aouwal['pagefind_binary'] ); ?>" placeholder="pagefind" /></label>
						<label><?php esc_html_e( 'Time limit (seconds)', 'aouwal-static-site-export' ); ?> <input type="number" min="10" max="600" class="small-text" name="aouwal_settings[pagefind_max_seconds]" value="<?php echo esc_attr( AOUWAL_Pagefind::time_limit() ); ?>" /></label>
					</p>
					<?php if ( AOUWAL_Pagefind::available() ) : ?>
						<p class="aouwal-pagefind-state is-ok"><?php esc_html_e( 'Pagefind binary found. It runs after the crawl and writes pagefind/ into the export.', 'aouwal-static-site-export' ); ?></p>
					<?php else : ?>
						<p class="aouwal-pagefind-state is-warning"><?php esc_html_e( 'Pagefind binary not found. Install it on the server (npm install -g pagefind) or enter an absolute path. The export still finishes and the log explains what is missing.', 'aouwal-static-site-export' ); ?></p>
					<?php endif; ?>
					<p class="description">
						<?php esc_html_e( 'Pagefind is a separate binary and is not bundled with this plugin. The plugin runs it against the finished export, indexes only exported HTML pages, and writes a self-contained bundle that works without PHP or an external request. The search UI is injected into every page. With Pagefind on, the built-in JSON index is not written.', 'aouwal-static-site-export' ); ?>
					</p>
				</div>
			</td>
		</tr>
		<tr>
			<th scope="row"><?php esc_html_e( 'API &amp; discovery links', 'aouwal-static-site-export' ); ?></th>
			<td>
				<label class="aouwal-inline"><input type="checkbox" name="aouwal_settings[strip_wp_links]" value="1" <?php checked( $aouwal['strip_wp_links'] ); ?> /> <?php esc_html_e( 'Remove WordPress API and discovery links', 'aouwal-static-site-export' ); ?></label>
				<p class="description"><?php esc_html_e( 'Removes wp-json/REST, oEmbed, EditURI, wlwmanifest, pingback and shortlink link tags from the export, and the matching Link and X-Pingback response headers from Static mode. Canonical, hreflang, prev/next, author and feed links are kept. On by default.', 'aouwal-static-site-export' ); ?></p>
			</td>
		</tr>
		<tr>
			<th scope="row"><?php esc_html_e( 'Generated files', 'aouwal-static-site-export' ); ?></th>
			<td>
				<label class="aouwal-inline"><input type="checkbox" name="aouwal_settings[generate_sitemap]" value="1" <?php checked( $aouwal['generate_sitemap'] ); ?> /> <?php esc_html_e( 'sitemap.xml', 'aouwal-static-site-export' ); ?></label><br />
				<label class="aouwal-inline"><input type="checkbox" name="aouwal_settings[generate_robots]" value="1" <?php checked( $aouwal['generate_robots'] ); ?> /> <?php esc_html_e( 'robots.txt', 'aouwal-static-site-export' ); ?></label><br />
				<label class="aouwal-inline"><input type="checkbox" name="aouwal_settings[generate_llms]" value="1" <?php checked( $aouwal['generate_llms'] ); ?> /> <?php esc_html_e( 'llms.txt (AI crawler index)', 'aouwal-static-site-export' ); ?></label><br />
				<label class="aouwal-inline"><input type="checkbox" name="aouwal_settings[preserve_redirects]" value="1" <?php checked( $aouwal['preserve_redirects'] ); ?> /> <?php esc_html_e( 'Cloudflare Pages _redirects file', 'aouwal-static-site-export' ); ?></label><br />
				<label class="aouwal-inline"><input type="checkbox" name="aouwal_settings[disable_builtin_redirects]" value="1" <?php checked( $aouwal['disable_builtin_redirects'] ); ?> /> <?php esc_html_e( 'Disable built-in redirects', 'aouwal-static-site-export' ); ?></label><br />
				<label class="aouwal-inline"><input type="checkbox" name="aouwal_settings[import_redirection]" value="1" <?php checked( $aouwal['import_redirection'] ); ?> <?php disabled( ! AOUWAL_Redirects::available() ); ?> /> <?php esc_html_e( 'Import redirects from Redirection', 'aouwal-static-site-export' ); ?></label><br />
				<label class="aouwal-inline"><input type="checkbox" name="aouwal_settings[import_old_slugs]" value="1" <?php checked( $aouwal['import_old_slugs'] ); ?> /> <?php esc_html_e( 'Import old slugs from post meta as 301s', 'aouwal-static-site-export' ); ?></label><br />
				<label class="aouwal-inline"><input type="checkbox" name="aouwal_settings[generate_headers]" value="1" <?php checked( $aouwal['generate_headers'] ); ?> /> <?php esc_html_e( 'Cloudflare Pages _headers file', 'aouwal-static-site-export' ); ?></label><br />
				<label class="aouwal-inline"><input type="checkbox" name="aouwal_settings[generate_htaccess]" value="1" <?php checked( $aouwal['generate_htaccess'] ); ?> /> <?php esc_html_e( 'Apache .htaccess file (static hosting)', 'aouwal-static-site-export' ); ?></label>
				<p class="description"><?php esc_html_e( 'llms.txt is a Markdown index of exported pages and posts for AI crawlers. sitemap.xml and robots.txt are for search engines. The .htaccess file is written into the ZIP only when the box is ticked; nginx ignores it, so use the server rules on the Deploy tab instead. Redirection imports enabled rules from that plugin into _redirects, .htaccess and the nginx snippet; regex and wildcard rules are skipped.', 'aouwal-static-site-export' ); ?></p>
				<?php if ( AOUWAL_Redirects::available() ) : ?>
					<?php $aouwal_redir_summary = AOUWAL_Redirects::summary(); ?>
					<p class="description aouwal-redirection-summary">
						<?php
						printf(
							/* translators: %d: number of enabled redirect rules ready to import. */
							esc_html( _n( '%d enabled rule is ready to import.', '%d enabled rules are ready to import.', (int) $aouwal_redir_summary['imported'], 'aouwal-static-site-export' ) ),
							esc_html( number_format_i18n( (int) $aouwal_redir_summary['imported'] ) )
						);

						if ( $aouwal_redir_summary['skipped_total'] > 0 ) {
							echo ' ';
							printf(
								/* translators: %d: number of enabled rules that cannot become a static redirect. */
								esc_html( _n( '%d rule will be skipped because its action or pattern cannot be a static redirect.', '%d rules will be skipped because their action or pattern cannot be a static redirect.', (int) $aouwal_redir_summary['skipped_total'], 'aouwal-static-site-export' ) ),
								esc_html( number_format_i18n( (int) $aouwal_redir_summary['skipped_total'] ) )
							);
						}
						?>
					</p>
				<?php else : ?>
					<p class="description aouwal-redirection-summary"><?php esc_html_e( 'Redirection is not active, so nothing is imported. The setting is kept and resumes when Redirection is active again.', 'aouwal-static-site-export' ); ?></p>
				<?php endif; ?>
			</td>
		</tr>
		<tr>
			<th scope="row"><label for="aouwal_custom_redirects"><?php esc_html_e( 'Custom redirects', 'aouwal-static-site-export' ); ?></label></th>
			<td>
				<textarea id="aouwal_custom_redirects" name="aouwal_settings[custom_redirects]" rows="6" class="large-text code" placeholder="/old-page/ /new-page/ 301&#10;/old-blog/* /blog/:splat 301"><?php echo esc_textarea( $aouwal['custom_redirects'] ); ?></textarea>
				<p class="description"><?php esc_html_e( 'One rule per line: source destination [status]. The status defaults to 301 and accepts 301, 302, 303, 307 and 308. Lines starting with # are comments. Wildcards (* and :splat) work on Cloudflare Pages and Netlify; .htaccess and nginx convert them. Rules are written after the built-in redirects, and duplicate sources are skipped.', 'aouwal-static-site-export' ); ?></p>
			</td>
		</tr>
		<tr>
			<th scope="row"><label for="aouwal_comments_provider"><?php esc_html_e( 'Comments embed', 'aouwal-static-site-export' ); ?></label></th>
			<td>
				<div class="aouwal-comments-embed">
					<p class="aouwal-comments-provider-row">
						<label for="aouwal_comments_provider"><?php esc_html_e( 'Provider', 'aouwal-static-site-export' ); ?></label>
						<select id="aouwal_comments_provider" name="aouwal_settings[comments_provider]" data-aouwal-comments-provider>
							<?php
							$aouwal_comment_providers = array(
								'none'       => __( 'None (comments stay removed)', 'aouwal-static-site-export' ),
								'disqus'     => 'Disqus',
								'giscus'     => 'Giscus',
								'utterances' => 'utterances',
								'isso'       => 'Isso',
								'custom'     => __( 'Custom embed code', 'aouwal-static-site-export' ),
							);
							foreach ( $aouwal_comment_providers as $aouwal_comment_key => $aouwal_comment_label ) :
								?>
								<option value="<?php echo esc_attr( $aouwal_comment_key ); ?>" <?php selected( $aouwal['comments_provider'], $aouwal_comment_key ); ?>><?php echo esc_html( $aouwal_comment_label ); ?></option>
							<?php endforeach; ?>
						</select>
					</p>
					<p class="aouwal-comments-options">
						<label class="aouwal-inline"><input type="checkbox" name="aouwal_settings[comments_on_pages]" value="1" <?php checked( $aouwal['comments_on_pages'] ); ?> /> <?php esc_html_e( 'Show on pages too', 'aouwal-static-site-export' ); ?></label>
						<label class="aouwal-inline"><input type="checkbox" name="aouwal_settings[comments_lazy]" value="1" <?php checked( $aouwal['comments_lazy'] ); ?> /> <?php esc_html_e( 'Lazy-load near the viewport', 'aouwal-static-site-export' ); ?></label>
					</p>

					<div class="aouwal-comments-provider" data-provider="disqus">
						<p><label><?php esc_html_e( 'Disqus shortname', 'aouwal-static-site-export' ); ?> <input type="text" name="aouwal_settings[comments_shortname]" value="<?php echo esc_attr( $aouwal['comments_shortname'] ); ?>" class="regular-text" /></label></p>
						<p class="description"><?php esc_html_e( 'The shortname is the site name in your Disqus admin, not the full URL.', 'aouwal-static-site-export' ); ?></p>
					</div>

					<div class="aouwal-comments-provider" data-provider="giscus">
						<div class="aouwal-comments-grid">
							<label><?php esc_html_e( 'Repository', 'aouwal-static-site-export' ); ?> <input type="text" name="aouwal_settings[comments_repo]" value="<?php echo esc_attr( $aouwal['comments_repo'] ); ?>" placeholder="owner/repo" /></label>
							<label><?php esc_html_e( 'Repository ID', 'aouwal-static-site-export' ); ?> <input type="text" name="aouwal_settings[comments_repo_id]" value="<?php echo esc_attr( $aouwal['comments_repo_id'] ); ?>" /></label>
							<label><?php esc_html_e( 'Category', 'aouwal-static-site-export' ); ?> <input type="text" name="aouwal_settings[comments_category]" value="<?php echo esc_attr( $aouwal['comments_category'] ); ?>" /></label>
							<label><?php esc_html_e( 'Category ID', 'aouwal-static-site-export' ); ?> <input type="text" name="aouwal_settings[comments_category_id]" value="<?php echo esc_attr( $aouwal['comments_category_id'] ); ?>" /></label>
							<label><?php esc_html_e( 'Mapping', 'aouwal-static-site-export' ); ?>
								<select name="aouwal_settings[comments_mapping]">
									<?php foreach ( array( 'pathname', 'url', 'title', 'og:title' ) as $aouwal_comment_mapping ) : ?>
										<option value="<?php echo esc_attr( $aouwal_comment_mapping ); ?>" <?php selected( $aouwal['comments_mapping'], $aouwal_comment_mapping ); ?>><?php echo esc_html( $aouwal_comment_mapping ); ?></option>
									<?php endforeach; ?>
								</select>
							</label>
							<label><?php esc_html_e( 'Theme', 'aouwal-static-site-export' ); ?> <input type="text" name="aouwal_settings[comments_theme]" value="<?php echo esc_attr( $aouwal['comments_theme'] ); ?>" placeholder="preferred_color_scheme" /></label>
						</div>
						<p class="description"><?php esc_html_e( 'Giscus needs the repository ID and category ID from giscus.app. The repository must be public with Discussions enabled.', 'aouwal-static-site-export' ); ?></p>
					</div>

					<div class="aouwal-comments-provider" data-provider="utterances">
						<div class="aouwal-comments-grid">
							<label><?php esc_html_e( 'Repository', 'aouwal-static-site-export' ); ?> <input type="text" name="aouwal_settings[comments_repo]" value="<?php echo esc_attr( $aouwal['comments_repo'] ); ?>" placeholder="owner/repo" /></label>
							<label><?php esc_html_e( 'Issue term', 'aouwal-static-site-export' ); ?>
								<select name="aouwal_settings[comments_issue_term]">
									<?php foreach ( array( 'pathname', 'url', 'title', 'og:title' ) as $aouwal_comment_term ) : ?>
										<option value="<?php echo esc_attr( $aouwal_comment_term ); ?>" <?php selected( $aouwal['comments_issue_term'], $aouwal_comment_term ); ?>><?php echo esc_html( $aouwal_comment_term ); ?></option>
									<?php endforeach; ?>
								</select>
							</label>
							<label><?php esc_html_e( 'Theme', 'aouwal-static-site-export' ); ?> <input type="text" name="aouwal_settings[comments_theme]" value="<?php echo esc_attr( $aouwal['comments_theme'] ); ?>" placeholder="preferred_color_scheme" /></label>
						</div>
						<p class="description"><?php esc_html_e( 'utterances stores comments as GitHub issues in a public repository with the utterances app installed.', 'aouwal-static-site-export' ); ?></p>
					</div>

					<div class="aouwal-comments-provider" data-provider="isso">
						<p><label><?php esc_html_e( 'Isso URL', 'aouwal-static-site-export' ); ?> <input type="url" name="aouwal_settings[comments_isso_url]" value="<?php echo esc_attr( $aouwal['comments_isso_url'] ); ?>" class="regular-text" placeholder="https://comments.example.com" /></label></p>
						<p class="description"><?php esc_html_e( 'The public URL of your Isso installation, without a trailing slash.', 'aouwal-static-site-export' ); ?></p>
					</div>

					<div class="aouwal-comments-provider" data-provider="custom">
						<p>
							<label for="aouwal_comments_custom"><?php esc_html_e( 'Custom embed code', 'aouwal-static-site-export' ); ?></label><br />
							<textarea id="aouwal_comments_custom" name="aouwal_settings[comments_custom]" rows="5" class="large-text code" placeholder="&lt;script src=&quot;https://comments.example.com/embed.js&quot; async&gt;&lt;/script&gt;"><?php echo esc_textarea( $aouwal['comments_custom'] ); ?></textarea>
						</p>
						<p class="description"><?php esc_html_e( 'Paste the provider snippet exactly as supplied. It is stored as entered and runs only on exported pages.', 'aouwal-static-site-export' ); ?></p>
					</div>

					<p class="description aouwal-comments-note"><?php esc_html_e( 'Native WordPress comments are still removed. A configured provider replaces them on posts, and on pages when the box is ticked. The provider is a third-party request, so a strict Content Security Policy must allow its domain. Nothing is requested when the provider is None or incomplete.', 'aouwal-static-site-export' ); ?></p>
				</div>
			</td>
		</tr>
		<tr>
			<th scope="row"><label for="aouwal_custom_headers"><?php esc_html_e( 'Custom _headers', 'aouwal-static-site-export' ); ?></label></th>
			<td>
				<textarea id="aouwal_custom_headers" name="aouwal_settings[custom_headers]" rows="6" class="large-text code" placeholder="/*&#10;  X-Content-Type-Options: nosniff&#10;  Referrer-Policy: strict-origin-when-cross-origin"><?php echo esc_textarea( $aouwal['custom_headers'] ); ?></textarea>
				<p class="description"><?php esc_html_e( 'Optional _headers syntax. Put a path on its own line, then indented "Name: value" lines. These rules are written before the default cache rules, so a matching path can override them. Leave blank to use only the defaults.', 'aouwal-static-site-export' ); ?></p>
			</td>
		</tr>
		<tr>
			<th scope="row"><?php esc_html_e( '404 page', 'aouwal-static-site-export' ); ?></th>
			<td>
				<fieldset>
					<label class="aouwal-inline"><input type="radio" name="aouwal_settings[page_404]" value="theme" <?php checked( $aouwal['page_404'], 'theme' ); ?> /> <?php esc_html_e( 'Theme template (uses the active theme 404 page)', 'aouwal-static-site-export' ); ?></label><br />
					<label class="aouwal-inline"><input type="radio" name="aouwal_settings[page_404]" value="builtin" <?php checked( $aouwal['page_404'], 'builtin' ); ?> /> <?php esc_html_e( 'Built-in page (same clean page on every theme)', 'aouwal-static-site-export' ); ?></label>
				</fieldset>
				<p class="description"><?php esc_html_e( 'The built-in page has a clear message, a link home and no search box or archive widgets. It works at any URL depth. Both modes add a noindex robots tag and a base URL so relative CSS keeps working on /2026/11/ and similar paths.', 'aouwal-static-site-export' ); ?></p>
			</td>
		</tr>
		<tr>
			<th scope="row"><?php esc_html_e( 'Attribution', 'aouwal-static-site-export' ); ?></th>
			<td>
				<label class="aouwal-inline"><input type="checkbox" name="aouwal_settings[show_credit]" value="1" <?php checked( $aouwal['show_credit'] ); ?> /> <?php esc_html_e( 'Include an invisible author credit comment in exported files', 'aouwal-static-site-export' ); ?></label>
				<p class="description"><?php esc_html_e( 'Optional and off by default. Adds a source-code-only credit for Aouwal Static Site Export – Static Site Generator. It never appears in the browser.', 'aouwal-static-site-export' ); ?></p>
			</td>
		</tr>
	</table>

	<h2><?php esc_html_e( 'Automatic exports', 'aouwal-static-site-export' ); ?></h2>
	<table class="form-table" role="presentation">
		<tr>
			<th scope="row"><label for="aouwal_schedule_mode"><?php esc_html_e( 'Schedule', 'aouwal-static-site-export' ); ?></label></th>
			<td>
				<select id="aouwal_schedule_mode" name="aouwal_settings[schedule_mode]">
					<option value="off" <?php selected( $aouwal['schedule_mode'], 'off' ); ?>><?php esc_html_e( 'Off (default)', 'aouwal-static-site-export' ); ?></option>
					<option value="publish" <?php selected( $aouwal['schedule_mode'], 'publish' ); ?>><?php esc_html_e( 'After a post is published, updated or deleted', 'aouwal-static-site-export' ); ?></option>
					<option value="hourly" <?php selected( $aouwal['schedule_mode'], 'hourly' ); ?>><?php esc_html_e( 'Hourly', 'aouwal-static-site-export' ); ?></option>
					<option value="twicedaily" <?php selected( $aouwal['schedule_mode'], 'twicedaily' ); ?>><?php esc_html_e( 'Twice daily', 'aouwal-static-site-export' ); ?></option>
					<option value="daily" <?php selected( $aouwal['schedule_mode'], 'daily' ); ?>><?php esc_html_e( 'Daily', 'aouwal-static-site-export' ); ?></option>
					<option value="custom" <?php selected( $aouwal['schedule_mode'], 'custom' ); ?>><?php esc_html_e( 'Custom interval', 'aouwal-static-site-export' ); ?></option>
				</select>
				<p>
					<label for="aouwal_schedule_interval"><?php esc_html_e( 'Every', 'aouwal-static-site-export' ); ?></label>
					<input type="number" min="1" max="168" step="1" id="aouwal_schedule_interval" name="aouwal_settings[schedule_interval]" value="<?php echo esc_attr( $aouwal['schedule_interval'] ); ?>" class="small-text" />
					<?php esc_html_e( 'hours (used by Custom interval)', 'aouwal-static-site-export' ); ?>
				</p>
				<p class="description"><?php esc_html_e( 'Publish mode waits a couple of minutes after the last change and then runs one export, so a burst of edits produces a single build. Time-based modes use WP-Cron and the first run starts about five minutes after you save. Custom interval accepts 1 to 168 hours. Only one export runs at a time: a locked or paused export delays the next attempt instead of replacing it. Keep WP-Cron working on your host.', 'aouwal-static-site-export' ); ?></p>
				<?php $aouwal_next_run = wp_next_scheduled( AOUWAL_Scheduler::RECURRING_HOOK ); ?>
				<?php if ( $aouwal_next_run ) : ?>
					<p><strong><?php esc_html_e( 'Next scheduled run:', 'aouwal-static-site-export' ); ?></strong> <?php echo esc_html( wp_date( get_option( 'date_format' ) . ' ' . get_option( 'time_format' ), (int) $aouwal_next_run ) ); ?></p>
				<?php endif; ?>
				<?php $aouwal_pending_run = wp_next_scheduled( AOUWAL_Scheduler::DEBOUNCE_HOOK ); ?>
				<?php if ( $aouwal_pending_run ) : ?>
					<p><strong><?php esc_html_e( 'Queued after the last change:', 'aouwal-static-site-export' ); ?></strong> <?php echo esc_html( wp_date( get_option( 'date_format' ) . ' ' . get_option( 'time_format' ), (int) $aouwal_pending_run ) ); ?></p>
				<?php endif; ?>
			</td>
		</tr>
		<tr>
			<th scope="row"><label for="aouwal_keep_exports"><?php esc_html_e( 'Keep last exports', 'aouwal-static-site-export' ); ?></label></th>
			<td>
				<input type="number" min="1" max="50" step="1" id="aouwal_keep_exports" name="aouwal_settings[keep_exports]" value="<?php echo esc_attr( $aouwal['keep_exports'] ); ?>" class="small-text" />
				<p class="description"><?php esc_html_e( 'Old exports and their ZIP files are removed after a new export finishes. The active snapshot, the changed-only baseline and any rollback candidate are always kept. Lower this on small disks; the default is 5.', 'aouwal-static-site-export' ); ?></p>
			</td>
		</tr>
		<tr>
			<th scope="row"><label for="aouwal_history_show"><?php esc_html_e( 'Exports on Overview', 'aouwal-static-site-export' ); ?></label></th>
			<td>
				<input type="number" min="1" max="20" step="1" id="aouwal_history_show" name="aouwal_settings[history_show]" value="<?php echo esc_attr( $aouwal['history_show'] ); ?>" class="small-text" />
				<p class="description"><?php esc_html_e( 'How many exports the Overview list shows. Every kept export stays on the History tab. The default is 3.', 'aouwal-static-site-export' ); ?></p>
			</td>
		</tr>
		<tr>
			<th scope="row"><label for="aouwal_publications_show"><?php esc_html_e( 'Publications on Overview', 'aouwal-static-site-export' ); ?></label></th>
			<td>
				<input type="number" min="1" max="20" step="1" id="aouwal_publications_show" name="aouwal_settings[publications_show]" value="<?php echo esc_attr( $aouwal['publications_show'] ); ?>" class="small-text" />
				<p class="description"><?php esc_html_e( 'How many publications the Overview list shows. Every kept publication stays on the History tab. The default is 3.', 'aouwal-static-site-export' ); ?></p>
			</td>
		</tr>
		<tr>
			<th scope="row"><label for="aouwal_publications_keep"><?php esc_html_e( 'Keep last publications', 'aouwal-static-site-export' ); ?></label></th>
			<td>
				<input type="number" min="1" max="100" step="1" id="aouwal_publications_keep" name="aouwal_settings[publications_keep]" value="<?php echo esc_attr( $aouwal['publications_keep'] ); ?>" class="small-text" />
				<p class="description"><?php esc_html_e( 'How many publications are remembered per host for rollback. The live publication is always kept. The default is 10.', 'aouwal-static-site-export' ); ?></p>
			</td>
		</tr>
	</table>

	<h2><?php esc_html_e( 'Static mode', 'aouwal-static-site-export' ); ?></h2>
	<table class="form-table" role="presentation">
		<tr>
			<th scope="row"><?php esc_html_e( 'Serve from WordPress', 'aouwal-static-site-export' ); ?></th>
			<td>
				<label class="aouwal-inline"><input type="checkbox" name="aouwal_settings[serve_static]" value="1" <?php checked( $aouwal['serve_static'] ); ?> /> <?php esc_html_e( 'Serve anonymous page requests from the last finished export', 'aouwal-static-site-export' ); ?></label>
				<p class="description"><?php esc_html_e( 'Logged-in users, POST requests, REST, previews, admin, AJAX, feeds, password-protected posts, WooCommerce cart/checkout/account and any request with a query string still use WordPress. If no static file exists or it is older than the TTL, WordPress renders the page and a background rebuild is scheduled.', 'aouwal-static-site-export' ); ?></p>
			</td>
		</tr>
		<tr>
			<th scope="row"><label for="aouwal_serve_static_ttl"><?php esc_html_e( 'Maximum age', 'aouwal-static-site-export' ); ?></label></th>
			<td>
				<input type="number" min="1" max="720" step="1" id="aouwal_serve_static_ttl" name="aouwal_settings[serve_static_ttl]" value="<?php echo esc_attr( $aouwal['serve_static_ttl'] ); ?>" class="small-text" />
				<?php esc_html_e( 'hours', 'aouwal-static-site-export' ); ?>
				<p class="description"><?php esc_html_e( 'After this age the file is not served; WordPress handles the request and a WP-Cron rebuild refreshes the export in batches. Keep WP-Cron working for automatic refresh.', 'aouwal-static-site-export' ); ?></p>
			</td>
		</tr>
		<tr>
			<th scope="row"><?php esc_html_e( 'Last export', 'aouwal-static-site-export' ); ?></th>
			<td>
				<?php if ( $aouwal_static_job ) : ?>
					<p>
						<code><?php echo esc_html( (string) $aouwal_static_job['id'] ); ?></code>
						<?php
						if ( ! empty( $aouwal_static_job['finished'] ) ) {
							echo ' · ' . esc_html( (string) $aouwal_static_job['finished'] );
						}
						?>
					</p>
					<?php $aouwal_static_stats = AOUWAL_Static_Server::stats(); ?>
					<?php if ( $aouwal_static_stats ) : ?>
						<p class="description">
							<?php
							echo esc_html(
								sprintf(
									/* translators: 1: number of exported pages, 2: language-independent file size such as 12.4 MB. */
									_n( '%1$s page, %2$s on disk.', '%1$s pages, %2$s on disk.', (int) $aouwal_static_stats['pages'], 'aouwal-static-site-export' ),
									number_format_i18n( (int) $aouwal_static_stats['pages'] ),
									size_format( (int) $aouwal_static_stats['bytes'] )
								)
							);
							?>
						</p>
						<p>
							<a class="button" href="<?php echo esc_url( wp_nonce_url( admin_url( 'admin-post.php?action=aouwal_purge_static' ), 'aouwal_purge_static' ) ); ?>">
								<?php esc_html_e( 'Purge static cache', 'aouwal-static-site-export' ); ?>
							</a>
						</p>
						<p class="description"><?php esc_html_e( 'Purge removes the served copy and schedules a rebuild. The downloaded ZIP is kept.', 'aouwal-static-site-export' ); ?></p>
					<?php else : ?>
						<p class="description"><?php esc_html_e( 'The served copy is not on disk right now. A background rebuild is scheduled; until it finishes WordPress renders every page.', 'aouwal-static-site-export' ); ?></p>
					<?php endif; ?>
				<?php else : ?>
					<p class="description"><?php esc_html_e( 'No finished export yet. Run an export first.', 'aouwal-static-site-export' ); ?></p>
				<?php endif; ?>
			</td>
		</tr>
	</table>

	<?php submit_button(); ?>
</form>
