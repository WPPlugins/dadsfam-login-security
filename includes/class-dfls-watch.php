<?php
/**
 * Break-in watch: notices when the right password is used the way a stranger
 * would use it, and says so before anyone has to ask.
 *
 * The Brain already knows when a sign-in is unusual: a browser AND a network
 * this person has never used. On its own that is just a new phone on a new
 * Wi-Fi. The watch looks for something else pointing at a stranger:
 *
 * - someone else was guessing this password in the week before,
 * - the same address was trying other accounts first (a leaked-password list),
 * - the same address got this password wrong like a bot just before, or
 * - the sign-in itself looked automated.
 *
 * When the person also proved who they are (the Pro add-on's emailed code,
 * authenticator app, passkey, emailed link or trusted device), it is noted
 * and left alone. Otherwise the admin is told, the Brain does not learn from
 * that sign-in until the admin says it was the real person, and two buttons
 * settle it: "That was them" (the Brain learns their new place and asks for a
 * little more before worrying next time) or "Lock it down" (signed out
 * everywhere, a new-password link, the address blocked).
 *
 * @package DadsFam_Login_Security
 */

defined( 'ABSPATH' ) || exit;

/**
 * The watch.
 */
final class DFLS_Watch {

	/** Option: what the watch saw, oldest first. */
	const OPT = 'dfls_watch';

	/** How many it keeps. */
	const MAX = 40;

	/** Admin action nonce. */
	const NONCE = 'dfls_watch';

	/** Sign-in rows that prove the real person was at that address. */
	const THEIRS = array( 'success', 'rescued', 'passkey_login', 'magic_login', 'device_trusted', 'passkey_added' );

	public static function init() {
		add_action( 'wp_login', array( __CLASS__, 'on_login' ), 30, 2 );
	}

	/**
	 * Asked by the Brain while it judges an unusual sign-in that had the right
	 * password: does anything else point at a stranger, and did they prove it?
	 *
	 * @param WP_User $user      Person.
	 * @param string  $ip        Address.
	 * @param int     $automated How automated the sign-in looked, 0-100.
	 * @return array why => reasons (empty when nothing points at a stranger), proof => how they proved it
	 */
	public static function suspect( WP_User $user, $ip, $automated ) {
		$why = self::reasons( $user, (string) $ip, (int) $automated );
		if ( ! $why ) {
			return array(
				'why'   => array(),
				'proof' => '',
			);
		}
		/**
		 * How this person proved who they are at this sign-in, if they did.
		 * The Pro add-on answers 'code', 'app', 'backup', 'passkey', 'link',
		 * 'device' or 'social'.
		 *
		 * @param string  $proof Empty: no proof.
		 * @param WP_User $user  Person.
		 */
		$proof = sanitize_key( (string) apply_filters( 'dfls_signin_proof', '', $user ) );
		return array(
			'why'   => $why,
			'proof' => $proof,
		);
	}

