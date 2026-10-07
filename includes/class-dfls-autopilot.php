<?php
/**
 * Autopilot — raises the shields during an attack, blocks attacking networks
 * for a while by itself, and lowers everything again when it is quiet.
 *
 * Three levels, worked out from the last hour of sign-in attempts compared
 * with this site's own normal:
 *   - Calm: nothing changes.
 *   - Watchful: more knocking than usual. Nothing changes yet, but it says so.
 *   - Shields up: an attack is under way. Addresses the Brain does not know
 *     get half the usual tries and a doubled time-out, and sign-ins through
 *     the old XML-RPC door are refused for them.
 * It stays up until the site has been quiet for an hour, then drops by itself.
 *
 * Networks: when three or more addresses in the same neighbourhood (an IPv4
 * /24 or IPv6 /48) keep attacking, the whole neighbourhood is kept away from
 * the sign-in page for a day, then three days, then a week if it comes back.
 * When three blocked neighbourhoods share a provider range (/16), that range
 * is blocked for a day.
 *
 * What it never does:
 *   - block a network real people have signed in from;
 *   - block private, reserved or Cloudflare addresses, or the server itself;
 *   - overrule the allow list or a browser that has signed in before;
 *   - keep anything blocked for good. Everything runs out on its own.
 *
 * @package DadsFam_Login_Security
 */

defined( 'ABSPATH' ) || exit;

/**
 * Automatic, temporary defences.
 */
class DFLS_Autopilot {

	const OPT_STATE = 'dfls_ap_state';
	const OPT_BANS  = 'dfls_ap_bans';
	const OPT_LOG   = 'dfls_ap_journal';

	/** Option: when the admin undid one of its slow-guessing blocks (it then waits for more). */
	const OPT_CAUTION = 'dfls_ap_caution';
	const OPT_PASSES  = 'dfls_ap_passes';
	const CRON        = 'dfls_autopilot_tick';
	const MAX_BANS    = 300;
	const MAX_LOG     = 60;

	/** @var int|null */
	private static $level = null;

	/** @var array per-request ban lookups */
	private static $ban_memo = array();

	public static function init() {
		add_action( self::CRON, array( __CLASS__, 'tick' ) );
		add_action( 'dfls_lockout', array( __CLASS__, 'after_lockout' ), 20, 0 );
	}

	/** Is the Autopilot allowed to act? */
	public static function enabled() {
		return (bool) DFLS_Plugin::get( 'autopilot', 1 );
	}

	/**
	 * The three levels, in plain words.
	 *
	 * @return array level => array( slug, label, blurb )
	 */
	public static function levels() {
		return array(
			0 => array( 'calm', __( 'Calm', 'dadsfam-login-security' ), __( 'Normal traffic. Nothing extra is switched on.', 'dadsfam-login-security' ) ),
			1 => array( 'watchful', __( 'Watchful', 'dadsfam-login-security' ), __( 'More knocking than usual. Every attempt is still being turned away — it is keeping a closer eye.', 'dadsfam-login-security' ) ),
			2 => array( 'shields', __( 'Shields up', 'dadsfam-login-security' ), __( 'An attack is under way. Strangers get half the usual tries and a longer time-out until it has been quiet for an hour. Your own people are not affected.', 'dadsfam-login-security' ) ),
		);
	}

	/** @return array */
	private static function state() {
		$s = get_option( self::OPT_STATE, array() );
		$s = is_array( $s ) ? $s : array();
		return wp_parse_args(
			$s,
			array(
				'level'      => 0,
				'since'      => 0,
				'calm_since' => 0,
				'baseline'   => 0.0,
				'peak'       => 0,
			)
		);
	}

	/**
	 * @param array $s State.
	 */
	private static function save_state( array $s ) {
		update_option( self::OPT_STATE, $s, false );
	}

