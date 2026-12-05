<?php
/**
 * Webhooks screen.
 *
 * Loaded from deploy.php when the Deploy tab carries ?screen=webhooks. Lists the
 * saved endpoints and opens one editor at a time, the same way a deployment
 * target has its own configuration screen.
 *
 * @package Aouwal_Static_Export
 */

defined( 'ABSPATH' ) || exit;

if ( ! isset( $aouwal_deploy_url ) ) {
	return;
}

$aouwal_hooks       = AOUWAL_Webhooks::all();
$aouwal_hook_events = AOUWAL_Webhooks::events();
$aouwal_hook_test   = get_transient( 'aouwal_webhook_test_' . get_current_user_id() );
if ( false !== $aouwal_hook_test ) {
	delete_transient( 'aouwal_webhook_test_' . get_current_user_id() );
}

$aouwal_edit = isset( $_GET['endpoint'] ) ? sanitize_key( wp_unslash( $_GET['endpoint'] ) ) : ''; // phpcs:ignore WordPress.Security.NonceVerification.Recommended
if ( 'new' !== $aouwal_edit && ( '' === $aouwal_edit || ! isset( $aouwal_hooks[ $aouwal_edit ] ) ) ) {
	$aouwal_edit = '';
}

$aouwal_hooks_url = add_query_arg( 'screen', 'webhooks', $aouwal_deploy_url );
$aouwal_new_url   = add_query_arg( 'endpoint', 'new', $aouwal_hooks_url );
$aouwal_back_url  = $aouwal_deploy_url;

$aouwal_save_url = admin_url( 'admin-post.php' );

