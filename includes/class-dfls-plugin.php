<?php
/**
 * Core singleton + shared helpers used across the plugin (and by the Pro add-on).
 *
 * @package DadsFam_Login_Security
 */

defined( 'ABSPATH' ) || exit;

class DFLS_Plugin {

	/** @var DFLS_Plugin */
	private static $instance = null;

	/** @var array|null cached settings */
	private static $settings = null;

	/** @var DFLS_Logger */
	public $logger;

	/** @var DFLS_Protection */
	public $protection;

	public static function instance() {
		if ( null === self::$instance ) {
			self::$instance = new self();
		}
		return self::$instance;
	}

	private function __construct() {
		$this->logger     = new DFLS_Logger();
		$this->protection = new DFLS_Protection( $this->logger );

		new DFLS_Hardening();
		new DFLS_Notifications();
		DFLS_Autopilot::init();
		DFLS_Doctor::init();
		DFLS_Rescue::init();
		DFLS_Abilities::init();
		DFLS_Assistant::init();
		DFLS_Watch::init();
		add_action( 'dfsas_logged', array( 'DFLS_Brain', 'note_spam_source' ), 10, 2 );

		if ( is_admin() ) {
			new DFLS_Admin();
			DFLS_Admin_Brain::init();
		}

		add_action( DFLS_Install::CRON_PRUNE, array( $this, 'daily' ) );
		add_filter( 'plugin_action_links_' . DFLS_BASENAME, array( $this, 'action_links' ) );
	}

	/** Once a day: tidy the log, let the Brain slowly forget, re-learn "normal". */
	public function daily() {
		$this->logger->prune();
		DFLS_Brain::decay();
		DFLS_Autopilot::daily();
		DFLS_Letter::maybe_send();
	}

	/* ──────────────────────────────────────────────────────────────────
		Settings
		────────────────────────────────────────────────────────────────── */

	/** Forget the cached settings (after they are written outside save()). */
	public static function flush_settings() {
		self::$settings = null;
	}

	/**
	 * Get the full, defaults-merged settings array.
	 */
	public static function settings() {
		if ( null === self::$settings ) {
			$saved = get_option( 'dfls_settings', array() );
			if ( ! is_array( $saved ) ) {
				$saved = array();
			}
			self::$settings = array_merge( DFLS_Install::defaults(), $saved );
		}
		return self::$settings;
	}

	/**
	 * Get a single setting.
	 *
	 * @param string $key
	 * @param mixed  $fallback
	 * @return mixed
	 */
	public static function get( $key, $fallback = null ) {
		$s = self::settings();
		return array_key_exists( $key, $s ) ? $s[ $key ] : $fallback;
	}

	/**
	 * Persist settings (merged with defaults) and bust the cache.
	 *
	 * @param array $new
	 */
	public static function save( array $new ) {
		$merged = array_merge( DFLS_Install::defaults(), $new );
		update_option( 'dfls_settings', $merged );
		self::$settings = $merged;
	}

	/* ──────────────────────────────────────────────────────────────────
		Client IP
		────────────────────────────────────────────────────────────────── */