	/**
	 * The current level (worked out at most once a minute).
	 *
	 * @param bool $fresh Ignore the one-minute cache.
	 * @return int 0, 1 or 2.
	 */
	public static function level( $fresh = false ) {
		global $wpdb;
		if ( ! $fresh && null !== self::$level ) {
			return self::$level;
		}
		$cached = $fresh ? false : get_transient( 'dfls_ap_level' );
		if ( false !== $cached ) {
			self::$level = (int) $cached;
			return self::$level;
		}
		$now = strtotime( current_time( 'mysql' ) );
		$row = $wpdb->get_row( // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- custom table; cached for a minute below.
			$wpdb->prepare(
				"SELECT SUM(CASE WHEN log_time >= %s THEN 1 ELSE 0 END) AS c10, COUNT(*) AS c60 FROM {$wpdb->prefix}dfls_log WHERE log_time >= %s AND username <> '' AND status IN ('failed','lockout','blocked')",
				gmdate( 'Y-m-d H:i:s', $now - ( 10 * MINUTE_IN_SECONDS ) ),
				gmdate( 'Y-m-d H:i:s', $now - HOUR_IN_SECONDS )
			)
		);
		$c10 = $row ? (int) $row->c10 : 0;
		$c60 = $row ? (int) $row->c60 : 0;

		$s    = self::state();
		$want = 0;
		if ( $c10 >= 40 || $c60 >= 150 ) {
			$want = 2;
		} elseif ( $c60 >= max( 20, (int) ceil( 4 * (float) $s['baseline'] ) ) ) {
			$want = 1;
		}
		$cur = (int) $s['level'];
		$t   = time();
		if ( $want > $cur ) {
			$s['level']      = $want;
			$s['since']      = $t;
			$s['calm_since'] = 0;
			$s['peak']       = max( (int) $s['peak'], $c60 );
			self::save_state( $s );
			self::journal(
				'raise',
				2 === $want
					/* translators: 1: attempts in ten minutes, 2: attempts in the last hour. */
					? sprintf( __( 'Shields up: %1$s attempts in ten minutes, %2$s in the last hour. Strangers now get half the tries and a longer time-out.', 'dadsfam-login-security' ), number_format_i18n( $c10 ), number_format_i18n( $c60 ) )
					/* translators: %s: attempts in the last hour. */
					: sprintf( __( 'Watchful: %s attempts in the last hour — well above normal for this site.', 'dadsfam-login-security' ), number_format_i18n( $c60 ) )
			);
		} elseif ( $want < $cur ) {
			if ( empty( $s['calm_since'] ) ) {
				$s['calm_since'] = $t;
				self::save_state( $s );
			} elseif ( $t - (int) $s['calm_since'] >= HOUR_IN_SECONDS ) {
				$s['level']      = $want;
				$s['since']      = $t;
				$s['calm_since'] = 0;
				self::save_state( $s );
				self::journal( 'lower', 0 === $want ? __( 'All quiet for an hour — shields lowered, everything back to normal.', 'dadsfam-login-security' ) : __( 'Quieter now — dropped back to Watchful.', 'dadsfam-login-security' ) );
			}
		} elseif ( ! empty( $s['calm_since'] ) ) {
			$s['calm_since'] = 0;
			self::save_state( $s );
		}
		self::$level = (int) $s['level'];
		set_transient( 'dfls_ap_level', self::$level, MINUTE_IN_SECONDS );
		return self::$level;
	}

	/**
	 * Is this someone the site already knows (so shields never apply)?
	 *
	 * @param string $ip       Address.
	 * @param string $username Username tried.
	 * @return bool
	 */
	public static function is_known( $ip, $username = '' ) {
		if ( '' !== $ip && DFLS_Plugin::is_whitelisted( $ip ) ) {
			return true;
		}
		if ( '' !== $username && DFLS_Brain::recognised_for_login( $username ) ) {
			return true;
		}
		return DFLS_Brain::net_trust( $ip ) >= 1;
	}

