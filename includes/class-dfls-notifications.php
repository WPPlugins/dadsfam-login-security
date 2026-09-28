<?php
/**
 * Sends a branded, throttled e-mail alert to the site admin whenever an IP
 * gets locked out.
 *
 * @package DadsFam_Login_Security
 */

defined( 'ABSPATH' ) || exit;

class DFLS_Notifications {

	/** Minimum minutes between alerts for the SAME ip (anti-spam). */
	const THROTTLE_MINUTES = 15;

	/** User meta storing recently-seen login IPs. */
	const KNOWN_META = 'dfls_known_ips';

	public function __construct() {
		add_action( 'dfls_lockout', array( $this, 'on_lockout' ), 10, 4 );
		add_action( 'wp_login', array( $this, 'on_login' ), 20, 2 );
	}

	/**
	 * Email the user when their account is signed into from an IP we haven't
	 * seen before. Opt-in; the first login on record is remembered silently.
	 *
	 * @param string  $user_login
	 * @param WP_User $user
	 */
	public function on_login( $user_login, $user ) {
		try {
			if ( ! DFLS_Plugin::get( 'notify_new_login' ) ) {
				return;
			}
			if ( ! is_object( $user ) || empty( $user->ID ) || ! is_email( $user->user_email ) ) {
				return;
			}

			$ip    = DFLS_Plugin::get_ip();
			$known = get_user_meta( $user->ID, self::KNOWN_META, true );
			$known = is_array( $known ) ? $known : array();

			// Record this IP (cap the list) regardless of outcome.
			$seen_before = in_array( $ip, $known, true );
			if ( ! $seen_before ) {
				$known[] = $ip;
				if ( count( $known ) > 30 ) {
					$known = array_slice( $known, -30 );
				}
				update_user_meta( $user->ID, self::KNOWN_META, $known );
			}

			// The Brain knows better than a list of addresses — phones change
			// address all day. Only a new browser on a new network is news.
			$brain = DFLS_Brain::last_success();
			if ( DFLS_Brain::enabled() && isset( $brain['user'] ) && (int) $brain['user'] === (int) $user->ID ) {
				if ( empty( $brain['unusual'] ) ) {
					return;
				}
			} elseif ( $seen_before || count( $known ) <= 1 ) {
				return;
			}

			$site    = wp_specialchars_decode( get_bloginfo( 'name' ), ENT_QUOTES );
			$subject = sprintf( /* translators: %s: site name. */ __( '[%s] New sign-in to your account', 'dadsfam-login-security' ), $site );
			$headers = array( 'Content-Type: text/html; charset=UTF-8' );

			wp_mail( $user->user_email, $subject, $this->build_login_email( $user, $ip, $site ), $headers );
		} catch ( \Throwable $e ) {
			// Never let an alert problem affect the login itself.
			unset( $e );
		}
	}

