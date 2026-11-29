<?php
/**
 * Activation / deactivation / upgrade routines.
 *
 * @package DadsFam_Login_Security
 */

defined( 'ABSPATH' ) || exit;

/**
 * Install and upgrade.
 */
class DFLS_Install {

	const CRON_PRUNE = 'dfls_prune_logs';

	/**
	 * Default settings. Public so other code can reference the canonical list.
	 *
	 * @return array
	 */
	public static function defaults() {
		return array(
			// Brute-force.
			'max_retries'         => 5,
			'lockout_duration'    => 15,
			'max_lockouts'        => 3,
			'extended_duration'   => 1440,
			'retry_window'        => 60,

			// Login hardening.
			'generic_errors'      => 1,
			'honeypot'            => 1,
			'block_user_enum'     => 1,
			'disable_xmlrpc'      => 0,
			'disable_pingback'    => 1,

			// Notifications.
			'notify_admin'        => 1,
			'notify_new_login'    => 0,
			'watch_email'         => 1,
			'notify_email'        => '',

			// IP access control (newline separated, CIDR supported).
			'whitelist'           => '',
			'blacklist'           => '',

			// Logs.
			'log_retention_days'  => 30,

			// Bot usernames: if nobody on the site has one, one try = lockout.
			'block_bad_usernames' => 1,
			'bad_usernames'       => "admin\nadministrator\nroot\ntest\nuser\nwp\nwordpress\nsupport\ninfo\nwebmaster",

			// Where the real visitor IP comes from: none | cloudflare | forwarded.
			'proxy_mode'          => 'none',
			'trusted_proxies'     => '',

			// Which preset the numbers above were last set from (UI only).
			'preset'              => 'balanced',

			// The Brain (2.0). Each one only ever makes lockouts smarter for
			// real people, so they are on out of the box.
			'brain_enabled'       => 1,
			'trusted_browsers'    => 1,
			'brain_act'           => 1,
			'autopilot'           => 1,
			'rescue_email'        => 1,
			'self_repair'         => 1,

			// The Brain's weekly letter (2.2): an email, so off until asked for.
			'weekly_letter'       => 0,
		);
	}

	/** Runs on activation. */
	public static function activate() {
		self::create_tables();
		if ( false === get_option( 'dfls_settings', false ) ) {
			add_option( 'dfls_settings', self::defaults() );
		}
		self::schedule();
		update_option( 'dfls_version', DFLS_VERSION );
	}

	/** Runs on deactivation. Never drops data. */
	public static function deactivate() {
		wp_clear_scheduled_hook( self::CRON_PRUNE );
		wp_clear_scheduled_hook( 'dfls_autopilot_tick' );
		wp_clear_scheduled_hook( 'dfls_doctor_daily' );
	}

	/** Book the background jobs that are missing. */
	public static function schedule() {
		if ( ! wp_next_scheduled( self::CRON_PRUNE ) ) {
			wp_schedule_event( time() + HOUR_IN_SECONDS, 'daily', self::CRON_PRUNE );
		}
		if ( ! wp_next_scheduled( 'dfls_autopilot_tick' ) ) {
			wp_schedule_event( time() + ( 5 * MINUTE_IN_SECONDS ), 'hourly', 'dfls_autopilot_tick' );
		}
		if ( ! wp_next_scheduled( 'dfls_doctor_daily' ) ) {
			wp_schedule_event( time() + ( 15 * MINUTE_IN_SECONDS ), 'daily', 'dfls_doctor_daily' );
		}
	}

	/** Runs on every load; performs schema/option upgrades when the version changes. */
	public static function maybe_upgrade() {
		$installed = (string) get_option( 'dfls_version', '' );
		if ( DFLS_VERSION === $installed ) {
			return;
		}
		self::create_tables();

		// Backfill any newly added default settings without clobbering saved values.
		$saved = get_option( 'dfls_settings', array() );
		if ( is_array( $saved ) ) {
			update_option( 'dfls_settings', array_merge( self::defaults(), $saved ) );
			DFLS_Plugin::flush_settings();
		}
		self::schedule();
		update_option( 'dfls_version', DFLS_VERSION );

		if ( '' !== $installed && version_compare( $installed, '2.0.0', '<' ) ) {
			self::upgrade_to_2();
		}
		if ( '' !== $installed && version_compare( $installed, '3.2.0', '<' ) ) {
			self::upgrade_names();
		}
	}

	/**
	 * Version 3.2: in 3.1, "who you meant by a first name" was saved in the same
	 * place as the Brain's learned bot usernames. Each now has its own: name
	 * picks move to dfls_brain_meant, bot usernames stay where they were.
	 */
	private static function upgrade_names() {
		$all = get_option( 'dfls_brain_names', array() );
		if ( ! is_array( $all ) || ! $all ) {
			return;
		}
		$meant = get_option( 'dfls_brain_meant', array() );
		$meant = is_array( $meant ) ? $meant : array();
		$bots  = array();
		foreach ( $all as $name => $row ) {
			if ( ! is_array( $row ) ) {
				continue;
			}
			if ( isset( $row['u'] ) ) {
				$meant[ $name ] = array(
					'u' => (int) $row['u'],
					't' => isset( $row['t'] ) ? (int) $row['t'] : time(),
					'n' => isset( $row['n'] ) ? (int) $row['n'] : 0,
				);
			}
			if ( isset( $row['ips'] ) || ! empty( $row['learned'] ) ) {
				unset( $row['u'], $row['t'] );
				$bots[ $name ] = $row;
			}
		}
		update_option( 'dfls_brain_meant', array_slice( $meant, -100, null, true ), false );
		update_option( 'dfls_brain_names', $bots, false );
	}