	/**
	 * Tighten the lockout numbers for strangers while the shields are up.
	 *
	 * @param array  $limits   max_retries, duration, extended.
	 * @param string $ip       Address.
	 * @param string $username Username tried.
	 * @return array
	 */
	public static function limits( array $limits, $ip, $username ) {
		if ( ! self::enabled() || self::level() < 2 || self::is_known( $ip, $username ) ) {
			return $limits;
		}
		$limits['max_retries'] = max( 2, (int) ceil( (int) $limits['max_retries'] / 2 ) );
		$limits['duration']    = (int) $limits['duration'] * 2;
		$limits['extended']    = (int) $limits['extended'] * 2;
		return $limits;
	}

	/**
	 * Should this attempt be turned away before a password is even checked?
	 *
	 * @param string $ip Address.
	 * @return array|null code, message, signal
	 */
	public static function gate( $ip ) {
		if ( ! self::enabled() || '' === $ip ) {
			return null;
		}
		$ban = self::banned( $ip );
		if ( $ban ) {
			$msg = __( '<strong>Access paused.</strong> Sign-ins from your network are paused for a while because of attacks coming from it.', 'dadsfam-login-security' );
			if ( class_exists( 'DFLS_Rescue' ) && DFLS_Rescue::enabled() ) {
				$msg .= ' <a href="' . esc_url( DFLS_Rescue::link() ) . '">' . esc_html__( 'Is this you? Email me an unlock link', 'dadsfam-login-security' ) . '</a>';
			}
			return array(
				'code'    => 'network',
				'message' => $msg,
				'signal'  => 'network_block',
			);
		}
		if ( defined( 'XMLRPC_REQUEST' ) && XMLRPC_REQUEST && self::level() >= 2 && ! self::is_known( $ip ) ) {
			return array(
				'code'    => 'shields',
				'message' => __( 'Sign-ins through XML-RPC are paused while this site is under attack.', 'dadsfam-login-security' ),
				'signal'  => 'shields_xmlrpc',
			);
		}
		return null;
	}

	/* ──────────────────────────────────────────────────────────────────
		Network blocks
		────────────────────────────────────────────────────────────────── */

	/** @return array cidr => ban */
	private static function bans_raw() {
		$b = get_option( self::OPT_BANS, array() );
		return is_array( $b ) ? $b : array();
	}

	/**
	 * @param array $bans Bans.
	 */
	private static function save_bans( array $bans ) {
		if ( count( $bans ) > self::MAX_BANS ) {
			uasort(
				$bans,
				function ( $x, $y ) {
					return (int) $y['until'] <=> (int) $x['until'];
				}
			);
			$bans = array_slice( $bans, 0, self::MAX_BANS, true );
		}
		update_option( self::OPT_BANS, $bans, false );
		self::$ban_memo = array();
	}

	/** Active blocks, newest first. */
	public static function bans() {
		$now = time();
		$out = array();
		foreach ( self::bans_raw() as $cidr => $b ) {
			if ( is_array( $b ) && (int) $b['until'] > $now ) {
				$out[ $cidr ] = $b;
			}
		}
		uasort(
			$out,
			function ( $x, $y ) {
				return (int) $y['at'] <=> (int) $x['at'];
			}
		);
		return $out;
	}

	/**
	 * The block covering an address, if any.
	 *
	 * @param string $ip Address.
	 * @return array|null
	 */
	public static function banned( $ip ) {
		if ( '' === $ip ) {
			return null;
		}
		if ( array_key_exists( $ip, self::$ban_memo ) ) {
			return self::$ban_memo[ $ip ];
		}
		$found  = null;
		$passes = get_option( self::OPT_PASSES, array() );
		if ( ! ( is_array( $passes ) && isset( $passes[ $ip ] ) && (int) $passes[ $ip ] > time() ) ) {
			foreach ( self::bans() as $cidr => $b ) {
				if ( DFLS_Plugin::cidr_match( $ip, $cidr ) ) {
					$found         = $b;
					$found['cidr'] = $cidr;
					break;
				}
			}
		}
		self::$ban_memo[ $ip ] = $found;
		return $found;
	}

