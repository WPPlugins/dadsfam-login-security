<?php
/**
 * Self-rescue — a locked-out person can unlock themselves by email.
 *
 * The lockout message carries an "Email me an unlock link" link. The person
 * types their username or email address; if that account exists, a one-time
 * link (valid for 30 minutes) goes to the account's own email address.
 * Opening it lifts the lockout for the address that asked, lets that address
 * past any Autopilot block for a day, and recognises the browser that opened
 * the link. The page always says the same thing whether or not the account
 * exists, so it cannot be used to find usernames, and it is rate-limited so it
 * cannot be used to flood anybody's inbox.
 *
 * It lives on admin-ajax.php rather than the sign-in page, so it works the
 * same when the sign-in page has been moved to a secret address, and never
 * reveals that address to whoever is locked out.
 *
 * @package DadsFam_Login_Security
 */

defined( 'ABSPATH' ) || exit;

/**
 * Unlock-by-email.
 */
class DFLS_Rescue {

	const TTL          = 1800;
	const PER_IP_HOUR  = 5;
	const PER_USER_GAP = 600;

	public static function init() {
		add_action( 'wp_ajax_nopriv_dfls_rescue', array( __CLASS__, 'page' ) );
		add_action( 'wp_ajax_dfls_rescue', array( __CLASS__, 'page' ) );
		add_action( 'wp_ajax_nopriv_dfls_unlock', array( __CLASS__, 'unlock' ) );
		add_action( 'wp_ajax_dfls_unlock', array( __CLASS__, 'unlock' ) );
	}

	/** Is the unlock link offered? */
	public static function enabled() {
		return (bool) DFLS_Plugin::get( 'rescue_email', 1 );
	}

	/** Where the "Email me an unlock link" link points. */
	public static function link() {
		return add_query_arg( 'action', 'dfls_rescue', admin_url( 'admin-ajax.php' ) );
	}

	/** The request form, and what happens when it is sent. */
	public static function page() {
		if ( ! self::enabled() ) {
			self::render( __( 'Unlock links are switched off', 'dadsfam-login-security' ), '<p>' . esc_html__( 'The owner of this site has switched unlock links off. Wait for the time-out to end, then try again.', 'dadsfam-login-security' ) . '</p>' );
		}
		$sent = false;
		$err  = '';
		if ( isset( $_SERVER['REQUEST_METHOD'] ) && 'POST' === $_SERVER['REQUEST_METHOD'] ) {
			$nonce = isset( $_POST['dfls_rescue_nonce'] ) ? sanitize_text_field( wp_unslash( $_POST['dfls_rescue_nonce'] ) ) : '';
			if ( ! wp_verify_nonce( $nonce, 'dfls_rescue' ) ) {
				$err = __( 'That form had expired. Please try again.', 'dadsfam-login-security' );
			} else {
				$who = isset( $_POST['dfls_who'] ) ? sanitize_text_field( wp_unslash( $_POST['dfls_who'] ) ) : '';
				if ( '' === trim( $who ) ) {
					$err = __( 'Type your username or email address.', 'dadsfam-login-security' );
				} else {
					self::request( $who );
					$sent = true;
				}
			}
		}

		if ( $sent ) {
			self::render(
				__( 'Check your email', 'dadsfam-login-security' ),
				'<p>' . esc_html__( 'If that account exists, an unlock link is on its way to the email address it uses. The link works once, for 30 minutes.', 'dadsfam-login-security' ) . '</p>'
				. '<p class="dfls-r-muted">' . esc_html__( 'Nothing arrived after a few minutes? Look in your spam folder, or simply wait for the time-out to end.', 'dadsfam-login-security' ) . '</p>'
			);
		}

		$form  = '<p>' . esc_html__( 'Locked out after a few wrong passwords? Type your username or email address and we will email you a link that lets you straight back in.', 'dadsfam-login-security' ) . '</p>';
		$form .= $err ? '<p class="dfls-r-error" role="alert">' . esc_html( $err ) . '</p>' : '';
		$form .= '<form method="post" action="' . esc_url( self::link() ) . '">';
		$form .= wp_nonce_field( 'dfls_rescue', 'dfls_rescue_nonce', true, false );
		$form .= '<label for="dfls_who">' . esc_html__( 'Username or email address', 'dadsfam-login-security' ) . '</label>';
		$form .= '<input type="text" id="dfls_who" name="dfls_who" autocomplete="username" required autofocus>';
		$form .= '<button type="submit">' . esc_html__( 'Email me an unlock link', 'dadsfam-login-security' ) . '</button>';
		$form .= '</form>';
		self::render( __( 'Locked out? Let’s get you back in', 'dadsfam-login-security' ), $form );
	}

