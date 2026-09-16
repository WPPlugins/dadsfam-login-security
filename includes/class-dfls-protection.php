<?php
/**
 * The core login-protection engine: brute-force lockouts, honeypot bot trap,
 * generic error messages and allow/deny enforcement.
 *
 * @package DadsFam_Login_Security
 */

defined( 'ABSPATH' ) || exit;

class DFLS_Protection {

	/** @var DFLS_Logger */
	private $logger;

	public function __construct( DFLS_Logger $logger ) {
		$this->logger = $logger;

		// Cheap early gate: runs INSIDE core's username/password check, before
		// the (deliberately slow) bcrypt comparison. A locked-out IP hammering
		// a real account no longer costs a hash per attempt.
		add_filter( 'wp_authenticate_user', array( $this, 'early_gate' ), 1, 2 );
		// Enforce lockouts / allow-deny / honeypot — runs AFTER credential check so it has final say.
		add_filter( 'authenticate', array( $this, 'enforce' ), 30, 3 );
		// Genericise credential errors last (after the spam check at 99).
		add_filter( 'authenticate', array( $this, 'genericize_errors' ), 100, 3 );

		add_action( 'wp_login_failed', array( $this, 'on_failed' ), 10, 2 );
		add_action( 'wp_login', array( $this, 'on_success' ), 10, 2 );

		// Honeypot field + shake.
		add_action( 'login_form', array( $this, 'honeypot_field' ) );
		add_action( 'woocommerce_login_form', array( $this, 'honeypot_field' ) );
		add_filter( 'shake_error_codes', array( $this, 'shake_codes' ) );
	}

	private function table() {
		global $wpdb;
		return $wpdb->prefix . 'dfls_lockouts';
	}

	/** True when the wp-config.php recovery constant is set. */
	public static function disabled() {
		return defined( 'DFLS_DISABLE_LOCKOUTS' ) && DFLS_DISABLE_LOCKOUTS;
	}

	/* ──────────────────────────────────────────────────────────────────
	   Authentication gate
	   ────────────────────────────────────────────────────────────────── */

	/**
	 * Skip the password hash entirely for IPs that are already locked out or
	 * on the deny list. Core hands us the matched user before it verifies the
	 * password; returning a WP_Error here short-circuits that work.
	 *
	 * @param WP_User|WP_Error $user
	 * @param string           $password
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
			$this->logger->log( DFLS_Logger::STATUS_BLOCKED, $user->user_login, $ip );
			return new WP_Error( 'dfls_blocked', $this->generic_block_message() );
		}
		if ( $this->is_locked( $ip ) ) {
			return new WP_Error( 'dfls_locked', $this->lockout_message( $ip ) );
		}
		return $user;
	}

	/**
	 * Is this a username only bots try (and nobody on the site actually has)?
	 *
	 * @param string $username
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
		// A real account with that name? Then it's a normal login attempt.
		if ( username_exists( $username ) || ( is_email( $username ) && email_exists( $username ) ) ) {
			return false;
		}
		return true;
	}

	/**
	 * @param WP_User|WP_Error|null $user
	 * @param string                $username
	 * @param string                $password
	 * @return WP_User|WP_Error|null
	 */
	public function enforce( $user, $username, $password ) {
		// Don't interfere with bare page loads / programmatic null checks.
		if ( '' === (string) $username && '' === (string) $password ) {
			return $user;
		}
		// Recovery valve: define( 'DFLS_DISABLE_LOCKOUTS', true ) in wp-config.php
		// switches every block off instantly. Attempts are still logged.
		if ( self::disabled() ) {
			return $user;
		}

		$ip = DFLS_Plugin::get_ip();

		// Whitelisted IPs are never blocked.
		if ( '' !== $ip && DFLS_Plugin::is_whitelisted( $ip ) ) {
			return $user;
		}

		// Honeypot: a real browser never fills this hidden field — but a
		// password manager sometimes does, and blocking a paying customer
		// because 1Password was overenthusiastic is worse than missing a bot.
		// A filled trap only counts when the value isn't a copy of what the
		// visitor legitimately typed.
		if ( DFLS_Plugin::get( 'honeypot' ) && ! empty( $_POST['dfls_hp'] ) ) { // phpcs:ignore WordPress.Security.NonceVerification.Missing
			$hp = trim( sanitize_text_field( wp_unslash( $_POST['dfls_hp'] ) ) ); // phpcs:ignore WordPress.Security.NonceVerification.Missing
			if ( ! $this->looks_like_autofill( $hp, $username, $password ) ) {
				$this->logger->log( DFLS_Logger::STATUS_BLOCKED, $username, $ip );
				return new WP_Error( 'dfls_blocked', $this->generic_block_message() );
			}
		}

		// Denylist.
		if ( '' !== $ip && DFLS_Plugin::is_blacklisted( $ip ) ) {
			$this->logger->log( DFLS_Logger::STATUS_BLOCKED, $username, $ip );
			return new WP_Error( 'dfls_blocked', $this->generic_block_message() );
		}

		// Active lockout.
		if ( '' !== $ip && $this->is_locked( $ip ) ) {
			return new WP_Error( 'dfls_locked', $this->lockout_message( $ip ) );
		}

		return $user;
	}

