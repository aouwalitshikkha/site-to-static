<?php
/**
 * Diagnostics view.
 *
 * @package Aouwal_Static_Export
 */

defined( 'ABSPATH' ) || exit;

$aouwal_diag        = AOUWAL_Diagnostics::cached();
$aouwal_diag_checks = isset( $aouwal_diag['checks'] ) && is_array( $aouwal_diag['checks'] ) ? $aouwal_diag['checks'] : array();
$aouwal_diag_labels = array(
	'pass' => __( 'Passed', 'aouwal-static-site-export' ),
	'warn' => __( 'Warning', 'aouwal-static-site-export' ),
	'fail' => __( 'Failed', 'aouwal-static-site-export' ),
);
$aouwal_diag_counts = array(
	'pass' => 0,
	'warn' => 0,
	'fail' => 0,
);
foreach ( $aouwal_diag_checks as $aouwal_diag_check ) {
	$aouwal_diag_state = isset( $aouwal_diag_check['status'] ) ? (string) $aouwal_diag_check['status'] : 'warn';
	if ( isset( $aouwal_diag_counts[ $aouwal_diag_state ] ) ) {
		++$aouwal_diag_counts[ $aouwal_diag_state ];
	}
}
?>
<div class="aouwal-diagnostics">
	<section class="aouwal-card">
		<div class="aouwal-card-head">
			<div>
				<p class="aouwal-eyebrow"><?php esc_html_e( 'Diagnostics', 'aouwal-static-site-export' ); ?></p>
				<h2><?php esc_html_e( 'Compatibility check', 'aouwal-static-site-export' ); ?></h2>
			</div>
		</div>
		<p class="description"><?php esc_html_e( 'Run these checks before the first export. They test the loopback request, permalinks, the uploads folder, the PHP extensions, the server limits and plugins that change how a static copy behaves.', 'aouwal-static-site-export' ); ?></p>
		<p class="description"><?php esc_html_e( 'The checks are read-only. Only the result is stored, for five minutes, so the table survives a reload.', 'aouwal-static-site-export' ); ?></p>

		<form method="post" action="<?php echo esc_url( admin_url( 'admin-post.php' ) ); ?>" class="aouwal-diagnostics-form">
			<input type="hidden" name="action" value="aouwal_diagnostics" />
			<?php wp_nonce_field( 'aouwal_diagnostics' ); ?>
			<button type="submit" class="button button-primary">
				<?php echo $aouwal_diag_checks ? esc_html__( 'Run checks again', 'aouwal-static-site-export' ) : esc_html__( 'Run checks', 'aouwal-static-site-export' ); ?>
			</button>
			<?php if ( ! empty( $aouwal_diag['time'] ) ) : ?>
				<span class="description">
					<?php
					printf(
						/* translators: %s: how long ago the checks ran. */
						esc_html__( 'Last run %s ago.', 'aouwal-static-site-export' ),
						esc_html( human_time_diff( (int) $aouwal_diag['time'] ) )
					);
					?>
				</span>
			<?php endif; ?>
		</form>
	</section>

	<?php if ( $aouwal_diag_checks ) : ?>
		<section class="aouwal-card">
			<div class="aouwal-card-head">
				<div>
					<p class="aouwal-eyebrow"><?php esc_html_e( 'Results', 'aouwal-static-site-export' ); ?></p>
					<h2>
						<?php
						printf(
							/* translators: 1: passed checks, 2: warnings, 3: failures. */
							esc_html__( '%1$d passed, %2$d warnings, %3$d failed', 'aouwal-static-site-export' ),
							(int) $aouwal_diag_counts['pass'],
							(int) $aouwal_diag_counts['warn'],
							(int) $aouwal_diag_counts['fail']
						);
						?>
					</h2>
				</div>
			</div>
			<div class="aouwal-table-scroll">
				<table class="widefat striped aouwal-table">
					<thead>
						<tr>
							<th scope="col"><?php esc_html_e( 'Check', 'aouwal-static-site-export' ); ?></th>
							<th scope="col"><?php esc_html_e( 'Status', 'aouwal-static-site-export' ); ?></th>
							<th scope="col"><?php esc_html_e( 'Result', 'aouwal-static-site-export' ); ?></th>
							<th scope="col"><?php esc_html_e( 'How to fix', 'aouwal-static-site-export' ); ?></th>
						</tr>
					</thead>
					<tbody>
						<?php foreach ( $aouwal_diag_checks as $aouwal_diag_check ) : ?>
							<?php
							$aouwal_diag_status = isset( $aouwal_diag_check['status'] ) ? (string) $aouwal_diag_check['status'] : 'warn';
							if ( ! isset( $aouwal_diag_labels[ $aouwal_diag_status ] ) ) {
								$aouwal_diag_status = 'warn';
							}
							?>
							<tr>
								<td><strong><?php echo esc_html( (string) $aouwal_diag_check['label'] ); ?></strong></td>
								<td><span class="aouwal-diag-status aouwal-diag-<?php echo esc_attr( $aouwal_diag_status ); ?>"><?php echo esc_html( $aouwal_diag_labels[ $aouwal_diag_status ] ); ?></span></td>
								<td><?php echo esc_html( (string) $aouwal_diag_check['value'] ); ?></td>
								<td><?php echo esc_html( (string) $aouwal_diag_check['hint'] ); ?></td>
							</tr>
						<?php endforeach; ?>
					</tbody>
				</table>
			</div>
		</section>
	<?php else : ?>
		<section class="aouwal-card">
			<p class="description"><?php esc_html_e( 'No result yet. Use Run checks to test this site.', 'aouwal-static-site-export' ); ?></p>
		</section>
	<?php endif; ?>
</div>