	/**
	 * Let one address past any network block for a day (used by the rescue
	 * email once the owner of an account has proved who they are).
	 *
	 * @param string $ip Address.
	 */
	public static function grant_pass( $ip ) {
		if ( '' === $ip ) {
			return;
		}
		$passes = get_option( self::OPT_PASSES, array() );
		$passes = is_array( $passes ) ? $passes : array();
		$now    = time();
		foreach ( $passes as $k => $until ) {
			if ( (int) $until < $now ) {
				unset( $passes[ $k ] );
			}
		}
		$passes[ $ip ] = $now + DAY_IN_SECONDS;
		update_option( self::OPT_PASSES, array_slice( $passes, -200, null, true ), false );
		self::$ban_memo = array();
	}

	/**
	 * The neighbourhood (/24 or /48) or provider range (/16 or /32) of an address.
	 *
	 * @param string $ip    Address.
	 * @param string $width narrow | wide.
	 * @return string CIDR or ''.
	 */
	public static function cidr_of( $ip, $width = 'narrow' ) {
		if ( ! filter_var( $ip, FILTER_VALIDATE_IP ) ) {
			return '';
		}
		$bin = inet_pton( $ip );
		if ( false === $bin ) {
			return '';
		}
		if ( 4 === strlen( $bin ) ) {
			$keep = ( 'wide' === $width ) ? 2 : 3;
			$base = substr( $bin, 0, $keep ) . str_repeat( "\0", 4 - $keep );
			return inet_ntop( $base ) . '/' . ( $keep * 8 );
		}
		$keep = ( 'wide' === $width ) ? 4 : 6;
		$base = substr( $bin, 0, $keep ) . str_repeat( "\0", 16 - $keep );
		return inet_ntop( $base ) . '/' . ( $keep * 8 );
	}

	/**
	 * Ranges that must never be blocked.
	 *
	 * @param string $cidr Range.
	 * @return bool
	 */
	public static function never_touch( $cidr ) {
		$base = strtok( (string) $cidr, '/' );
		if ( ! filter_var( $base, FILTER_VALIDATE_IP, FILTER_FLAG_NO_PRIV_RANGE | FILTER_FLAG_NO_RES_RANGE ) ) {
			return true;
		}
		if ( DFLS_Plugin::ip_in_list( $base, DFLS_Plugin::cloudflare_ranges() ) ) {
			return true;
		}
		foreach ( self::own_addresses() as $ip ) {
			if ( '' !== $ip && DFLS_Plugin::cidr_match( $ip, $cidr ) ) {
				return true;
			}
		}
		// Anything on the allow list inside this range keeps the range open.
		foreach ( preg_split( '/[\r\n]+/', (string) DFLS_Plugin::get( 'whitelist', '' ) ) as $entry ) {
			$entry = trim( $entry );
			if ( '' === $entry ) {
				continue;
			}
			$probe = strtok( str_replace( '*', '0', $entry ), '/' );
			if ( filter_var( $probe, FILTER_VALIDATE_IP ) && ( DFLS_Plugin::cidr_match( $probe, $cidr ) || DFLS_Plugin::ip_matches( $base, $entry ) ) ) {
				return true;
			}
		}
		return false;
	}

	/** The server's own addresses (worked out once per request). */
	private static function own_addresses() {
		static $own = null;
		if ( null !== $own ) {
			return $own;
		}
		$own = array( '127.0.0.1', '::1' );
		if ( isset( $_SERVER['SERVER_ADDR'] ) ) {
			$own[] = sanitize_text_field( wp_unslash( $_SERVER['SERVER_ADDR'] ) );
		}
		$host = (string) wp_parse_url( home_url(), PHP_URL_HOST );
		if ( '' !== $host && ! filter_var( $host, FILTER_VALIDATE_IP ) ) {
			$resolved = gethostbyname( $host );
			if ( $resolved !== $host ) {
				$own[] = $resolved;
			}
		}
		return $own;
	}

	/** After a lockout, look again — at most once a minute. */
	public static function after_lockout() {
		if ( get_transient( 'dfls_ap_review_lock' ) ) {
			return;
		}
		set_transient( 'dfls_ap_review_lock', 1, MINUTE_IN_SECONDS );
		self::level( true );
		self::review();
	}

