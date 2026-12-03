<?php
/**
 * Help view.
 *
 * @package Aouwal_Static_Export
 */

defined( 'ABSPATH' ) || exit;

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
?>
<div class="aouwal-help">
	<section class="aouwal-card">
		<div class="aouwal-card-head">
			<div>
				<p class="aouwal-eyebrow"><?php esc_html_e( 'Server', 'aouwal-static-site-export' ); ?></p>
				<h2><?php esc_html_e( 'Server rules for Apache and nginx', 'aouwal-static-site-export' ); ?></h2>
			</div>
		</div>
		<p class="description"><?php esc_html_e( 'Copy these rules when the export is hosted on a normal Apache or nginx server. The Apache file is also written into the ZIP when "Apache .htaccess file" is enabled in Settings. nginx ignores .htaccess, so use the nginx snippet instead.', 'aouwal-static-site-export' ); ?></p>

		<div class="aouwal-server-rules">
			<h3><?php esc_html_e( 'Apache .htaccess', 'aouwal-static-site-export' ); ?></h3>
			<textarea readonly id="aouwal-htaccess" class="large-text code" rows="12"><?php echo esc_textarea( AOUWAL_Server_Rules::apache() ); ?></textarea>
			<p><button type="button" class="button aouwal-copy" data-target="aouwal-htaccess"><?php esc_html_e( 'Copy Apache rules', 'aouwal-static-site-export' ); ?></button></p>

			<h3><?php esc_html_e( 'nginx', 'aouwal-static-site-export' ); ?></h3>
			<textarea readonly id="aouwal-nginx" class="large-text code" rows="14"><?php echo esc_textarea( AOUWAL_Server_Rules::nginx() ); ?></textarea>
			<p><button type="button" class="button aouwal-copy" data-target="aouwal-nginx"><?php esc_html_e( 'Copy nginx rules', 'aouwal-static-site-export' ); ?></button></p>
			<p class="description"><?php esc_html_e( 'The nginx snippet assumes the export is the document root. For a subdirectory install, adjust the try_files path to match the Public URL; the 404 and uploads paths already follow it.', 'aouwal-static-site-export' ); ?></p>
		</div>
	</section>

	<details class="aouwal-card aouwal-accordion" open>
		<summary><?php esc_html_e( 'Deploy to Cloudflare Pages via GitHub', 'aouwal-static-site-export' ); ?></summary>
		<div class="aouwal-accordion-body">
			<ol class="aouwal-steps">
				<li>
					<p><strong><?php esc_html_e( 'Download the export and unzip it into a new folder.', 'aouwal-static-site-export' ); ?></strong></p>
				</li>
				<li>
					<p><strong><?php esc_html_e( 'Create a GitHub repository and push the files.', 'aouwal-static-site-export' ); ?></strong></p>
					<pre class="aouwal-code"># from inside the folder where you unzipped the export
git init
git add .
git commit -m "Initial static export"
git branch -M main
git remote add origin https://github.com/USERNAME/REPO.git
git push -u origin main</pre>
				</li>
				<li>
					<p><strong><?php esc_html_e( 'Connect the repository to Cloudflare Pages.', 'aouwal-static-site-export' ); ?></strong></p>
					<ol class="aouwal-sublist">
						<li><?php esc_html_e( 'Open the Cloudflare dashboard → Workers &amp; Pages → Create → Pages → Connect to Git.', 'aouwal-static-site-export' ); ?></li>
						<li><?php esc_html_e( 'Select your repository.', 'aouwal-static-site-export' ); ?></li>
						<li><?php esc_html_e( 'Build command: leave blank.', 'aouwal-static-site-export' ); ?></li>
						<li><?php esc_html_e( 'Build output directory: / (the repository root).', 'aouwal-static-site-export' ); ?></li>
						<li><?php esc_html_e( 'Click Save and Deploy.', 'aouwal-static-site-export' ); ?></li>
					</ol>
				</li>
				<li>
					<p><strong><?php esc_html_e( 'Every future push redeploys automatically.', 'aouwal-static-site-export' ); ?></strong></p>
				</li>
			</ol>
		</div>
	</details>

	<section class="aouwal-card">
		<div class="aouwal-card-head">
			<div>
				<p class="aouwal-eyebrow"><?php esc_html_e( 'Notes', 'aouwal-static-site-export' ); ?></p>
				<h2><?php esc_html_e( 'Hosting notes', 'aouwal-static-site-export' ); ?></h2>
			</div>
		</div>
		<div class="notice notice-info inline">
			<p><?php esc_html_e( 'When enabled in Settings, the export includes a _redirects file (Cloudflare Pages) and a _headers file for caching. Query-string URLs such as /?p=123 cannot be redirected by Cloudflare Pages; use path-based URLs going forward.', 'aouwal-static-site-export' ); ?></p>
		</div>
		<div class="notice notice-info inline">
			<?php if ( $aouwal_under_uploads ) : ?>
				<p><?php esc_html_e( 'Export files are stored in a subdirectory of your uploads folder, protected from browsing with an index.php file and, on Apache, a .htaccess deny rule. The ZIP is downloadable only through the signed link on the Export tab, which expires and stops working when the job is pruned.', 'aouwal-static-site-export' ); ?></p>
				<?php if ( $aouwal_is_nginx ) : ?>
					<p><?php esc_html_e( 'This server runs Nginx, which ignores .htaccess. To block direct access to the export folder, add this to your server block and reload Nginx, or move exports outside the web root with the aouwal_export_dir filter:', 'aouwal-static-site-export' ); ?></p>
					<pre class="aouwal-code">location ^~ <?php echo esc_html( $aouwal_export_rel ); ?> {
	deny all;
}</pre>
				<?php endif; ?>
			<?php else : ?>
				<p><?php esc_html_e( 'Export files are stored outside the web root, so they cannot be reached by any direct URL on this server. The ZIP is downloadable only through the signed link on the Export tab, which expires and stops working when the job is pruned.', 'aouwal-static-site-export' ); ?></p>
			<?php endif; ?>
		</div>
	</section>
</div>