	/**
	 * Resolve the visitor IP.
	 *
	 * Defaults to REMOTE_ADDR (un-spoofable). Sites behind Cloudflare or a
	 * trusted reverse proxy can switch modes in Settings; a forwarded header
	 * is only ever believed when the connecting address is a proxy we trust,
	 * otherwise an attacker could simply send a fake header and dodge every
	 * lockout (or lock out someone else).
	 *
	 * @return string
	 */
	public static function get_ip() {
		static $cached = null;
		if ( null !== $cached ) {
			return $cached;
		}

		$remote = isset( $_SERVER['REMOTE_ADDR'] ) ? self::clean_ip( wp_unslash( $_SERVER['REMOTE_ADDR'] ) ) : ''; // phpcs:ignore WordPress.Security.ValidatedSanitizedInput
		$ip     = $remote;
		$mode   = (string) self::get( 'proxy_mode', 'none' );

		if ( 'cloudflare' === $mode && '' !== $remote && self::ip_in_list( $remote, self::cloudflare_ranges() ) ) {
			$cf = isset( $_SERVER['HTTP_CF_CONNECTING_IP'] ) ? self::clean_ip( wp_unslash( $_SERVER['HTTP_CF_CONNECTING_IP'] ) ) : ''; // phpcs:ignore WordPress.Security.ValidatedSanitizedInput
			if ( '' !== $cf ) {
				$ip = $cf;
			}
		} elseif ( 'forwarded' === $mode && '' !== $remote ) {
			$trusted = (string) self::get( 'trusted_proxies', '' );
			if ( '' !== trim( $trusted ) && self::ip_in_list( $remote, $trusted ) ) {
				// Walk X-Forwarded-For from the right: the first address that
				// is NOT a trusted proxy is the real client.
				$xff  = isset( $_SERVER['HTTP_X_FORWARDED_FOR'] ) ? (string) wp_unslash( $_SERVER['HTTP_X_FORWARDED_FOR'] ) : ''; // phpcs:ignore WordPress.Security.ValidatedSanitizedInput
				$hops = array_reverse( array_map( 'trim', explode( ',', $xff ) ) );
				foreach ( $hops as $hop ) {
					$hop = self::clean_ip( $hop );
					if ( '' === $hop ) {
						continue;
					}
					if ( ! self::ip_in_list( $hop, $trusted ) ) {
						$ip = $hop;
						break;
					}
				}
			}
		}

		/**
		 * Filter the detected client IP. Useful behind unusual load balancers —
		 * but only trust headers you control, otherwise attackers can bypass
		 * lockouts.
		 *
		 * @param string $ip     Detected IP.
		 * @param string $remote Raw REMOTE_ADDR.
		 */
		$ip = apply_filters( 'dfls_client_ip', $ip, $remote );

		$cached = is_string( $ip ) ? self::clean_ip( $ip ) : '';
		return $cached;
	}

	/**
	 * Cloudflare's published edge ranges (https://www.cloudflare.com/ips/).
	 * Filterable so hosts can extend the list without waiting for an update.
	 *
	 * @return string newline-separated CIDRs
	 */
	public static function cloudflare_ranges() {
		$ranges = array(
			'173.245.48.0/20',
			'103.21.244.0/22',
			'103.22.200.0/22',
			'103.31.4.0/22',
			'141.101.64.0/18',
			'108.162.192.0/18',
			'190.93.240.0/20',
			'188.114.96.0/20',
			'197.234.240.0/22',
			'198.41.128.0/17',
			'162.158.0.0/15',
			'104.16.0.0/13',
			'104.24.0.0/14',
			'172.64.0.0/13',
			'131.0.72.0/22',
			'2400:cb00::/32',
			'2606:4700::/32',
			'2803:f800::/32',
			'2405:b500::/32',
			'2405:8100::/32',
			'2a06:98c0::/29',
			'2c0f:f248::/32',
		);
		/**
		 * Filter the Cloudflare IP ranges used to validate CF-Connecting-IP.
		 *
		 * @param string[] $ranges CIDR strings.
		 */
		$ranges = (array) apply_filters( 'dfls_cloudflare_ranges', $ranges );
		return implode( "\n", $ranges );
	}

	/**
	 * Is the site (apparently) behind Cloudflare right now? Used by the
	 * dashboard to suggest switching the proxy mode.
	 */
	public static function looks_like_cloudflare() {
		if ( empty( $_SERVER['HTTP_CF_CONNECTING_IP'] ) && empty( $_SERVER['HTTP_CF_RAY'] ) ) {
			return false;
		}
		$remote = isset( $_SERVER['REMOTE_ADDR'] ) ? self::clean_ip( wp_unslash( $_SERVER['REMOTE_ADDR'] ) ) : ''; // phpcs:ignore WordPress.Security.ValidatedSanitizedInput
		return '' !== $remote && self::ip_in_list( $remote, self::cloudflare_ranges() );
	}

