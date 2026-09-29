<?php
/**
 * The Brain's weekly letter: its plain-English story of the week, emailed
 * every Monday morning. Off until switched on (Settings → The Brain, or tell
 * the Brain "email me every Monday").
 *
 * @package DadsFam_Login_Security
 */

defined( 'ABSPATH' ) || exit;

/**
 * Weekly email.
 */
class DFLS_Letter {

	const OPT_SENT = 'dfls_letter_sent';

	/** Daily: on Mondays, when switched on and not yet sent this week. */
	public static function maybe_send() {
		if ( ! DFLS_Plugin::get( 'weekly_letter', 0 ) || '1' !== wp_date( 'N' ) ) {
			return;
		}
		if ( (int) get_option( self::OPT_SENT, 0 ) > time() - ( 6 * DAY_IN_SECONDS ) ) {
			return;
		}
		self::send();
	}

	/** @return string Where the letter goes. */
	public static function recipient() {
		$to = (string) DFLS_Plugin::get( 'notify_email', '' );
		return is_email( $to ) ? $to : (string) get_option( 'admin_email' );
	}

	/** @return bool Whether WordPress accepted the email. */
	public static function send() {
		$site  = wp_specialchars_decode( get_bloginfo( 'name' ), ENT_QUOTES );
		$story = DFLS_Brain::story( 7 );
		/* translators: %s: site name. */
		$subject = sprintf( __( '[%s] Your sign-in security this week', 'dadsfam-login-security' ), $site );
		$ok      = wp_mail( self::recipient(), $subject, self::html( $site, $story['text'], $story['numbers'], DFLS_Brain::diary( 7, 4 ) ), array( 'Content-Type: text/html; charset=UTF-8' ) );
		if ( $ok ) {
			update_option( self::OPT_SENT, time(), false );
		}
		return (bool) $ok;
	}

	/**
	 * @param string $site  Site name.
	 * @param string $story The week in words.
	 * @param array  $n     Numbers.
	 * @param array  $diary What it did by itself.
	 * @return string
	 */
	private static function html( $site, $story, array $n, array $diary ) {
		$tiles = array(
			array( __( 'Break-in attempts', 'dadsfam-login-security' ), (int) $n['attacks'], $n['attacks'] ? '#b3261e' : '#12805c' ),
			array( __( 'Stopped on the first try', 'dadsfam-login-security' ), (int) $n['first_try'], '#12805c' ),
			array( __( 'Sign-ins by your people', 'dadsfam-login-security' ), (int) $n['ok'], '#1a4fa0' ),
			array( __( 'Real people locked out', 'dadsfam-login-security' ), (int) $n['locked'], $n['locked'] ? '#b3261e' : '#12805c' ),
		);
		$head  = $n['attacks']
			/* translators: %s: number of attempts. */
			? sprintf( _n( 'Handled: %s break-in attempt', 'Handled: %s break-in attempts', (int) $n['attacks'], 'dadsfam-login-security' ), number_format_i18n( (int) $n['attacks'] ) )
			: __( 'A quiet week', 'dadsfam-login-security' );
		$cells = '';
		foreach ( $tiles as $t ) {
			$cells .= '<td style="width:25%;padding:6px;"><div style="background:#f4f6fb;border-radius:12px;padding:14px 8px;text-align:center;"><div style="font-size:26px;font-weight:700;color:' . esc_attr( $t[2] ) . ';">' . esc_html( number_format_i18n( $t[1] ) ) . '</div><div style="font-size:12px;color:#5b6474;margin-top:4px;">' . esc_html( $t[0] ) . '</div></div></td>';
		}
		$list = '';
		foreach ( $diary as $d ) {
			$list .= '<li style="margin:0 0 6px;">' . esc_html( $d['text'] ) . '</li>';
		}
		$out  = '<!doctype html><html><body style="margin:0;padding:0;background:#eef1f6;font-family:-apple-system,BlinkMacSystemFont,Segoe UI,Roboto,Helvetica,Arial,sans-serif;">';
		$out .= '<table role="presentation" width="100%" cellpadding="0" cellspacing="0" style="background:#eef1f6;padding:24px 12px;"><tr><td align="center">';
		$out .= '<table role="presentation" width="600" cellpadding="0" cellspacing="0" style="max-width:600px;width:100%;background:#ffffff;border-radius:16px;overflow:hidden;">';
		$out .= '<tr><td style="background:#0a0f1a;background-image:linear-gradient(135deg,#0a0f1a 0%,#123a78 60%,#1a4fa0 100%);padding:28px 28px 24px;color:#ffffff;">';
		$out .= '<div style="font-size:12px;letter-spacing:.08em;text-transform:uppercase;color:#9cc8ff;">' . esc_html__( 'The Brain’s weekly letter', 'dadsfam-login-security' ) . '</div>';
		$out .= '<div style="font-size:24px;font-weight:700;margin-top:6px;">' . esc_html( $head ) . '</div>';
		$out .= '<div style="font-size:14px;color:#cfe0ff;margin-top:4px;">' . esc_html( $site ) . '</div></td></tr>';
		$out .= '<tr><td style="padding:18px 22px 4px;"><table role="presentation" width="100%" cellpadding="0" cellspacing="0"><tr>' . $cells . '</tr></table></td></tr>';
		$out .= '<tr><td style="padding:10px 28px 6px;font-size:15px;line-height:1.6;color:#1d2327;">' . esc_html( $story ) . '</td></tr>';
		if ( '' !== $list ) {
			$out .= '<tr><td style="padding:6px 28px 4px;"><div style="font-size:13px;font-weight:700;color:#1a4fa0;margin:6px 0 8px;">' . esc_html__( 'What I did by myself', 'dadsfam-login-security' ) . '</div><ul style="margin:0;padding-left:18px;font-size:14px;line-height:1.5;color:#1d2327;">' . $list . '</ul></td></tr>';
		}
		$out .= '<tr><td style="padding:18px 28px 26px;"><a href="' . esc_url( admin_url( 'admin.php?page=dfls-brain#dfls-ask' ) ) . '" style="display:inline-block;background:#1a4fa0;color:#ffffff;text-decoration:none;font-weight:600;font-size:14px;padding:12px 20px;border-radius:10px;">' . esc_html__( 'Ask the Brain anything', 'dadsfam-login-security' ) . '</a></td></tr>';
		$out .= '<tr><td style="padding:16px 28px 22px;border-top:1px solid #e6e9ef;font-size:12px;line-height:1.5;color:#6b7280;">' . esc_html__( 'Sent by the Brain in DadsFam Login Security. It runs on your own site — nothing was sent to any AI service. Switch this email off under Login Security → Settings → The Brain.', 'dadsfam-login-security' ) . '</td></tr>';
		$out .= '</table></td></tr></table></body></html>';
		return $out;
	}
}