	/**
	 * Version 2.0: clean up after the phantom-strike bug and teach the Brain
	 * what the existing log already knows.
	 *
	 * Before 2.0, opening the sign-in page was recorded as a wrong password
	 * with no username, and counted as a strike. Those records are removed,
	 * and anyone serving a lockout who has signed in successfully before is
	 * let back in: they are a real person, most likely caught by that bug.
	 */
	public static function upgrade_to_2() {
		global $wpdb;
		$ghosts = (int) $wpdb->query( "DELETE FROM {$wpdb->prefix}dfls_log WHERE status = 'failed' AND ( username = '' OR username IS NULL )" ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- custom table, one-off clean-up.

		$freed      = 0;
		$protection = DFLS_Plugin::instance()->protection;
		foreach ( $protection->active_lockouts() as $row ) {
			$known = (int) $wpdb->get_var( $wpdb->prepare( "SELECT COUNT(*) FROM {$wpdb->prefix}dfls_log WHERE ip = %s AND status = 'success'", $row->ip ) ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- custom table, one-off.
			if ( $known > 0 ) {
				$protection->clear( $row->ip );
				++$freed;
			}
		}

		list( $people, $sign_ins ) = DFLS_Brain::seed_from_log();

		if ( $ghosts > 0 ) {
			DFLS_Doctor::note(
				sprintf(
					/* translators: %s: number of records. */
					_n( 'Removed %s false “wrong password” record. Older versions counted simply opening the sign-in page as a failed sign-in; that is fixed.', 'Removed %s false “wrong password” records. Older versions counted simply opening the sign-in page as a failed sign-in; that is fixed.', $ghosts, 'dadsfam-login-security' ),
					number_format_i18n( $ghosts )
				)
			);
		}
		if ( $freed > 0 ) {
			DFLS_Doctor::note(
				sprintf(
					/* translators: %s: number of addresses. */
					_n( 'Let %s real person back in — they had signed in successfully before and were most likely locked out by that counting mistake.', 'Let %s real people back in — they had signed in successfully before and were most likely locked out by that counting mistake.', $freed, 'dadsfam-login-security' ),
					number_format_i18n( $freed )
				)
			);
		}
		if ( $people > 0 ) {
			DFLS_Doctor::note(
				sprintf(
					/* translators: 1: people, 2: sign-ins. */
					_n( 'The Brain read %2$s past sign-ins in your activity log, so it already recognises %1$s person and the networks they sign in from.', 'The Brain read %2$s past sign-ins in your activity log, so it already recognises %1$s people and the networks they sign in from.', $people, 'dadsfam-login-security' ),
					number_format_i18n( $people ),
					number_format_i18n( $sign_ins )
				)
			);
		}
	}

	/** Create / upgrade the database tables via dbDelta. */
	public static function create_tables() {
		global $wpdb;
		require_once ABSPATH . 'wp-admin/includes/upgrade.php';

		$charset  = $wpdb->get_charset_collate();
		$lockouts = $wpdb->prefix . 'dfls_lockouts';
		$log      = $wpdb->prefix . 'dfls_log';

		$sql_lockouts = "CREATE TABLE {$lockouts} (
			id BIGINT(20) UNSIGNED NOT NULL AUTO_INCREMENT,
			ip VARCHAR(45) NOT NULL DEFAULT '',
			retries INT(10) UNSIGNED NOT NULL DEFAULT 0,
			lockouts INT(10) UNSIGNED NOT NULL DEFAULT 0,
			retry_reset DATETIME DEFAULT NULL,
			locked_until DATETIME DEFAULT NULL,
			updated_at DATETIME NOT NULL DEFAULT '0000-00-00 00:00:00',
			PRIMARY KEY  (id),
			UNIQUE KEY ip (ip),
			KEY locked_until (locked_until)
		) {$charset};";

		$sql_log = "CREATE TABLE {$log} (
			id BIGINT(20) UNSIGNED NOT NULL AUTO_INCREMENT,
			log_time DATETIME NOT NULL DEFAULT '0000-00-00 00:00:00',
			ip VARCHAR(45) NOT NULL DEFAULT '',
			username VARCHAR(190) DEFAULT NULL,
			status VARCHAR(20) NOT NULL DEFAULT '',
			user_agent VARCHAR(255) DEFAULT NULL,
			source VARCHAR(16) NOT NULL DEFAULT '',
			score TINYINT(3) UNSIGNED DEFAULT NULL,
			signals VARCHAR(191) NOT NULL DEFAULT '',
			label CHAR(1) NOT NULL DEFAULT '',
			PRIMARY KEY  (id),
			KEY ip (ip),
			KEY status (status),
			KEY log_time (log_time),
			KEY status_time (status,log_time),
			KEY username (username)
		) {$charset};";

		dbDelta( $sql_lockouts );
		dbDelta( $sql_log );
	}
}
