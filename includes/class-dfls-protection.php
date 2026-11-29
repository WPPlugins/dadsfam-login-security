<?php
/**
 * The core login-protection engine: brute-force lockouts, the bot trap,
 * generic error messages and allow/deny enforcement — with the Brain and the
 * Autopilot deciding how much each attempt should count.
 *
 * @package DadsFam_Login_Security
 */

defined( 'ABSPATH' ) || exit;

/**
 * Lockouts and the sign-in gate.
 */
class DFLS_Protection {

	/** @var DFLS_Logger */
	private $logger;

	/** @var array per-request cache of lockout rows, keyed by IP */
	private $rows = array();

	/** @var string Address locked out during this very request. */
	private $locked_now = '';

	public function __construct( DFLS_Logger $logger ) {
		$this->logger = $logger;

		// Cheap early gate: runs INSIDE core's username/password check, before
		// the (deliberately slow) password comparison.
		add_filter( 'wp_authenticate_user', array( $this, 'early_gate' ), 1, 2 );
		// Enforce lockouts / allow-deny / honeypot after the credential check.
		add_filter( 'authenticate', array( $this, 'enforce' ), 30, 3 );
		// Genericise credential errors last (after the spam check at 99).
		add_filter( 'authenticate', array( $this, 'genericize_errors' ), 100, 3 );

		add_action( 'wp_login_failed', array( $this, 'on_failed' ), 10, 2 );
		add_action( 'wp_login', array( $this, 'on_success' ), 10, 2 );
		add_action( 'lostpassword_post', array( $this, 'guard_lost_password' ), 10, 2 );
		add_filter( 'send_retrieve_password_email', array( $this, 'throttle_reset_email' ), 10, 3 );
		add_action( 'application_password_failed_authentication', array( $this, 'on_app_password_failed' ) );
		add_action( 'wp_authenticate_application_password_errors', array( $this, 'gate_app_password' ) );
		add_filter( 'rest_authentication_errors', array( $this, 'generic_rest_auth_error' ), 100 );

		add_action( 'login_form', array( $this, 'honeypot_field' ) );
		add_action( 'woocommerce_login_form', array( $this, 'honeypot_field' ) );
		add_filter( 'shake_error_codes', array( $this, 'shake_codes' ) );
		add_filter( 'wp_login_errors', array( $this, 'announce_lockout' ) );
		add_filter( 'login_message', array( $this, 'show_locked_notice' ) );
	}

	/**
	 * Say so straight away when this very attempt caused the lockout, so the
	 * person sees the time-out and the unlock link instead of a plain
	 * "incorrect password".
	 *
	 * @param WP_Error $errors Errors for the sign-in page.
	 * @return WP_Error
	 */
	public function announce_lockout( $errors ) {
		if ( '' !== $this->locked_now && is_wp_error( $errors ) && $errors->has_errors() ) {
			return new WP_Error( 'dfls_locked', $this->lockout_message( $this->locked_now ) );
		}
		return $errors;
	}

	/**
	 * Greet a locked-out visitor the moment they open the login page — with the
	 * countdown and the unlock-by-email link — instead of making them submit a
	 * wrong password once more to find out why nothing works.
	 *
	 * @param string $message Existing login-page message HTML.
	 * @return string
	 */
	public function show_locked_notice( $message ) {
		if ( self::disabled() || ! empty( $_POST ) ) { // phpcs:ignore WordPress.Security.NonceVerification.Missing -- on a POST, announce_lockout() already speaks; nothing is read from the form here.
			return $message;
		}
		$action = isset( $_REQUEST['action'] ) ? sanitize_key( wp_unslash( $_REQUEST['action'] ) ) : 'login'; // phpcs:ignore WordPress.Security.NonceVerification.Recommended
		if ( '' !== $action && 'login' !== $action ) {
			return $message;
		}
		$ip = DFLS_Plugin::get_ip();
		if ( '' === $ip || DFLS_Plugin::is_whitelisted( $ip ) || ! $this->is_locked( $ip ) ) {
			return $message;
		}
		return $message . '<div id="login_error" class="notice notice-error dfls-locked-note">' . wp_kses( $this->lockout_message( $ip ), self::message_html() ) . '</div>';
	}