if ( '' !== $aouwal_edit ) :
	$aouwal_hook = 'new' === $aouwal_edit
		? array(
			'label'   => '',
			'url'     => '',
			'method'  => 'POST',
			'events'  => array( 'export.completed', 'export.failed' ),
			'headers' => '',
			'secret'  => '',
			'enabled' => 0,
			'private' => 0,
			'timeout' => 10,
			'retries' => 2,
			'last'    => array(),
		)
		: $aouwal_hooks[ $aouwal_edit ];
	?>
	<div class="aouwal-deploy">
		<p class="aouwal-deploy-back">
			<a href="<?php echo esc_url( $aouwal_hooks_url ); ?>">&larr; <?php esc_html_e( 'All webhooks', 'aouwal-static-site-export' ); ?></a>
		</p>

		<?php if ( is_array( $aouwal_hook_test ) ) : ?>
			<div class="notice <?php echo ! empty( $aouwal_hook_test['ok'] ) ? 'notice-success' : 'notice-error'; ?> inline"><p><?php echo esc_html( (string) $aouwal_hook_test['message'] ); ?></p></div>
		<?php endif; ?>

		<section class="aouwal-card">
			<div class="aouwal-card-head">
				<div>
					<p class="aouwal-eyebrow"><?php esc_html_e( 'Automation', 'aouwal-static-site-export' ); ?></p>
					<h2>
						<?php
						echo 'new' === $aouwal_edit
							? esc_html__( 'New webhook endpoint', 'aouwal-static-site-export' )
							: esc_html__( 'Edit webhook endpoint', 'aouwal-static-site-export' );
						?>
					</h2>
				</div>
			</div>

			<form method="post" action="<?php echo esc_url( $aouwal_save_url ); ?>" class="aouwal-webhooks-form">
				<?php wp_nonce_field( 'aouwal_webhooks' ); ?>
				<input type="hidden" name="action" value="aouwal_webhooks_save" />
				<input type="hidden" name="aouwal_webhooks[0][id]" value="<?php echo esc_attr( 'new' === $aouwal_edit ? '' : $aouwal_edit ); ?>" />

				<table class="form-table" role="presentation">
					<tr>
						<th scope="row"><label for="aouwal_hook_label"><?php esc_html_e( 'Label', 'aouwal-static-site-export' ); ?></label></th>
						<td><input type="text" id="aouwal_hook_label" class="regular-text" name="aouwal_webhooks[0][label]" value="<?php echo esc_attr( (string) $aouwal_hook['label'] ); ?>" placeholder="<?php esc_attr_e( 'Build pipeline', 'aouwal-static-site-export' ); ?>" /></td>
					</tr>
					<tr>
						<th scope="row"><label for="aouwal_hook_url"><?php esc_html_e( 'Endpoint URL', 'aouwal-static-site-export' ); ?></label></th>
						<td>
							<input type="url" id="aouwal_hook_url" class="large-text" name="aouwal_webhooks[0][url]" value="<?php echo esc_attr( (string) $aouwal_hook['url'] ); ?>" placeholder="https://example.com/hooks/aouwal" />
							<p class="description"><?php esc_html_e( 'HTTPS is required. HTTP is accepted only for localhost and 127.0.0.1.', 'aouwal-static-site-export' ); ?></p>
						</td>
					</tr>
					<tr>
						<th scope="row"><?php esc_html_e( 'Request', 'aouwal-static-site-export' ); ?></th>
						<td>
							<label>
								<?php esc_html_e( 'Method', 'aouwal-static-site-export' ); ?>
								<select name="aouwal_webhooks[0][method]">
									<option value="POST" <?php selected( (string) $aouwal_hook['method'], 'POST' ); ?>>POST</option>
									<option value="PUT" <?php selected( (string) $aouwal_hook['method'], 'PUT' ); ?>>PUT</option>
								</select>
							</label>
							<label class="aouwal-inline"><input type="checkbox" name="aouwal_webhooks[0][enabled]" value="1" <?php checked( ! empty( $aouwal_hook['enabled'] ) ); ?> /> <?php esc_html_e( 'Enabled', 'aouwal-static-site-export' ); ?></label>
							<label class="aouwal-inline"><input type="checkbox" name="aouwal_webhooks[0][private]" value="1" <?php checked( ! empty( $aouwal_hook['private'] ) ); ?> /> <?php esc_html_e( 'Allow private hosts', 'aouwal-static-site-export' ); ?></label>
						</td>
					</tr>
					<tr>
						<th scope="row"><?php esc_html_e( 'Events', 'aouwal-static-site-export' ); ?></th>
						<td>
							<?php $aouwal_hook_hints = AOUWAL_Webhooks::hints(); ?>
							<div class="aouwal-event-grid">
								<?php foreach ( $aouwal_hook_events as $aouwal_event_key => $aouwal_event_label ) : ?>
									<label class="aouwal-event-tile">
										<input type="checkbox" name="aouwal_webhooks[0][events][]" value="<?php echo esc_attr( $aouwal_event_key ); ?>" <?php checked( in_array( $aouwal_event_key, (array) $aouwal_hook['events'], true ) ); ?> />
										<span class="aouwal-event-copy">
											<strong><?php echo esc_html( $aouwal_event_label ); ?></strong>
											<?php if ( isset( $aouwal_hook_hints[ $aouwal_event_key ] ) ) : ?>
												<small><?php echo esc_html( $aouwal_hook_hints[ $aouwal_event_key ] ); ?></small>
											<?php endif; ?>
										</span>
									</label>
								<?php endforeach; ?>
							</div>
						</td>
					</tr>
					<tr>
						<th scope="row"><label for="aouwal_hook_secret"><?php esc_html_e( 'Signing secret', 'aouwal-static-site-export' ); ?></label></th>
						<td>
							<input type="password" id="aouwal_hook_secret" class="regular-text" autocomplete="new-password" name="aouwal_webhooks[0][secret]" value="" placeholder="<?php echo '' !== (string) $aouwal_hook['secret'] ? esc_attr__( 'Stored, leave blank to keep', 'aouwal-static-site-export' ) : esc_attr__( 'Optional shared secret', 'aouwal-static-site-export' ); ?>" />
							<?php if ( '' !== (string) $aouwal_hook['secret'] ) : ?>
								<label class="aouwal-inline"><input type="checkbox" name="aouwal_webhooks[0][secret_clear]" value="1" /> <?php esc_html_e( 'Remove stored secret', 'aouwal-static-site-export' ); ?></label>
							<?php endif; ?>
							<p class="description"><?php esc_html_e( 'Each request carries X-Aouwal-Signature: sha256=HMAC of the raw body with this secret.', 'aouwal-static-site-export' ); ?></p>
						</td>
					</tr>
					<tr>
						<th scope="row"><label for="aouwal_hook_headers"><?php esc_html_e( 'Custom headers', 'aouwal-static-site-export' ); ?></label></th>
						<td>
							<textarea id="aouwal_hook_headers" class="large-text code" rows="3" name="aouwal_webhooks[0][headers]" placeholder="X-Environment: production"><?php echo esc_textarea( (string) $aouwal_hook['headers'] ); ?></textarea>
							<p class="description"><?php esc_html_e( 'One Name: value per line, up to 20.', 'aouwal-static-site-export' ); ?></p>
						</td>
					</tr>
					<tr>
						<th scope="row"><?php esc_html_e( 'Delivery', 'aouwal-static-site-export' ); ?></th>
						<td>
							<label><?php esc_html_e( 'Timeout', 'aouwal-static-site-export' ); ?> <input type="number" min="1" max="60" class="small-text" name="aouwal_webhooks[0][timeout]" value="<?php echo esc_attr( (int) $aouwal_hook['timeout'] ); ?>" /> <?php esc_html_e( 'seconds', 'aouwal-static-site-export' ); ?></label>
							<label><?php esc_html_e( 'Retries', 'aouwal-static-site-export' ); ?> <input type="number" min="0" max="5" class="small-text" name="aouwal_webhooks[0][retries]" value="<?php echo esc_attr( (int) $aouwal_hook['retries'] ); ?>" /></label>
						</td>
					</tr>
				</table>

				<?php if ( '' !== $aouwal_edit && ! empty( $aouwal_hook['last'] ) && is_array( $aouwal_hook['last'] ) ) : ?>
					<p class="description">
						<?php
						printf(
							/* translators: 1: event name, 2: HTTP status code, 3: time. */
							esc_html__( 'Last delivery: %1$s returned HTTP %2$d at %3$s.', 'aouwal-static-site-export' ),
							esc_html( (string) $aouwal_hook['last']['event'] ),
							(int) $aouwal_hook['last']['code'],
							esc_html( (string) $aouwal_hook['last']['time'] )
						);
						?>
					</p>
				<?php endif; ?>

				<p class="aouwal-webhook-foot">
					<?php submit_button( __( 'Save endpoint', 'aouwal-static-site-export' ), 'primary', 'submit', false ); ?>
					<a class="button" href="<?php echo esc_url( $aouwal_hooks_url ); ?>"><?php esc_html_e( 'Cancel', 'aouwal-static-site-export' ); ?></a>
					<?php if ( '' !== $aouwal_edit ) : ?>
						<a class="button" href="
						<?php
						echo esc_url(
							wp_nonce_url(
								add_query_arg(
									array(
										'action'   => 'aouwal_webhook_test',
										'endpoint' => $aouwal_edit,
									),
									admin_url( 'admin-post.php' )
								),
								'aouwal_webhook_test'
							)
						);
						?>
												"><?php esc_html_e( 'Send test event', 'aouwal-static-site-export' ); ?></a>
					<?php endif; ?>
				</p>

				<?php if ( '' !== $aouwal_edit ) : ?>
					<p>
						<label class="aouwal-inline">
							<input type="checkbox" name="aouwal_webhooks[0][delete]" value="1" />
							<?php esc_html_e( 'Delete this endpoint when saving', 'aouwal-static-site-export' ); ?>
						</label>
					</p>
				<?php endif; ?>
			</form>
		</section>
	</div>
	<?php
	return;
