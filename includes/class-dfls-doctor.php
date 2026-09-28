<?php
/**
 * Self-repair — the plugin checks its own setup and fixes what it safely can.
 *
 * Once a day, straight after every update, whenever the dashboard is opened
 * and nothing has looked for twelve hours, and whenever the owner (or an
 * assistant through remote control) asks, it looks for the things that have
 * actually gone wrong on real sites, fixes them and says so in plain words:
 *
 *   - settings that were damaged and can no longer be read;
 *   - a missing database table;
 *   - a site behind Cloudflare, or behind the host's own proxy, that is
 *     reading the proxy's address instead of the visitor's — the setting
 *     that lets one bot lock everybody out;
 *   - the server's own address locked out (a site must never lock itself out);
 *   - an address on both the allow list and the deny list (allow wins);
 *   - a real account's username sitting on the bot-username list;
 *   - background jobs that were never scheduled;
 *   - a Brain whose memory was damaged;
 *   - stale lockout records and "wrong password" rows that never were.
 *
 * Things it cannot safely change by itself (another security plugin fighting
 * this one, the recovery switch left in wp-config.php, an "admin" account)
 * are listed as advice instead.
 *
 * It never switches a protection off to make a problem go away.
 *
 * @package DadsFam_Login_Security
 */

defined( 'ABSPATH' ) || exit;

/**
 * Finds and fixes problems by itself.
 */
class DFLS_Doctor {

	const OPT      = 'dfls_doctor';
	const VER_OPT  = 'dfls_doctor_ver';
	const CRON     = 'dfls_doctor_daily';
	const MAX_KEPT = 30;

	public static function init() {
		add_action( self::CRON, array( __CLASS__, 'cron' ) );
		if ( (string) get_option( self::VER_OPT ) !== DFLS_VERSION ) {
			update_option( self::VER_OPT, DFLS_VERSION, false );
			if ( ! wp_next_scheduled( self::CRON ) ) {
				wp_schedule_event( time() + MINUTE_IN_SECONDS, 'daily', self::CRON );
			}
		}
	}

	/** May it fix things by itself? */
	public static function enabled() {
		return (bool) DFLS_Plugin::get( 'self_repair', 1 );
	}

	/** The scheduled run. */
	public static function cron() {
		if ( self::enabled() ) {
			self::run( false );
		}
	}