	/** @return array Tags allowed inside a lockout notice. */
	private static function message_html() {
		return array(
			'strong' => array(),
			'a'      => array( 'href' => array() ),
			'br'     => array(),
		);
	}

	/** True when the wp-config.php recovery constant is set. */
	public static function disabled() {
		return defined( 'DFLS_DISABLE_LOCKOUTS' ) && DFLS_DISABLE_LOCKOUTS;
	}

	/* ──────────────────────────────────────────────────────────────────
		Authentication gate
		────────────────────────────────────────────────────────────────── */

	/**
	 * Skip the password hash entirely for addresses that are locked out,
	 * denied, or kept away by the Autopilot — unless this browser has signed
	 * in to this very account before.
	 *
	 * @param WP_User|WP_Error $user     User matched by core.
	 * @param string           $password Password.
	 * @return WP_User|WP_Error
	 */
	public function early_gate( $user, $password ) {
		if ( ! ( $user instanceof WP_User ) || self::disabled() ) {
			return $user;
		}
		$ip = DFLS_Plugin::get_ip();
		if ( '' === $ip || DFLS_Plugin::is_whitelisted( $ip ) ) {
			return $user;
		}
		if ( DFLS_Plugin::is_blacklisted( $ip ) ) {
			$this->logger->log( DFLS_Logger::STATUS_BLOCKED, $user->user_login, $ip, array( 'signals' => 'deny_list' ) );
			return new WP_Error( 'dfls_blocked', $this->generic_block_message() );
		}
		if ( DFLS_Brain::recognised_for( $user ) ) {
			return $user;
		}
		if ( $this->is_locked( $ip ) ) {
			return new WP_Error( 'dfls_locked', $this->lockout_message( $ip ) );
		}
		$gate = DFLS_Autopilot::gate( $ip );
		if ( $gate ) {
			$this->logger->log( DFLS_Logger::STATUS_BLOCKED, $user->user_login, $ip, array( 'signals' => $gate['signal'] ) );
			return new WP_Error( 'dfls_' . $gate['code'], $gate['message'] );
		}
		return $user;
	}

	/**
	 * Is this a username only bots try (and nobody on the site actually has)?
	 *
	 * @param string $username Username.
	 * @return bool
	 */
	public function is_bot_username( $username ) {
		if ( ! DFLS_Plugin::get( 'block_bad_usernames', 1 ) ) {
			return false;
		}
		$username = strtolower( trim( (string) $username ) );
		if ( '' === $username ) {
			return false;
		}
		$list = preg_split( '/[\r\n,]+/', strtolower( (string) DFLS_Plugin::get( 'bad_usernames', '' ) ) );
		$list = array_filter( array_map( 'trim', (array) $list ) );
		if ( ! in_array( $username, $list, true ) ) {
			return false;
		}
		return ! $this->account_exists( $username );
	}

	/**
	 * @param string $username Username or email.
	 * @return bool
	 */
	public function account_exists( $username ) {
		$username = trim( (string) $username );
		return '' !== $username && ( username_exists( $username ) || ( is_email( $username ) && email_exists( $username ) ) );
	}