endif;
?>
<div class="aouwal-deploy">
	<p class="aouwal-deploy-back">
		<a href="<?php echo esc_url( $aouwal_back_url ); ?>">&larr; <?php esc_html_e( 'Deployment targets', 'aouwal-static-site-export' ); ?></a>
	</p>

	<?php if ( isset( $_GET['aouwal_hooks'] ) && '1' === sanitize_text_field( wp_unslash( $_GET['aouwal_hooks'] ) ) ) : // phpcs:ignore WordPress.Security.NonceVerification.Recommended -- Read-only notice flag. ?>
		<div class="notice notice-success inline"><p><?php esc_html_e( 'Webhook endpoint saved.', 'aouwal-static-site-export' ); ?></p></div>
	<?php endif; ?>
	<?php if ( isset( $_GET['aouwal_hooks'] ) && '3' === sanitize_text_field( wp_unslash( $_GET['aouwal_hooks'] ) ) ) : // phpcs:ignore WordPress.Security.NonceVerification.Recommended -- Read-only notice flag. ?>
		<div class="notice notice-success inline"><p><?php esc_html_e( 'Webhook endpoint deleted.', 'aouwal-static-site-export' ); ?></p></div>
	<?php endif; ?>
	<?php if ( is_array( $aouwal_hook_test ) ) : ?>
		<div class="notice <?php echo ! empty( $aouwal_hook_test['ok'] ) ? 'notice-success' : 'notice-error'; ?> inline"><p><?php echo esc_html( (string) $aouwal_hook_test['message'] ); ?></p></div>
	<?php endif; ?>

	<section class="aouwal-card">
		<div class="aouwal-card-head">
			<div>
				<p class="aouwal-eyebrow"><?php esc_html_e( 'Automation', 'aouwal-static-site-export' ); ?></p>
				<h2><?php esc_html_e( 'Webhook endpoints', 'aouwal-static-site-export' ); ?></h2>
			</div>
			<a class="button button-primary" href="<?php echo esc_url( $aouwal_new_url ); ?>"><?php esc_html_e( 'Add endpoint', 'aouwal-static-site-export' ); ?></a>
		</div>
		<p class="description">
			<?php esc_html_e( 'Send a signed JSON message to your own service when an export starts, finishes or fails, or when a deployment succeeds or fails. Delivery runs on WP-Cron, so a slow receiver never blocks an export.', 'aouwal-static-site-export' ); ?>
		</p>

		<?php if ( empty( $aouwal_hooks ) ) : ?>
			<p class="aouwal-empty"><?php esc_html_e( 'No endpoint yet. Add one to receive export and deployment events.', 'aouwal-static-site-export' ); ?></p>
		<?php else : ?>
			<div class="aouwal-webhooks-list">
				<?php foreach ( $aouwal_hooks as $aouwal_hook_id => $aouwal_hook ) : ?>
					<?php
					$aouwal_hook_last  = isset( $aouwal_hook['last'] ) && is_array( $aouwal_hook['last'] ) ? $aouwal_hook['last'] : array();
					$aouwal_hook_title = '' !== (string) $aouwal_hook['label'] ? (string) $aouwal_hook['label'] : (string) $aouwal_hook['url'];
					$aouwal_hook_names = array();
					foreach ( (array) $aouwal_hook['events'] as $aouwal_event_key ) {
						if ( isset( $aouwal_hook_events[ $aouwal_event_key ] ) ) {
							$aouwal_hook_names[] = $aouwal_hook_events[ $aouwal_event_key ];
						}
					}
					$aouwal_hook_edit = add_query_arg( 'endpoint', $aouwal_hook_id, $aouwal_hooks_url );

					$aouwal_hook_test_url   = wp_nonce_url(
						add_query_arg(
							array(
								'action'   => 'aouwal_webhook_test',
								'endpoint' => $aouwal_hook_id,
							),
							admin_url( 'admin-post.php' )
						),
						'aouwal_webhook_test'
					);
					$aouwal_hook_delete_url = wp_nonce_url(
						add_query_arg(
							array(
								'action'   => 'aouwal_webhook_delete',
								'endpoint' => $aouwal_hook_id,
							),
							admin_url( 'admin-post.php' )
						),
						'aouwal_webhook_delete'
					);
					?>
					<section class="aouwal-card aouwal-deploy-target-card">
						<div class="aouwal-card-head">
							<div>
								<p class="aouwal-eyebrow"><?php esc_html_e( 'Webhook', 'aouwal-static-site-export' ); ?></p>
								<h2><?php echo esc_html( $aouwal_hook_title ); ?></h2>
							</div>
							<span class="aouwal-deploy-status is-<?php echo ! empty( $aouwal_hook['enabled'] ) ? 'on' : 'off'; ?>">
								<?php echo ! empty( $aouwal_hook['enabled'] ) ? esc_html__( 'Enabled', 'aouwal-static-site-export' ) : esc_html__( 'Off', 'aouwal-static-site-export' ); ?>
							</span>
						</div>
						<div class="aouwal-deploy-target-body">
							<p class="aouwal-deploy-target-meta"><code><?php echo esc_html( (string) $aouwal_hook['url'] ); ?></code></p>
							<?php if ( empty( $aouwal_hook_names ) ) : ?>
								<p class="description"><?php esc_html_e( 'No event selected.', 'aouwal-static-site-export' ); ?></p>
							<?php else : ?>
								<p class="aouwal-event-pills">
									<?php foreach ( $aouwal_hook_names as $aouwal_hook_event_name ) : ?>
										<span class="aouwal-event-pill"><?php echo esc_html( $aouwal_hook_event_name ); ?></span>
									<?php endforeach; ?>
								</p>
							<?php endif; ?>
							<?php if ( ! empty( $aouwal_hook_last ) ) : ?>
								<p class="description">
									<?php
									printf(
										/* translators: 1: event name, 2: HTTP status code, 3: time. */
										esc_html__( 'Last delivery: %1$s returned HTTP %2$d at %3$s.', 'aouwal-static-site-export' ),
										esc_html( (string) $aouwal_hook_last['event'] ),
										(int) $aouwal_hook_last['code'],
										esc_html( (string) $aouwal_hook_last['time'] )
									);
									?>
								</p>
							<?php endif; ?>
							<div class="aouwal-deploy-target-actions">
								<a class="button button-primary" href="<?php echo esc_url( $aouwal_hook_edit ); ?>"><?php esc_html_e( 'Edit endpoint', 'aouwal-static-site-export' ); ?></a>
								<a class="button" href="<?php echo esc_url( $aouwal_hook_test_url ); ?>"><?php esc_html_e( 'Send test event', 'aouwal-static-site-export' ); ?></a>
								<a
									class="button aouwal-button-danger"
									href="<?php echo esc_url( $aouwal_hook_delete_url ); ?>"
									onclick="return confirm('<?php echo esc_js( __( 'Delete this webhook endpoint?', 'aouwal-static-site-export' ) ); ?>');"
								><?php esc_html_e( 'Delete', 'aouwal-static-site-export' ); ?></a>
							</div>
						</div>
					</section>
				<?php endforeach; ?>
			</div>
		<?php endif; ?>
	</section>
</div>