	/**
	 * Replace credential-failure messages with a single generic one so attackers
	 * can't tell whether a username exists.
	 */
	public function genericize_errors( $user, $username, $password ) {
		if ( ! DFLS_Plugin::get( 'generic_errors' ) || ! is_wp_error( $user ) ) {
			return $user;
		}

		$codes = $user->get_error_codes();

		// Leave our own (and 2FA/captcha) messages intact.
		foreach ( $codes as $code ) {
			if ( 0 === strpos( (string) $code, 'dfls' ) || 0 === strpos( (string) $code, 'dflsp' ) ) {
				return $user;
			}
		}

		$cred = array( 'invalid_username', 'incorrect_password', 'invalid_email', 'incorrect_username', 'authentication_failed', 'empty_password', 'empty_username', 'invalidcombo' );
		if ( array_intersect( $codes, $cred ) ) {
			return new WP_Error( 'incorrect_password', __( '<strong>Error:</strong> The username or password you entered is incorrect. Please try again.', 'dadsfam-login-security' ) );
		}

		return $user;
	}

	/* ──────────────────────────────────────────────────────────────────
	   Failure / success tracking
	   ────────────────────────────────────────────────────────────────── */

	/**
	 * @param string        $username
	 * @param WP_Error|null $error
	 */
	public function on_failed( $username, $error = null ) {
		// Ignore failures we raised ourselves (lockout / blocked) — avoids self-extending lockouts.
		// Also ignore any CAPTCHA refusal, whoever raised it: a bot check that
		// did not pass is not a wrong password, and counting it as one meant a
		// visitor refused by a CAPTCHA a few times was then locked out here
		// as well — two plugins compounding one problem.
		if ( is_wp_error( $error ) ) {
			foreach ( $error->get_error_codes() as $code ) {
				$code = (string) $code;
				if ( 0 === strpos( $code, 'dfls' ) || false !== stripos( $code, 'captcha' ) ) {
					return;
				}
			}
		}

		$ip = DFLS_Plugin::get_ip();

		// Whitelisted: record for visibility but never lock.
		if ( '' !== $ip && DFLS_Plugin::is_whitelisted( $ip ) ) {
			$this->logger->log( DFLS_Logger::STATUS_FAILED, $username, $ip );
			return;
		}

		$this->logger->log( DFLS_Logger::STATUS_FAILED, $username, $ip );

		if ( '' !== $ip ) {
			$this->register_failure( $ip, $username, $this->is_bot_username( $username ) );
		}
	}

	/**
	 * @param string  $user_login
	 * @param WP_User $user
	 */
	public function on_success( $user_login, $user = null ) {
		$ip = DFLS_Plugin::get_ip();
		if ( '' !== $ip ) {
			$this->clear( $ip );
		}
		$this->logger->log( DFLS_Logger::STATUS_SUCCESS, $user_login, $ip );
	}