	private function build_login_email( $user, $ip, $site ) {
		$ip   = $ip ? esc_html( $ip ) : esc_html__( 'Unknown', 'dadsfam-login-security' );
		$ua   = esc_html( DFLS_Plugin::user_agent() );
		$when = esc_html( date_i18n( 'j M Y, H:i', strtotime( current_time( 'mysql' ) ) ) );
		$name = esc_html( $user->display_name );

		ob_start();
		?>
<div style="background:#f1f4f9;padding:24px 0;font-family:-apple-system,BlinkMacSystemFont,'Segoe UI',Roboto,Helvetica,Arial,sans-serif;">
	<table role="presentation" width="100%" cellpadding="0" cellspacing="0"><tr><td align="center">
		<table role="presentation" width="560" cellpadding="0" cellspacing="0" style="max-width:560px;background:#fff;border-radius:12px;overflow:hidden;box-shadow:0 1px 4px rgba(10,15,26,.08);">
			<tr><td style="background:linear-gradient(135deg,#0a0f1a,#1a4fa0);padding:22px 28px;">
				<div style="color:#fff;font-size:18px;font-weight:700;">🛡️ <?php echo esc_html( $site ); ?></div>
				<div style="color:#b9c8e6;font-size:13px;margin-top:2px;">Account security</div>
			</td></tr>
			<tr><td style="padding:24px 28px 8px;">
				<h2 style="margin:0 0 6px;font-size:18px;color:#11151c;">New sign-in detected</h2>
				<p style="margin:0 0 16px;color:#5b6470;font-size:14px;line-height:1.6;">Hi <?php echo $name; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped ?>, your account was just signed into from a device or location we haven't seen before.</p>
				<table role="presentation" width="100%" cellpadding="0" cellspacing="0" style="border:1px solid #eef1f6;border-radius:8px;overflow:hidden;">
					<tr><td style="padding:8px 14px;border-bottom:1px solid #eef1f6;color:#5b6470;font-size:13px;width:38%;">IP address</td><td style="padding:8px 14px;border-bottom:1px solid #eef1f6;color:#11151c;font-size:13px;font-weight:600;"><?php echo $ip; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped ?></td></tr>
					<tr><td style="padding:8px 14px;border-bottom:1px solid #eef1f6;color:#5b6470;font-size:13px;">Time</td><td style="padding:8px 14px;border-bottom:1px solid #eef1f6;color:#11151c;font-size:13px;font-weight:600;"><?php echo $when; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped ?></td></tr>
					<tr><td style="padding:8px 14px;color:#5b6470;font-size:13px;">Device</td><td style="padding:8px 14px;color:#11151c;font-size:13px;font-weight:600;"><?php echo $ua ? $ua : '&mdash;'; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped ?></td></tr>
				</table>
				<p style="margin:18px 0 6px;color:#5b6470;font-size:13px;line-height:1.6;">If this was you, you can ignore this email. If not, <a href="<?php echo esc_url( wp_lostpassword_url() ); ?>" style="color:#1a4fa0;">change your password right away</a>.</p>
			</td></tr>
			<tr><td style="padding:14px 28px 22px;border-top:1px solid #eef1f6;"><p style="margin:0;color:#9aa3b0;font-size:12px;line-height:1.6;">You're receiving this because new-sign-in alerts are enabled for your account.</p></td></tr>
		</table>
			</td></tr></table>
</div>
		<?php
		return (string) ob_get_clean();
	}

	/**
	 * @param string $ip
	 * @param string $username
	 * @param string $locked_until  MySQL datetime (site time).
	 * @param bool   $extended      Whether this is the extended (repeat offender) lockout.
	 */
	public function on_lockout( $ip, $username, $locked_until, $extended ) {

		if ( ! DFLS_Plugin::get( 'notify_admin' ) ) {
			return;
		}

		// Throttle per IP so a hammering bot can't flood the inbox.
		$key = 'dfls_alert_' . md5( (string) $ip );
		if ( get_transient( $key ) ) {
			return;
		}
		set_transient( $key, 1, self::THROTTLE_MINUTES * MINUTE_IN_SECONDS );

		$to = DFLS_Plugin::get( 'notify_email' );
		$to = ( is_string( $to ) && is_email( $to ) ) ? $to : get_option( 'admin_email' );

		$site = wp_specialchars_decode( get_bloginfo( 'name' ), ENT_QUOTES );

		/* translators: %s: site name. */
		$subject = sprintf( __( '[%s] Login lockout triggered', 'dadsfam-login-security' ), $site );

		$headers = array( 'Content-Type: text/html; charset=UTF-8' );

		$body = $this->build_email( $ip, $username, $locked_until, $extended, $site );

		wp_mail( $to, $subject, $body, $headers );
	}