	/**
	 * What points at a stranger. Each finding needs a little more evidence for
	 * every "that was them" the admin has told it this month.
	 *
	 * @param WP_User $user      Person.
	 * @param string  $ip        Address.
	 * @param int     $automated 0-100.
	 * @return array reason => evidence
	 */
	private static function reasons( WP_User $user, $ip, $automated ) {
		global $wpdb;
		$bar  = self::bar();
		$now  = strtotime( current_time( 'mysql' ) );
		$week = gmdate( 'Y-m-d H:i:s', $now - WEEK_IN_SECONDS );
		$day  = gmdate( 'Y-m-d H:i:s', $now - DAY_IN_SECONDS );
		$line = DFLS_Brain::likely_line();
		$why  = array();

		// Someone else was guessing this password this week: addresses that never got in to it.
		$rows   = (array) $wpdb->get_results( // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- custom table, once per unusual sign-in.
			$wpdb->prepare(
				"SELECT ip, COUNT(*) AS c FROM {$wpdb->prefix}dfls_log WHERE ( username = %s OR username = %s ) AND status = 'failed' AND log_time >= %s AND ip <> %s GROUP BY ip",
				$user->user_login,
				$user->user_email,
				$week,
				$ip
			)
		);
		$theirs = array_flip(
			(array) $wpdb->get_col( // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- custom table, once per unusual sign-in.
				$wpdb->prepare(
					"SELECT DISTINCT ip FROM {$wpdb->prefix}dfls_log WHERE ( username = %s OR username = %s ) AND status IN ('success','rescued','passkey_login','magic_login','device_trusted','passkey_added') AND log_time >= %s",
					$user->user_login,
					$user->user_email,
					gmdate( 'Y-m-d H:i:s', $now - 90 * DAY_IN_SECONDS )
				)
			)
		);
		$tries  = 0;
		$ips    = 0;
		foreach ( $rows as $r ) {
			if ( isset( $theirs[ (string) $r->ip ] ) || DFLS_Brain::is_their_net( (int) $user->ID, (string) $r->ip ) ) {
				continue;
			}
			$tries += (int) $r->c;
			++$ips;
		}
		if ( $tries >= 3 + 2 * $bar ) {
			$why['guessed'] = array( $tries, $ips );
		}

		// The same address was working through other accounts today.
		$other = (int) $wpdb->get_var( // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- custom table, once per unusual sign-in.
			$wpdb->prepare(
				"SELECT COUNT(DISTINCT username) FROM {$wpdb->prefix}dfls_log WHERE ip = %s AND status = 'failed' AND log_time >= %s AND username <> '' AND username <> %s AND username <> %s",
				$ip,
				$day,
				$user->user_login,
				$user->user_email
			)
		);
		if ( $other >= 2 + $bar ) {
			$why['sprayed'] = $other;
		}

		// The same address got this password wrong like a bot, then got it right.
		$hard = (int) $wpdb->get_var( // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- custom table, once per unusual sign-in.
			$wpdb->prepare(
				"SELECT COUNT(*) FROM {$wpdb->prefix}dfls_log WHERE ip = %s AND ( username = %s OR username = %s ) AND status = 'failed' AND log_time >= %s AND score >= %d",
				$ip,
				$user->user_login,
				$user->user_email,
				$day,
				$line
			)
		);
		if ( $hard >= 3 + $bar ) {
			$why['pounded'] = $hard;
		}

		// The sign-in itself looked automated. After two "that was them" this month it needs company.
		if ( $automated >= $line && ( $why || $bar < 2 ) ) {
			$why['automated'] = $automated;
		}
		return $why;
	}

	/**
	 * After the sign-in is complete: record what the Brain worried about, and tell the admin.
	 *
	 * @param string  $user_login Username.
	 * @param WP_User $user       Person.
	 */
	public static function on_login( $user_login, $user ) {
		try {
			if ( ! ( $user instanceof WP_User ) ) {
				return;
			}
			$seen = DFLS_Brain::last_success();
			if ( empty( $seen['watch']['why'] ) || empty( $seen['user'] ) || (int) $seen['user'] !== (int) $user->ID ) {
				return;
			}
			$entry = self::record( $user, DFLS_Plugin::get_ip(), (array) $seen['watch']['why'], (string) $seen['watch']['proof'] );
			if ( 'open' === $entry['st'] && ! empty( $entry['fresh'] ) ) {
				self::alert( $entry, $user );
			}
		} catch ( \Throwable $e ) {
			unset( $e ); // Never let the watch stand in the way of a sign-in.
		}
	}