	/**
	 * @param WP_User|WP_Error|null $user     Result so far.
	 * @param string                $username Username.
	 * @param string                $password Password.
	 * @return WP_User|WP_Error|null
	 */
	public function enforce( $user, $username, $password ) {
		// Bare page loads and programmatic checks carry no credentials.
		if ( '' === (string) $username && '' === (string) $password ) {
			return $user;
		}
		// Recovery valve: define( 'DFLS_DISABLE_LOCKOUTS', true ) in wp-config.php.
		if ( self::disabled() ) {
			return $user;
		}
		// Already refused by the early gate: say it once, log it once.
		if ( is_wp_error( $user ) ) {
			foreach ( $user->get_error_codes() as $code ) {
				if ( 0 === strpos( (string) $code, 'dfls_' ) ) {
					return $user;
				}
			}
		}

		$ip = DFLS_Plugin::get_ip();
		if ( '' !== $ip && DFLS_Plugin::is_whitelisted( $ip ) ) {
			return $user;
		}

		// Honeypot: a real browser never fills this hidden field — but a
		// password manager sometimes does, so a copy of what was typed is fine.
		if ( DFLS_Plugin::get( 'honeypot' ) && ! empty( $_POST['dfls_hp'] ) ) { // phpcs:ignore WordPress.Security.NonceVerification.Missing -- the sign-in form carries no nonce; this only refuses.
			$hp = trim( sanitize_text_field( wp_unslash( $_POST['dfls_hp'] ) ) ); // phpcs:ignore WordPress.Security.NonceVerification.Missing -- as above.
			if ( ! $this->looks_like_autofill( $hp, $username, $password ) ) {
				DFLS_Brain::learn_attack( $username );
				$this->logger->log(
					DFLS_Logger::STATUS_BLOCKED,
					$username,
					$ip,
					array(
						'signals' => 'honeypot',
						'label'   => 'a',
					)
				);
				return new WP_Error( 'dfls_blocked', $this->generic_block_message() );
			}
		}

		if ( '' !== $ip && DFLS_Plugin::is_blacklisted( $ip ) ) {
			$this->logger->log( DFLS_Logger::STATUS_BLOCKED, $username, $ip, array( 'signals' => 'deny_list' ) );
			return new WP_Error( 'dfls_blocked', $this->generic_block_message() );
		}

		if ( '' !== $ip && ! DFLS_Brain::recognised_for_login( $username ) ) {
			if ( $this->is_locked( $ip ) ) {
				return new WP_Error( 'dfls_locked', $this->lockout_message( $ip ) );
			}
			$gate = DFLS_Autopilot::gate( $ip );
			if ( $gate ) {
				$this->logger->log( DFLS_Logger::STATUS_BLOCKED, $username, $ip, array( 'signals' => $gate['signal'] ) );
				return new WP_Error( 'dfls_' . $gate['code'], $gate['message'] );
			}
		}
		return $user;
	}

	/**
	 * Replace credential-failure messages with one generic one so attackers
	 * cannot tell whether a username exists.
	 *
	 * A visit to the sign-in page carries no username at all. There is nothing
	 * to hide then, and turning WordPress's "the fields are empty" answer into
	 * "incorrect password" is what made every visit count as a failed sign-in
	 * before version 2.0 — so those answers are left exactly as they are.
	 *
	 * @param WP_User|WP_Error|null $user     Result so far.
	 * @param string                $username Username.
	 * @param string                $password Password.
	 * @return WP_User|WP_Error|null
	 */
	public function genericize_errors( $user, $username, $password ) {
		if ( ! DFLS_Plugin::get( 'generic_errors' ) || ! is_wp_error( $user ) ) {
			return $user;
		}
		if ( '' === trim( (string) $username ) ) {
			return $user;
		}
		$codes = $user->get_error_codes();
		foreach ( $codes as $code ) {
			if ( 0 === strpos( (string) $code, 'dfls' ) ) {
				return $user; // Ours (and the Pro add-on's) are already careful.
			}
		}
		$cred = array( 'invalid_username', 'incorrect_password', 'invalid_email', 'incorrect_username', 'authentication_failed', 'invalidcombo' );
		if ( array_intersect( $codes, $cred ) ) {
			return new WP_Error( 'incorrect_password', __( '<strong>Error:</strong> The username or password you entered is incorrect. Please try again.', 'dadsfam-login-security' ) );
		}
		return $user;
	}

	/* ──────────────────────────────────────────────────────────────────
		Failure / success tracking
		────────────────────────────────────────────────────────────────── */