	/**
	 * Read the last day's attacks and block the networks they come from.
	 *
	 * @return array Networks blocked this time.
	 */
	public static function review() {
		global $wpdb;
		if ( ! self::enabled() ) {
			return array();
		}
		$since = gmdate( 'Y-m-d H:i:s', strtotime( current_time( 'mysql' ) ) - DAY_IN_SECONDS );
		$rows  = $wpdb->get_results( // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- custom table; runs at most once a minute.
			$wpdb->prepare(
				"SELECT ip, COUNT(*) AS c FROM {$wpdb->prefix}dfls_log WHERE log_time >= %s AND ip <> '' AND ( status IN ('lockout','blocked') OR ( status = 'failed' AND ( label = 'a' OR score >= %d ) ) ) GROUP BY ip ORDER BY c DESC LIMIT 5000",
				$since,
				DFLS_Brain::likely_line()
			)
		);
		$nets  = array();
		foreach ( (array) $rows as $r ) {
			if ( DFLS_Plugin::is_whitelisted( (string) $r->ip ) ) {
				continue;
			}
			$cidr = self::cidr_of( (string) $r->ip );
			if ( '' === $cidr ) {
				continue;
			}
			if ( ! isset( $nets[ $cidr ] ) ) {
				$nets[ $cidr ] = array(
					'ips'    => 0,
					'strong' => 0,
					'total'  => 0,
					'probe'  => (string) $r->ip,
				);
			}
			++$nets[ $cidr ]['ips'];
			$nets[ $cidr ]['total'] += (int) $r->c;
			if ( (int) $r->c >= 2 ) {
				++$nets[ $cidr ]['strong'];
			}
		}

		$bans  = self::bans_raw();
		$now   = time();
		$added = array();
		foreach ( $nets as $cidr => $n ) {
			if ( $n['strong'] < 3 || $n['total'] < 8 ) {
				continue;
			}
			if ( self::block( $bans, $cidr, $n['probe'], 'narrow', $n['ips'], $n['total'], $now ) ) {
				$added[] = $cidr;
			}
		}

		// Slow guessing on real accounts: a few tries a day from one network, for a week.
		foreach ( self::slow_guessers() as $cidr => $n ) {
			if ( self::block( $bans, $cidr, $n['probe'], 'narrow', $n['ips'], $n['total'], $now, $n['why'] ) ) {
				$added[] = $cidr;
			}
		}

		// Three blocked neighbourhoods in one provider range: block the range.
		$wide = array();
		foreach ( $bans as $cidr => $b ) {
			if ( (int) $b['until'] > $now && 'narrow' === $b['width'] ) {
				$w = self::cidr_of( strtok( $cidr, '/' ), 'wide' );
				if ( '' !== $w ) {
					$wide[ $w ][] = $cidr;
				}
			}
		}
		foreach ( $wide as $w => $members ) {
			if ( count( $members ) >= 3 && self::block( $bans, $w, strtok( $members[0], '/' ), 'wide', count( $members ), 0, $now ) ) {
				$added[] = $w;
			}
		}
		if ( $added ) {
			self::save_bans( $bans );
		}
		return $added;
	}