	/**
	 * Keep one finding. A second worrying sign-in from the same network within
	 * six hours joins the first instead of starting a new alarm.
	 *
	 * @param WP_User $user  Person.
	 * @param string  $ip    Address.
	 * @param array   $why   Reasons.
	 * @param string  $proof How they proved it, or ''.
	 * @return array The entry, with 'fresh' => true when it is new.
	 */
	private static function record( WP_User $user, $ip, array $why, $proof ) {
		$all = self::all();
		$net = self::net_label( $ip );
		$now = time();
		if ( '' === $proof ) {
			foreach ( $all as $i => $e ) {
				if ( 'open' === $e['st'] && (int) $e['u'] === (int) $user->ID && $e['net'] === $net && (int) $e['t'] > $now - 6 * HOUR_IN_SECONDS ) {
					$all[ $i ]['n']   = (int) $e['n'] + 1;
					$all[ $i ]['t']   = $now;
					$all[ $i ]['why'] = $why;
					self::save( $all );
					$e          = $all[ $i ];
					$e['fresh'] = false;
					return $e;
				}
			}
		}
		$e     = array(
			'id'    => strtolower( wp_generate_password( 10, false, false ) ),
			'u'     => (int) $user->ID,
			't'     => $now,
			'ip'    => (string) $ip,
			'net'   => $net,
			'ua'    => self::browser_label(),
			'why'   => $why,
			'proof' => (string) $proof,
			'st'    => '' === $proof ? 'open' : 'proved',
			'n'     => 1,
			'done'  => 0,
		);
		$all[] = $e;
		self::save( array_slice( $all, -self::MAX ) );
		$e['fresh'] = true;
		return $e;
	}

	/**
	 * "Firefox on Linux", or '' when it cannot tell (scripts and unknown browsers).
	 *
	 * @return string
	 */
	private static function browser_label() {
		$ua     = DFLS_Plugin::user_agent();
		$family = DFLS_Brain::ua_family( $ua );
		return ( '' === (string) $ua || 0 === strpos( $family, 'other' ) || 0 === strpos( $family, 'script' ) || 0 === strpos( $family, 'bot' ) ) ? '' : DFLS_Brain::family_label( $family );
	}

	/* ── What it saw ── */

	/** @return array Every entry, oldest first. */
	private static function all() {
		$all = get_option( self::OPT, array() );
		$out = array();
		foreach ( is_array( $all ) ? $all : array() as $e ) {
			if ( is_array( $e ) && isset( $e['id'], $e['u'], $e['t'], $e['st'] ) ) {
				$out[] = wp_parse_args(
					$e,
					array(
						'ip'    => '',
						'net'   => '',
						'ua'    => '',
						'why'   => array(),
						'proof' => '',
						'n'     => 1,
						'done'  => 0,
					)
				);
			}
		}
		return $out;
	}

	/** @param array $all Entries. */
	private static function save( array $all ) {
		update_option( self::OPT, array_values( $all ), false );
	}

	/**
	 * Entries from the last few days, newest first.
	 *
	 * @param int $days How far back.
	 * @param int $uid  Only this person (0: everyone).
	 * @return array
	 */
	public static function entries( $days = 14, $uid = 0 ) {
		$cut = time() - max( 1, (int) $days ) * DAY_IN_SECONDS;
		$out = array();
		foreach ( array_reverse( self::all() ) as $e ) {
			if ( (int) $e['t'] >= $cut && ( ! $uid || (int) $e['u'] === (int) $uid ) && get_userdata( (int) $e['u'] ) ) {
				$out[] = $e;
			}
		}
		return $out;
	}

	/**
	 * Worrying sign-ins nobody has settled yet (two weeks).
	 *
	 * @param int $uid Only this person (0: everyone).
	 * @return array
	 */
	public static function open( $uid = 0 ) {
		return array_values(
			array_filter(
				self::entries( 14, $uid ),
				static function ( $e ) {
					return 'open' === $e['st'];
				}
			)
		);
	}

	/**
	 * @param string $id Entry id.
	 * @return array|null
	 */
	public static function get( $id ) {
		foreach ( self::all() as $e ) {
			if ( hash_equals( (string) $e['id'], (string) $id ) ) {
				return $e;
			}
		}
		return null;
	}