	/**
	 * @param string        $username Username tried.
	 * @param WP_Error|null $error    Why it failed.
	 */
	public function on_failed( $username, $error = null ) {
		// Ignore refusals we raised ourselves (no self-extending lockouts), any
		// CAPTCHA refusal whoever raised it (a bot check is not a wrong
		// password), and an expired session (nothing was guessed).
		if ( is_wp_error( $error ) ) {
			foreach ( $error->get_error_codes() as $code ) {
				$code = (string) $code;
				if ( false !== stripos( $code, 'captcha' ) ) {
					// Not a wrong password, so never a strike, but worth showing:
					// without this a site behind a CAPTCHA looked like nobody attacked it.
					$this->logger->log(
						DFLS_Logger::STATUS_BLOCKED,
						trim( (string) $username ),
						DFLS_Plugin::get_ip(),
						array(
							'signals' => 'captcha',
							'source'  => DFLS_Brain::channel(),
						)
					);
					return;
				}
				if ( 0 === strpos( $code, 'dfls' ) || 'expired_session' === $code ) {
					return;
				}
			}
		}
		// No username means nothing was guessed. Never a strike.
		$username = trim( (string) $username );
		if ( '' === $username ) {
			return;
		}

		$ip      = DFLS_Plugin::get_ip();
		$exists  = $this->account_exists( $username );
		$bot     = ! $exists && $this->is_bot_username( $username );
		$learned = ! $exists && ! $bot && DFLS_Brain::acting() && DFLS_Brain::is_learned_name( $username ) && DFLS_Brain::net_trust( $ip ) < 1;
		$verdict = DFLS_Brain::assess_failure( $username, $exists, $bot || $learned );
		$tokens  = is_array( $verdict['tokens'] ) ? implode( ',', $verdict['tokens'] ) : (string) $verdict['tokens'];
		$attack  = $exists && empty( $verdict['instant'] ) && false === strpos( $tokens, 'known_browser' ) && DFLS_Brain::net_trust( $ip ) < 1;

		$this->logger->log(
			DFLS_Logger::STATUS_FAILED,
			$username,
			$ip,
			array(
				'source'  => DFLS_Brain::channel(),
				'score'   => $verdict['score'],
				'signals' => $verdict['tokens'],
				'label'   => $verdict['label'],
			)
		);

		if ( ! $exists && ! $bot && ! $learned ) {
			DFLS_Brain::note_unknown_name( $username, $ip );
		}
		if ( '' === $ip || DFLS_Plugin::is_whitelisted( $ip ) ) {
			return;
		}
		$attack = $attack && $this->account_under_attack( $username );
		$this->register_failure( $ip, $username, $bot || $learned || $attack, $verdict, $learned ? 'learned_name' : ( $attack ? 'account_attack' : '' ) );
	}