	/**
	 * Add or extend one block (by reference).
	 *
	 * @return bool Whether a new block was added.
	 */
	private static function block( array &$bans, $cidr, $probe, $width, $ips, $hits, $now, $why = '' ) {
		if ( isset( $bans[ $cidr ] ) && (int) $bans[ $cidr ]['until'] > $now ) {
			return false;
		}
		if ( isset( $bans[ $cidr ]['pardon'] ) && (int) $bans[ $cidr ]['pardon'] > $now ) {
			return false;
		}
		if ( self::never_touch( $cidr ) ) {
			return false;
		}
		// Real people sign in from here: never.
		$trust = DFLS_Brain::net_trust( $probe );
		if ( ( 'narrow' === $width && $trust >= 1 ) || ( 'wide' === $width && $trust >= 1 ) ) {
			return false;
		}
		$strike = isset( $bans[ $cidr ]['strike'] ) && (int) $bans[ $cidr ]['at'] > $now - ( 30 * DAY_IN_SECONDS ) ? (int) $bans[ $cidr ]['strike'] + 1 : 1;
		$days   = ( 'wide' === $width ) ? 1 : ( 1 === $strike ? 1 : ( 2 === $strike ? 3 : 7 ) );

		$bans[ $cidr ] = array(
			'until'  => $now + ( $days * DAY_IN_SECONDS ),
			'at'     => $now,
			'strike' => $strike,
			'width'  => $width,
			'ips'    => (int) $ips,
			'hits'   => (int) $hits,
			'pardon' => 0,
			'why'    => (string) $why,
		);
		if ( '' !== $why ) {
			/* translators: %s: number of days. */
			self::journal( 'block', $why . ' ' . sprintf( _n( 'Blocked for %s day.', 'Blocked for %s days.', $days, 'dadsfam-login-security' ), number_format_i18n( $days ) ) );
			return true;
		}
		self::journal(
			'block',
			'wide' === $width
				/* translators: 1: address range, 2: number of networks. */
				? sprintf( __( 'Blocked the range %1$s for a day — %2$s networks inside it were already blocked for attacking.', 'dadsfam-login-security' ), $cidr, number_format_i18n( $ips ) )
				: sprintf(
					/* translators: 1: network, 2: days, 3: addresses, 4: attempts. */
					_n( 'Blocked the network %1$s for %2$s day — %3$s of its addresses made %4$s attacks.', 'Blocked the network %1$s for %2$s days — %3$s of its addresses made %4$s attacks.', $days, 'dadsfam-login-security' ),
					$cidr,
					number_format_i18n( $days ),
					number_format_i18n( $ips ),
					number_format_i18n( $hits )
				)
		);
		return true;
	}

	/**
	 * Lift a block by hand. It will not come back for a week.
	 *
	 * @param string $cidr Range.
	 * @return bool
	 */
	/**
	 * Networks working slowly through real accounts' passwords: a few tries a day, too slow for
	 * the 24-hour rule. Seven days; only tries that scored like a bot, only on real accounts.
	 *
	 * @return array cidr => ips, total, probe, why
	 */
	private static function slow_guessers() {
		global $wpdb;
		$since = gmdate( 'Y-m-d H:i:s', strtotime( current_time( 'mysql' ) ) - 7 * DAY_IN_SECONDS );
		$rows  = $wpdb->get_results( // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- custom table; runs at most once
			$wpdb->prepare(
				"SELECT ip, username, SUM( CASE WHEN label = 'a' OR score >= %d THEN 1 ELSE 0 END ) AS strong, SUM( CASE WHEN label = '' AND ( score IS NULL OR score = 0 ) THEN 1 ELSE 0 END ) AS unscored, MIN( log_time ) AS first, MAX( log_time ) AS last FROM {$wpdb->prefix}dfls_log WHERE log_time >= %s AND ip <> '' AND username <> '' AND status = 'failed' GROUP BY ip, username",
				DFLS_Brain::likely_line(),
				$since
			)
		);
		$nets  = array();
		$real  = array();
		foreach ( (array) $rows as $r ) {
			$name = (string) $r->username;
			if ( ! array_key_exists( $name, $real ) ) {
				$real[ $name ] = DFLS_Brain::user_for( $name );
			}
			if ( ! $real[ $name ] || DFLS_Plugin::is_whitelisted( (string) $r->ip ) ) {
				continue;
			}
			$cidr = self::cidr_of( (string) $r->ip );
			if ( '' === $cidr ) {
				continue;
			}
			if ( ! isset( $nets[ $cidr ] ) ) {
				$nets[ $cidr ] = array(
					'ips'      => array(),
					'total'    => 0,
					'strong'   => 0,
					'unscored' => 0,
					'first'    => (string) $r->first,
					'last'     => (string) $r->last,
					'probe'    => (string) $r->ip,
					'who'      => array(),
				);
			}
			if ( (int) $r->strong + (int) $r->unscored < 1 ) {
				continue; // Tries that scored like a person never count.
			}
			$nets[ $cidr ]['ips'][ (string) $r->ip ] = true;
			$nets[ $cidr ]['strong']                += (int) $r->strong;
			$nets[ $cidr ]['unscored']              += (int) $r->unscored;
			$nets[ $cidr ]['total']                 += (int) $r->strong + (int) $r->unscored;
			$nets[ $cidr ]['first']                  = min( $nets[ $cidr ]['first'], (string) $r->first );
			$nets[ $cidr ]['last']                   = max( $nets[ $cidr ]['last'], (string) $r->last );
			$who                                     = $real[ $name ];
			$nets[ $cidr ]['who'][ $who->display_name ? $who->display_name : $who->user_login ] = true;
		}
		$out = array();
		foreach ( $nets as $cidr => $n ) {
			// Enough addresses and tries; and when unscored tries are needed to get there, only a slow
			// pattern (spread over 6 hours or more) counts - never a real person's frustrated minutes.
			$slow = strtotime( $n['last'] ) - strtotime( $n['first'] ) >= 6 * HOUR_IN_SECONDS;
			$care = self::caution(); // Each block the admin undid lately raises the bar.
			if ( count( $n['ips'] ) < 4 + $care || $n['total'] < 10 + 4 * $care || ( $n['strong'] < 10 + 4 * $care && ! $slow ) ) {
				continue;
			}
			$out[ $cidr ] = array(
				'ips'   => count( $n['ips'] ),
				'total' => $n['total'],
				'probe' => $n['probe'],
				'why'   => sprintf(
					/* translators: 1: network, 2: names, 3: e.g. "16 tries", 4: e.g. "8 addresses". */
					__( 'Blocked %1$s by myself: it was working slowly through %2$s’s password, %3$s from %4$s this week.', 'dadsfam-login-security' ),
					$cidr,
					implode( ', ', array_slice( array_keys( $n['who'] ), 0, 3 ) ),
					/* translators: %s: number. */
					sprintf( _n( '%s try', '%s tries', $n['total'], 'dadsfam-login-security' ), number_format_i18n( $n['total'] ) ),
					/* translators: %s: number. */
					sprintf( _n( '%s address', '%s addresses', count( $n['ips'] ), 'dadsfam-login-security' ), number_format_i18n( count( $n['ips'] ) ) )
				),
			);
		}
		return $out;
	}