	/**
	 * Send the link if the account exists and nothing is being abused.
	 *
	 * @param string $who Username or email.
	 */
	private static function request( $who ) {
		$ip     = DFLS_Plugin::get_ip();
		$ip_key = 'dfls_rs_ip_' . md5( DFLS_Plugin::lock_key( $ip ) );
		$count  = (int) get_transient( $ip_key );
		if ( $count >= self::PER_IP_HOUR ) {
			return;
		}
		set_transient( $ip_key, $count + 1, HOUR_IN_SECONDS );

		$user = DFLS_Brain::user_for( $who );
		if ( ! $user || ! is_email( $user->user_email ) ) {
			return;
		}
		$user_key = 'dfls_rs_u_' . (int) $user->ID;
		if ( get_transient( $user_key ) ) {
			return;
		}
		set_transient( $user_key, 1, self::PER_USER_GAP );

		$token = wp_generate_password( 32, false, false );
		set_transient(
			'dfls_rk_' . hash_hmac( 'sha256', $token, wp_salt( 'nonce' ) ),
			array(
				'uid' => (int) $user->ID,
				'ip'  => $ip,
			),
			self::TTL
		);

		$site = wp_specialchars_decode( get_bloginfo( 'name' ), ENT_QUOTES );
		$url  = add_query_arg(
			array(
				'action' => 'dfls_unlock',
				'key'    => $token,
			),
			admin_url( 'admin-ajax.php' )
		);
		/* translators: %s: site name. */
		$subject = sprintf( __( '[%s] Your unlock link', 'dadsfam-login-security' ), $site );
		$body    = '<div style="background:#f1f4f9;padding:24px 0;font-family:-apple-system,BlinkMacSystemFont,\'Segoe UI\',Roboto,Helvetica,Arial,sans-serif;">'
			. '<table role="presentation" width="100%" cellpadding="0" cellspacing="0"><tr><td align="center">'
			. '<table role="presentation" width="560" cellpadding="0" cellspacing="0" style="max-width:560px;background:#fff;border-radius:12px;overflow:hidden;box-shadow:0 1px 4px rgba(10,15,26,.08);">'
			. '<tr><td style="background:linear-gradient(135deg,#0a0f1a,#1a4fa0);padding:22px 28px;"><div style="color:#fff;font-size:18px;font-weight:700;">' . esc_html( $site ) . '</div><div style="color:#b9c8e6;font-size:13px;margin-top:2px;">' . esc_html__( 'Account security', 'dadsfam-login-security' ) . '</div></td></tr>'
			. '<tr><td style="padding:24px 28px 8px;">'
			. '<h2 style="margin:0 0 8px;font-size:18px;color:#11151c;">' . esc_html__( 'Let yourself back in', 'dadsfam-login-security' ) . '</h2>'
			/* translators: 1: username, 2: IP address. */
			. '<p style="margin:0 0 18px;color:#5b6470;font-size:14px;line-height:1.6;">' . esc_html( sprintf( __( 'Someone — hopefully you — was locked out while signing in as %1$s from %2$s and asked for an unlock link.', 'dadsfam-login-security' ), $user->user_login, '' !== $ip ? $ip : __( 'an unknown address', 'dadsfam-login-security' ) ) ) . '</p>'
			. '<p style="margin:0 0 20px;text-align:center;"><a href="' . esc_url( $url ) . '" style="display:inline-block;background:#1a4fa0;color:#fff;text-decoration:none;font-weight:700;font-size:15px;padding:12px 24px;border-radius:8px;">' . esc_html__( 'Unlock and sign in', 'dadsfam-login-security' ) . '</a></p>'
			. '<p style="margin:0 0 14px;color:#5b6470;font-size:13px;line-height:1.6;">' . esc_html__( 'The link works once, for 30 minutes. Not you? Ignore this email — nothing changes, and nobody gets in without your password.', 'dadsfam-login-security' ) . '</p>'
			. '</td></tr></table></td></tr></table></div>';
		wp_mail( $user->user_email, $subject, $body, array( 'Content-Type: text/html; charset=UTF-8' ) );
	}