	/**
	 * Normalise / validate an IP string. Returns '' if invalid.
	 *
	 * @param string $ip
	 * @return string
	 */
	public static function clean_ip( $ip ) {
		$ip = trim( (string) $ip );
		// If a header contained a comma list, take the first entry.
		if ( false !== strpos( $ip, ',' ) ) {
			$parts = explode( ',', $ip );
			$ip    = trim( $parts[0] );
		}
		// Strip an IPv4 port if present (1.2.3.4:5678).
		if ( false !== strpos( $ip, '.' ) && false !== strpos( $ip, ':' ) ) {
			$ip = explode( ':', $ip )[0];
		}
		return filter_var( $ip, FILTER_VALIDATE_IP ) ? $ip : '';
	}

	/* ──────────────────────────────────────────────────────────────────
		IP list matching (single IP, wildcard, or CIDR — IPv4 + IPv6)
		────────────────────────────────────────────────────────────────── */

	/**
	 * Does $ip match any entry in a newline-separated list?
	 *
	 * @param string $ip
	 * @param string $list_text
	 * @return bool
	 */
	public static function ip_in_list( $ip, $list_text ) {
		if ( '' === $ip || '' === trim( (string) $list_text ) ) {
			return false;
		}
		$entries = preg_split( '/[\r\n]+/', $list_text );
		foreach ( $entries as $entry ) {
			$entry = trim( $entry );
			if ( '' === $entry ) {
				continue;
			}
			if ( self::ip_matches( $ip, $entry ) ) {
				return true;
			}
		}
		return false;
	}

	/**
	 * Match an IP against a single rule (exact, wildcard 1.2.3.*, or CIDR 1.2.3.0/24).
	 *
	 * @param string $ip
	 * @param string $rule
	 * @return bool
	 */
	public static function ip_matches( $ip, $rule ) {
		// CIDR.
		if ( false !== strpos( $rule, '/' ) ) {
			return self::cidr_match( $ip, $rule );
		}
		// Wildcard (IPv4 only).
		if ( false !== strpos( $rule, '*' ) ) {
			$pattern = '/^' . str_replace( array( '.', '*' ), array( '\.', '[0-9]{1,3}' ), $rule ) . '$/';
			return (bool) preg_match( $pattern, $ip );
		}
		// Exact.
		return ( 0 === strcasecmp( $ip, $rule ) );
	}

	/**
	 * The key a lockout is kept under. IPv4: the address. IPv6: its /64 block,
	 * because every IPv6 connection owns billions of addresses and could
	 * otherwise hop to a fresh one after every lockout.
	 *
	 * @param string $ip Address (or an existing key, returned unchanged).
	 * @return string
	 */
	public static function lock_key( $ip ) {
		$ip = (string) $ip;
		if ( false === strpos( $ip, ':' ) || false !== strpos( $ip, '/' ) || ! filter_var( $ip, FILTER_VALIDATE_IP, FILTER_FLAG_IPV6 ) ) {
			return $ip;
		}
		$bin = inet_pton( $ip );
		if ( false === $bin || 16 !== strlen( $bin ) || 0 === strpos( $bin, str_repeat( chr( 0 ), 10 ) . chr( 255 ) . chr( 255 ) ) ) {
			return $ip; // IPv4 written the IPv6 way: keep it as it is.
		}
		return inet_ntop( substr( $bin, 0, 8 ) . str_repeat( chr( 0 ), 8 ) ) . '/64';
	}

