<?php
/**
 * Deploy target configuration view.
 *
 * Loaded from deploy.php when the Deploy tab carries ?target=<key>. Shows one
 * host only, with its fields, a real connection test and the save button on the
 * same screen.
 *
 * GitHub asks for the account first and reveals the repository step once the
 * token is verified, so a new token can be checked before a repository is
 * picked. Every other target keeps the single form.
 *
 * @package Aouwal_Static_Export
 */

defined( 'ABSPATH' ) || exit;

if ( ! isset( $aouwal_active_target, $aouwal_targets_map ) || ! isset( $aouwal_targets_map[ $aouwal_active_target ] ) ) {
	return;
}

$aouwal_target      = $aouwal_targets_map[ $aouwal_active_target ];
$aouwal_status      = AOUWAL_Deploy::status( $aouwal_active_target );
$aouwal_check       = AOUWAL_Deploy::check( $aouwal_active_target );
$aouwal_is_enabled  = (bool) AOUWAL_Deploy::get( $aouwal_active_target . '_enabled' );
$aouwal_can_run     = $aouwal_can_deploy && in_array( $aouwal_active_target, $aouwal_targets, true );
$aouwal_check_class = '';
$aouwal_check_ok    = false;
if ( $aouwal_check ) {
	$aouwal_check_ok    = ! empty( $aouwal_check['ok'] );
	$aouwal_check_class = $aouwal_check_ok ? ' is-success' : ' is-error';
}

