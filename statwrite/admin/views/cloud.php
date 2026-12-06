<?php
defined( 'ABSPATH' ) || exit;

// phpcs:disable WordPress.NamingConventions.PrefixAllGlobals.NonPrefixedVariableFound -- Template variables are local to the admin method that requires this file.

$settings_url = add_query_arg( array( 'page' => 'statwrite-settings' ), admin_url( 'admin.php' ) );
$notice       = get_transient( 'wphs_cloud_notice' );

if ( $notice ) {
	delete_transient( 'wphs_cloud_notice' );
}

$token_set      = ! empty( $token_set );
$overview       = isset( $overview ) && is_array( $overview ) ? $overview : array();
$overview_error = isset( $overview_error ) ? (string) $overview_error : '';
$overview_stale = ! empty( $overview_stale );

$console_analytics = isset( $overview['analytics'] ) && is_array( $overview['analytics'] ) ? $overview['analytics'] : null;
$ca_sessions       = $console_analytics ? (int) ( $console_analytics['sessions'] ?? 0 ) : 0;
$ca_bounce         = 0;
$ca_avg            = 0;
$ca_days           = $console_analytics ? max( 1, (int) ( $console_analytics['range_days'] ?? 7 ) ) : 7;

if ( $console_analytics ) {
	if ( isset( $console_analytics['bounce_rate'] ) && is_numeric( $console_analytics['bounce_rate'] ) ) {
		$ca_bounce = (float) $console_analytics['bounce_rate'];
	} elseif ( $ca_sessions > 0 ) {
		$ca_bounce = ( (float) ( $console_analytics['bounces'] ?? 0 ) / $ca_sessions ) * 100;
	}

	if ( isset( $console_analytics['avg_engaged'] ) && is_numeric( $console_analytics['avg_engaged'] ) ) {
		$ca_avg = (float) $console_analytics['avg_engaged'];
	} elseif ( $ca_sessions > 0 ) {
		$ca_avg = (float) ( $console_analytics['engaged'] ?? 0 ) / $ca_sessions;
	}
}