	/**
	 * @param string $id Entry id.
	 * @param string $st New status.
	 */
	private static function settle( $id, $st ) {
		$all = self::all();
		foreach ( $all as $i => $e ) {
			if ( hash_equals( (string) $e['id'], (string) $id ) ) {
				$all[ $i ]['st']   = $st;
				$all[ $i ]['done'] = time();
			}
		}
		self::save( $all );
	}

	/**
	 * How many times this month the admin said a worrying sign-in was fine
	 * (0-3). Each one makes the watch ask for a little more before worrying.
	 *
	 * @return int
	 */
	public static function bar() {
		$n = 0;
		foreach ( self::all() as $e ) {
			if ( 'them' === $e['st'] && (int) $e['done'] > time() - 30 * DAY_IN_SECONDS ) {
				++$n;
			}
		}
		return min( 3, $n );
	}

	/**
	 * "146.70.255.x" for an IPv4 address, the /48 for IPv6.
	 *
	 * @param string $ip Address.
	 * @return string
	 */
	public static function net_label( $ip ) {
		if ( filter_var( $ip, FILTER_VALIDATE_IP, FILTER_FLAG_IPV4 ) ) {
			return implode( '.', array_slice( explode( '.', $ip ), 0, 3 ) ) . '.x';
		}
		$bin = filter_var( $ip, FILTER_VALIDATE_IP ) ? inet_pton( $ip ) : false;
		if ( false === $bin || 16 !== strlen( $bin ) ) {
			return (string) $ip;
		}
		return inet_ntop( substr( $bin, 0, 6 ) . str_repeat( "\0", 10 ) ) . '/48';
	}

	/* ── In words ── */

	/**
	 * One plain sentence about a worrying sign-in.
	 *
	 * @param array $e Entry.
	 * @return string
	 */
	public static function describe( array $e ) {
		$user = get_userdata( (int) $e['u'] );
		$name = $user ? ( $user->display_name ? $user->display_name : $user->user_login ) : __( 'Someone', 'dadsfam-login-security' );
		$why  = self::why_words( (array) $e['why'] );
		$text = sprintf(
			/* translators: 1: name, 2: time ago, 3: browser, 4: network. */
			__( '%1$s signed in %2$s ago from a browser and a network they have never used (%3$s, %4$s)', 'dadsfam-login-security' ),
			$name,
			human_time_diff( (int) $e['t'], time() ),
			'' !== (string) $e['ua'] && 0 !== strpos( (string) $e['ua'], 'An unknown' ) ? (string) $e['ua'] : __( 'a browser it could not name', 'dadsfam-login-security' ),
			(string) $e['net']
		);
		if ( $why ) {
			/* translators: 1: what happened, 2: why it is worrying. */
			$text = sprintf( __( '%1$s, and %2$s.', 'dadsfam-login-security' ), $text, implode( __( ', and ', 'dadsfam-login-security' ), $why ) );
		} else {
			$text .= '.';
		}
		if ( (int) $e['n'] > 1 ) {
			/* translators: %s: number of sign-ins. */
			$text .= ' ' . sprintf( _n( 'That network has signed in %s time since.', 'That network has signed in %s times since.', (int) $e['n'] - 1, 'dadsfam-login-security' ), number_format_i18n( (int) $e['n'] - 1 ) );
		}
		return $text;
	}