$aouwal_is_github          = ( 'github' === $aouwal_active_target );
$aouwal_is_cloudflare      = ( 'cloudflare' === $aouwal_active_target );
$aouwal_is_netlify         = ( 'netlify' === $aouwal_active_target );
$aouwal_github_repo        = $aouwal_is_github ? (string) $aouwal_deploy['github_repo'] : '';
$aouwal_cloudflare_project = $aouwal_is_cloudflare ? (string) $aouwal_deploy['cloudflare_project'] : '';
$aouwal_netlify_site       = $aouwal_is_netlify ? (string) $aouwal_deploy['netlify_site_id'] : '';
$aouwal_has_token          = AOUWAL_Deploy::has_token();
$aouwal_has_credentials    = $aouwal_is_github ? $aouwal_has_token : ( $aouwal_is_cloudflare ? AOUWAL_Deploy::has_cloudflare_token() : ( $aouwal_is_netlify ? AOUWAL_Deploy::has_netlify_token() : false ) );
// Once the credentials have been verified they stay out of the way: the
// account is shown as one line with a link that reopens the fields.
$aouwal_credentials_ready = $aouwal_has_credentials && $aouwal_check_ok;
// Step 2 belongs to a connection that is known to work: it stays hidden until
// the check has passed, so nothing about the destination can be edited against
// credentials that are not verified.
$aouwal_check_failed = $aouwal_check && empty( $aouwal_check['ok'] );
$aouwal_step_two     = $aouwal_credentials_ready;
?>
<div class="aouwal-deploy aouwal-deploy-target-view">
	<p class="aouwal-back-link">
		<a href="<?php echo esc_url( $aouwal_deploy_url ); ?>">
			<span aria-hidden="true">&larr;</span>
			<?php esc_html_e( 'All deployment targets', 'aouwal-static-site-export' ); ?>
		</a>
	</p>

	<form method="post" action="options.php" class="aouwal-deploy-settings aouwal-deploy-target-form" data-target="<?php echo esc_attr( $aouwal_active_target ); ?>" data-has-token="<?php echo $aouwal_has_credentials ? '1' : '0'; ?>">
		<?php settings_fields( 'aouwal_deploy_group' ); ?>
		<input type="hidden" name="aouwal_deploy[_scope]" value="<?php echo esc_attr( $aouwal_active_target ); ?>" />

		<section class="aouwal-card">
			<div class="aouwal-card-head">
				<div>
					<p class="aouwal-eyebrow"><?php esc_html_e( 'Host configuration', 'aouwal-static-site-export' ); ?></p>
					<h2>
						<?php
						printf(
							/* translators: %s: deployment target name, such as GitHub or Netlify. */
							esc_html__( 'Configure %s', 'aouwal-static-site-export' ),
							esc_html( $aouwal_target['label'] )
						);
						?>
					</h2>
				</div>
				<span class="aouwal-deploy-status is-<?php echo esc_attr( $aouwal_status['state'] ); ?>" id="aouwal-deploy-status"><?php echo esc_html( $aouwal_status['label'] ); ?></span>
			</div>
			<p class="description"><?php echo esc_html( $aouwal_target['description'] ); ?></p>

			<?php if ( 'rest' === $aouwal_active_target ) : ?>
				<table class="form-table" role="presentation">
					<tr>
						<th scope="row"><?php esc_html_e( 'Enable target', 'aouwal-static-site-export' ); ?></th>
						<td><label><input type="checkbox" name="aouwal_deploy[rest_enabled]" value="1" <?php checked( $aouwal_deploy['rest_enabled'] ); ?> /> <?php esc_html_e( 'Enable Generic REST API', 'aouwal-static-site-export' ); ?></label></td>
					</tr>
					<tr>
						<th scope="row"><label for="aouwal_rest_url"><?php esc_html_e( 'Endpoint URL', 'aouwal-static-site-export' ); ?></label></th>
						<td>
							<input type="url" id="aouwal_rest_url" name="aouwal_deploy[rest_url]" value="<?php echo esc_attr( $aouwal_deploy['rest_url'] ); ?>" class="regular-text" placeholder="https://deploy.example.com/hook" />
							<p class="description"><?php esc_html_e( 'HTTPS is required. HTTP is accepted only for localhost and 127.0.0.1. Credentials in the URL are refused.', 'aouwal-static-site-export' ); ?></p>
						</td>
					</tr>
					<tr>
						<th scope="row"><?php esc_html_e( 'Method', 'aouwal-static-site-export' ); ?></th>
						<td><select name="aouwal_deploy[rest_method]"><option value="POST" <?php selected( $aouwal_deploy['rest_method'], 'POST' ); ?>>POST</option><option value="PUT" <?php selected( $aouwal_deploy['rest_method'], 'PUT' ); ?>>PUT</option></select></td>
					</tr>
					<tr>
						<th scope="row"><?php esc_html_e( 'Authentication', 'aouwal-static-site-export' ); ?></th>
						<td>
							<select name="aouwal_deploy[rest_auth]">
								<?php
								foreach ( array(
									'none'   => __( 'None', 'aouwal-static-site-export' ),
									'bearer' => __( 'Bearer token', 'aouwal-static-site-export' ),
									'basic'  => __( 'Basic auth', 'aouwal-static-site-export' ),
									'custom' => __( 'Custom Authorization value', 'aouwal-static-site-export' ),
								) as $aouwal_rest_auth_key => $aouwal_rest_auth_label ) :
									?>
									<option value="<?php echo esc_attr( $aouwal_rest_auth_key ); ?>" <?php selected( $aouwal_deploy['rest_auth'], $aouwal_rest_auth_key ); ?>><?php echo esc_html( $aouwal_rest_auth_label ); ?></option>
								<?php endforeach; ?>
							</select>
						</td>
					</tr>
					<tr>
						<th scope="row"><label for="aouwal_rest_token"><?php esc_html_e( 'Token / Authorization', 'aouwal-static-site-export' ); ?></label></th>
						<td>
							<input type="password" id="aouwal_rest_token" name="aouwal_deploy[rest_token]" value="" class="regular-text" autocomplete="new-password" placeholder="<?php echo $aouwal_deploy['rest_token'] ? esc_attr__( 'Stored, leave blank to keep', 'aouwal-static-site-export' ) : ''; ?>" />
							<label class="aouwal-inline"><input type="checkbox" name="aouwal_deploy[rest_token_clear]" value="1" /> <?php esc_html_e( 'Remove stored token', 'aouwal-static-site-export' ); ?></label>
						</td>
					</tr>
					<tr>
						<th scope="row"><?php esc_html_e( 'Basic auth user', 'aouwal-static-site-export' ); ?></th>
						<td><input type="text" name="aouwal_deploy[rest_user]" value="<?php echo esc_attr( $aouwal_deploy['rest_user'] ); ?>" class="regular-text" autocomplete="off" /></td>
					</tr>
					<tr>
						<th scope="row"><?php esc_html_e( 'Basic auth password', 'aouwal-static-site-export' ); ?></th>
						<td>
							<input type="password" name="aouwal_deploy[rest_pass]" value="" class="regular-text" autocomplete="new-password" placeholder="<?php echo $aouwal_deploy['rest_pass'] ? esc_attr__( 'Stored, leave blank to keep', 'aouwal-static-site-export' ) : ''; ?>" />
							<label class="aouwal-inline"><input type="checkbox" name="aouwal_deploy[rest_pass_clear]" value="1" /> <?php esc_html_e( 'Remove stored password', 'aouwal-static-site-export' ); ?></label>
						</td>
					</tr>
					<tr>
						<th scope="row"><?php esc_html_e( 'Custom headers', 'aouwal-static-site-export' ); ?></th>
						<td><textarea name="aouwal_deploy[rest_headers]" rows="3" class="large-text code" placeholder="X-Environment: production"><?php echo esc_textarea( $aouwal_deploy['rest_headers'] ); ?></textarea></td>
					</tr>
					<tr>
						<th scope="row"><?php esc_html_e( 'Payload', 'aouwal-static-site-export' ); ?></th>
						<td>
							<select name="aouwal_deploy[rest_payload]">
								<option value="manifest" <?php selected( $aouwal_deploy['rest_payload'], 'manifest' ); ?>><?php esc_html_e( 'JSON manifest', 'aouwal-static-site-export' ); ?></option>
								<option value="zip" <?php selected( $aouwal_deploy['rest_payload'], 'zip' ); ?>><?php esc_html_e( 'Multipart ZIP', 'aouwal-static-site-export' ); ?></option>
								<option value="custom" <?php selected( $aouwal_deploy['rest_payload'], 'custom' ); ?>><?php esc_html_e( 'Custom JSON body', 'aouwal-static-site-export' ); ?></option>
							</select>
						</td>
					</tr>
					<tr>
						<th scope="row"><?php esc_html_e( 'Custom JSON body', 'aouwal-static-site-export' ); ?></th>
						<td>
							<textarea name="aouwal_deploy[rest_body]" rows="4" class="large-text code" placeholder='{"job_id":"{job_id}","site_url":"{site_url}","files":{files}}'><?php echo esc_textarea( $aouwal_deploy['rest_body'] ); ?></textarea>
							<p class="description"><?php esc_html_e( 'Placeholders: {job_id}, {files}, {zip_url}, {site_url}, {zip_path}. Used only with the Custom JSON body payload.', 'aouwal-static-site-export' ); ?></p>
						</td>
					</tr>
					<tr>
						<th scope="row"><?php esc_html_e( 'Success codes', 'aouwal-static-site-export' ); ?></th>
						<td><input type="text" name="aouwal_deploy[rest_success]" value="<?php echo esc_attr( $aouwal_deploy['rest_success'] ); ?>" class="regular-text" /><p class="description"><?php esc_html_e( 'Comma-separated, for example 200,201,202,204.', 'aouwal-static-site-export' ); ?></p></td>
					</tr>
					<tr>
						<th scope="row"><?php esc_html_e( 'Timeout / retries', 'aouwal-static-site-export' ); ?></th>
						<td><input type="number" min="1" max="300" name="aouwal_deploy[rest_timeout]" value="<?php echo esc_attr( (int) $aouwal_deploy['rest_timeout'] ); ?>" class="small-text" /> <?php esc_html_e( 'seconds', 'aouwal-static-site-export' ); ?> <input type="number" min="0" max="5" name="aouwal_deploy[rest_retries]" value="<?php echo esc_attr( (int) $aouwal_deploy['rest_retries'] ); ?>" class="small-text" /> <?php esc_html_e( 'retries', 'aouwal-static-site-export' ); ?></td>
					</tr>
					<tr>
						<th scope="row"><?php esc_html_e( 'ZIP limit', 'aouwal-static-site-export' ); ?></th>
						<td><input type="number" min="1" max="100" name="aouwal_deploy[rest_zip_max_mb]" value="<?php echo esc_attr( (int) $aouwal_deploy['rest_zip_max_mb'] ); ?>" class="small-text" /> <?php esc_html_e( 'MB', 'aouwal-static-site-export' ); ?></td>
					</tr>
					<tr>
						<th scope="row"><?php esc_html_e( 'Manifest limit', 'aouwal-static-site-export' ); ?></th>
						<td><input type="number" min="1" max="200" name="aouwal_deploy[rest_manifest_max_mb]" value="<?php echo esc_attr( (int) $aouwal_deploy['rest_manifest_max_mb'] ); ?>" class="small-text" /> <?php esc_html_e( 'MB', 'aouwal-static-site-export' ); ?><p class="description"><?php esc_html_e( 'Approximate JSON size. The deployment stops with a clear error before the manifest array and JSON body exceed server memory.', 'aouwal-static-site-export' ); ?></p></td>
					</tr>
					<tr>
						<th scope="row"><?php esc_html_e( 'Private hosts', 'aouwal-static-site-export' ); ?></th>
						<td><label><input type="checkbox" name="aouwal_deploy[rest_private]" value="1" <?php checked( $aouwal_deploy['rest_private'] ); ?> /> <?php esc_html_e( 'Allow private, non-public endpoints', 'aouwal-static-site-export' ); ?></label></td>
					</tr>
				</table>
			<?php endif; ?>

			<?php if ( $aouwal_is_github ) : ?>
				<p class="aouwal-github-credentials-summary" id="aouwal-github-credentials-summary" <?php echo $aouwal_credentials_ready ? '' : 'hidden'; ?>>
					<span class="aouwal-github-credentials-account">
						<?php
						printf(
							/* translators: %s: GitHub account name. */
							esc_html__( 'Signed in as @%s. The token is saved and encrypted.', 'aouwal-static-site-export' ),
							esc_html( (string) $aouwal_deploy['github_owner'] )
						);
						?>
					</span>
					<button type="button" class="button-link aouwal-github-change-credentials">
						<?php esc_html_e( 'Change token or username', 'aouwal-static-site-export' ); ?>
					</button>
				</p>
			<?php elseif ( 'cloudflare' === $aouwal_active_target ) : ?>
				<p class="aouwal-github-credentials-summary" id="aouwal-cloudflare-credentials-summary" <?php echo $aouwal_credentials_ready ? '' : 'hidden'; ?>>
					<span class="aouwal-github-credentials-account">
						<?php
						printf(
							/* translators: %s: Cloudflare account ID. */
							esc_html__( 'Connected to Cloudflare account %s. The token is saved and encrypted.', 'aouwal-static-site-export' ),
							esc_html( (string) $aouwal_deploy['cloudflare_account_id'] )
						);
						?>
					</span>
					<button type="button" class="button-link aouwal-cloudflare-change-credentials">
						<?php esc_html_e( 'Change token or account', 'aouwal-static-site-export' ); ?>
					</button>
				</p>
			<?php elseif ( $aouwal_is_netlify ) : ?>
				<p class="aouwal-github-credentials-summary" id="aouwal-netlify-credentials-summary" <?php echo $aouwal_credentials_ready ? '' : 'hidden'; ?>>
					<span class="aouwal-github-credentials-account">
						<?php esc_html_e( 'The Netlify token is saved and encrypted.', 'aouwal-static-site-export' ); ?>
					</span>
					<button type="button" class="button-link aouwal-netlify-change-credentials">
						<?php esc_html_e( 'Change token', 'aouwal-static-site-export' ); ?>
					</button>
				</p>
			<?php endif; ?>

			<table class="form-table" role="presentation">
				<?php if ( ! $aouwal_is_github ) : ?>
					<tr>
						<th scope="row"><?php esc_html_e( 'Status', 'aouwal-static-site-export' ); ?></th>
						<td>
							<label class="aouwal-inline">
								<input type="checkbox" id="aouwal_<?php echo esc_attr( $aouwal_active_target ); ?>_enabled" name="aouwal_deploy[<?php echo esc_attr( $aouwal_active_target ); ?>_enabled]" value="1" <?php checked( $aouwal_is_enabled ); ?> />
								<?php
								printf(
									/* translators: %s: deployment target name, such as GitHub or Netlify. */
									esc_html__( 'Enable direct deployment to %s', 'aouwal-static-site-export' ),
									esc_html( $aouwal_target['label'] )
								);
								?>
							</label>
						</td>
					</tr>
				<?php endif; ?>

				<?php if ( $aouwal_is_github ) : ?>
					<tbody id="aouwal-github-credentials" <?php echo $aouwal_credentials_ready ? 'hidden' : ''; ?>>
					<tr>
						<th scope="row"><label for="aouwal_github_owner"><?php esc_html_e( 'GitHub username', 'aouwal-static-site-export' ); ?></label></th>
						<td>
							<input type="text" class="regular-text code aouwal-connection-field" id="aouwal_github_owner" name="aouwal_deploy[github_owner]" value="<?php echo esc_attr( $aouwal_deploy['github_owner'] ); ?>" autocomplete="off" placeholder="aouwalitshikkha" />
							<p class="description"><?php esc_html_e( 'The account or organisation that owns the repository. Leave it blank to use the account the token belongs to.', 'aouwal-static-site-export' ); ?></p>
						</td>
					</tr>
					<tr>
						<th scope="row"><label for="aouwal_github_token"><?php esc_html_e( 'Access token', 'aouwal-static-site-export' ); ?></label></th>
						<td>
							<input type="password" class="regular-text aouwal-connection-field" id="aouwal_github_token" name="aouwal_deploy[github_token]" value="" autocomplete="new-password" placeholder="<?php echo AOUWAL_Deploy::has_token() ? esc_attr__( 'Saved', 'aouwal-static-site-export' ) : ''; ?>" />
							<p class="description"><?php esc_html_e( 'A fine-grained or classic token with contents read and write access. The token is stored encrypted, never shown again and never written to the export or the log. Leave it blank to keep the saved token.', 'aouwal-static-site-export' ); ?></p>
							<?php if ( AOUWAL_Deploy::has_token() ) : ?>
								<p>
									<label class="aouwal-inline"><input type="checkbox" name="aouwal_deploy[github_clear]" value="1" /> <?php esc_html_e( 'Remove the stored token', 'aouwal-static-site-export' ); ?></label>
								</p>
							<?php endif; ?>
						</td>
					</tr>
					</tbody>
				<?php elseif ( 'cloudflare' === $aouwal_active_target ) : ?>
					<tbody id="aouwal-cloudflare-credentials" <?php echo $aouwal_credentials_ready ? 'hidden' : ''; ?>>
					<tr>
						<th scope="row"><label for="aouwal_cloudflare_account_id"><?php esc_html_e( 'Account ID', 'aouwal-static-site-export' ); ?></label></th>
						<td>
							<input type="text" class="regular-text code aouwal-connection-field" id="aouwal_cloudflare_account_id" name="aouwal_deploy[cloudflare_account_id]" value="<?php echo esc_attr( $aouwal_deploy['cloudflare_account_id'] ); ?>" autocomplete="off" placeholder="023e105f4ecef8ad9ca31a8372d0c353" />
							<p class="description"><?php esc_html_e( 'The 32-character account ID from the Cloudflare dashboard URL or the account overview page.', 'aouwal-static-site-export' ); ?></p>
						</td>
					</tr>
					<tr>
						<th scope="row"><label for="aouwal_cloudflare_token"><?php esc_html_e( 'API token', 'aouwal-static-site-export' ); ?></label></th>
						<td>
							<input type="password" class="regular-text aouwal-connection-field" id="aouwal_cloudflare_token" name="aouwal_deploy[cloudflare_token]" value="" autocomplete="new-password" placeholder="<?php echo AOUWAL_Deploy::has_cloudflare_token() ? esc_attr__( 'Saved', 'aouwal-static-site-export' ) : ''; ?>" />
							<p class="description"><?php esc_html_e( 'A Cloudflare API token with the Cloudflare Pages permission set to Edit for this account. Stored encrypted, never shown again and never written to the export or the log. Leave blank to keep the saved token.', 'aouwal-static-site-export' ); ?></p>
							<?php if ( AOUWAL_Deploy::has_cloudflare_token() ) : ?>
								<p>
									<label class="aouwal-inline"><input type="checkbox" name="aouwal_deploy[cloudflare_clear]" value="1" /> <?php esc_html_e( 'Remove the stored token', 'aouwal-static-site-export' ); ?></label>
								</p>
							<?php endif; ?>
						</td>
					</tr>
					</tbody>
				<?php elseif ( 'netlify' === $aouwal_active_target ) : ?>
					<tbody id="aouwal-netlify-credentials" <?php echo $aouwal_credentials_ready ? 'hidden' : ''; ?>>
					<tr>
						<th scope="row"><label for="aouwal_netlify_token"><?php esc_html_e( 'Personal access token', 'aouwal-static-site-export' ); ?></label></th>
						<td>
							<input type="password" class="regular-text aouwal-connection-field" id="aouwal_netlify_token" name="aouwal_deploy[netlify_token]" value="" autocomplete="new-password" placeholder="<?php echo AOUWAL_Deploy::has_netlify_token() ? esc_attr__( 'Saved', 'aouwal-static-site-export' ) : ''; ?>" />
							<p class="description"><?php esc_html_e( 'Create one at Netlify: Applications > Personal access tokens > New access token. Stored encrypted, never shown again and never written to the export or the log. Leave blank to keep the saved token.', 'aouwal-static-site-export' ); ?></p>
							<?php if ( AOUWAL_Deploy::has_netlify_token() ) : ?>
								<p>
									<label class="aouwal-inline"><input type="checkbox" name="aouwal_deploy[netlify_clear]" value="1" /> <?php esc_html_e( 'Remove the stored token', 'aouwal-static-site-export' ); ?></label>
								</p>
							<?php endif; ?>
						</td>
					</tr>
					</tbody>
				<?php endif; ?>
			</table>

			<?php if ( $aouwal_is_github ) : ?>
				<div id="aouwal-github-credentials-actions" <?php echo $aouwal_credentials_ready ? 'hidden' : ''; ?>>
					<div class="aouwal-deploy-settings-actions">
						<button type="button" class="button button-primary aouwal-deploy-github-check">
							<?php esc_html_e( 'Check connection', 'aouwal-static-site-export' ); ?>
						</button>
						<span class="spinner" id="aouwal-github-check-spinner" aria-hidden="true"></span>
					</div>

					<div class="aouwal-deploy-progress" id="aouwal-github-progress" hidden>
						<div class="aouwal-deploy-progress-bar" id="aouwal-github-progress-bar"></div>
					</div>
					<p class="aouwal-deploy-progress-label" id="aouwal-github-progress-label" role="status" aria-live="polite"></p>

					<div class="aouwal-deploy-test-result aouwal-github-account-result" role="status" aria-live="polite"></div>
					<p class="description">
						<?php esc_html_e( 'Enter your GitHub username and a personal access token, then check the connection. The repository list appears once GitHub accepts the token, and the settings are saved as soon as the check passes.', 'aouwal-static-site-export' ); ?>
					</p>
				</div>
			<?php elseif ( 'cloudflare' === $aouwal_active_target ) : ?>
				<div id="aouwal-cloudflare-credentials-actions" <?php echo $aouwal_credentials_ready ? 'hidden' : ''; ?>>
					<div class="aouwal-deploy-settings-actions">
						<button type="button" class="button button-primary aouwal-deploy-cloudflare-check">
							<?php esc_html_e( 'Check connection', 'aouwal-static-site-export' ); ?>
						</button>
						<span class="spinner" id="aouwal-cloudflare-check-spinner" aria-hidden="true"></span>
					</div>

					<div class="aouwal-deploy-progress" id="aouwal-cloudflare-progress" hidden>
						<div class="aouwal-deploy-progress-bar" id="aouwal-cloudflare-progress-bar"></div>
					</div>
					<p class="aouwal-deploy-progress-label" id="aouwal-cloudflare-progress-label" role="status" aria-live="polite"></p>

					<div class="aouwal-deploy-test-result aouwal-cloudflare-account-result" role="status" aria-live="polite"></div>
					<p class="description">
						<?php esc_html_e( 'Enter the account ID and an API token with the Cloudflare Pages permission set to Edit, then check the connection. The project list appears once Cloudflare accepts the token, and the settings are saved as soon as the check passes.', 'aouwal-static-site-export' ); ?>
					</p>
				</div>
			<?php elseif ( $aouwal_is_netlify ) : ?>
				<div id="aouwal-netlify-credentials-actions" <?php echo $aouwal_credentials_ready ? 'hidden' : ''; ?>>
					<div class="aouwal-deploy-settings-actions">
						<button type="button" class="button button-primary aouwal-deploy-netlify-check">
							<?php esc_html_e( 'Check connection', 'aouwal-static-site-export' ); ?>
						</button>
						<span class="spinner" id="aouwal-netlify-check-spinner" aria-hidden="true"></span>
					</div>

					<div class="aouwal-deploy-progress" id="aouwal-netlify-progress" hidden>
						<div class="aouwal-deploy-progress-bar" id="aouwal-netlify-progress-bar"></div>
					</div>
					<p class="aouwal-deploy-progress-label" id="aouwal-netlify-progress-label" role="status" aria-live="polite"></p>

					<div class="aouwal-deploy-test-result aouwal-netlify-account-result" role="status" aria-live="polite"></div>
					<p class="description">
						<?php esc_html_e( 'Enter a personal access token, then check the connection. The site list appears once Netlify accepts the token, and the settings are saved as soon as the check passes.', 'aouwal-static-site-export' ); ?>
					</p>
				</div>
			<?php endif; ?>
		</section>

		<?php if ( $aouwal_is_github ) : ?>
			<section class="aouwal-card" id="aouwal-github-repo-card" <?php echo $aouwal_step_two ? '' : 'hidden'; ?>>
				<div class="aouwal-card-head">
					<div>
						<p class="aouwal-eyebrow"><?php esc_html_e( 'Step 2', 'aouwal-static-site-export' ); ?></p>
						<h2><?php esc_html_e( 'Repository and options', 'aouwal-static-site-export' ); ?></h2>
					</div>
				</div>

				<table class="form-table" role="presentation">
					<tr>
						<th scope="row"><label for="aouwal_github_repo"><?php esc_html_e( 'Repository', 'aouwal-static-site-export' ); ?></label></th>
						<td>
							<select id="aouwal_github_repo" class="aouwal-github-repo aouwal-connection-field" name="aouwal_deploy[github_repo]" data-current="<?php echo esc_attr( $aouwal_github_repo ); ?>">
								<?php if ( '' !== $aouwal_github_repo ) : ?>
									<option value="<?php echo esc_attr( $aouwal_github_repo ); ?>" selected="selected"><?php echo esc_html( $aouwal_github_repo ); ?></option>
								<?php else : ?>
									<option value=""><?php esc_html_e( 'Check the connection to load your repositories', 'aouwal-static-site-export' ); ?></option>
								<?php endif; ?>
							</select>
							<input type="text" class="regular-text code aouwal-github-repo-manual aouwal-connection-field" id="aouwal_github_repo_manual" name="aouwal_deploy[github_repo]" value="<?php echo esc_attr( $aouwal_github_repo ); ?>" autocomplete="off" placeholder="owner/repository" hidden disabled />
							<p class="description">
								<button type="button" class="button-link aouwal-github-repo-toggle"><?php esc_html_e( 'Type the repository name instead', 'aouwal-static-site-export' ); ?></button>
							</p>
						</td>
					</tr>
					<tr>
						<th scope="row"><label for="aouwal_github_branch"><?php esc_html_e( 'Branch', 'aouwal-static-site-export' ); ?></label></th>
						<td>
							<input type="text" class="regular-text code aouwal-connection-field" id="aouwal_github_branch" name="aouwal_deploy[github_branch]" value="<?php echo esc_attr( $aouwal_deploy['github_branch'] ); ?>" autocomplete="off" placeholder="main" />
							<p class="description"><?php esc_html_e( 'Prefilled from the repository default branch. The branch receives one commit per deployment, and a missing branch is created from the default branch on the first push.', 'aouwal-static-site-export' ); ?></p>
						</td>
					</tr>
					<tr>
						<th scope="row"><label for="aouwal_github_path"><?php esc_html_e( 'Repository folder', 'aouwal-static-site-export' ); ?></label></th>
						<td>
							<input type="text" class="regular-text code" id="aouwal_github_path" name="aouwal_deploy[github_path]" value="<?php echo esc_attr( $aouwal_deploy['github_path'] ); ?>" autocomplete="off" placeholder="public" />
							<p class="description"><?php esc_html_e( 'Optional. Deploy into this subfolder instead of the repository root. Leave blank to use the root.', 'aouwal-static-site-export' ); ?></p>
						</td>
					</tr>
					<tr>
						<th scope="row"><label for="aouwal_github_message"><?php esc_html_e( 'Commit message', 'aouwal-static-site-export' ); ?></label></th>
						<td>
							<input type="text" class="regular-text" id="aouwal_github_message" name="aouwal_deploy[github_message]" value="<?php echo esc_attr( $aouwal_deploy['github_message'] ); ?>" />
							<p class="description"><?php esc_html_e( 'Use {date} for the deployment time. Example: Static export {date}', 'aouwal-static-site-export' ); ?></p>
						</td>
					</tr>
					<tr>
						<th scope="row"><?php esc_html_e( 'Status', 'aouwal-static-site-export' ); ?></th>
						<td>
							<label class="aouwal-inline">
								<input type="checkbox" id="aouwal_github_enabled" name="aouwal_deploy[github_enabled]" value="1" <?php checked( $aouwal_is_enabled ); ?> />
								<?php esc_html_e( 'Enable direct deployment to GitHub', 'aouwal-static-site-export' ); ?>
							</label>
						</td>
					</tr>
					<tr>
						<th scope="row"><?php esc_html_e( 'Options', 'aouwal-static-site-export' ); ?></th>
						<td>
							<label class="aouwal-inline">
								<input type="checkbox" name="aouwal_deploy[github_on_export]" value="1" <?php checked( $aouwal_deploy['github_on_export'] ); ?> />
								<?php esc_html_e( 'Deploy automatically after every successful export', 'aouwal-static-site-export' ); ?>
							</label><br />
							<?php $aouwal_prune_ready = '' !== trim( (string) $aouwal_deploy['github_path'] ); ?>
							<label class="aouwal-inline">
								<input type="checkbox" id="aouwal_github_prune" name="aouwal_deploy[github_prune]" value="1" <?php checked( $aouwal_deploy['github_prune'] ); ?> <?php disabled( ! $aouwal_prune_ready ); ?> />
								<?php esc_html_e( 'Delete repository files that are no longer in the export', 'aouwal-static-site-export' ); ?>
							</label>
							<p class="description" id="aouwal-github-prune-hint"><?php esc_html_e( 'Removal only touches the selected folder and is off by default. Set a repository folder first: the repository root is never pruned, because that would delete files the repository owns, such as a README or workflows.', 'aouwal-static-site-export' ); ?></p>
						</td>
					</tr>
				</table>

				<p class="description aouwal-deploy-save-hint" id="aouwal-deploy-save-hint">
					<?php if ( $aouwal_check_ok ) : ?>
						<?php esc_html_e( 'The last connection test passed, so these settings can be saved. Change a credential and test again before saving a new configuration.', 'aouwal-static-site-export' ); ?>
					<?php else : ?>
						<?php esc_html_e( 'Pick a repository and the connection is verified automatically. Save settings unlocks after a successful test, so a wrong configuration is never stored.', 'aouwal-static-site-export' ); ?>
					<?php endif; ?>
				</p>
				<div class="aouwal-deploy-test-result<?php echo esc_attr( $aouwal_check_class ); ?>" role="status" aria-live="polite">
					<?php if ( $aouwal_check && '' !== (string) $aouwal_check['message'] ) : ?>
						<p><?php echo esc_html( $aouwal_check['message'] ); ?></p>
						<p class="aouwal-deploy-check-time">
							<?php
							printf(
								/* translators: 1: date and time of the last connection test, 2: how long ago that was. */
								esc_html__( 'Last tested %1$s (%2$s ago).', 'aouwal-static-site-export' ),
								esc_html( wp_date( (string) get_option( 'date_format' ) . ' ' . (string) get_option( 'time_format' ), (int) $aouwal_check['time'] ) ),
								esc_html( human_time_diff( (int) $aouwal_check['time'] ) )
							);
							?>
						</p>
					<?php endif; ?>
				</div>

				<?php if ( $aouwal_credentials_ready ) : ?>
					<p class="aouwal-deploy-retest">
						<button type="button" class="button aouwal-deploy-test-target" data-target="<?php echo esc_attr( $aouwal_active_target ); ?>" data-saved="1">
							<?php esc_html_e( 'Test saved settings', 'aouwal-static-site-export' ); ?>
						</button>
					</p>
				<?php endif; ?>

				<div class="aouwal-deploy-settings-actions">
					<button type="submit" class="button button-primary" id="aouwal-deploy-save" <?php disabled( ! $aouwal_check_ok ); ?>>
						<?php esc_html_e( 'Save settings', 'aouwal-static-site-export' ); ?>
					</button>
					<button type="button" class="button aouwal-deploy-target" data-target="<?php echo esc_attr( $aouwal_active_target ); ?>" data-job="<?php echo $aouwal_can_run ? esc_attr( $aouwal_last['id'] ) : ''; ?>" <?php disabled( ! $aouwal_can_run ); ?>>
						<?php esc_html_e( 'Deploy to GitHub', 'aouwal-static-site-export' ); ?>
					</button>
					<span class="spinner" id="aouwal-deploy-spinner" aria-hidden="true"></span>
				</div>

				<?php if ( ! $aouwal_can_deploy ) : ?>
					<p class="description"><?php esc_html_e( 'Run and finish an export before deploying.', 'aouwal-static-site-export' ); ?></p>
				<?php elseif ( ! $aouwal_is_enabled ) : ?>
					<p class="description"><?php esc_html_e( 'Enable this target and save its settings to deploy.', 'aouwal-static-site-export' ); ?></p>
				<?php elseif ( ! $aouwal_can_run ) : ?>
					<p class="description"><?php esc_html_e( 'Add the credentials for this target and save the settings to deploy.', 'aouwal-static-site-export' ); ?></p>
				<?php endif; ?>
				<div class="aouwal-deploy-progress" id="aouwal-deploy-progress" hidden>
					<div class="aouwal-deploy-progress-bar" id="aouwal-deploy-progress-bar"></div>
				</div>
				<p class="aouwal-deploy-progress-label" id="aouwal-deploy-progress-label" role="status" aria-live="polite"></p>
				<div id="aouwal-deploy-result" role="status" aria-live="polite"></div>
			</section>
		<?php elseif ( $aouwal_is_cloudflare ) : ?>
			<section class="aouwal-card" id="aouwal-cloudflare-step-two" <?php echo $aouwal_step_two ? '' : 'hidden'; ?>>
				<div class="aouwal-card-head">
					<div>
						<p class="aouwal-eyebrow"><?php esc_html_e( 'Step 2', 'aouwal-static-site-export' ); ?></p>
						<h2><?php esc_html_e( 'Project and options', 'aouwal-static-site-export' ); ?></h2>
					</div>
				</div>

				<table class="form-table" role="presentation">
					<tr>
						<th scope="row"><label for="aouwal_cloudflare_project"><?php esc_html_e( 'Pages project', 'aouwal-static-site-export' ); ?></label></th>
						<td>
							<select id="aouwal_cloudflare_project" class="aouwal-cloudflare-project aouwal-connection-field" name="aouwal_deploy[cloudflare_project]" data-current="<?php echo esc_attr( $aouwal_cloudflare_project ); ?>">
								<?php if ( '' !== $aouwal_cloudflare_project ) : ?>
									<option value="<?php echo esc_attr( $aouwal_cloudflare_project ); ?>" selected="selected"><?php echo esc_html( $aouwal_cloudflare_project ); ?></option>
								<?php else : ?>
									<option value=""><?php esc_html_e( 'Check the connection to load your projects', 'aouwal-static-site-export' ); ?></option>
								<?php endif; ?>
							</select>
							<input type="text" class="regular-text code aouwal-cloudflare-project-manual aouwal-connection-field" id="aouwal_cloudflare_project_manual" name="aouwal_deploy[cloudflare_project]" value="<?php echo esc_attr( $aouwal_cloudflare_project ); ?>" autocomplete="off" placeholder="my-static-site" hidden disabled />
							<p class="description">
								<button type="button" class="button-link aouwal-cloudflare-project-toggle"><?php esc_html_e( 'Type the project name instead', 'aouwal-static-site-export' ); ?></button>
							</p>
							<p class="description"><?php esc_html_e( 'The project name from Workers &amp; Pages, not the .pages.dev hostname. Direct upload projects only; a project connected to Git cannot be deployed by the plugin.', 'aouwal-static-site-export' ); ?></p>
						</td>
					</tr>
					<tr>
						<th scope="row"><label for="aouwal_cloudflare_branch"><?php esc_html_e( 'Branch', 'aouwal-static-site-export' ); ?></label></th>
						<td>
							<input type="text" class="regular-text code aouwal-connection-field" id="aouwal_cloudflare_branch" name="aouwal_deploy[cloudflare_branch]" value="<?php echo esc_attr( $aouwal_deploy['cloudflare_branch'] ); ?>" autocomplete="off" placeholder="main" />
							<p class="description"><?php esc_html_e( 'Optional. Leave blank to deploy to the production branch. Set a branch name for a preview deployment.', 'aouwal-static-site-export' ); ?></p>
						</td>
					</tr>
					<tr>
						<th scope="row"><label for="aouwal_cloudflare_zone_id"><?php esc_html_e( 'Zone ID (optional)', 'aouwal-static-site-export' ); ?></label></th>
						<td>
							<input type="text" class="regular-text code" id="aouwal_cloudflare_zone_id" name="aouwal_deploy[cloudflare_zone_id]" value="<?php echo esc_attr( $aouwal_deploy['cloudflare_zone_id'] ); ?>" autocomplete="off" placeholder="023e105f4ecef8ad9ca31a8372d0c353" />
							<p class="description"><?php esc_html_e( 'Only needed for cache purging. The 32-character zone ID from the domain overview page, not the account ID.', 'aouwal-static-site-export' ); ?></p>
						</td>
					</tr>
					<tr>
						<th scope="row"><?php esc_html_e( 'Cache purge', 'aouwal-static-site-export' ); ?></th>
						<td>
							<label class="aouwal-inline">
								<input type="checkbox" name="aouwal_deploy[cloudflare_purge]" value="1" <?php checked( $aouwal_deploy['cloudflare_purge'] ); ?> />
								<?php esc_html_e( 'Purge the zone cache after every Cloudflare deployment', 'aouwal-static-site-export' ); ?>
							</label>
							<p class="description"><?php esc_html_e( 'Runs a purge-everything request after a successful deploy, so a removed file stops being served from cache. The API token then also needs Zone > Cache Purge permission, and the zone ID above must be set.', 'aouwal-static-site-export' ); ?></p>
						</td>
					</tr>
					<tr>
						<th scope="row"><label for="aouwal_cloudflare_message"><?php esc_html_e( 'Deployment message', 'aouwal-static-site-export' ); ?></label></th>
						<td>
							<input type="text" class="regular-text" id="aouwal_cloudflare_message" name="aouwal_deploy[cloudflare_message]" value="<?php echo esc_attr( $aouwal_deploy['cloudflare_message'] ); ?>" />
							<p class="description"><?php esc_html_e( 'Use {date} for the deployment time. Example: Static export {date}', 'aouwal-static-site-export' ); ?></p>
						</td>
					</tr>
					<tr>
						<th scope="row"><?php esc_html_e( 'Options', 'aouwal-static-site-export' ); ?></th>
						<td>
							<label class="aouwal-inline">
								<input type="checkbox" name="aouwal_deploy[cloudflare_on_export]" value="1" <?php checked( $aouwal_deploy['cloudflare_on_export'] ); ?> />
								<?php esc_html_e( 'Deploy automatically after every successful export', 'aouwal-static-site-export' ); ?>
							</label>
							<p class="description"><?php esc_html_e( 'Only changed files are uploaded. Pages keeps every deployment as a preview, so removing content from the export does not delete the old deployment.', 'aouwal-static-site-export' ); ?></p>
						</td>
					</tr>
				</table>

				<p class="description aouwal-deploy-save-hint" id="aouwal-deploy-save-hint">
					<?php if ( $aouwal_check_ok ) : ?>
						<?php esc_html_e( 'The connection is verified. Save the settings to keep these values.', 'aouwal-static-site-export' ); ?>
					<?php else : ?>
						<?php esc_html_e( 'Pick a project and the connection is verified automatically. Save settings unlocks after a successful test, so a wrong configuration is never stored.', 'aouwal-static-site-export' ); ?>
					<?php endif; ?>
				</p>
				<div class="aouwal-deploy-test-result<?php echo esc_attr( $aouwal_check_class ); ?>" role="status" aria-live="polite">
					<?php if ( $aouwal_check && '' !== (string) $aouwal_check['message'] ) : ?>
						<p><?php echo esc_html( $aouwal_check['message'] ); ?></p>
						<p class="aouwal-deploy-check-time">
							<?php
							printf(
								/* translators: 1: date and time of the last connection test, 2: how long ago that was. */
								esc_html__( 'Last tested %1$s (%2$s ago).', 'aouwal-static-site-export' ),
								esc_html( wp_date( (string) get_option( 'date_format' ) . ' ' . (string) get_option( 'time_format' ), (int) $aouwal_check['time'] ) ),
								esc_html( human_time_diff( (int) $aouwal_check['time'] ) )
							);
							?>
						</p>
					<?php endif; ?>
				</div>

				<?php if ( $aouwal_credentials_ready ) : ?>
					<p class="aouwal-deploy-retest">
						<button type="button" class="button aouwal-deploy-test-target" data-target="<?php echo esc_attr( $aouwal_active_target ); ?>" data-saved="1">
							<?php esc_html_e( 'Test saved settings', 'aouwal-static-site-export' ); ?>
						</button>
					</p>
				<?php endif; ?>

				<div class="aouwal-deploy-settings-actions">
					<button type="submit" class="button button-primary" id="aouwal-deploy-save" <?php disabled( ! $aouwal_check_ok ); ?>>
						<?php esc_html_e( 'Save settings', 'aouwal-static-site-export' ); ?>
					</button>
					<button type="button" class="button aouwal-deploy-target" data-target="<?php echo esc_attr( $aouwal_active_target ); ?>" data-job="<?php echo $aouwal_can_run ? esc_attr( $aouwal_last['id'] ) : ''; ?>" <?php disabled( ! $aouwal_can_run ); ?>>
						<?php esc_html_e( 'Deploy to Cloudflare Pages', 'aouwal-static-site-export' ); ?>
					</button>
					<span class="spinner" id="aouwal-deploy-spinner" aria-hidden="true"></span>
				</div>

				<?php if ( ! $aouwal_can_deploy ) : ?>
					<p class="description"><?php esc_html_e( 'Run and finish an export before deploying.', 'aouwal-static-site-export' ); ?></p>
				<?php elseif ( ! $aouwal_is_enabled ) : ?>
					<p class="description"><?php esc_html_e( 'Enable this target and save its settings to deploy.', 'aouwal-static-site-export' ); ?></p>
				<?php elseif ( ! $aouwal_can_run ) : ?>
					<p class="description"><?php esc_html_e( 'Add the credentials for this target and save the settings to deploy.', 'aouwal-static-site-export' ); ?></p>
				<?php endif; ?>
				<div class="aouwal-deploy-progress" id="aouwal-deploy-progress" hidden>
					<div class="aouwal-deploy-progress-bar" id="aouwal-deploy-progress-bar"></div>
				</div>
				<p class="aouwal-deploy-progress-label" id="aouwal-deploy-progress-label" role="status" aria-live="polite"></p>
				<div id="aouwal-deploy-result" role="status" aria-live="polite"></div>
			</section>
		<?php elseif ( $aouwal_is_netlify ) : ?>
			<section class="aouwal-card" id="aouwal-netlify-step-two" <?php echo $aouwal_step_two ? '' : 'hidden'; ?>>
				<div class="aouwal-card-head">
					<div>
						<p class="aouwal-eyebrow"><?php esc_html_e( 'Step 2', 'aouwal-static-site-export' ); ?></p>
						<h2><?php esc_html_e( 'Site and options', 'aouwal-static-site-export' ); ?></h2>
					</div>
				</div>

				<table class="form-table" role="presentation">
					<tr>
						<th scope="row"><label for="aouwal_netlify_site_id"><?php esc_html_e( 'Site', 'aouwal-static-site-export' ); ?></label></th>
						<td>
							<select id="aouwal_netlify_site_id" name="aouwal_deploy[netlify_site_id]" class="aouwal-cloudflare-project aouwal-connection-field" data-current="<?php echo esc_attr( $aouwal_netlify_site ); ?>">
								<?php if ( '' !== $aouwal_netlify_site ) : ?>
									<option value="<?php echo esc_attr( $aouwal_netlify_site ); ?>" selected="selected"><?php echo esc_html( $aouwal_netlify_site ); ?></option>
								<?php else : ?>
									<option value=""><?php esc_html_e( 'Check the connection to load your sites', 'aouwal-static-site-export' ); ?></option>
								<?php endif; ?>
							</select>
							<input type="text" class="regular-text code aouwal-netlify-site-manual aouwal-connection-field" id="aouwal_netlify_site_manual" name="aouwal_deploy[netlify_site_id]" value="<?php echo esc_attr( $aouwal_netlify_site ); ?>" autocomplete="off" placeholder="mysite.netlify.app" hidden disabled />
							<p class="description">
								<button type="button" class="button-link aouwal-netlify-site-toggle"><?php esc_html_e( 'Type the site name or ID instead', 'aouwal-static-site-export' ); ?></button>
							</p>
							<p class="description"><?php esc_html_e( 'Pick one of the sites this token can deploy. To type it instead, use the Site ID from Site configuration > General (Netlify calls it Project ID) or the full domain such as mysite.netlify.app. A bare name is not enough: Netlify only resolves the ID or the domain. Sites with SSO or a site password reject API deploys; that is a project setting, not a plugin error.', 'aouwal-static-site-export' ); ?></p>
						</td>
					</tr>
					<tr>
						<th scope="row"><?php esc_html_e( 'Options', 'aouwal-static-site-export' ); ?></th>
						<td>
							<label class="aouwal-inline">
								<input type="checkbox" name="aouwal_deploy[netlify_on_export]" value="1" <?php checked( $aouwal_deploy['netlify_on_export'] ); ?> />
								<?php esc_html_e( 'Deploy automatically after every successful export', 'aouwal-static-site-export' ); ?>
							</label>
							<p class="description"><?php esc_html_e( 'Netlify deploys are atomic: the new deploy replaces the previous file set, so content removed from the export disappears from the site.', 'aouwal-static-site-export' ); ?></p>
						</td>
					</tr>
				</table>

				<p class="description aouwal-deploy-save-hint" id="aouwal-deploy-save-hint">
					<?php if ( $aouwal_check_ok ) : ?>
						<?php esc_html_e( 'The connection is verified. Save the settings to keep these values.', 'aouwal-static-site-export' ); ?>
					<?php else : ?>
						<?php esc_html_e( 'Pick a site and the connection is verified automatically. Save settings unlocks after a successful test, so a wrong configuration is never stored.', 'aouwal-static-site-export' ); ?>
					<?php endif; ?>
				</p>
				<div class="aouwal-deploy-test-result<?php echo esc_attr( $aouwal_check_class ); ?>" role="status" aria-live="polite">
					<?php if ( $aouwal_check && '' !== (string) $aouwal_check['message'] ) : ?>
						<p><?php echo esc_html( $aouwal_check['message'] ); ?></p>
						<p class="aouwal-deploy-check-time">
							<?php
							printf(
								/* translators: 1: date and time of the last connection test, 2: how long ago that was. */
								esc_html__( 'Last tested %1$s (%2$s ago).', 'aouwal-static-site-export' ),
								esc_html( wp_date( (string) get_option( 'date_format' ) . ' ' . (string) get_option( 'time_format' ), (int) $aouwal_check['time'] ) ),
								esc_html( human_time_diff( (int) $aouwal_check['time'] ) )
							);
							?>
						</p>
					<?php endif; ?>
				</div>

				<?php if ( $aouwal_credentials_ready ) : ?>
					<p class="aouwal-deploy-retest">
						<button type="button" class="button aouwal-deploy-test-target" data-target="<?php echo esc_attr( $aouwal_active_target ); ?>" data-saved="1">
							<?php esc_html_e( 'Test saved settings', 'aouwal-static-site-export' ); ?>
						</button>
					</p>
				<?php endif; ?>

				<div class="aouwal-deploy-settings-actions">
					<button type="submit" class="button button-primary" id="aouwal-deploy-save" <?php disabled( ! $aouwal_check_ok ); ?>>
						<?php esc_html_e( 'Save settings', 'aouwal-static-site-export' ); ?>
					</button>
					<button type="button" class="button aouwal-deploy-target" data-target="<?php echo esc_attr( $aouwal_active_target ); ?>" data-job="<?php echo $aouwal_can_run ? esc_attr( $aouwal_last['id'] ) : ''; ?>" <?php disabled( ! $aouwal_can_run ); ?>>
						<?php esc_html_e( 'Deploy to Netlify', 'aouwal-static-site-export' ); ?>
					</button>
					<span class="spinner" id="aouwal-deploy-spinner" aria-hidden="true"></span>
				</div>

				<?php if ( ! $aouwal_can_deploy ) : ?>
					<p class="description"><?php esc_html_e( 'Run and finish an export before deploying.', 'aouwal-static-site-export' ); ?></p>
				<?php elseif ( ! $aouwal_is_enabled ) : ?>
					<p class="description"><?php esc_html_e( 'Enable this target and save its settings to deploy.', 'aouwal-static-site-export' ); ?></p>
				<?php elseif ( ! $aouwal_can_run ) : ?>
					<p class="description"><?php esc_html_e( 'Add the credentials for this target and save the settings to deploy.', 'aouwal-static-site-export' ); ?></p>
				<?php endif; ?>
				<div class="aouwal-deploy-progress" id="aouwal-deploy-progress" hidden>
					<div class="aouwal-deploy-progress-bar" id="aouwal-deploy-progress-bar"></div>
				</div>
				<p class="aouwal-deploy-progress-label" id="aouwal-deploy-progress-label" role="status" aria-live="polite"></p>
				<div id="aouwal-deploy-result" role="status" aria-live="polite"></div>
			</section>
		<?php endif; ?>
	</form>
</div>