	/**
	 * Check everything and fix what is safe to fix.
	 *
	 * @param bool $live Called from a real page view, so the visitor's own
	 *                   request can be inspected (Cloudflare, proxies).
	 * @return array fixed, advice, checks, healthy
	 */
	public static function run( $live = false ) {
		global $wpdb;
		$fixed  = array();
		$advice = array();
		$checks = 0;

		// ── Settings that can no longer be read ─────────────────────────
		++$checks;
		$raw = get_option( 'dfls_settings', null );
		if ( null !== $raw && ! is_array( $raw ) ) {
			update_option( 'dfls_settings', DFLS_Install::defaults() );
			DFLS_Plugin::flush_settings();
			$fixed[] = __( 'Your Login Security settings had been damaged and could not be read, so they were put back to the safe defaults.', 'dadsfam-login-security' );
		}
		$s       = DFLS_Plugin::settings();
		$changed = array();

		// ── Tables ──────────────────────────────────────────────────────
		++$checks;
		$missing = array();
		foreach ( array( 'dfls_log', 'dfls_lockouts' ) as $t ) {
			$table = $wpdb->prefix . $t;
			if ( $wpdb->get_var( $wpdb->prepare( 'SHOW TABLES LIKE %s', $wpdb->esc_like( $table ) ) ) !== $table ) { // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- existence check.
				$missing[] = $table;
			}
		}
		if ( $missing ) {
			DFLS_Install::create_tables();
			/* translators: %s: table names. */
			$fixed[] = sprintf( __( 'Rebuilt a missing database table (%s).', 'dadsfam-login-security' ), implode( ', ', $missing ) );
		}

		// ── Where visitors' addresses come from ─────────────────────────
		++$checks;
		if ( $live && 'none' === $s['proxy_mode'] ) {
			if ( DFLS_Plugin::looks_like_cloudflare() ) {
				$changed['proxy_mode'] = 'cloudflare';
				$fixed[]               = __( 'Your site is behind Cloudflare, but the plugin was reading Cloudflare’s address instead of each visitor’s — so one bot could have locked everybody out. Switched to “Cloudflare”, which only believes Cloudflare itself.', 'dadsfam-login-security' );
			} else {
				$proxy = self::private_proxy();
				if ( '' !== $proxy ) {
					$changed['proxy_mode']      = 'forwarded';
					$changed['trusted_proxies'] = trim( $s['trusted_proxies'] . "\n" . $proxy );
					/* translators: %s: address range. */
					$fixed[] = sprintf( __( 'Every visitor was arriving through your host’s own proxy (%s), so they all looked like one address. The plugin now reads the real address that proxy passes on — and only from that proxy.', 'dadsfam-login-security' ), $proxy );
				}
			}
		}

		// ── The allow list always wins; no duplicates ───────────────────
		++$checks;
		$allow = array_filter( array_map( 'trim', preg_split( '/[\r\n]+/', (string) $s['whitelist'] ) ) );
		$deny  = array_filter( array_map( 'trim', preg_split( '/[\r\n]+/', (string) $s['blacklist'] ) ) );
		$keep  = array();
		$both  = array();
		foreach ( $deny as $entry ) {
			if ( in_array( $entry, $allow, true ) ) {
				$both[] = $entry;
			} else {
				$keep[ $entry ] = true;
			}
		}
		if ( $both || count( $keep ) < count( $deny ) ) {
			$changed['blacklist'] = implode( "\n", array_keys( $keep ) );
			if ( $both ) {
				/* translators: %s: addresses. */
				$fixed[] = sprintf( __( 'Took %s off the deny list — it was also on your allow list, and the allow list always wins.', 'dadsfam-login-security' ), implode( ', ', array_slice( $both, 0, 5 ) ) );
			} else {
				$fixed[] = __( 'Tidied duplicate entries out of your deny list.', 'dadsfam-login-security' );
			}
		}

		// ── A real account on the bot-username list ─────────────────────
		++$checks;
		$bots = array_filter( array_map( 'trim', preg_split( '/[\r\n,]+/', strtolower( (string) $s['bad_usernames'] ) ) ) );
		$real = array();
		foreach ( $bots as $i => $name ) {
			if ( username_exists( $name ) ) {
				$real[] = $name;
				unset( $bots[ $i ] );
			}
		}
		if ( $real ) {
			$changed['bad_usernames'] = implode( "\n", $bots );
			/* translators: %s: usernames. */
			$fixed[] = sprintf( __( 'Took “%s” off the bot-username list, because a real account on this site uses that name.', 'dadsfam-login-security' ), implode( '”, “', $real ) );
		}

		if ( $changed ) {
			DFLS_Plugin::save( array_merge( DFLS_Plugin::settings(), $changed ) );
		}

		// ── The site never locks itself out ─────────────────────────────
		++$checks;
		$own = array( '127.0.0.1', '::1' );
		if ( isset( $_SERVER['SERVER_ADDR'] ) ) {
			$own[] = sanitize_text_field( wp_unslash( $_SERVER['SERVER_ADDR'] ) );
		}
		$protection = DFLS_Plugin::instance()->protection;
		foreach ( array_unique( $own ) as $ip ) {
			if ( '' !== $ip && $protection->is_locked( $ip ) ) {
				$protection->clear( $ip );
				/* translators: %s: IP address. */
				$fixed[] = sprintf( __( 'Lifted a lockout on this server’s own address (%s) — a site must never lock itself out.', 'dadsfam-login-security' ), $ip );
			}
		}

		// ── Background jobs ─────────────────────────────────────────────
		++$checks;
		if ( ! wp_next_scheduled( DFLS_Install::CRON_PRUNE ) || ! wp_next_scheduled( DFLS_Autopilot::CRON ) || ! wp_next_scheduled( self::CRON ) ) {
			DFLS_Install::schedule();
			$fixed[] = __( 'Re-scheduled the plugin’s background jobs (daily tidy-up, self-repair and the Autopilot), which were missing.', 'dadsfam-login-security' );
		}

		// ── The Brain's memory ──────────────────────────────────────────
		++$checks;
		if ( DFLS_Brain::model_is_damaged() ) {
			DFLS_Brain::reset( false );
			$fixed[] = __( 'The Brain’s memory had been damaged, so it was started afresh from what it knew on day one. The people it recognises were kept.', 'dadsfam-login-security' );
		}

		// ── Old lockout records and phantom "wrong passwords" ────────────
		++$checks;
		$tidied = $protection->tidy();
		$ghosts = (int) $wpdb->query( "DELETE FROM {$wpdb->prefix}dfls_log WHERE status = 'failed' AND ( username = '' OR username IS NULL )" ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- custom table, fixed statement.
		if ( $ghosts > 0 ) {
			/* translators: %s: number of records. */
			$fixed[] = sprintf( _n( 'Removed %s “wrong password” record with no username — nothing was guessed, so it never was one.', 'Removed %s “wrong password” records with no username — nothing was guessed, so they never were.', $ghosts, 'dadsfam-login-security' ), number_format_i18n( $ghosts ) );
		}
		if ( $tidied > 0 ) {
			/* translators: %s: number of records. */
			$fixed[] = sprintf( _n( 'Cleared %s expired lockout record.', 'Cleared %s expired lockout records.', $tidied, 'dadsfam-login-security' ), number_format_i18n( $tidied ) );
		}

		// ── Autopilot blocks that cover something you allowed ───────────
		++$checks;
		$lifted = DFLS_Autopilot::tidy();
		if ( $lifted > 0 ) {
			/* translators: %s: number of blocks. */
			$fixed[] = sprintf( _n( 'Lifted %s Autopilot block that covered an address on your allow list.', 'Lifted %s Autopilot blocks that covered addresses on your allow list.', $lifted, 'dadsfam-login-security' ), number_format_i18n( $lifted ) );
		}

		// ── Advice: things it must not change by itself ─────────────────
		++$checks;
		if ( DFLS_Protection::disabled() ) {
			$advice[] = __( 'The recovery line DFLS_DISABLE_LOCKOUTS is in wp-config.php, so nobody is being locked out. Remove it once you are back in.', 'dadsfam-login-security' );
		}
		$others = self::other_security_plugins();
		if ( $others ) {
			/* translators: %s: plugin names. */
			$advice[] = sprintf( __( '%s is also limiting sign-ins. Two plugins doing the same job can lock people out twice over — switch that feature off in one of them.', 'dadsfam-login-security' ), implode( ', ', $others ) );
		}
		if ( username_exists( 'admin' ) ) {
			$advice[] = __( 'There is an account called “admin” — the first username every bot tries. Create a new administrator with a different name, then delete “admin”.', 'dadsfam-login-security' );
		}
		if ( $live && '' === DFLS_Plugin::get_ip() ) {
			$advice[] = __( 'The plugin cannot work out visitors’ addresses on this server, so it cannot lock anyone out. Ask your host which header carries the visitor’s address.', 'dadsfam-login-security' );
		}

		self::remember( $fixed, $advice, $checks );
		return array(
			'fixed'   => $fixed,
			'advice'  => $advice,
			'checks'  => $checks,
			'healthy' => empty( $fixed ) && empty( $advice ),
		);
	}

	/**
	 * When every visitor arrives from a private address with the real one in
	 * X-Forwarded-For, that address is the host's own proxy. Returns the
	 * private range to trust, or ''.
	 *
	 * @return string
	 */
	private static function private_proxy() {
		$remote = isset( $_SERVER['REMOTE_ADDR'] ) ? DFLS_Plugin::clean_ip( sanitize_text_field( wp_unslash( $_SERVER['REMOTE_ADDR'] ) ) ) : '';
		$xff    = isset( $_SERVER['HTTP_X_FORWARDED_FOR'] ) ? sanitize_text_field( wp_unslash( $_SERVER['HTTP_X_FORWARDED_FOR'] ) ) : '';
		if ( '' === $remote || '' === $xff ) {
			return '';
		}
		if ( filter_var( $remote, FILTER_VALIDATE_IP, FILTER_FLAG_NO_PRIV_RANGE | FILTER_FLAG_NO_RES_RANGE ) ) {
			return ''; // A public address: a real visitor or a public proxy — never guess.
		}
		$client = DFLS_Plugin::clean_ip( trim( (string) strtok( $xff, ',' ) ) );
		if ( '' === $client || ! filter_var( $client, FILTER_VALIDATE_IP, FILTER_FLAG_NO_PRIV_RANGE | FILTER_FLAG_NO_RES_RANGE ) ) {
			return '';
		}
		foreach ( array( '10.0.0.0/8', '172.16.0.0/12', '192.168.0.0/16', '127.0.0.0/8', '::1/128', 'fc00::/7' ) as $range ) {
			if ( DFLS_Plugin::cidr_match( $remote, $range ) ) {
				return $range;
			}
		}
		return '';
	}

	/** Other plugins that also limit sign-ins. */
	public static function other_security_plugins() {
		if ( ! function_exists( 'is_plugin_active' ) ) {
			include_once ABSPATH . 'wp-admin/includes/plugin.php';
		}
		$known = array(
			'limit-login-attempts-reloaded/limit-login-attempts-reloaded.php' => 'Limit Login Attempts Reloaded',
			'loginizer/loginizer.php'                   => 'Loginizer',
			'wordfence/wordfence.php'                   => 'Wordfence',
			'better-wp-security/better-wp-security.php' => 'Solid Security',
			'all-in-one-wp-security-and-firewall/wp-security.php' => 'All-In-One Security',
			'wp-cerber/wp-cerber.php'                   => 'WP Cerber',
		);
		$found = array();
		foreach ( $known as $file => $name ) {
			if ( is_plugin_active( $file ) ) {
				$found[] = $name;
			}
		}
		return $found;
	}

	/**
	 * Record something fixed outside a normal run (e.g. during an update).
	 *
	 * @param string $what What was fixed.
	 */
	public static function note( $what ) {
		self::remember( array( $what ), array(), 0, false );
	}

	/**
	 * @param string[] $fixed  What was fixed.
	 * @param string[] $advice What needs a person.
	 * @param int      $checks How many checks ran.
	 * @param bool     $is_run A full run (updates "last checked").
	 */
	private static function remember( array $fixed, array $advice, $checks, $is_run = true ) {
		$rec = get_option( self::OPT, array() );
		$rec = is_array( $rec ) ? $rec : array();
		$log = isset( $rec['fixed'] ) && is_array( $rec['fixed'] ) ? $rec['fixed'] : array();
		foreach ( $fixed as $what ) {
			array_unshift(
				$log,
				array(
					't'    => time(),
					'what' => $what,
				)
			);
		}
		$rec['fixed'] = array_slice( $log, 0, self::MAX_KEPT );
		if ( $is_run ) {
			$rec['last']   = time();
			$rec['checks'] = (int) $checks;
			$rec['advice'] = array_values( $advice );
		}
		update_option( self::OPT, $rec, false );
	}

	/** What it has done lately, for the screens and remote control. */
	public static function summary() {
		$rec    = get_option( self::OPT, array() );
		$rec    = is_array( $rec ) ? $rec : array();
		$last   = isset( $rec['last'] ) ? (int) $rec['last'] : 0;
		$advice = isset( $rec['advice'] ) && is_array( $rec['advice'] ) ? $rec['advice'] : array();
		$recent = array();
		foreach ( (array) ( isset( $rec['fixed'] ) ? $rec['fixed'] : array() ) as $f ) {
			if ( isset( $f['t'] ) && (int) $f['t'] >= time() - WEEK_IN_SECONDS ) {
				$recent[] = $f;
			}
		}
		if ( 0 === $last ) {
			$sentence = __( 'It will check itself for the first time within the day.', 'dadsfam-login-security' );
		} elseif ( empty( $recent ) && empty( $advice ) ) {
			/* translators: %s: time since the last check. */
			$sentence = sprintf( __( 'Checked itself %s ago — everything healthy, nothing needed fixing.', 'dadsfam-login-security' ), human_time_diff( $last, time() ) );
		} else {
			$sentence = sprintf(
				/* translators: 1: number of fixes, 2: time since the last check. */
				_n( 'Fixed %1$s thing by itself this week. Last checked %2$s ago.', 'Fixed %1$s things by itself this week. Last checked %2$s ago.', count( $recent ), 'dadsfam-login-security' ),
				number_format_i18n( count( $recent ) ),
				human_time_diff( $last, time() )
			);
		}
		return array(
			'on'       => self::enabled(),
			'last'     => $last,
			'recent'   => $recent,
			'advice'   => $advice,
			'sentence' => $sentence,
		);
	}
}