	/**
	 * @param array $why Reasons.
	 * @return string[]
	 */
	private static function why_words( array $why ) {
		$out = array();
		if ( isset( $why['guessed'] ) && is_array( $why['guessed'] ) ) {
			$out[] = sprintf(
				/* translators: 1: e.g. "16 wrong passwords", 2: e.g. "8 addresses". */
				__( 'strangers had typed %1$s for this account from %2$s that week', 'dadsfam-login-security' ),
				/* translators: %s: number. */
				sprintf( _n( '%s wrong password', '%s wrong passwords', (int) $why['guessed'][0], 'dadsfam-login-security' ), number_format_i18n( (int) $why['guessed'][0] ) ),
				/* translators: %s: number. */
				sprintf( _n( '%s address', '%s addresses', (int) $why['guessed'][1], 'dadsfam-login-security' ), number_format_i18n( (int) $why['guessed'][1] ) )
			);
		}
		if ( isset( $why['sprayed'] ) ) {
			/* translators: %s: number of other accounts. */
			$out[] = sprintf( _n( 'the same address had just tried %s other account', 'the same address had just tried %s other accounts', (int) $why['sprayed'], 'dadsfam-login-security' ), number_format_i18n( (int) $why['sprayed'] ) );
		}
		if ( isset( $why['pounded'] ) ) {
			/* translators: %s: number of wrong passwords. */
			$out[] = sprintf( _n( 'the same address got the password wrong %s time first, the way a bot does', 'the same address got the password wrong %s times first, the way a bot does', (int) $why['pounded'], 'dadsfam-login-security' ), number_format_i18n( (int) $why['pounded'] ) );
		}
		if ( isset( $why['automated'] ) ) {
			$out[] = __( 'the sign-in itself looked automated', 'dadsfam-login-security' );
		}
		return $out;
	}

	/**
	 * "the emailed code", "their passkey" ...
	 *
	 * @param string $proof Proof key.
	 * @return string
	 */
	public static function proof_words( $proof ) {
		$map = array(
			'code'    => __( 'the code emailed to them', 'dadsfam-login-security' ),
			'app'     => __( 'their authenticator app', 'dadsfam-login-security' ),
			'backup'  => __( 'one of their backup codes', 'dadsfam-login-security' ),
			'passkey' => __( 'their passkey', 'dadsfam-login-security' ),
			'link'    => __( 'the sign-in link emailed to them', 'dadsfam-login-security' ),
			'device'  => __( 'a device they had trusted before', 'dadsfam-login-security' ),
			'social'  => __( 'their social sign-in', 'dadsfam-login-security' ),
		);
		return isset( $map[ $proof ] ) ? $map[ $proof ] : __( 'a second check', 'dadsfam-login-security' );
	}

	/* ── Settling it ── */

	/**
	 * "That was them": the Brain learns their new place, and asks for a little
	 * more before worrying next time.
	 *
	 * @param string $id Entry id.
	 * @return string|WP_Error
	 */
	public static function it_was_them( $id ) {
		$e = self::get( $id );
		if ( ! $e ) {
			return new WP_Error( 'dfls_watch_gone', __( 'That sign-in is no longer on my list.', 'dadsfam-login-security' ) );
		}
		$user = get_userdata( (int) $e['u'] );
		if ( ! $user ) {
			return new WP_Error( 'dfls_no_user', __( 'That person no longer exists.', 'dadsfam-login-security' ) );
		}
		DFLS_Brain::vouch( $user, (string) $e['ip'] );
		self::settle( $id, 'them' );
		$name = $user->display_name ? $user->display_name : $user->user_login;
		/* translators: 1: name, 2: network. */
		$msg = sprintf( __( 'Thanks. I now know %2$s is one of %1$s’s networks, so signing in from there will not worry me again.', 'dadsfam-login-security' ), $name, (string) $e['net'] );
		$bar = self::bar();
		if ( $bar ) {
			/* translators: %s: number of times. */
			$msg .= ' ' . sprintf( _n( 'You have told me %s time this month that a sign-in I worried about was fine, so I now ask for a little more before I call one suspicious.', 'You have told me %s times this month that a sign-in I worried about was fine, so I now ask for a little more before I call one suspicious.', $bar, 'dadsfam-login-security' ), number_format_i18n( $bar ) );
		}
		return $msg;
	}