	/**
	 * The lockout state machine.
	 */
	private function register_failure( $ip, $username, $instant = false ) {
		$row  = $this->get_row( $ip, true );
		$nowt = current_time( 'timestamp' );

		$max_retries = max( 1, (int) DFLS_Plugin::get( 'max_retries', 5 ) );
		$max_lock    = max( 1, (int) DFLS_Plugin::get( 'max_lockouts', 3 ) );
		$dur         = max( 1, (int) DFLS_Plugin::get( 'lockout_duration', 15 ) );
		$ext_dur     = max( 1, (int) DFLS_Plugin::get( 'extended_duration', 1440 ) );
		$window      = max( 1, (int) DFLS_Plugin::get( 'retry_window', 60 ) );

		$retries  = $row ? (int) $row->retries : 0;
		$lockouts = $row ? (int) $row->lockouts : 0;

		// Reset the retry counter if the window since the last attempt has elapsed.
		if ( $row && ! empty( $row->retry_reset ) && strtotime( $row->retry_reset ) < $nowt ) {
			$retries = 0;
		}

		$retries++;

		// Bot usernames burn every remaining retry in one go.
		if ( $instant ) {
			$retries = $max_retries;
		}

		if ( $retries >= $max_retries ) {
			$lockouts++;
			$extended     = ( $lockouts >= $max_lock );
			$minutes      = $extended ? $ext_dur : $dur;
			$locked_until = gmdate( 'Y-m-d H:i:s', $nowt + ( $minutes * MINUTE_IN_SECONDS ) );

			$this->upsert(
				$ip,
				array(
					'retries'      => 0,
					'lockouts'     => $lockouts,
					'retry_reset'  => null,
					'locked_until' => $locked_until,
				)
			);

			$this->logger->log( DFLS_Logger::STATUS_LOCKOUT, $username, $ip );

			/**
			 * Fires when an IP is locked out.
			 *
			 * @param string $ip
			 * @param string $username
			 * @param string $locked_until  MySQL datetime (site time).
			 * @param bool   $extended      Whether this is an extended lockout.
			 */
			do_action( 'dfls_lockout', $ip, $username, $locked_until, $extended );
		} else {
			$this->upsert(
				$ip,
				array(
					'retries'      => $retries,
					'lockouts'     => $lockouts,
					'retry_reset'  => gmdate( 'Y-m-d H:i:s', $nowt + ( $window * MINUTE_IN_SECONDS ) ),
					'locked_until' => null,
				)
			);
		}
	}

	/* ──────────────────────────────────────────────────────────────────
	   Lockout helpers (also used by the admin screens)
	   ────────────────────────────────────────────────────────────────── */

	public function is_locked( $ip ) {
		return $this->remaining( $ip ) > 0;
	}

	/**
	 * Seconds left on the current lockout (0 if not locked).
	 */
	public function remaining( $ip ) {
		$row = $this->get_row( $ip );
		if ( ! $row || empty( $row->locked_until ) ) {
			return 0;
		}
		$diff = strtotime( $row->locked_until ) - current_time( 'timestamp' );
		return $diff > 0 ? $diff : 0;
	}

	private function lockout_message( $ip ) {
		$mins = (int) ceil( $this->remaining( $ip ) / MINUTE_IN_SECONDS );
		return sprintf(
			/* translators: %d: minutes remaining. */
			__( '<strong>Access temporarily blocked.</strong> Too many failed login attempts. Please try again in %d minute(s).', 'dadsfam-login-security' ),
			max( 1, $mins )
		);
	}

	private function generic_block_message() {
		return __( '<strong>Access denied.</strong> Your request was blocked for security reasons.', 'dadsfam-login-security' );
	}

	/** @var array per-request cache of lockout rows, keyed by IP */
	private $rows = array();