/* translators: %s: time difference, for example "5 minutes". */
$last_success = $status['last_success'] > 0 ? sprintf( __( '%s ago', 'statwrite' ), human_time_diff( $status['last_success'], time() ) ) : __( 'Not yet', 'statwrite' );
/* translators: %s: time difference, for example "5 minutes". */
$last_attempt = $status['last_attempt'] > 0 ? sprintf( __( '%s ago', 'statwrite' ), human_time_diff( $status['last_attempt'], time() ) ) : __( 'No attempts yet', 'statwrite' );
/* translators: %s: time difference until the next attempt. */
$next_attempt = $status['next_attempt'] > time() ? sprintf( __( 'in about %s', 'statwrite' ), human_time_diff( time(), $status['next_attempt'] ) ) : '—';
$cron_next    = $status['cron_next'] > time() ? wp_date( 'Y/m/d H:i', $status['cron_next'] ) : __( 'Waiting to run', 'statwrite' );
$connected    = $status['token_set'] && '' === $status['last_error'];
?>
<div class="wrap wphs" dir="<?php echo esc_attr( is_rtl() ? 'rtl' : 'ltr' ); ?>">
	<hr class="wp-header-end">
	<header class="wphs-hero">
		<div class="wphs-hero-brand">
			<span class="wphs-logo"><img src="<?php echo esc_url( WPHS_URL . 'assets/logo.png' ); ?>" alt="" width="38" height="38"></span>
			<div>
				<h1 class="wphs-title"><?php esc_html_e( 'Statwrite Dashboard', 'statwrite' ); ?> <?php WPHS_Admin::byline(); ?></h1>
				<p class="wphs-sub"><?php esc_html_e( 'Cloud mode — analytics data is not stored on this site', 'statwrite' ); ?></p>
			</div>
		</div>
		<div class="wphs-hero-side">
			<span class="wphs-live<?php echo esc_attr( $connected ? ' is-on' : '' ); ?>"><i></i><?php echo $status['token_set'] ? ( $connected ? esc_html__( 'Connection ready', 'statwrite' ) : esc_html__( 'Needs review', 'statwrite' ) ) : esc_html__( 'Not configured', 'statwrite' ); ?></span>
			<a class="wphs-btn is-ghost" href="<?php echo esc_url( admin_url( 'admin.php?page=statwrite-writer' ) ); ?>"><?php esc_html_e( 'AI Writer', 'statwrite' ); ?></a>
			<a class="wphs-btn is-ghost" href="<?php echo esc_url( $settings_url ); ?>"><?php esc_html_e( 'Settings', 'statwrite' ); ?></a>
		</div>
	</header>

	<?php if ( $notice ) : ?>
		<div class="wphs-notice<?php echo esc_attr( 'success' === $notice['type'] ? ' is-success' : ' is-error' ); ?>"><?php echo esc_html( $notice['message'] ); ?></div>
	<?php endif; ?>

	<?php if ( ! $status['token_set'] ) : ?>
		<div class="wphs-notice is-error"><?php esc_html_e( 'The site connection key is not set. Nothing is sent to the console until you enter the key in Settings.', 'statwrite' ); ?></div>
	<?php endif; ?>

	<?php if ( $token_set ) : ?>
		<?php require WPHS_DIR . 'admin/views/site-status.php'; ?>
	<?php endif; ?>

	<?php if ( $console_analytics ) : ?>
		<section class="wphs-card">
			<div class="wphs-card-head">
				<h2><?php WPHS_Admin::wphub_mark(); ?><?php esc_html_e( 'Console analytics', 'statwrite' ); ?></h2>
				<span class="wphs-muted">
				<?php
				/* translators: %s: number of days. */
				echo esc_html( sprintf( _n( 'Last %s day', 'Last %s days', $ca_days, 'statwrite' ), number_format_i18n( $ca_days ) ) );
				?>
				</span>
			</div>
			<div class="wphs-console-stats">
				<div><span><?php esc_html_e( 'Pageviews', 'statwrite' ); ?></span><strong><?php echo esc_html( WPHS_Reports::int( $console_analytics['pageviews'] ?? 0 ) ); ?></strong></div>
				<div><span><?php esc_html_e( 'Visitors', 'statwrite' ); ?></span><strong><?php echo esc_html( WPHS_Reports::int( $console_analytics['visitors'] ?? 0 ) ); ?></strong></div>
				<div><span><?php esc_html_e( 'Sessions', 'statwrite' ); ?></span><strong><?php echo esc_html( WPHS_Reports::int( $console_analytics['sessions'] ?? 0 ) ); ?></strong></div>
				<div><span><?php esc_html_e( 'Bounce rate', 'statwrite' ); ?></span><strong><?php echo esc_html( number_format_i18n( $ca_bounce, 0 ) . '%' ); ?></strong></div>
				<div><span><?php esc_html_e( 'Avg. engaged time', 'statwrite' ); ?></span><strong><?php echo esc_html( WPHS_Reports::duration( $ca_avg ) ); ?></strong></div>
			</div>
			<p class="wphs-table-note"><?php esc_html_e( 'Only visits with a detected browser are shown; see the console analytics dashboard for other modes.', 'statwrite' ); ?></p>
		</section>
	<?php endif; ?>

	<?php if ( $history['days'] > 0 ) : ?>
		<?php
		$h_state   = isset( $history_state ) && is_array( $history_state ) ? $history_state : array( 'status' => '' );
		$h_status  = (string) $h_state['status'];
		$h_sending = in_array( $h_status, array( 'queued', 'sending' ), true );
		$h_total   = max( 1, (int) ( $h_state['total'] ?? 0 ) );
		$h_sent    = min( $h_total, (int) ( $h_state['sent'] ?? 0 ) );
		$h_view    = add_query_arg(
			array(
				'page' => 'statwrite',
				'view' => 'local',
			),
			admin_url( 'admin.php' )
		);
		$h_confirm = 'done' === $h_status
			? __( 'Delete the reports stored on this site? A copy is already in the console. This cannot be undone.', 'statwrite' )
			: __( 'Delete the reports stored on this site? They have not been sent to the console, so they will be lost for good. This cannot be undone.', 'statwrite' );
		?>
		<section class="wphs-card wphs-history-card" id="wphs-local-history">
			<div class="wphs-card-head">
				<h2><?php esc_html_e( 'Reports stored on this site', 'statwrite' ); ?></h2>
				<?php if ( 'done' === $h_status ) : ?>
					<span class="wphs-pill is-green"><?php esc_html_e( 'Also in the console', 'statwrite' ); ?></span>
				<?php elseif ( $h_sending ) : ?>
					<span class="wphs-pill is-amber"><?php esc_html_e( 'Sending', 'statwrite' ); ?></span>
				<?php elseif ( in_array( $h_status, array( 'failed', 'unsupported' ), true ) ) : ?>
					<span class="wphs-pill is-failed"><?php esc_html_e( 'Not sent', 'statwrite' ); ?></span>
				<?php else : ?>
					<span class="wphs-pill"><?php esc_html_e( 'Only on this site', 'statwrite' ); ?></span>
				<?php endif; ?>
			</div>
			<p class="wphs-history-range">
				<?php
				echo esc_html(
					sprintf(
						/* translators: 1: number of days, 2: first day, 3: last day. */
						_n( '%1$s day of reports, %2$s to %3$s, recorded before analytics moved to the console.', '%1$s days of reports, %2$s to %3$s, recorded before analytics moved to the console.', $history['days'], 'statwrite' ),
						number_format_i18n( $history['days'] ),
						WPHS_Reports::day_label( $history['first'] ),
						WPHS_Reports::day_label( $history['last'] )
					)
				);
				?>
			</p>

			<?php if ( $h_sending ) : ?>
				<div class="wphs-progress" role="progressbar" aria-valuemin="0" aria-valuemax="<?php echo esc_attr( $h_total ); ?>" aria-valuenow="<?php echo esc_attr( $h_sent ); ?>">
					<span style="width:<?php echo esc_attr( (string) round( $h_sent / $h_total * 100 ) ); ?>%"></span>
				</div>
				<p class="wphs-hint">
					<?php
					if ( ! $status['token_set'] ) {
						esc_html_e( 'Waiting for the site key: sending starts as soon as you add it in Settings.', 'statwrite' );
					} else {
						/* translators: 1: days sent, 2: days in total. */
						echo esc_html( sprintf( __( 'Sending to the console in the background: %1$s of %2$s days done. You can leave this page.', 'statwrite' ), number_format_i18n( $h_sent ), number_format_i18n( $h_total ) ) );

						if ( ! empty( $h_state['error'] ) ) {
							echo ' ' . esc_html__( 'The console did not answer the last attempt; it is retried automatically.', 'statwrite' );
						}
					}
					?>
				</p>
			<?php elseif ( 'done' === $h_status ) : ?>
				<p class="wphs-hint">
					<?php
					/* translators: %s: date and time. */
					echo esc_html( sprintf( __( 'Sent to the console on %s, so the console shows your full history. The copy here is no longer needed; delete it whenever you like.', 'statwrite' ), wp_date( get_option( 'date_format' ) . ' ' . get_option( 'time_format' ), (int) ( $h_state['done_at'] ?? time() ) ) ) );
					?>
				</p>
			<?php elseif ( in_array( $h_status, array( 'failed', 'unsupported' ), true ) ) : ?>
				<p class="wphs-hint is-error"><?php echo esc_html( WPHS_Admin::history_error( $h_state ) ); ?></p>
			<?php else : ?>
				<p class="wphs-hint"><?php esc_html_e( 'They are kept here and are not in the console, so console reports start from the day you switched. Send them to see your full history in one place.', 'statwrite' ); ?></p>
			<?php endif; ?>

			<div class="wphs-actions-row">
				<a class="wphs-btn is-secondary" href="<?php echo esc_url( $h_view ); ?>"><?php esc_html_e( 'View these reports', 'statwrite' ); ?></a>
				<?php if ( ! $h_sending && 'done' !== $h_status ) : ?>
					<form method="post" action="<?php echo esc_url( admin_url( 'admin-post.php' ) ); ?>">
						<input type="hidden" name="action" value="wphs_history_send">
						<?php wp_nonce_field( 'wphs_history_send' ); ?>
						<button type="submit" class="wphs-btn is-primary"<?php disabled( ! $status['token_set'] ); ?>>
							<?php echo in_array( $h_status, array( 'failed', 'unsupported' ), true ) ? esc_html__( 'Try sending again', 'statwrite' ) : esc_html__( 'Send to the console', 'statwrite' ); ?>
						</button>
					</form>
				<?php endif; ?>
				<?php if ( ! $h_sending ) : ?>
					<form method="post" action="<?php echo esc_url( admin_url( 'admin-post.php' ) ); ?>" data-wphs-confirm="<?php echo esc_attr( $h_confirm ); ?>">
						<input type="hidden" name="action" value="wphs_purge_local">
						<?php wp_nonce_field( 'wphs_purge_local' ); ?>
						<button type="submit" class="wphs-btn is-danger"><?php esc_html_e( 'Delete from this site', 'statwrite' ); ?></button>
					</form>
				<?php endif; ?>
			</div>
		</section>
	<?php endif; ?>

	<section class="wphs-kpis">
		<div class="wphs-kpi">
			<div class="wphs-kpi-top"><span class="wphs-kpi-label"><?php esc_html_e( 'Queued', 'statwrite' ); ?></span></div>
			<div class="wphs-kpi-value"><?php echo esc_html( WPHS_Reports::int( $status['pending'] ) ); ?></div>
			<div class="wphs-kpi-foot"><span>
			<?php
			/* translators: %1$s: data size; %2$s: number of files. */
			echo esc_html( sprintf( __( '%1$s in %2$s files', 'statwrite' ), size_format( $status['spool_size'], 1 ), number_format_i18n( $status['files'] ) ) );
			?>
			</span></div>
		</div>
		<div class="wphs-kpi">
			<div class="wphs-kpi-top"><span class="wphs-kpi-label"><?php esc_html_e( 'Last successful sync', 'statwrite' ); ?></span></div>
			<div class="wphs-kpi-value is-compact"><?php echo esc_html( $last_success ); ?></div>
			<div class="wphs-kpi-foot"><span><?php esc_html_e( 'Last attempt:', 'statwrite' ); ?> <?php echo esc_html( $last_attempt ); ?></span></div>
		</div>
		<div class="wphs-kpi">
			<div class="wphs-kpi-top"><span class="wphs-kpi-label"><?php esc_html_e( 'Consecutive failures', 'statwrite' ); ?></span></div>
			<div class="wphs-kpi-value"><?php echo esc_html( WPHS_Reports::int( $status['failures'] ) ); ?></div>
			<div class="wphs-kpi-foot"><span><?php esc_html_e( 'Next attempt:', 'statwrite' ); ?> <?php echo esc_html( $next_attempt ); ?></span></div>
		</div>
	</section>

	<section class="wphs-card">
		<div class="wphs-card-head">
			<h2><?php esc_html_e( 'Connection status', 'statwrite' ); ?></h2>
			<a class="wphs-muted" href="<?php echo esc_url( $status['console_url'] ); ?>" target="_blank" rel="noopener"><?php esc_html_e( 'Open console', 'statwrite' ); ?></a>
		</div>
		<div class="wphs-status-grid">
			<div class="wphs-status-item">
				<div class="wphs-status-label"><?php esc_html_e( 'Connection key', 'statwrite' ); ?></div>
				<div class="wphs-status-value <?php echo esc_attr( $status['token_set'] ? 'is-ok' : 'is-warn' ); ?>"><?php echo $status['token_set'] ? esc_html__( 'Configured', 'statwrite' ) : esc_html__( 'Not configured', 'statwrite' ); ?></div>
			</div>
			<div class="wphs-status-item">
				<div class="wphs-status-label"><?php esc_html_e( 'Last batch', 'statwrite' ); ?></div>
				<div class="wphs-status-value">
				<?php
				/* translators: %1$s: number of events; %2$s: HTTP status code. */
				echo $status['last_count'] > 0 ? esc_html( sprintf( __( '%1$s events — HTTP %2$s', 'statwrite' ), number_format_i18n( $status['last_count'] ), $status['last_http'] ) ) : '—';
				?>
				</div>
			</div>
			<div class="wphs-status-item">
				<div class="wphs-status-label"><?php esc_html_e( 'Sync schedule', 'statwrite' ); ?></div>
				<div class="wphs-status-value"><?php echo esc_html( $cron_next ); ?></div>
			</div>
			<div class="wphs-status-item">
				<div class="wphs-status-label"><?php esc_html_e( 'Last error', 'statwrite' ); ?></div>
				<div class="wphs-status-value <?php echo esc_attr( '' !== $status['last_error'] ? 'is-warn' : '' ); ?>"><?php echo '' !== $status['last_error'] ? esc_html( $status['last_error'] ) : '—'; ?></div>
			</div>
		</div>

		<p class="wphs-hint"><?php esc_html_e( 'In Cloud mode, data is only placed in a temporary queue and removed from the site after a successful sync. If the console is unavailable, the site and visitors are unaffected and sending is retried later.', 'statwrite' ); ?></p>
	</section>

	<section class="wphs-card">
		<div class="wphs-card-head">
			<h2><?php esc_html_e( 'Actions', 'statwrite' ); ?></h2>
			<span class="wphs-muted"><?php esc_html_e( 'Manual', 'statwrite' ); ?></span>
		</div>
		<div class="wphs-actions-row">
			<form method="post" action="<?php echo esc_url( admin_url( 'admin-post.php' ) ); ?>">
				<input type="hidden" name="action" value="wphs_cloud_sync">
				<?php wp_nonce_field( 'wphs_cloud_sync' ); ?>
				<?php submit_button( __( 'Send queue now', 'statwrite' ), 'primary', 'submit', false ); ?>
			</form>
			<form method="post" action="<?php echo esc_url( admin_url( 'admin-post.php' ) ); ?>">
				<input type="hidden" name="action" value="wphs_cloud_test">
				<?php wp_nonce_field( 'wphs_cloud_test' ); ?>
				<?php submit_button( __( 'Test connection', 'statwrite' ), 'secondary', 'submit', false ); ?>
			</form>
		</div>
	</section>

	<div class="wphs-footer">
		<span><?php esc_html_e( 'Storage mode: Cloud', 'statwrite' ); ?></span>
		<a href="<?php echo esc_url( $settings_url ); ?>"><?php esc_html_e( 'Settings and connection key', 'statwrite' ); ?></a>
	</div>
</div>