	/** The link from the email. */
	public static function unlock() {
		$key  = isset( $_GET['key'] ) ? sanitize_text_field( wp_unslash( $_GET['key'] ) ) : ''; // phpcs:ignore WordPress.Security.NonceVerification.Recommended -- the one-time key is the proof.
		$slot = 'dfls_rk_' . hash_hmac( 'sha256', $key, wp_salt( 'nonce' ) );
		$data = ( '' !== $key && preg_match( '/^[A-Za-z0-9]{32}$/', $key ) ) ? get_transient( $slot ) : false;
		if ( ! is_array( $data ) || empty( $data['uid'] ) ) {
			self::render( __( 'That link has expired', 'dadsfam-login-security' ), '<p>' . esc_html__( 'Unlock links work once, for 30 minutes. Ask for a new one from the sign-in page, or wait for the time-out to end.', 'dadsfam-login-security' ) . '</p>' . self::button( self::link(), __( 'Get a new link', 'dadsfam-login-security' ) ) );
		}
		delete_transient( $slot );

		$user       = get_userdata( (int) $data['uid'] );
		$protection = DFLS_Plugin::instance()->protection;
		foreach ( array_unique( array_filter( array( (string) $data['ip'], DFLS_Plugin::get_ip() ) ) ) as $ip ) {
			$protection->clear( $ip );
			DFLS_Autopilot::grant_pass( $ip );
		}
		if ( $user ) {
			DFLS_Brain::recognise_this_browser( $user );
			DFLS_Brain::bump( 'rescued' );
			DFLS_Plugin::instance()->logger->log( DFLS_Logger::STATUS_RESCUED, $user->user_login, DFLS_Plugin::get_ip(), array( 'label' => 'h' ) );
		}
		self::render(
			__( 'You’re unlocked', 'dadsfam-login-security' ),
			'<p>' . esc_html__( 'The lockout is lifted and this browser is now recognised, so a mistyped password here will not lock you out again. Sign in whenever you are ready.', 'dadsfam-login-security' ) . '</p>'
			. self::button( wp_login_url(), __( 'Sign in now', 'dadsfam-login-security' ) )
		);
	}

	/** Tags the rescue page may contain. */
	private static function allowed_html() {
		return array(
			'p'      => array(
				'class' => true,
				'role'  => true,
			),
			'a'      => array(
				'href'  => true,
				'class' => true,
			),
			'form'   => array(
				'method' => true,
				'action' => true,
			),
			'label'  => array( 'for' => true ),
			'input'  => array(
				'type'         => true,
				'id'           => true,
				'name'         => true,
				'value'        => true,
				'autocomplete' => true,
				'required'     => true,
				'autofocus'    => true,
			),
			'button' => array( 'type' => true ),
			'strong' => array(),
		);
	}

	/**
	 * @param string $url   Target.
	 * @param string $label Text.
	 * @return string
	 */
	private static function button( $url, $label ) {
		return '<p><a class="dfls-r-btn" href="' . esc_url( $url ) . '">' . esc_html( $label ) . '</a></p>';
	}

	/**
	 * Print a small, self-contained page and stop.
	 *
	 * @param string $heading Heading.
	 * @param string $inner   Escaped HTML.
	 */
	private static function render( $heading, $inner ) {
		nocache_headers();
		header( 'Content-Type: text/html; charset=' . get_option( 'blog_charset' ) );
		wp_register_style( 'dfls-rescue', DFLS_URL . 'assets/css/rescue.css', array(), DFLS_VERSION );
		echo '<!DOCTYPE html><html ';
		language_attributes();
		echo '><head><meta charset="' . esc_attr( get_option( 'blog_charset' ) ) . '"><meta name="viewport" content="width=device-width, initial-scale=1"><meta name="robots" content="noindex, nofollow">';
		echo '<title>' . esc_html( $heading . ' · ' . wp_specialchars_decode( get_bloginfo( 'name' ), ENT_QUOTES ) ) . '</title>';
		wp_print_styles( 'dfls-rescue' );
		echo '</head><body class="dfls-r"><main class="dfls-r-card">';
		echo '<div class="dfls-r-site">' . esc_html( wp_specialchars_decode( get_bloginfo( 'name' ), ENT_QUOTES ) ) . '</div>';
		echo '<h1>' . esc_html( $heading ) . '</h1>';
		echo wp_kses( $inner, self::allowed_html() );
		echo '<p class="dfls-r-home"><a href="' . esc_url( home_url( '/' ) ) . '">' . esc_html__( 'Back to the website', 'dadsfam-login-security' ) . '</a></p>';
		echo '</main></body></html>';
		exit;
	}
}