	/**
	 * CIDR match for IPv4 and IPv6 using inet_pton.
	 *
	 * @param string $ip
	 * @param string $cidr
	 * @return bool
	 */
	public static function cidr_match( $ip, $cidr ) {
		list( $subnet, $mask ) = array_pad( explode( '/', $cidr, 2 ), 2, null );
		$mask                  = (int) $mask;

		if ( ! filter_var( $ip, FILTER_VALIDATE_IP ) || ! filter_var( trim( (string) $subnet ), FILTER_VALIDATE_IP ) ) {
			return false;
		}
		$ip_bin     = inet_pton( $ip );
		$subnet_bin = inet_pton( trim( $subnet ) );
		if ( false === $ip_bin || false === $subnet_bin ) {
			return false;
		}
		// Address families (lengths) must match.
		if ( strlen( $ip_bin ) !== strlen( $subnet_bin ) ) {
			return false;
		}

		$max_bits = strlen( $ip_bin ) * 8;
		if ( $mask < 0 || $mask > $max_bits ) {
			return false;
		}

		$bytes = intdiv( $mask, 8 );
		$rem   = $mask % 8;

		if ( $bytes > 0 && strncmp( $ip_bin, $subnet_bin, $bytes ) !== 0 ) {
			return false;
		}
		if ( 0 === $rem ) {
			return true;
		}

		$mask_byte = ~( ( 1 << ( 8 - $rem ) ) - 1 ) & 0xFF;
		return ( ( ord( $ip_bin[ $bytes ] ) & $mask_byte ) === ( ord( $subnet_bin[ $bytes ] ) & $mask_byte ) );
	}

	/**
	 * Protection-level presets. Plain choices for people who don't want to
	 * think about five numbers.
	 *
	 * @return array slug => array( label, blurb, values )
	 */
	public static function presets() {
		return array(
			'relaxed'  => array(
				'label'  => __( 'Relaxed', 'dadsfam-login-security' ),
				'blurb'  => __( 'For sites where people often mistype. Bots still get shut out, just a little later.', 'dadsfam-login-security' ),
				'values' => array(
					'max_retries'       => 8,
					'lockout_duration'  => 10,
					'max_lockouts'      => 4,
					'extended_duration' => 720,
					'retry_window'      => 30,
				),
			),
			'balanced' => array(
				'label'  => __( 'Balanced', 'dadsfam-login-security' ),
				'blurb'  => __( 'Recommended. Five wrong tries, a 15-minute time-out, and a 24-hour ban for repeat offenders.', 'dadsfam-login-security' ),
				'values' => array(
					'max_retries'       => 5,
					'lockout_duration'  => 15,
					'max_lockouts'      => 3,
					'extended_duration' => 1440,
					'retry_window'      => 60,
				),
			),
			'strict'   => array(
				'label'  => __( 'Strict', 'dadsfam-login-security' ),
				'blurb'  => __( 'For sites under regular attack. Three wrong tries and a long time-out. Put your own IP on the allow list first.', 'dadsfam-login-security' ),
				'values' => array(
					'max_retries'       => 3,
					'lockout_duration'  => 60,
					'max_lockouts'      => 2,
					'extended_duration' => 4320,
					'retry_window'      => 240,
				),
			),
		);
	}

	/**
	 * Which preset the current numbers match ('custom' when none).
	 */
	public static function current_preset() {
		$s = self::settings();
		foreach ( self::presets() as $slug => $p ) {
			$match = true;
			foreach ( $p['values'] as $k => $v ) {
				if ( (int) $s[ $k ] !== (int) $v ) {
					$match = false;
					break;
				}
			}
			if ( $match ) {
				return $slug;
			}
		}
		return 'custom';
	}

	public static function is_whitelisted( $ip ) {
		return self::ip_in_list( $ip, (string) self::get( 'whitelist', '' ) );
	}

	public static function is_blacklisted( $ip ) {
		return self::ip_in_list( $ip, (string) self::get( 'blacklist', '' ) );
	}

	/* ──────────────────────────────────────────────────────────────────
		Misc
		────────────────────────────────────────────────────────────────── */

	public static function user_agent() {
		$ua = isset( $_SERVER['HTTP_USER_AGENT'] ) ? sanitize_text_field( wp_unslash( $_SERVER['HTTP_USER_AGENT'] ) ) : '';
		return mb_substr( sanitize_text_field( $ua ), 0, 255 );
	}