	/**
	 * "Lock it down": signed out everywhere, a new-password link, the address blocked.
	 *
	 * @param string $id Entry id.
	 * @return string|WP_Error
	 */
	public static function lock_down( $id ) {
		$e = self::get( $id );
		if ( ! $e ) {
			return new WP_Error( 'dfls_watch_gone', __( 'That sign-in is no longer on my list.', 'dadsfam-login-security' ) );
		}
		$user = get_userdata( (int) $e['u'] );
		if ( ! $user ) {
			return new WP_Error( 'dfls_no_user', __( 'That person no longer exists.', 'dadsfam-login-security' ) );
		}
		$name = $user->display_name ? $user->display_name : $user->user_login;
		$done = array();
		$out  = DFLS_Assistant::perform( 'signout_user', (string) $user->ID );
		if ( is_wp_error( $out ) ) {
			$done[] = __( 'could not end their sessions', 'dadsfam-login-security' );
		} elseif ( get_current_user_id() === (int) $user->ID ) {
			$done[] = __( 'signed you out of every other device', 'dadsfam-login-security' );
		} else {
			/* translators: %s: name. */
			$done[] = sprintf( __( 'signed %s out of every device', 'dadsfam-login-security' ), $name );
		}
		$mail = DFLS_Assistant::perform( 'reset_link', (string) $user->ID );
		if ( is_wp_error( $mail ) ) {
			$done[] = __( 'could not send the new-password email', 'dadsfam-login-security' );
		} else {
			/* translators: %s: email address. */
			$done[] = sprintf( __( 'emailed a link to choose a new password to %s', 'dadsfam-login-security' ), $user->user_email );
		}
		$block = '' !== (string) $e['ip'] ? DFLS_Abilities::run_block_address( array( 'ip' => (string) $e['ip'] ) ) : new WP_Error( 'dfls_no_ip', '' );
		if ( ! is_wp_error( $block ) ) {
			/* translators: %s: address. */
			$done[] = sprintf( __( 'blocked %s, the address it came from', 'dadsfam-login-security' ), (string) $e['ip'] );
		}
		self::settle( $id, 'locked' );
		/* translators: %s: list of what was done. */
		return sprintf( __( 'Done: I %s.', 'dadsfam-login-security' ), implode( __( ', ', 'dadsfam-login-security' ), $done ) );
	}

	/* ── Telling the admin ── */

	/**
	 * Email the admin, at most once an hour per person.
	 *
	 * @param array   $e    Entry.
	 * @param WP_User $user Person.
	 */
	private static function alert( array $e, WP_User $user ) {
		if ( ! DFLS_Plugin::get( 'watch_email', 1 ) ) {
			return;
		}
		$key = 'dfls_watch_mail_' . (int) $user->ID;
		if ( get_transient( $key ) ) {
			return;
		}
		set_transient( $key, 1, HOUR_IN_SECONDS );
		$to   = DFLS_Plugin::get( 'notify_email' );
		$to   = ( is_string( $to ) && is_email( $to ) ) ? $to : get_option( 'admin_email' );
		$site = wp_specialchars_decode( get_bloginfo( 'name' ), ENT_QUOTES );
		$name = $user->display_name ? $user->display_name : $user->user_login;
		/* translators: 1: site name, 2: person. */
		$subject = sprintf( __( '[%1$s] Possible break-in: %2$s', 'dadsfam-login-security' ), $site, $name );
		wp_mail( $to, $subject, self::email_body( $e, $site ), array( 'Content-Type: text/html; charset=UTF-8' ) );
	}

