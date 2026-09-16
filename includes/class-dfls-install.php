<?php
/**
 * Activation / deactivation / upgrade routines.
 *
 * @package DadsFam_Login_Security
 */

defined( 'ABSPATH' ) || exit;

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
			'max_retries'        => 5,    // failed attempts before a lockout.
			'lockout_duration'   => 15,   // minutes per lockout.
			'max_lockouts'       => 3,    // lockouts before the extended lockout kicks in.
			'extended_duration'  => 1440, // minutes (24h) for repeat offenders.
			'retry_window'       => 60,   // minutes after which failed-attempt count resets.

			// Login hardening.
			'generic_errors'     => 1,    // hide whether a username/email exists.
			'honeypot'           => 1,    // invisible bot trap on the login form.
			'block_user_enum'    => 1,    // block ?author=N and REST user scanning.
			'disable_xmlrpc'     => 0,    // fully disable XML-RPC.
			'disable_pingback'   => 1,    // disable XML-RPC pingback (amplification vector).

			// Notifications.
			'notify_admin'       => 1,
			'notify_new_login'   => 0,
			'notify_email'       => '',   // blank = site admin email.

			// IP access control (newline separated, CIDR supported).
			'whitelist'          => '',
			'blacklist'          => '',

			// Logs.
			'log_retention_days' => 30,

			// Bot usernames: usernames that only bots try. If nobody on the
			// site actually has that username, one attempt = instant lockout.
			'block_bad_usernames' => 1,
			'bad_usernames'       => "admin\nadministrator\nroot\ntest\nuser\nwp\nwordpress\nsupport\ninfo\nwebmaster",

			// Where the real visitor IP comes from.
			// none       = REMOTE_ADDR (un-spoofable; correct for most hosts).
			// cloudflare = trust CF-Connecting-IP, but ONLY when the request
			//              really came from a Cloudflare edge address.
			// forwarded  = trust X-Forwarded-For, but ONLY when REMOTE_ADDR is
			//              one of the proxies listed in trusted_proxies.
			'proxy_mode'          => 'none',
			'trusted_proxies'     => '',

			// Which preset the numbers above were last set from (UI only).
			'preset'              => 'balanced',
		);
	}

	/**
	 * Runs on activation.
	 */
	public static function activate() {
		self::create_tables();

		$existing = get_option( 'dfls_settings', false );
		if ( false === $existing ) {
			add_option( 'dfls_settings', self::defaults() );
		}

		if ( ! wp_next_scheduled( self::CRON_PRUNE ) ) {
			wp_schedule_event( time() + HOUR_IN_SECONDS, 'daily', self::CRON_PRUNE );
		}

		update_option( 'dfls_version', DFLS_VERSION );
	}

	/**
	 * Runs on deactivation. Never drops data.
	 */
	public static function deactivate() {
		wp_clear_scheduled_hook( self::CRON_PRUNE );
	}

	/**
	 * Runs on every load; performs schema/option upgrades when the version changes.
	 */
	public static function maybe_upgrade() {
		$installed = get_option( 'dfls_version', '' );
		if ( $installed === DFLS_VERSION ) {
			return;
		}

		self::create_tables();

		// Backfill any newly added default settings without clobbering saved values.
		$saved = get_option( 'dfls_settings', array() );
		if ( is_array( $saved ) ) {
			update_option( 'dfls_settings', array_merge( self::defaults(), $saved ) );
		}

		if ( ! wp_next_scheduled( self::CRON_PRUNE ) ) {
			wp_schedule_event( time() + HOUR_IN_SECONDS, 'daily', self::CRON_PRUNE );
		}

		update_option( 'dfls_version', DFLS_VERSION );
	}

	/**
	 * Create / upgrade the database tables via dbDelta.
	 */
	public static function create_tables() {
		global $wpdb;
		require_once ABSPATH . 'wp-admin/includes/upgrade.php';

		$charset = $wpdb->get_charset_collate();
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
			PRIMARY KEY  (id),
			KEY ip (ip),
			KEY status (status),
			KEY log_time (log_time),
			KEY status_time (status,log_time)
		) {$charset};";

		dbDelta( $sql_lockouts );
		dbDelta( $sql_log );
	}
}