	public function action_links( $links ) {
		$settings = '<a href="' . esc_url( admin_url( 'admin.php?page=dfls-settings' ) ) . '">' . esc_html__( 'Settings', 'dadsfam-login-security' ) . '</a>';
		array_unshift( $links, $settings );

		if ( ! self::pro_active() ) {
			$links[] = '<a href="' . esc_url( 'https://plugins.dadsfam.co.za/dadsfam-login-security-free-and-pro/' ) . '" style="color:#b45309;font-weight:600;" target="_blank" rel="noopener">' . esc_html__( 'Go Pro', 'dadsfam-login-security' ) . '</a>';
		}
		return $links;
	}

	/**
	 * Whether the Pro add-on is loaded.
	 */
	public static function pro_active() {
		return defined( 'DFLSP_VERSION' );
	}

	/**
	 * Whether a newer wording reads in the language on screen: it has been translated, or the
	 * older wording has not (so this is English). Otherwise the translated older wording stays,
	 * so fixing the English never flips a translated sentence back into English.
	 *
	 * @param string $fresh Newer wording, already through __().
	 * @param string $older Older wording, already through __().
	 * @param string $mark  English words found in both wordings.
	 * @return bool
	 */
	public static function reads( $fresh, $older, $mark ) {
		return false === strpos( $fresh, $mark ) || false !== strpos( $older, $mark );
	}

	/**
	 * The singular wording for a count of exactly one - where it reads in the language on screen.
	 *
	 * @param int    $n    The count.
	 * @param string $one  Singular wording, already through __().
	 * @param string $many Plural wording, already through __().
	 * @param string $mark English words found in both wordings.
	 * @return string
	 */
	public static function one_or_many( $n, $one, $many, $mark ) {
		return ( 1 === (int) $n && self::reads( $one, $many, $mark ) ) ? $one : $many;
	}

	/**
	 * A count with its word, singular or plural: "1 address", "5 addresses".
	 *
	 * @param int    $n    The count.
	 * @param string $what What is counted.
	 * @return string
	 */
	public static function count_of( $n, $what ) {
		$n   = (int) $n;
		$num = number_format_i18n( $n );
		switch ( $what ) {
			case 'address':
				/* translators: %s: number of addresses. */
				return sprintf( _n( '%s address', '%s addresses', $n, 'dadsfam-login-security' ), $num );
			case 'network':
				/* translators: %s: number of networks. */
				return sprintf( _n( '%s network', '%s networks', $n, 'dadsfam-login-security' ), $num );
			case 'time':
				/* translators: %s: how many times. */
				return sprintf( _n( '%s time', '%s times', $n, 'dadsfam-login-security' ), $num );
			case 'browser':
				/* translators: %s: number of recognised browsers. */
				return sprintf( _n( '%s recognised browser', '%s recognised browsers', $n, 'dadsfam-login-security' ), $num );
			case 'signin':
				/* translators: %s: number of sign-ins. */
				return sprintf( _n( '%s sign-in', '%s sign-ins', $n, 'dadsfam-login-security' ), $num );
			case 'real_signin':
				/* translators: %s: number of real (human) sign-ins. */
				return sprintf( _n( '%s real sign-in', '%s real sign-ins', $n, 'dadsfam-login-security' ), $num );
			case 'attack':
				/* translators: %s: number of attacks. */
				return sprintf( _n( '%s attack', '%s attacks', $n, 'dadsfam-login-security' ), $num );
			case 'try':
				/* translators: %s: number of tries. */
				return sprintf( _n( '%s try', '%s tries', $n, 'dadsfam-login-security' ), $num );
			case 'wrong':
				/* translators: %s: number of wrong passwords. */
				return sprintf( _n( '%s wrong password', '%s wrong passwords', $n, 'dadsfam-login-security' ), $num );
			case 'lockout':
				/* translators: %s: number of lockouts. */
				return sprintf( _n( '%s lockout', '%s lockouts', $n, 'dadsfam-login-security' ), $num );
			case 'minute':
				/* translators: %s: number of minutes. */
				return sprintf( _n( '%s minute', '%s minutes', $n, 'dadsfam-login-security' ), $num );
			case 'person':
				/* translators: %s: number of people. */
				return sprintf( _n( '%s person', '%s people', $n, 'dadsfam-login-security' ), $num );
		}
		return $num;
	}
}