	/**
	 * The alert, in the DadsFam house style.
	 *
	 * @param array  $e    Entry.
	 * @param string $site Site name.
	 * @return string
	 */
	private static function email_body( array $e, $site ) {
		$url   = admin_url( 'admin.php?page=' . DFLS_SLUG );
		$rows  = array(
			array( __( 'Address', 'dadsfam-login-security' ), (string) $e['ip'] ),
			array( __( 'Browser', 'dadsfam-login-security' ), '' !== (string) $e['ua'] ? (string) $e['ua'] : '—' ),
			array( __( 'When', 'dadsfam-login-security' ), wp_date( 'j M Y, H:i', (int) $e['t'] ) ),
		);
		$html  = '<div style="background:#eef2f8;padding:24px 0;font-family:-apple-system,BlinkMacSystemFont,\'Segoe UI\',Roboto,Helvetica,Arial,sans-serif;">';
		$html .= '<table role="presentation" width="100%" cellpadding="0" cellspacing="0"><tr><td align="center">';
		$html .= '<table role="presentation" width="560" cellpadding="0" cellspacing="0" style="max-width:560px;background:#ffffff;border-radius:14px;overflow:hidden;box-shadow:0 2px 10px rgba(10,15,26,.10);">';
		$html .= '<tr><td style="background:linear-gradient(135deg,#0a0f1a 0%,#10233f 58%,#14355f 100%);padding:22px 28px;border-top:3px solid #f59e0b;">';
		$html .= '<div style="color:#ffffff;font-size:18px;font-weight:700;">' . esc_html( $site ) . '</div>';
		$html .= '<div style="color:#b9c8e6;font-size:13px;margin-top:2px;">' . esc_html__( 'DadsFam Login Security · Break-in watch', 'dadsfam-login-security' ) . '</div></td></tr>';
		$html .= '<tr><td style="padding:24px 28px 8px;">';
		$html .= '<span style="background:#b3261e;color:#ffffff;padding:4px 10px;border-radius:999px;font-size:12px;font-weight:700;letter-spacing:.04em;">' . esc_html__( 'POSSIBLE BREAK-IN', 'dadsfam-login-security' ) . '</span>';
		$html .= '<p style="margin:16px 0 14px;color:#11151c;font-size:15px;line-height:1.6;">' . esc_html( self::describe( $e ) ) . '</p>';
		$html .= '<table role="presentation" width="100%" cellpadding="0" cellspacing="0" style="border:1px solid #eef1f6;border-radius:10px;overflow:hidden;">';
		foreach ( $rows as $r ) {
			$html .= '<tr><td style="padding:8px 14px;border-bottom:1px solid #eef1f6;color:#5b6470;font-size:13px;width:34%;">' . esc_html( $r[0] ) . '</td><td style="padding:8px 14px;border-bottom:1px solid #eef1f6;color:#11151c;font-size:13px;font-weight:600;">' . esc_html( $r[1] ) . '</td></tr>';
		}
		$html .= '</table>';
		$html .= '<p style="margin:18px 0 6px;color:#11151c;font-size:14px;line-height:1.6;"><strong>' . esc_html__( 'Was it them?', 'dadsfam-login-security' ) . '</strong> ' . esc_html__( 'Open Login Security and tap “That was them”. I will remember their new place.', 'dadsfam-login-security' ) . '</p>';
		$html .= '<p style="margin:0 0 6px;color:#11151c;font-size:14px;line-height:1.6;"><strong>' . esc_html__( 'Not them?', 'dadsfam-login-security' ) . '</strong> ' . esc_html__( 'Tap “Lock it down”: they are signed out of every device, emailed a link to choose a new password, and the address is blocked.', 'dadsfam-login-security' ) . '</p>';
		$html .= '<div style="text-align:center;margin:22px 0 8px;"><a href="' . esc_url( $url ) . '" style="display:inline-block;background:linear-gradient(135deg,#3d8bfd,#1a4fa0);color:#ffffff;text-decoration:none;font-weight:700;font-size:14px;padding:12px 24px;border-radius:10px;">' . esc_html__( 'Open Login Security', 'dadsfam-login-security' ) . '</a></div>';
		$html .= '</td></tr>';
		$html .= '<tr><td style="padding:14px 28px 22px;border-top:1px solid #eef1f6;"><p style="margin:0;color:#9aa3b0;font-size:12px;line-height:1.6;">' . esc_html__( 'Until you decide, the Brain does not learn anything from this sign-in. You get at most one of these an hour per person. You can switch them off under Login Security → Settings → Emails.', 'dadsfam-login-security' ) . '</p></td></tr>';
		$html .= '</table></td></tr></table></div>';
		return $html;
	}
}