	/**
	 * A real account is under a spread-out attack when strangers from three or
	 * more addresses have guessed its password six or more times in the last
	 * hour. From then on every stranger gets one try, not five.
	 *
	 * @param string $username Username tried.
	 * @return bool
	 */
	private function account_under_attack( $username ) {
		global $wpdb;
		$since = gmdate( 'Y-m-d H:i:s', strtotime( current_time( 'mysql' ) ) - HOUR_IN_SECONDS );
		$row   = $wpdb->get_row( $wpdb->prepare( "SELECT COUNT(*) AS tries, COUNT(DISTINCT ip) AS ips FROM {$wpdb->prefix}dfls_log WHERE status = 'failed' AND username = %s AND log_time >= %s AND signals NOT LIKE %s", $username, $since, '%' . $wpdb->esc_like( 'known_browser' ) . '%' ) ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- custom table.
		return $row && (int) $row->tries >= 6 && (int) $row->ips >= 3;
	}

	/* ──────────────────────────────────────────────────────────────────
		Lost password: no flooding, no account-finding
		────────────────────────────────────────────────────────────────── */

	/**
	 * At most five reset requests per connection per half hour, and never a
	 * hint about whether the account exists.
	 *
	 * @param WP_Error      $errors    Errors so far.
	 * @param WP_User|false $user_data The account, if found.
	 */
	public function guard_lost_password( $errors, $user_data = false ) {
		if ( ! is_wp_error( $errors ) ) {
			return;
		}
		$ip = DFLS_Plugin::get_ip();
		if ( '' !== $ip && ! DFLS_Plugin::is_whitelisted( $ip ) ) {
			$key = 'dfls_lp_' . md5( DFLS_Plugin::lock_key( $ip ) );
			$n   = (int) get_transient( $key );
			if ( $n >= 5 ) {
				$errors->add( 'dfls_reset_limit', __( '<strong>Too many requests.</strong> Please wait a few minutes before asking for another password reset link.', 'dadsfam-login-security' ) );
				return;
			}
			set_transient( $key, $n + 1, 30 * MINUTE_IN_SECONDS );
		}
		if ( $user_data || ! DFLS_Plugin::get( 'generic_errors' ) || array_diff( $errors->get_error_codes(), array( 'invalid_email' ) ) ) {
			return;
		}
		// No such account: show exactly what a real account would see. Which
		// form it came from is told by the page, not by reading the post — the
		// WordPress sign-in screen runs on wp-login.php; WooCommerce does not.
		if ( isset( $GLOBALS['pagenow'] ) && 'wp-login.php' === $GLOBALS['pagenow'] ) {
			wp_safe_redirect( add_query_arg( 'checkemail', 'confirm', wp_login_url() ) );
			exit;
		}
		if ( function_exists( 'wc_get_account_endpoint_url' ) && did_action( 'woocommerce_before_customer_login_form' ) ) {
			wp_safe_redirect( add_query_arg( 'reset-link-sent', 'true', wc_get_account_endpoint_url( 'lost-password' ) ) );
			exit;
		}
	}

	/**
	 * At most three reset emails per account per hour, so nobody can flood a
	 * person's inbox. Quietly: the page still says "check your email".
	 *
	 * @param bool    $send       Whether to send.
	 * @param string  $user_login Username.
	 * @param WP_User $user_data  The account.
	 * @return bool
	 */
	public function throttle_reset_email( $send, $user_login = '', $user_data = null ) {
		if ( ! $send || ! $user_data instanceof WP_User ) {
			return $send;
		}
		$key = 'dfls_lpu_' . $user_data->ID;
		$n   = (int) get_transient( $key );
		if ( $n >= 3 ) {
			return false;
		}
		set_transient( $key, $n + 1, HOUR_IN_SECONDS );
		return $send;
	}

	/* ──────────────────────────────────────────────────────────────────
		Application passwords (the REST API)
		────────────────────────────────────────────────────────────────── */

	/**
	 * A wrong application password over the REST API is a strike like any
	 * other wrong password.
	 *
	 * @param WP_Error $error Why it failed.
	 */
	public function on_app_password_failed( $error ) {
		static $done = false;
		if ( $done || ! ( defined( 'REST_REQUEST' ) && REST_REQUEST ) ) {
			return; // XML-RPC sign-ins are already counted through wp_login_failed.
		}
		$done = true;
		$user = isset( $_SERVER['PHP_AUTH_USER'] ) ? sanitize_user( wp_unslash( $_SERVER['PHP_AUTH_USER'] ) ) : ''; // phpcs:ignore WordPress.Security.ValidatedSanitizedInput.InputNotValidated
		$this->on_failed( $user, $error );
	}

	/**
	 * A locked-out or denied address cannot use an application password either.
	 *
	 * @param WP_Error $error Errors so far.
	 */
	public function gate_app_password( $error ) {
		$ip = DFLS_Plugin::get_ip();
		if ( is_wp_error( $error ) && '' !== $ip && ! DFLS_Plugin::is_whitelisted( $ip ) && ( DFLS_Plugin::is_blacklisted( $ip ) || $this->is_locked( $ip ) ) ) {
			$error->add( 'dfls_locked', wp_strip_all_tags( $this->generic_block_message() ) );
		}
	}

	/**
	 * The REST API never says whether a username exists.
	 *
	 * @param WP_Error|null|true $result Result so far.
	 * @return WP_Error|null|true
	 */
	public function generic_rest_auth_error( $result ) {
		if ( is_wp_error( $result ) && DFLS_Plugin::get( 'generic_errors' ) && array_intersect( $result->get_error_codes(), array( 'invalid_username', 'invalid_email', 'incorrect_password' ) ) ) {
			return new WP_Error( 'incorrect_password', __( 'The username or password is incorrect.', 'dadsfam-login-security' ), array( 'status' => 401 ) );
		}
		return $result;
	}

	/**
	 * @param string  $user_login Username.
	 * @param WP_User $user       Person.
	 */
	public function on_success( $user_login, $user = null ) {
		$ip = DFLS_Plugin::get_ip();
		if ( ! ( $user instanceof WP_User ) ) {
			$user = get_user_by( 'login', $user_login );
		}
		$tokens = $user ? DFLS_Brain::on_success( $user ) : array();
		if ( '' !== $ip ) {
			$this->clear( $ip );
		}
		$this->logger->log(
			DFLS_Logger::STATUS_SUCCESS,
			$user_login,
			$ip,
			array(
				'source'  => DFLS_Brain::channel(),
				'signals' => $tokens,
				'label'   => 'h',
			)
		);
	}

	/**
	 * The lockout state machine.
	 *
	 * @param string $ip       Address.
	 * @param string $username Username tried.
	 * @param bool   $instant  A bot-only username.
	 * @param array  $verdict  The Brain's judgement.
	 * @param string $reason   Why the lockout is instant ('' = a bot-only username).
	 */
	private function register_failure( $ip, $username, $instant, array $verdict, $reason = '' ) {
		$weight = isset( $verdict['weight'] ) ? (int) $verdict['weight'] : 1;
		$why    = $instant ? ( '' !== $reason ? $reason : 'bot_username' ) : '';
		if ( ! empty( $verdict['instant'] ) ) {
			$instant = true;
			$why     = 'brain';
		}
		if ( ! $instant && $weight < 1 ) {
			return; // A recognised browser's typo.
		}

		$nowt = strtotime( current_time( 'mysql' ) );

		$limits      = DFLS_Autopilot::limits(
			array(
				'max_retries' => max( 1, (int) DFLS_Plugin::get( 'max_retries', 5 ) ),
				'duration'    => max( 1, (int) DFLS_Plugin::get( 'lockout_duration', 15 ) ),
				'extended'    => max( 1, (int) DFLS_Plugin::get( 'extended_duration', 1440 ) ),
			),
			$ip,
			$username
		);
		$max_retries = (int) $limits['max_retries'];
		$max_lock    = max( 1, (int) DFLS_Plugin::get( 'max_lockouts', 3 ) );
		$window      = max( 1, (int) DFLS_Plugin::get( 'retry_window', 60 ) );

		// The strike is counted inside the database in one step, so guesses
		// fired at the same moment can never overwrite each other's count.
		$row     = $this->strike( $ip, max( 1, $weight ), gmdate( 'Y-m-d H:i:s', $nowt + ( $window * MINUTE_IN_SECONDS ) ) );
		$retries = $instant ? $max_retries : ( $row ? (int) $row->retries : 1 );
		if ( $retries < $max_retries ) {
			return;
		}

		global $wpdb;
		$wpdb->query( $wpdb->prepare( "UPDATE {$wpdb->prefix}dfls_lockouts SET lockouts = lockouts + 1, retries = 0, retry_reset = NULL WHERE ip = %s", DFLS_Plugin::lock_key( $ip ) ) ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- custom table.
		$row          = $this->get_row( $ip, true );
		$lockouts     = $row ? max( 1, (int) $row->lockouts ) : 1;
		$extended     = ( $lockouts >= $max_lock );
		$minutes      = $extended ? (int) $limits['extended'] : (int) $limits['duration'];
		$locked_until = gmdate( 'Y-m-d H:i:s', $nowt + ( $minutes * MINUTE_IN_SECONDS ) );
		$this->upsert( $ip, array( 'locked_until' => $locked_until ) );
		$this->locked_now = $ip;
		$this->logger->log(
			DFLS_Logger::STATUS_LOCKOUT,
			$username,
			$ip,
			array(
				'source'  => DFLS_Brain::channel(),
				'score'   => $verdict['score'],
				'signals' => $why,
			)
		);

		/**
		 * Fires when an IP is locked out.
		 *
		 * @param string $ip           Address.
		 * @param string $username     Username tried.
		 * @param string $locked_until MySQL datetime (site time).
		 * @param bool   $extended     Whether this is an extended lockout.
		 */
		do_action( 'dfls_lockout', $ip, $username, $locked_until, $extended );
	}

	/**
	 * Add a strike in one database step and return the fresh row.
	 *
	 * @param string $ip           Address.
	 * @param int    $weight       Strikes to add.
	 * @param string $window_until When the count starts again (site time).
	 * @return object|null
	 */
	private function strike( $ip, $weight, $window_until ) {
		global $wpdb;
		$key = DFLS_Plugin::lock_key( $ip );
		$now = current_time( 'mysql' );
		$hit = $wpdb->query( $wpdb->prepare( "UPDATE {$wpdb->prefix}dfls_lockouts SET retries = CASE WHEN retry_reset IS NOT NULL AND retry_reset < %s THEN %d ELSE retries + %d END, retry_reset = %s, updated_at = %s WHERE ip = %s", $now, $weight, $weight, $window_until, $now, $key ) ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- custom table.
		if ( ! $hit ) {
			$made = $wpdb->insert( // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery -- custom table.
				$wpdb->prefix . 'dfls_lockouts',
				array(
					'ip'          => $key,
					'retries'     => $weight,
					'lockouts'    => 0,
					'retry_reset' => $window_until,
					'updated_at'  => $now,
				)
			); // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery -- custom table.
			if ( ! $made ) { // Another request created the row a moment ago: count on it.
				$wpdb->query( $wpdb->prepare( "UPDATE {$wpdb->prefix}dfls_lockouts SET retries = retries + %d, retry_reset = %s, updated_at = %s WHERE ip = %s", $weight, $window_until, $now, $key ) ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- custom table.
			}
		}
		return $this->get_row( $ip, true );
	}

	/* ──────────────────────────────────────────────────────────────────
		Lockout helpers (also used by the admin screens)
		────────────────────────────────────────────────────────────────── */

	/**
	 * @param string $ip Address.
	 * @return bool
	 */
	public function is_locked( $ip ) {
		return $this->remaining( $ip ) > 0;
	}

	/**
	 * Seconds left on the current lockout (0 if not locked).
	 *
	 * @param string $ip Address.
	 * @return int
	 */
	public function remaining( $ip ) {
		$row = $this->get_row( $ip );
		if ( ! $row || empty( $row->locked_until ) ) {
			return 0;
		}
		$diff = strtotime( $row->locked_until ) - strtotime( current_time( 'mysql' ) );
		return $diff > 0 ? $diff : 0;
	}

	/**
	 * @param string $ip Address.
	 * @return string
	 */
	private function lockout_message( $ip ) {
		$mins = (int) ceil( $this->remaining( $ip ) / MINUTE_IN_SECONDS );
		$msg  = sprintf(
			/* translators: %d: minutes remaining. */
			__( '<strong>Access temporarily blocked.</strong> Too many failed login attempts. Please try again in %d minute(s).', 'dadsfam-login-security' ),
			max( 1, $mins )
		);
		if ( DFLS_Rescue::enabled() ) {
			$msg .= ' <a href="' . esc_url( DFLS_Rescue::link() ) . '">' . esc_html__( 'Is this you? Email me an unlock link', 'dadsfam-login-security' ) . '</a>';
		}
		return $msg;
	}

	/** @return string */
	private function generic_block_message() {
		return __( '<strong>Access denied.</strong> Your request was blocked for security reasons.', 'dadsfam-login-security' );
	}

	/**
	 * @param string $ip    Address.
	 * @param bool   $fresh Skip the request cache.
	 * @return object|null
	 */
	private function get_row( $ip, $fresh = false ) {
		global $wpdb;
		$ip = DFLS_Plugin::lock_key( $ip );
		if ( ! $fresh && array_key_exists( $ip, $this->rows ) ) {
			return $this->rows[ $ip ];
		}
		$this->rows[ $ip ] = $wpdb->get_row( $wpdb->prepare( "SELECT * FROM {$wpdb->prefix}dfls_lockouts WHERE ip = %s", $ip ) ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- custom table; cached for the request in $this->rows.
		return $this->rows[ $ip ];
	}

	/**
	 * @param string $ip   Address.
	 * @param array  $data Columns.
	 */
	private function upsert( $ip, array $data ) {
		global $wpdb;
		$ip                 = DFLS_Plugin::lock_key( $ip );
		$data['updated_at'] = current_time( 'mysql' );
		$exists             = $wpdb->get_var( $wpdb->prepare( "SELECT id FROM {$wpdb->prefix}dfls_lockouts WHERE ip = %s", $ip ) ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- custom table.
		if ( $exists ) {
			$wpdb->update( $wpdb->prefix . 'dfls_lockouts', $data, array( 'ip' => $ip ) ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- custom table.
		} else {
			$data['ip'] = $ip;
			$wpdb->insert( $wpdb->prefix . 'dfls_lockouts', $data ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery -- custom table.
		}
		unset( $this->rows[ $ip ] );
	}

	/**
	 * Clear all lockout state for an IP (on successful login or manual unblock).
	 *
	 * @param string $ip Address.
	 */
	public function clear( $ip ) {
		global $wpdb;
		$ip = DFLS_Plugin::lock_key( $ip );
		$wpdb->delete( $wpdb->prefix . 'dfls_lockouts', array( 'ip' => $ip ) ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- custom table.
		unset( $this->rows[ $ip ] );
	}

	/** Clear every active lockout (the "let everyone back in" button). */
	public function clear_all() {
		global $wpdb;
		$wpdb->query( "DELETE FROM {$wpdb->prefix}dfls_lockouts" ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- custom table, fixed statement.
		$this->rows = array();
	}

	/**
	 * Remove lockout records that are finished with: no running time-out, no
	 * running retry window, and nothing new for a week.
	 *
	 * @return int Rows removed.
	 */
	public function tidy() {
		global $wpdb;
		$now  = current_time( 'mysql' );
		$week = gmdate( 'Y-m-d H:i:s', strtotime( $now ) - WEEK_IN_SECONDS );
		return (int) $wpdb->query( // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- custom table.
			$wpdb->prepare(
				"DELETE FROM {$wpdb->prefix}dfls_lockouts WHERE ( locked_until IS NULL OR locked_until < %s ) AND ( retry_reset IS NULL OR retry_reset < %s ) AND updated_at < %s",
				$now,
				$now,
				$week
			)
		);
	}

	/** Number of currently locked-out IPs. */
	public function active_count() {
		global $wpdb;
		return (int) $wpdb->get_var( $wpdb->prepare( "SELECT COUNT(*) FROM {$wpdb->prefix}dfls_lockouts WHERE locked_until IS NOT NULL AND locked_until > %s", current_time( 'mysql' ) ) ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- custom table.
	}

	/**
	 * Currently-locked IPs for the dashboard.
	 *
	 * @return array
	 */
	public function active_lockouts() {
		global $wpdb;
		return (array) $wpdb->get_results( $wpdb->prepare( "SELECT * FROM {$wpdb->prefix}dfls_lockouts WHERE locked_until IS NOT NULL AND locked_until > %s ORDER BY locked_until DESC LIMIT 50", current_time( 'mysql' ) ) ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- custom table.
	}

	/* ──────────────────────────────────────────────────────────────────
		Front-end bits
		────────────────────────────────────────────────────────────────── */

	/**
	 * Did a password manager fill the trap rather than a bot?
	 *
	 * @param string $hp       Submitted honeypot value.
	 * @param string $username Submitted username.
	 * @param string $password Submitted password.
	 * @return bool
	 */
	private function looks_like_autofill( $hp, $username, $password ) {
		if ( '' === $hp ) {
			return true;
		}
		$username = trim( (string) $username );
		$password = (string) $password;
		if ( '' !== $username && 0 === strcasecmp( $hp, $username ) ) {
			return true;
		}
		return '' !== $password && hash_equals( $password, $hp );
	}

	public function honeypot_field() {
		if ( ! DFLS_Plugin::get( 'honeypot' ) ) {
			return;
		}
		echo '<div class="dfls-hp" style="position:absolute!important;left:-9999px!important;top:-9999px!important;height:0;width:0;overflow:hidden;" aria-hidden="true">';
		echo '<label for="dfls_hp" aria-hidden="true">' . esc_html__( 'Leave this field empty', 'dadsfam-login-security' ) . '</label>';
		echo '<input type="text" name="dfls_hp" id="dfls_hp" value="" tabindex="-1" autocomplete="off" aria-hidden="true" data-lpignore="true" data-1p-ignore="true" data-form-type="other">';
		echo '</div>';
	}

	/**
	 * @param array $codes Error codes that shake the form.
	 * @return array
	 */
	public function shake_codes( $codes ) {
		$codes[] = 'dfls_locked';
		$codes[] = 'dfls_blocked';
		$codes[] = 'dfls_network';
		return $codes;
	}
}