	/**
	 * Blocks the Brain put on by itself for a reason worth telling (slow guessing), still active.
	 *
	 * @param int $days How far back.
	 * @return array cidr => ban
	 */
	public static function by_myself( $days = 7 ) {
		$out = array();
		foreach ( self::bans() as $cidr => $b ) {
			if ( ! empty( $b['why'] ) && (int) $b['at'] > time() - max( 1, (int) $days ) * DAY_IN_SECONDS ) {
				$out[ $cidr ] = $b;
			}
		}
		return $out;
	}

	/**
	 * How many of its own slow-guessing blocks the admin undid lately: each one makes it wait
	 * for more before blocking a slow guesser again (it learns from being overruled).
	 *
	 * @return int 0-3
	 */
	public static function caution() {
		$n = 0;
		foreach ( (array) get_option( self::OPT_CAUTION, array() ) as $t ) {
			if ( (int) $t > time() - 30 * DAY_IN_SECONDS ) {
				++$n;
			}
		}
		return min( 3, $n );
	}

	public static function lift( $cidr ) {
		$bans = self::bans_raw();
		if ( ! isset( $bans[ $cidr ] ) ) {
			return false;
		}
		$overruled               = ! empty( $bans[ $cidr ]['why'] ) && (int) $bans[ $cidr ]['at'] > time() - 2 * DAY_IN_SECONDS;
		$bans[ $cidr ]['until']  = time() - 1;
		$bans[ $cidr ]['pardon'] = time() + WEEK_IN_SECONDS;
		self::save_bans( $bans );
		if ( $overruled ) {
			$care = array();
			foreach ( (array) get_option( self::OPT_CAUTION, array() ) as $t ) {
				if ( (int) $t > time() - 30 * DAY_IN_SECONDS ) {
					$care[] = (int) $t;
				}
			}
			$care[] = time();
			update_option( self::OPT_CAUTION, array_slice( $care, -10 ), false );
			$n = self::caution();
			self::journal(
				'lift',
				sprintf(
					/* translators: 1: network, 2: number of tries, 3: number of addresses. */
					__( 'You undid my block on %1$s. I will wait for %2$s tries from %3$s addresses before blocking a slow guesser again, and this network is safe from me for a week.', 'dadsfam-login-security' ),
					$cidr,
					number_format_i18n( 10 + 4 * $n ),
					number_format_i18n( 4 + $n )
				)
			);
			return true;
		}
		/* translators: %s: network. */
		self::journal( 'lift', sprintf( __( 'You lifted the block on %s. It will not be blocked again for a week.', 'dadsfam-login-security' ), $cidr ) );
		return true;
	}