	private function get_row( $ip, $fresh = false ) {
		global $wpdb;
		if ( ! $fresh && array_key_exists( $ip, $this->rows ) ) {
			return $this->rows[ $ip ];
		}
		$this->rows[ $ip ] = $wpdb->get_row( $wpdb->prepare( "SELECT * FROM {$this->table()} WHERE ip = %s", $ip ) ); // phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared
		return $this->rows[ $ip ];
	}

	private function upsert( $ip, array $data ) {
		global $wpdb;
		$data['updated_at'] = current_time( 'mysql' );

		$exists = $wpdb->get_var( $wpdb->prepare( "SELECT id FROM {$this->table()} WHERE ip = %s", $ip ) ); // phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared
		if ( $exists ) {
			$wpdb->update( $this->table(), $data, array( 'ip' => $ip ) );
		} else {
			$data['ip'] = $ip;
			$wpdb->insert( $this->table(), $data );
		}
		unset( $this->rows[ $ip ] );
	}

	/**
	 * Clear all lockout state for an IP (on successful login or manual unblock).
	 */
	public function clear( $ip ) {
		global $wpdb;
		$wpdb->delete( $this->table(), array( 'ip' => $ip ) );
		unset( $this->rows[ $ip ] );
	}

	/**
	 * Clear every active lockout (the "let everyone back in" button).
	 */
	public function clear_all() {
		global $wpdb;
		$wpdb->query( "DELETE FROM {$this->table()}" ); // phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared
		$this->rows = array();
	}

	/**
	 * Number of currently locked-out IPs (cheap COUNT for stats).
	 */
	public function active_count() {
		global $wpdb;
		return (int) $wpdb->get_var( $wpdb->prepare( "SELECT COUNT(*) FROM {$this->table()} WHERE locked_until IS NOT NULL AND locked_until > %s", current_time( 'mysql' ) ) ); // phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared
	}

	/**
	 * Currently-locked IPs for the dashboard.
	 *
	 * @return array
	 */
	public function active_lockouts() {
		global $wpdb;
		$now = current_time( 'mysql' );
		return $wpdb->get_results(
			$wpdb->prepare(
				"SELECT * FROM {$this->table()} WHERE locked_until IS NOT NULL AND locked_until > %s ORDER BY locked_until DESC LIMIT 50", // phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared -- table name is $wpdb->prefix plus a fixed string; all values are prepared.
				$now
			)
		);
	}

	/* ──────────────────────────────────────────────────────────────────
	   Front-end bits
	   ────────────────────────────────────────────────────────────────── */

	/**
	 * Did a password manager fill the trap rather than a bot?
	 *
	 * Managers mirror the username (or occasionally the password) into the
	 * first text input they find. Bots type junk that matches neither.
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
		if ( '' !== $password && hash_equals( $password, $hp ) ) {
			return true;
		}
		// Managers also fill the email half of an email/username pair.
		if ( '' !== $username && is_email( $hp ) && is_email( $username ) && 0 === strcasecmp( $hp, $username ) ) {
			return true;
		}
		return false;
	}

	public function honeypot_field() {
		if ( ! DFLS_Plugin::get( 'honeypot' ) ) {
			return;
		}
		// tabindex + autocomplete + aria-hidden keep assistive tech and most
		// password managers away from the trap.
		echo '<div style="position:absolute!important;left:-9999px!important;top:-9999px!important;height:0;width:0;overflow:hidden;" aria-hidden="true">';
		echo '<label for="dfls_hp" aria-hidden="true">' . esc_html__( 'Leave this field empty', 'dadsfam-login-security' ) . '</label>';
		echo '<input type="text" name="dfls_hp" id="dfls_hp" value="" tabindex="-1" autocomplete="off" aria-hidden="true" data-lpignore="true" data-1p-ignore="true" data-form-type="other">';
		echo '</div>';
	}

	public function shake_codes( $codes ) {
		$codes[] = 'dfls_locked';
		$codes[] = 'dfls_blocked';
		return $codes;
	}
}