	/**
	 * Build the HTML e-mail body in the DadsFam house style.
	 *
	 * @return string
	 */
	private function build_email( $ip, $username, $locked_until, $extended, $site ) {

		$ip       = $ip ? esc_html( $ip ) : __( 'Unknown', 'dadsfam-login-security' );
		$username = $username ? esc_html( $username ) : __( '(empty)', 'dadsfam-login-security' );
		$ua       = esc_html( DFLS_Plugin::user_agent() );
		$when     = esc_html( date_i18n( 'j M Y, H:i', strtotime( current_time( 'mysql' ) ) ) );

		// Human-friendly "until".
		$until_ts   = strtotime( $locked_until );
		$until_disp = $until_ts ? esc_html( date_i18n( 'j M Y, H:i', $until_ts ) ) : esc_html( $locked_until );

		$badge = $extended
			? '<span style="background:#b45309;color:#fff;padding:3px 9px;border-radius:4px;font-size:12px;font-weight:600;">' . esc_html__( 'REPEAT OFFENDER', 'dadsfam-login-security' ) . '</span>'
			: '<span style="background:#1a4fa0;color:#fff;padding:3px 9px;border-radius:4px;font-size:12px;font-weight:600;">' . esc_html__( 'LOCKOUT', 'dadsfam-login-security' ) . '</span>';

		$dash_url = esc_url( admin_url( 'admin.php?page=dadsfam-login-security' ) );

		$rows = array(
			array( __( 'IP address', 'dadsfam-login-security' ), $ip ),
			array( __( 'Username tried', 'dadsfam-login-security' ), $username ),
			array( __( 'Time', 'dadsfam-login-security' ), $when ),
			array( __( 'Locked until', 'dadsfam-login-security' ), $until_disp ),
			array( __( 'User agent', 'dadsfam-login-security' ), $ua ? $ua : '&mdash;' ),
		);

		$row_html = '';
		foreach ( $rows as $r ) {
			$row_html .= '<tr>'
				. '<td style="padding:8px 14px;border-bottom:1px solid #eef1f6;color:#5b6470;font-size:13px;width:38%;">' . $r[0] . '</td>'
				. '<td style="padding:8px 14px;border-bottom:1px solid #eef1f6;color:#11151c;font-size:13px;font-weight:600;">' . $r[1] . '</td>'
				. '</tr>';
		}

		ob_start();
		?>
<div style="background:#f1f4f9;padding:24px 0;font-family:-apple-system,BlinkMacSystemFont,'Segoe UI',Roboto,Helvetica,Arial,sans-serif;">
	<table role="presentation" width="100%" cellpadding="0" cellspacing="0">
		<tr><td align="center">
			<table role="presentation" width="560" cellpadding="0" cellspacing="0" style="max-width:560px;background:#ffffff;border-radius:12px;overflow:hidden;box-shadow:0 1px 4px rgba(10,15,26,.08);">
				<tr>
					<td style="background:linear-gradient(135deg,#0a0f1a,#1a4fa0);padding:22px 28px;">
						<div style="color:#fff;font-size:18px;font-weight:700;letter-spacing:.2px;">🛡️ <?php echo esc_html( $site ); ?></div>
						<div style="color:#b9c8e6;font-size:13px;margin-top:2px;">Login security</div>
					</td>
				</tr>
				<tr>
					<td style="padding:24px 28px 8px;">
						<?php echo $badge; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped ?>
						<h2 style="margin:14px 0 6px;font-size:18px;color:#11151c;">A login lockout was triggered</h2>
						<p style="margin:0 0 16px;color:#5b6470;font-size:14px;line-height:1.6;">
							Someone hit the failed-login limit and has been temporarily blocked from signing in. The details are below.
						</p>
						<table role="presentation" width="100%" cellpadding="0" cellspacing="0" style="border:1px solid #eef1f6;border-radius:8px;overflow:hidden;">
							<?php echo $row_html; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped ?>
						</table>
						<div style="text-align:center;margin:22px 0 6px;">
							<a href="<?php echo $dash_url; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped ?>" style="display:inline-block;background:#1a4fa0;color:#fff;text-decoration:none;font-weight:600;font-size:14px;padding:11px 22px;border-radius:8px;">View security dashboard</a>
						</div>
					</td>
				</tr>
				<tr>
					<td style="padding:14px 28px 22px;border-top:1px solid #eef1f6;">
						<p style="margin:0;color:#9aa3b0;font-size:12px;line-height:1.6;">
							You're receiving this because lockout alerts are switched on for this site. You can turn them off under Login Security &rarr; Settings &rarr; Notifications.
						</p>
					</td>
				</tr>
			</table>
					</td></tr>
	</table>
</div>
		<?php
		return (string) ob_get_clean();
	}
}