	/** Lift every block (the "let everyone back in" button). */
	public static function lift_all() {
		$bans = self::bans_raw();
		$now  = time();
		$n    = 0;
		foreach ( $bans as $cidr => $b ) {
			if ( (int) $b['until'] > $now ) {
				$bans[ $cidr ]['until']  = $now - 1;
				$bans[ $cidr ]['pardon'] = $now + DAY_IN_SECONDS;
				++$n;
			}
		}
		if ( $n ) {
			self::save_bans( $bans );
		}
		return $n;
	}

	/**
	 * Blocks that also cover something on the allow list (the allow list wins).
	 *
	 * @return int Lifted.
	 */
	public static function tidy() {
		$bans = self::bans_raw();
		$now  = time();
		$n    = 0;
		foreach ( $bans as $cidr => $b ) {
			if ( (int) $b['until'] > $now && self::never_touch( $cidr ) ) {
				$bans[ $cidr ]['until'] = $now - 1;
				++$n;
			}
			if ( (int) $b['until'] < $now - ( 30 * DAY_IN_SECONDS ) && (int) $b['pardon'] < $now ) {
				unset( $bans[ $cidr ] );
			}
		}
		self::save_bans( $bans );
		return $n;
	}

	/** Hourly: re-read the level and the networks. */
	public static function tick() {
		self::level( true );
		self::review();
	}

	/** Daily: learn what "normal" looks like for this site. */
	public static function daily() {
		global $wpdb;
		$since         = gmdate( 'Y-m-d H:i:s', strtotime( current_time( 'mysql' ) ) - WEEK_IN_SECONDS );
		$n             = (int) $wpdb->get_var( // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- custom table, once a day.
			$wpdb->prepare( "SELECT COUNT(*) FROM {$wpdb->prefix}dfls_log WHERE status = 'failed' AND username <> '' AND log_time >= %s", $since )
		);
		$s             = self::state();
		$s['baseline'] = round( $n / 168, 2 );
		self::save_state( $s );
		self::tidy();
	}

	/**
	 * @param string $kind raise | lower | block | lift.
	 * @param string $text What happened.
	 */
	public static function journal( $kind, $text ) {
		$log = get_option( self::OPT_LOG, array() );
		$log = is_array( $log ) ? $log : array();
		array_unshift(
			$log,
			array(
				't'    => time(),
				'kind' => (string) $kind,
				'text' => (string) $text,
			)
		);
		update_option( self::OPT_LOG, array_slice( $log, 0, self::MAX_LOG ), false );
	}

	/** Everything the screens need. */
	public static function overview() {
		$level  = self::level();
		$levels = self::levels();
		$state  = self::state();
		$log    = get_option( self::OPT_LOG, array() );
		return array(
			'on'       => self::enabled(),
			'level'    => $level,
			'slug'     => $levels[ $level ][0],
			'label'    => $levels[ $level ][1],
			'blurb'    => $levels[ $level ][2],
			'since'    => (int) $state['since'],
			'baseline' => (float) $state['baseline'],
			'bans'     => self::bans(),
			'journal'  => is_array( $log ) ? array_slice( $log, 0, 8 ) : array(),
		);
	}
}
