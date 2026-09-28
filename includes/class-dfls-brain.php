<?php
/**
 * The Brain — learns, on this site and nowhere else, what a real person
 * signing in looks like and what a bot looks like, and acts on it.
 *
 * It learns only from facts, never from its own guesses:
 *   - a correct password is a real person;
 *   - a username that does not exist, a filled-in bot trap and the bot-only
 *     usernames are attacks.
 * A wrong password on a real account is the one thing that cannot be known
 * for sure, and that is exactly what it is asked to judge.
 *
 * It looks at the request itself (did it come from a real browser that opened
 * the sign-in page, does it carry a language setting, how fast do the tries
 * come, how many usernames has this address tried) and at what it has learned
 * about this site's own people: the browsers they sign in with (a signed
 * cookie handed out at sign-in) and the networks they use (kept only as
 * one-way fingerprints, never as addresses).
 *
 * Rules no amount of learning can change:
 *   - a browser that has signed in to an account before is never locked out
 *     of that account because of its address, and its typos do not count
 *     against the address (after a generous number of misses it is treated
 *     normally again, in case the laptop was stolen);
 *   - it only acts on its own when it is almost certain AND at least two hard
 *     bot signals are present, so learned opinions alone are never enough;
 *   - the allow list always wins;
 *   - nothing is ever sent off the site.
 *
 * @package DadsFam_Login_Security
 */

defined( 'ABSPATH' ) || exit;

/**
 * Learns from sign-ins and judges failed ones.
 */
class DFLS_Brain {

	const OPT_MODEL  = 'dfls_brain_model';
	const OPT_NETS   = 'dfls_brain_nets';
	const OPT_STATS  = 'dfls_brain_stats';
	const OPT_SEEDED = 'dfls_brain_seeded';
	const META       = 'dfls_profile';
	const COOKIE     = 'dfls_tb';

	/** Pretend documents behind the built-in knowledge, per class. */
	const PSEUDO_DOCS = 20;

	const MAX_TOKENS    = 600;
	const MAX_NETS      = 4000;
	const MAX_DEVICES   = 12;
	const MAX_USER_NETS = 24;
	const COOKIE_DAYS   = 180;

	/** Percent at or above which an attempt is "almost certainly a bot". */
	const SURE = 97;

	/** Percent at or above which an attempt is "probably a bot". */
	const LIKELY = 85;

	/** Wrong passwords a recognised browser may make before normal rules apply. */
	const DEVICE_SLIP = 8;

	/** Things a real browser in a real person's hands does not do. */
	const HARD = array( 'ua_empty', 'ua_script', 'ua_headless', 'no_cookie', 'no_test_cookie', 'no_lang', 'http10', 'sprayer' );

	/** Circumstantial bot signals. */
	const MEDIUM = array( 'xmlrpc', 'fast', 'no_ref', 'ref_away', 'ua_ancient', 'ua_wp', 'swarm', 'repeat_offender', 'captcha_low' );

	/** Signs of a real person that a bot cannot fake. */
	const PERSON = array( 'known_browser', 'seen_browser', 'known_net', 'known_wide', 'captcha_ok' );

	/** @var array|null Model cache for the request. */
	private static $model = null;

	/** @var int|null User the trusted-browser cookie belongs to (0 = none). */
	private static $cookie_uid = null;

	/** @var array Signals already worked out in this request. */
	private static $memo = array();

	/** @var array What was learned about the sign-in that just succeeded. */
	private static $last = array();

	/* ──────────────────────────────────────────────────────────────────
		Switches
		────────────────────────────────────────────────────────────────── */

	/** Is the Brain switched on? */
	public static function enabled() {
		return (bool) DFLS_Plugin::get( 'brain_enabled', 1 );
	}

	/** May it lock obvious bots out sooner? */
	public static function acting() {
		return self::enabled() && (bool) DFLS_Plugin::get( 'brain_act', 1 );
	}

	/** Are recognised browsers protected from address lockouts? */
	public static function trusted_browsers_on() {
		return self::enabled() && (bool) DFLS_Plugin::get( 'trusted_browsers', 1 );
	}

	/* ──────────────────────────────────────────────────────────────────
		What it already knows on day one
		────────────────────────────────────────────────────────────────── */

	/**
	 * Built-in knowledge as pretend counts: array( person, bot ) out of
	 * PSEUDO_DOCS of each. Real experience on the site outweighs it quickly.
	 *
	 * @return array token => array( float, float )
	 */
	public static function priors() {
		return array(
			'ua_empty'        => array( 0.2, 10 ),
			'ua_script'       => array( 0.2, 12 ),
			'ua_headless'     => array( 0.3, 8 ),
			'ua_ancient'      => array( 1, 5 ),
			'ua_wp'           => array( 1, 4 ),
			'no_cookie'       => array( 0.4, 9 ),
			'no_test_cookie'  => array( 1, 8 ),
			'no_lang'         => array( 1, 7 ),
			'no_ref'          => array( 2, 5 ),
			'ref_away'        => array( 1, 3 ),
			'http10'          => array( 0.3, 5 ),
			'fast'            => array( 0.5, 6 ),
			'sprayer'         => array( 0.3, 9 ),
			'swarm'           => array( 1, 6 ),
			'xmlrpc'          => array( 1, 6 ),
			'repeat_offender' => array( 0.5, 8 ),
			'new_net'         => array( 1, 2 ),
			'captcha_low'     => array( 1, 5 ),
			'known_browser'   => array( 25, 0.2 ),
			'seen_browser'    => array( 6, 1 ),
			'known_net'       => array( 8, 1 ),
			'known_wide'      => array( 4, 1 ),
			'form'            => array( 3, 2 ),
			'woo'             => array( 4, 1 ),
			'email_login'     => array( 3, 1 ),
			'captcha_ok'      => array( 5, 1 ),
		);
	}

	/**
	 * Which family a signal belongs to. Each family has its own ceiling, so
	 * no amount of learning can turn a soft hint into a verdict.
	 *
	 * @param string $token Signal.
	 * @return string hard|medium|person|soft
	 */
	public static function group( $token ) {
		if ( in_array( $token, self::HARD, true ) ) {
			return 'hard';
		}
		if ( in_array( $token, self::MEDIUM, true ) ) {
			return 'medium';
		}
		if ( in_array( $token, self::PERSON, true ) ) {
			return 'person';
		}
		return 'soft';
	}

	/**
	 * A plain-English description of a signal.
	 *
	 * @param string $token Signal.
	 * @return string
	 */
	public static function describe( $token ) {
		$map = array(
			'ua_empty'        => __( 'no browser name at all', 'dadsfam-login-security' ),
			'ua_script'       => __( 'a script or hacking tool, not a web browser', 'dadsfam-login-security' ),
			'ua_headless'     => __( 'an invisible robot browser', 'dadsfam-login-security' ),
			'ua_ancient'      => __( 'a browser version years out of date', 'dadsfam-login-security' ),
			'ua_wp'           => __( 'another web server, not a person', 'dadsfam-login-security' ),
			'no_cookie'       => __( 'no cookies at all', 'dadsfam-login-security' ),
			'no_test_cookie'  => __( 'posted straight at the sign-in form without opening it', 'dadsfam-login-security' ),
			'no_lang'         => __( 'no language setting (every real browser sends one)', 'dadsfam-login-security' ),
			'no_ref'          => __( 'did not come from your sign-in page', 'dadsfam-login-security' ),
			'ref_away'        => __( 'came from another website', 'dadsfam-login-security' ),
			'http10'          => __( 'an old-fashioned connection only tools still use', 'dadsfam-login-security' ),
			'fast'            => __( 'tries seconds apart, faster than anyone types', 'dadsfam-login-security' ),
			'sprayer'         => __( 'one address trying many different usernames', 'dadsfam-login-security' ),
			'swarm'           => __( 'the same username tried from many addresses at once', 'dadsfam-login-security' ),
			'xmlrpc'          => __( 'used the old XML-RPC back door', 'dadsfam-login-security' ),
			'repeat_offender' => __( 'this address was locked out or blocked this week', 'dadsfam-login-security' ),
			'new_net'         => __( 'a network none of your people use', 'dadsfam-login-security' ),
			'captcha_low'     => __( 'the human check thought it looked robotic', 'dadsfam-login-security' ),
			'known_browser'   => __( 'a browser that has signed in to this account before', 'dadsfam-login-security' ),
			'seen_browser'    => __( 'a browser that has signed in here before', 'dadsfam-login-security' ),
			'known_net'       => __( 'a network your real people sign in from', 'dadsfam-login-security' ),
			'known_wide'      => __( 'the same provider your real people use', 'dadsfam-login-security' ),
			'form'            => __( 'used the normal sign-in page', 'dadsfam-login-security' ),
			'woo'             => __( 'used the shop account page', 'dadsfam-login-security' ),
			'email_login'     => __( 'signed in with an email address', 'dadsfam-login-security' ),
			'captcha_ok'      => __( 'passed the human check', 'dadsfam-login-security' ),
			'rest'            => __( 'came in through the website API', 'dadsfam-login-security' ),
			'other'           => __( 'used a custom sign-in form', 'dadsfam-login-security' ),
		);
		if ( isset( $map[ $token ] ) ) {
			return $map[ $token ];
		}
		if ( 0 === strpos( $token, 'ua:' ) ) {
			/* translators: %s: browser and system, e.g. "Chrome on Windows". */
			return sprintf( __( 'the browser (%s)', 'dadsfam-login-security' ), self::family_label( substr( $token, 3 ) ) );
		}
		if ( 0 === strpos( $token, 'cc:' ) ) {
			/* translators: %s: two-letter country code. */
			return sprintf( __( 'the country (%s)', 'dadsfam-login-security' ), strtoupper( substr( $token, 3 ) ) );
		}
		if ( preg_match( '/^h[0-7]$/', $token ) ) {
			return __( 'the time of day', 'dadsfam-login-security' );
		}
		return $token;
	}

	/* ──────────────────────────────────────────────────────────────────
		The model
		────────────────────────────────────────────────────────────────── */

	/** @return array */
	private static function blank_model() {
		return array(
			'v'       => 1,
			'docs'    => array(
				'h' => 0.0,
				'a' => 0.0,
			),
			't'       => array(),
			'updated' => 0,
		);
	}

	/**
	 * The learned model (without the built-in knowledge).
	 *
	 * @return array
	 */
	public static function model() {
		if ( null !== self::$model ) {
			return self::$model;
		}
		$m = get_option( self::OPT_MODEL, array() );
		if ( ! is_array( $m ) || ! isset( $m['docs'], $m['t'] ) || ! is_array( $m['docs'] ) || ! is_array( $m['t'] ) ) {
			$m = self::blank_model();
		}
		$m['docs']   = wp_parse_args(
			$m['docs'],
			array(
				'h' => 0.0,
				'a' => 0.0,
			)
		);
		self::$model = $m;
		return $m;
	}

	/** Has the stored model been damaged (so it can no longer be read)? */
	public static function model_is_damaged() {
		$m = get_option( self::OPT_MODEL, null );
		return null !== $m && ( ! is_array( $m ) || ! isset( $m['docs'], $m['t'] ) || ! is_array( $m['t'] ) );
	}

	/**
	 * @param array $m Model.
	 */
	private static function save_model( array $m ) {
		$m['updated'] = time();
		self::$model  = $m;
		update_option( self::OPT_MODEL, $m, false );
	}

	/**
	 * Learn from one attempt whose truth is known.
	 *
	 * @param string[] $tokens Signals.
	 * @param string   $cls    'h' (a real person) or 'a' (an attack).
	 * @param bool     $save   Write to the database now.
	 */
	public static function learn( array $tokens, $cls, $save = true ) {
		$cls = ( 'h' === $cls ) ? 'h' : 'a';
		$i   = ( 'h' === $cls ) ? 0 : 1;
		$m   = self::model();

		$m['docs'][ $cls ] = (float) $m['docs'][ $cls ] + 1;
		foreach ( array_unique( array_filter( array_map( 'strval', $tokens ) ) ) as $t ) {
			$t = substr( $t, 0, 40 );
			if ( ! isset( $m['t'][ $t ] ) || ! is_array( $m['t'][ $t ] ) ) {
				$m['t'][ $t ] = array( 0.0, 0.0 );
			}
			$m['t'][ $t ][ $i ] = min( 50000.0, (float) $m['t'][ $t ][ $i ] + 1 );
		}
		if ( count( $m['t'] ) > self::MAX_TOKENS ) {
			uasort(
				$m['t'],
				function ( $x, $y ) {
					return ( $y[0] + $y[1] ) <=> ( $x[0] + $x[1] );
				}
			);
			$m['t'] = array_slice( $m['t'], 0, self::MAX_TOKENS - 100, true );
		}
		if ( $save ) {
			self::save_model( $m );
		} else {
			self::$model = $m;
		}
	}

	/** Write any learning held back by learn( ..., false ). */
	public static function flush() {
		if ( null !== self::$model ) {
			self::save_model( self::$model );
		}
	}

	/**
	 * Slowly forget, so old habits give way to new ones (half-life about
	 * six weeks). Runs once a day.
	 */
	public static function decay() {
		$m = self::model();
		foreach ( array( 'h', 'a' ) as $c ) {
			$m['docs'][ $c ] = round( (float) $m['docs'][ $c ] * 0.985, 3 );
		}
		foreach ( $m['t'] as $t => $c ) {
			$h = round( (float) $c[0] * 0.985, 3 );
			$a = round( (float) $c[1] * 0.985, 3 );
			if ( $h + $a < 0.3 ) {
				unset( $m['t'][ $t ] );
			} else {
				$m['t'][ $t ] = array( $h, $a );
			}
		}
		self::save_model( $m );
	}

	/**
	 * How strongly one signal points to a bot (positive) or a person
	 * (negative), capped by family.
	 *
	 * @param string $t  Signal.
	 * @param array  $m  Model.
	 * @param array  $pr Priors.
	 * @param float  $hd Person documents.
	 * @param float  $ad Bot documents.
	 * @return float
	 */
	private static function weight( $t, $m, $pr, $hd, $ad ) {
		$base = isset( $pr[ $t ] ) ? $pr[ $t ] : array( 1.0, 1.0 );
		$lrn  = isset( $m['t'][ $t ] ) && is_array( $m['t'][ $t ] ) ? $m['t'][ $t ] : array( 0.0, 0.0 );
		$h    = (float) $base[0] + (float) $lrn[0];
		$a    = (float) $base[1] + (float) $lrn[1];
		$w    = log( ( ( $a + 0.5 ) / ( $ad + 1 ) ) / ( ( $h + 0.5 ) / ( $hd + 1 ) ) );
		switch ( self::group( $t ) ) {
			case 'hard':
				return max( -4.0, min( 4.0, $w ) );
			case 'medium':
				return max( -2.0, min( 2.0, $w ) );
			case 'person':
				return max( -4.0, min( 1.0, $w ) );
		}
		return max( -1.0, min( 1.0, $w ) );
	}

	/**
	 * How sure it is that these signals belong to a bot.
	 *
	 * @param string[] $tokens Signals.
	 * @return array array( 'p' => 0-100, 'parts' => token => weight )
	 */
	public static function score( array $tokens ) {
		$m      = self::model();
		$pr     = self::priors();
		$hd     = self::PSEUDO_DOCS + (float) $m['docs']['h'];
		$ad     = self::PSEUDO_DOCS + (float) $m['docs']['a'];
		$sum    = 0.0;
		$medium = 0.0;
		$soft   = 0.0;
		$parts  = array();
		foreach ( array_unique( $tokens ) as $t ) {
			$w           = self::weight( $t, $m, $pr, $hd, $ad );
			$parts[ $t ] = $w;
			$g           = self::group( $t );
			if ( 'medium' === $g ) {
				$medium += $w;
			} elseif ( 'soft' === $g ) {
				$soft += $w;
			} else {
				$sum += $w;
			}
		}
		$sum += min( 2.5, $medium ) + max( -1.5, min( 1.5, $soft ) );
		$sum  = max( -12.0, min( 12.0, $sum ) );
		arsort( $parts );
		return array(
			'p'     => (int) round( 100 / ( 1 + exp( -$sum ) ) ),
			'parts' => $parts,
		);
	}

	/* ──────────────────────────────────────────────────────────────────
		Reading an attempt
		────────────────────────────────────────────────────────────────── */

	/** Which door the attempt came through. */
	public static function channel() {
		if ( defined( 'XMLRPC_REQUEST' ) && XMLRPC_REQUEST ) {
			return 'xmlrpc';
		}
		if ( defined( 'REST_REQUEST' ) && REST_REQUEST ) {
			return 'rest';
		}
		if ( isset( $_POST['woocommerce-login-nonce'] ) ) { // phpcs:ignore WordPress.Security.NonceVerification.Missing -- only noting which form was used; nothing is acted on.
			return 'woo';
		}
		if ( isset( $GLOBALS['pagenow'] ) && 'wp-login.php' === $GLOBALS['pagenow'] ) {
			return 'form';
		}
		return 'other';
	}

	/**
	 * Signals from the browser name.
	 *
	 * @param string $ua User agent.
	 * @return string[]
	 */
	public static function ua_tokens( $ua ) {
		$ua  = (string) $ua;
		$out = array();
		if ( '' === trim( $ua ) ) {
			return array( 'ua_empty' );
		}
		if ( preg_match( '/HeadlessChrome|PhantomJS|Puppeteer|Playwright|Selenium|webdriver/i', $ua ) ) {
			$out[] = 'ua_headless';
		} elseif ( preg_match( '#\b(curl|wget|python|go-http-client|java/|okhttp|libwww|perl|ruby|guzzle|axios|node-fetch|httpclient|scrapy|aiohttp|masscan|nmap|nikto|sqlmap|wpscan|hydra|zgrab|httpx|fasthttp|mechanize|postman|insomnia)#i', $ua ) ) {
			$out[] = 'ua_script';
		} elseif ( preg_match( '#^WordPress/#i', $ua ) ) {
			$out[] = 'ua_wp';
		}
		if ( self::ua_is_ancient( $ua ) ) {
			$out[] = 'ua_ancient';
		}
		$out[] = 'ua:' . self::ua_family( $ua );
		return $out;
	}

	/**
	 * @param string $ua User agent.
	 * @return bool
	 */
	private static function ua_is_ancient( $ua ) {
		if ( preg_match( '/MSIE |Trident\//', $ua ) || preg_match( '/Windows NT (5\.\d|6\.0)/', $ua ) ) {
			return true;
		}
		if ( preg_match( '#Chrome/(\d+)\.#', $ua, $m ) && (int) $m[1] < 100 ) {
			return true;
		}
		return (bool) ( preg_match( '#Firefox/(\d+)\.#', $ua, $m ) && (int) $m[1] < 100 );
	}

	/**
	 * "chrome-windows" style family, stable across browser updates.
	 *
	 * @param string $ua User agent.
	 * @return string
	 */
	public static function ua_family( $ua ) {
		$b = 'other';
		foreach ( array(
			'edg/'           => 'edge',
			'opr/'           => 'opera',
			'samsungbrowser' => 'samsung',
			'firefox/'       => 'firefox',
			'fxios'          => 'firefox',
			'crios'          => 'chrome',
			'chrome/'        => 'chrome',
			'safari/'        => 'safari',
		) as $needle => $name ) {
			if ( false !== stripos( $ua, $needle ) ) {
				$b = $name;
				break;
			}
		}
		$o = 'other';
		foreach ( array(
			'iphone'  => 'ios',
			'ipad'    => 'ios',
			'android' => 'android',
			'windows' => 'windows',
			'mac os'  => 'mac',
			'cros'    => 'chromeos',
			'linux'   => 'linux',
		) as $needle => $name ) {
			if ( false !== stripos( $ua, $needle ) ) {
				$o = $name;
				break;
			}
		}
		return $b . '-' . $o;
	}

	/**
	 * "Chrome on Windows".
	 *
	 * @param string $family ua_family() value.
	 * @return string
	 */
	public static function family_label( $family ) {
		$parts    = explode( '-', (string) $family, 2 );
		$browsers = array(
			'edge'    => 'Edge',
			'opera'   => 'Opera',
			'samsung' => 'Samsung Internet',
			'firefox' => 'Firefox',
			'chrome'  => 'Chrome',
			'safari'  => 'Safari',
		);
		$systems  = array(
			'ios'      => 'iPhone/iPad',
			'android'  => 'Android',
			'windows'  => 'Windows',
			'mac'      => 'Mac',
			'chromeos' => 'ChromeOS',
			'linux'    => 'Linux',
		);
		$b        = isset( $browsers[ $parts[0] ] ) ? $browsers[ $parts[0] ] : __( 'An unknown browser', 'dadsfam-login-security' );
		$o        = isset( $parts[1], $systems[ $parts[1] ] ) ? $systems[ $parts[1] ] : '';
		/* translators: 1: browser, 2: operating system. */
		return '' !== $o ? sprintf( __( '%1$s on %2$s', 'dadsfam-login-security' ), $b, $o ) : $b;
	}

	/**
	 * Signals from the request itself.
	 *
	 * @param string $username Username tried.
	 * @return string[]
	 */
	private static function request_tokens( $username ) {
		$t       = self::ua_tokens( DFLS_Plugin::user_agent() );
		$channel = self::channel();
		$t[]     = $channel;

		// phpcs:disable WordPress.Security.NonceVerification.Missing -- reading the shape of a sign-in request; nothing is acted on here.
		$ref      = isset( $_SERVER['HTTP_REFERER'] ) ? esc_url_raw( wp_unslash( $_SERVER['HTTP_REFERER'] ) ) : '';
		$ref_host = '' !== $ref ? strtolower( (string) wp_parse_url( $ref, PHP_URL_HOST ) ) : '';
		$own_host = strtolower( (string) wp_parse_url( home_url(), PHP_URL_HOST ) );
		$from_own = '' !== $ref_host && $ref_host === $own_host && false === strpos( $ref, 'wp-login.php' );
		if ( 'form' === $channel && ! empty( $_POST['testcookie'] ) && empty( $_COOKIE[ TEST_COOKIE ] ) && ! $from_own ) {
			// The real sign-in form always carries testcookie=1, and opening the
			// page always sets the test cookie. Having the first without the
			// second means the form was never opened: something posted at it.
			$t[] = 'no_test_cookie';
			if ( empty( $_COOKIE ) ) {
				$t[] = 'no_cookie';
			}
		}
		// phpcs:enable WordPress.Security.NonceVerification.Missing

		if ( in_array( $channel, array( 'form', 'woo', 'other' ), true ) ) {
			if ( empty( $_SERVER['HTTP_ACCEPT_LANGUAGE'] ) ) {
				$t[] = 'no_lang';
			}
			if ( '' === $ref ) {
				$t[] = 'no_ref';
			} elseif ( '' !== $ref_host && '' !== $own_host && $ref_host !== $own_host ) {
				$t[] = 'ref_away';
			}
		}
		if ( isset( $_SERVER['SERVER_PROTOCOL'] ) && 'HTTP/1.0' === sanitize_text_field( wp_unslash( $_SERVER['SERVER_PROTOCOL'] ) ) ) {
			$t[] = 'http10';
		}
		if ( '' !== $username && is_email( $username ) ) {
			$t[] = 'email_login';
		}
		$t[] = 'h' . (int) floor( (int) current_time( 'G' ) / 3 );
		$cc  = self::country();
		if ( '' !== $cc ) {
			$t[] = 'cc:' . strtolower( $cc );
		}
		return $t;
	}

	/** Country, when Cloudflare (or the Pro add-on) already knows it. */
	private static function country() {
		$cc = '';
		if ( 'cloudflare' === DFLS_Plugin::get( 'proxy_mode', 'none' ) && ! empty( $_SERVER['HTTP_CF_IPCOUNTRY'] ) && DFLS_Plugin::looks_like_cloudflare() ) {
			$cc = strtoupper( substr( sanitize_text_field( wp_unslash( $_SERVER['HTTP_CF_IPCOUNTRY'] ) ), 0, 2 ) );
		}
		/**
		 * Filter the visitor's country (two letters) as known to the Brain.
		 *
		 * @param string $cc Country code or ''.
		 * @param string $ip Visitor address.
		 */
		$cc = strtoupper( (string) apply_filters( 'dfls_brain_country', $cc, DFLS_Plugin::get_ip() ) );
		return ( preg_match( '/^[A-Z]{2}$/', $cc ) && 'XX' !== $cc && 'T1' !== $cc ) ? $cc : '';
	}

	/**
	 * Signals from recent history: several usernames from one address, the
	 * same username from many addresses, machine-gun speed, a repeat offender.
	 *
	 * @param string $ip       Address.
	 * @param string $username Username tried.
	 * @return string[]
	 */
	private static function history_tokens( $ip, $username ) {
		global $wpdb;
		$t = array();
		if ( '' === $ip ) {
			return $t;
		}
		$now = strtotime( current_time( 'mysql' ) );
		$h1  = gmdate( 'Y-m-d H:i:s', $now - HOUR_IN_SECONDS );
		$d7  = gmdate( 'Y-m-d H:i:s', $now - WEEK_IN_SECONDS );

		$row = $wpdb->get_row( // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- custom table; one small indexed read per failed sign-in.
			$wpdb->prepare(
				"SELECT COUNT(DISTINCT CASE WHEN status = 'failed' AND log_time >= %s THEN username END) AS users_1h,
					MAX(CASE WHEN status = 'failed' THEN log_time END) AS last_fail,
					SUM(CASE WHEN status IN ('lockout','blocked') THEN 1 ELSE 0 END) AS bad_7d
				FROM {$wpdb->prefix}dfls_log WHERE ip = %s AND log_time >= %s",
				$h1,
				$ip,
				$d7
			)
		);
		if ( $row ) {
			if ( (int) $row->users_1h >= 3 ) {
				$t[] = 'sprayer';
			}
			if ( ! empty( $row->last_fail ) && ( $now - strtotime( $row->last_fail ) ) <= 2 ) {
				$t[] = 'fast';
			}
			if ( (int) $row->bad_7d > 0 ) {
				$t[] = 'repeat_offender';
			}
		}
		if ( '' !== $username ) {
			$ips = (int) $wpdb->get_var( // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- custom table.
				$wpdb->prepare(
					"SELECT COUNT(DISTINCT ip) FROM {$wpdb->prefix}dfls_log WHERE username = %s AND status = 'failed' AND log_time >= %s",
					$username,
					$h1
				)
			);
			if ( $ips >= 4 ) {
				$t[] = 'swarm';
			}
		}
		return $t;
	}

	/**
	 * Every signal for the current attempt.
	 *
	 * @param string $username   Username tried.
	 * @param string $ip         Address.
	 * @param int    $target_uid Account being signed into (0 if none).
	 * @param string $context    fail | success | risk.
	 * @return string[]
	 */
	public static function tokens( $username, $ip, $target_uid, $context ) {
		$key = md5( $username . '|' . $ip . '|' . $target_uid . '|' . $context );
		if ( isset( self::$memo[ $key ] ) ) {
			return self::$memo[ $key ];
		}
		$t     = self::request_tokens( (string) $username );
		$trust = self::net_trust( $ip );
		$t[]   = ( 2 === $trust ) ? 'known_net' : ( 1 === $trust ? 'known_wide' : 'new_net' );
		$cu    = self::cookie_user();
		if ( $cu > 0 ) {
			$t[] = ( $target_uid > 0 && $cu === (int) $target_uid ) ? 'known_browser' : 'seen_browser';
		}
		if ( 'fail' === $context ) {
			$t = array_merge( $t, self::history_tokens( $ip, (string) $username ) );
		}
		/**
		 * Filter the signals the Brain sees for a sign-in attempt. The Pro
		 * add-on adds what its human check (CAPTCHA) decided.
		 *
		 * @param string[] $t        Signals.
		 * @param string   $username Username tried.
		 * @param string   $context  fail | success | risk.
		 */
		$t     = (array) apply_filters( 'dfls_brain_signals', $t, $username, $context );
		$clean = array();
		foreach ( $t as $one ) {
			$one = substr( preg_replace( '/[^a-z0-9_:-]/', '', strtolower( (string) $one ) ), 0, 40 );
			if ( '' !== $one ) {
				$clean[ $one ] = true;
			}
		}
		self::$memo[ $key ] = array_keys( $clean );
		return self::$memo[ $key ];
	}

	/**
	 * Judge a failed sign-in and decide how much it should count.
	 *
	 * @param string $username Username tried.
	 * @param bool   $exists   Whether that account exists.
	 * @param bool   $bot_user Whether it is one of the bot-only usernames.
	 * @return array tokens, score, label, weight, instant, trusted
	 */
	public static function assess_failure( $username, $exists, $bot_user ) {
		$out = array(
			'tokens'  => array(),
			'score'   => null,
			'label'   => ( ! $exists || $bot_user ) ? 'a' : '',
			'weight'  => 1,
			'instant' => false,
			'trusted' => false,
		);
		if ( ! self::enabled() ) {
			return $out;
		}
		$ip     = DFLS_Plugin::get_ip();
		$target = $exists ? self::user_for( $username ) : null;
		$tokens = self::tokens( $username, $ip, $target ? (int) $target->ID : 0, 'fail' );
		$score  = self::score( $tokens );

		$out['tokens'] = $tokens;
		$out['score']  = $score['p'];

		if ( 'a' === $out['label'] ) {
			self::learn( $tokens, 'a' );
			self::bump( 'learned_a' );
		}

		// A browser that has signed in to this very account before: its typos
		// are not an attack on the address it happens to be on.
		if ( $target && self::trusted_browsers_on() && in_array( 'known_browser', $tokens, true ) ) {
			$slip_key = 'dfls_slip_' . md5( $target->ID . '|' . self::cookie_token_hash() );
			$slips    = (int) get_transient( $slip_key ) + 1;
			set_transient( $slip_key, $slips, max( 1, (int) DFLS_Plugin::get( 'retry_window', 60 ) ) * MINUTE_IN_SECONDS );
			if ( $slips <= self::DEVICE_SLIP ) {
				$out['weight']  = 0;
				$out['trusted'] = true;
				self::bump( 'spared' );
				return $out;
			}
		}

		if ( self::acting() && ! $bot_user && ! in_array( 'known_net', $tokens, true ) && ! in_array( 'seen_browser', $tokens, true ) ) {
			$hard = count( array_intersect( $tokens, self::HARD ) );
			if ( $score['p'] >= self::SURE && $hard >= 2 ) {
				$out['instant'] = true;
				self::bump( 'sure' );
			} elseif ( $score['p'] >= self::LIKELY && $hard >= 1 ) {
				$out['weight'] = 2;
				self::bump( 'likely' );
			}
		}
		return $out;
	}

	/**
	 * Learn from a bot caught some other way (e.g. the bot trap).
	 *
	 * @param string $username Username tried.
	 */
	public static function learn_attack( $username ) {
		if ( ! self::enabled() ) {
			return;
		}
		self::learn( self::tokens( (string) $username, DFLS_Plugin::get_ip(), 0, 'fail' ), 'a' );
		self::bump( 'learned_a' );
	}

	/**
	 * A correct password: a real person. Learn from it, remember their
	 * network and browser, and forgive the typos just before it.
	 *
	 * @param WP_User $user The person.
	 * @return string[] Signals, for the activity log.
	 */
	public static function on_success( $user ) {
		if ( ! ( $user instanceof WP_User ) || ! self::enabled() ) {
			return array();
		}
		$ip     = DFLS_Plugin::get_ip();
		$tokens = self::tokens( $user->user_login, $ip, (int) $user->ID, 'success' );

		self::$last = array(
			'user'    => (int) $user->ID,
			'unusual' => self::judge_unusual( $user, $ip, $tokens ),
		);

		self::learn( $tokens, 'h' );
		self::bump( 'learned_h' );
		self::trust_net( $ip );
		self::remember( $user, $ip, self::trusted_browsers_on() );
		self::pardon( $ip, $user );
		return $tokens;
	}

	/** What was learned about the sign-in that just succeeded. */
	public static function last_success() {
		return self::$last;
	}

	/**
	 * A new browser AND a network this person has never used.
	 *
	 * @param WP_User  $user   Person.
	 * @param string   $ip     Address.
	 * @param string[] $tokens Signals.
	 * @return bool
	 */
	private static function judge_unusual( WP_User $user, $ip, array $tokens ) {
		if ( in_array( 'known_browser', $tokens, true ) ) {
			return false;
		}
		$p = self::profile( $user->ID );
		if ( (int) $p['logins'] < 1 ) {
			return false; // Nothing to compare with yet.
		}
		foreach ( self::net_keys( $ip ) as $k ) {
			if ( isset( $p['nets'][ $k ] ) ) {
				return false;
			}
		}
		return true;
	}

	/**
	 * How risky a sign-in with the right password looks, for the Pro add-on's
	 * "ask for a code when a sign-in looks unusual".
	 *
	 * @param WP_User $user Person.
	 * @return array unusual, score, reasons
	 */
	public static function sign_in_risk( WP_User $user ) {
		$ip      = DFLS_Plugin::get_ip();
		$tokens  = self::tokens( $user->user_login, $ip, (int) $user->ID, 'risk' );
		$score   = self::score( $tokens );
		$unusual = self::judge_unusual( $user, $ip, $tokens );
		$reasons = array();
		if ( $unusual ) {
			$reasons[] = __( 'a browser and a network this person has never signed in from', 'dadsfam-login-security' );
		}
		if ( $score['p'] >= self::LIKELY && ! in_array( 'known_browser', $tokens, true ) ) {
			$unusual   = true;
			$reasons[] = __( 'the request looks automated', 'dadsfam-login-security' );
		}
		return array(
			'unusual' => $unusual,
			'score'   => $score['p'],
			'reasons' => $reasons,
		);
	}

	/**
	 * Typos just before a correct password were a person, not a bot.
	 *
	 * @param string  $ip   Address.
	 * @param WP_User $user Person.
	 */
	private static function pardon( $ip, WP_User $user ) {
		global $wpdb;
		if ( '' === $ip ) {
			return;
		}
		$since = gmdate( 'Y-m-d H:i:s', strtotime( current_time( 'mysql' ) ) - ( 30 * MINUTE_IN_SECONDS ) );
		$rows  = $wpdb->get_results( // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- custom table.
			$wpdb->prepare(
				"SELECT id, signals FROM {$wpdb->prefix}dfls_log WHERE ip = %s AND status = 'failed' AND label = '' AND log_time >= %s AND ( username = %s OR username = %s ) ORDER BY id DESC LIMIT 10",
				$ip,
				$since,
				$user->user_login,
				$user->user_email
			)
		);
		foreach ( (array) $rows as $r ) {
			if ( '' !== (string) $r->signals ) {
				self::learn( explode( ',', (string) $r->signals ), 'h', false );
			}
			$wpdb->update( $wpdb->prefix . 'dfls_log', array( 'label' => 'h' ), array( 'id' => (int) $r->id ), array( '%s' ), array( '%d' ) ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- custom table.
		}
		if ( ! empty( $rows ) ) {
			self::flush();
		}
	}

	/* ──────────────────────────────────────────────────────────────────
		People, browsers and networks
		────────────────────────────────────────────────────────────────── */

	/**
	 * @param int $uid User ID.
	 * @return array
	 */
	public static function profile( $uid ) {
		$p = get_user_meta( (int) $uid, self::META, true );
		$p = is_array( $p ) ? $p : array();
		$p = wp_parse_args(
			$p,
			array(
				'devices' => array(),
				'nets'    => array(),
				'hours'   => array(),
				'logins'  => 0,
				'first'   => 0,
				'last'    => 0,
			)
		);
		foreach ( array( 'devices', 'nets', 'hours' ) as $k ) {
			$p[ $k ] = is_array( $p[ $k ] ) ? $p[ $k ] : array();
		}
		for ( $h = 0; $h < 24; $h++ ) {
			$p['hours'][ $h ] = isset( $p['hours'][ $h ] ) ? (int) $p['hours'][ $h ] : 0;
		}
		return $p;
	}

	/**
	 * Remember where and how a person signs in.
	 *
	 * @param WP_User $user         Person.
	 * @param string  $ip           Address.
	 * @param bool    $with_browser Hand this browser a recognition cookie.
	 */
	private static function remember( WP_User $user, $ip, $with_browser ) {
		$uid = (int) $user->ID;
		$p   = self::profile( $uid );
		$now = time();

		foreach ( self::net_keys( $ip ) as $k ) {
			$p['nets'][ $k ] = $now;
		}
		if ( count( $p['nets'] ) > self::MAX_USER_NETS ) {
			arsort( $p['nets'] );
			$p['nets'] = array_slice( $p['nets'], 0, self::MAX_USER_NETS, true );
		}
		$hour                = (int) current_time( 'G' );
		$p['hours'][ $hour ] = (int) $p['hours'][ $hour ] + 1;
		$p['logins']         = (int) $p['logins'] + 1;
		$p['first']          = $p['first'] ? (int) $p['first'] : $now;
		$p['last']           = $now;

		$token = '';
		if ( $with_browser ) {
			list( $cuid, $ctok ) = self::cookie_raw();
			if ( $cuid === $uid && '' !== $ctok && isset( $p['devices'][ self::token_hash( $ctok ) ] ) ) {
				$token = $ctok;
			} else {
				$token                                      = wp_generate_password( 32, false, false );
				$p['devices'][ self::token_hash( $token ) ] = array(
					'label' => self::family_label( self::ua_family( DFLS_Plugin::user_agent() ) ),
					'first' => $now,
					'last'  => $now,
					'n'     => 0,
				);
			}
			$hash                          = self::token_hash( $token );
			$p['devices'][ $hash ]['last'] = $now;
			$p['devices'][ $hash ]['n']    = (int) $p['devices'][ $hash ]['n'] + 1;
			if ( count( $p['devices'] ) > self::MAX_DEVICES ) {
				uasort(
					$p['devices'],
					function ( $x, $y ) {
						return (int) $y['last'] <=> (int) $x['last'];
					}
				);
				$p['devices'] = array_slice( $p['devices'], 0, self::MAX_DEVICES, true );
			}
		}
		update_user_meta( $uid, self::META, $p );

		if ( '' !== $token ) {
			self::send_cookie( $uid . '.' . $token, $now + ( self::COOKIE_DAYS * DAY_IN_SECONDS ) );
			self::$cookie_uid = $uid;
		}
	}

	/**
	 * Recognise the browser the Pro add-on or a rescue link just proved.
	 *
	 * @param WP_User $user Person.
	 */
	public static function recognise_this_browser( WP_User $user ) {
		if ( self::trusted_browsers_on() ) {
			self::remember( $user, DFLS_Plugin::get_ip(), true );
		}
	}

	/**
	 * Forget every browser a person has signed in with.
	 *
	 * @param int $uid User ID.
	 */
	public static function forget_browsers( $uid ) {
		$p            = self::profile( $uid );
		$p['devices'] = array();
		update_user_meta( (int) $uid, self::META, $p );
	}

	/**
	 * @param string $token Cookie token.
	 * @return string
	 */
	private static function token_hash( $token ) {
		return substr( hash_hmac( 'sha256', (string) $token, wp_salt( 'auth' ) ), 0, 32 );
	}

	/** @return array array( user ID, token ) or array( 0, '' ). */
	private static function cookie_raw() {
		if ( empty( $_COOKIE[ self::COOKIE ] ) ) {
			return array( 0, '' );
		}
		$raw = sanitize_text_field( wp_unslash( $_COOKIE[ self::COOKIE ] ) );
		if ( ! preg_match( '/^(\d{1,20})\.([A-Za-z0-9]{20,64})$/', $raw, $m ) ) {
			return array( 0, '' );
		}
		return array( (int) $m[1], $m[2] );
	}

	/** @return string Hash of this browser's token ('' when none). */
	private static function cookie_token_hash() {
		list( , $tok ) = self::cookie_raw();
		return '' === $tok ? '' : self::token_hash( $tok );
	}

	/**
	 * The account this browser has genuinely signed in to (0 when none).
	 *
	 * @return int
	 */
	public static function cookie_user() {
		if ( null !== self::$cookie_uid ) {
			return self::$cookie_uid;
		}
		list( $uid, $tok ) = self::cookie_raw();
		if ( ! $uid ) {
			self::$cookie_uid = 0;
			return 0;
		}
		$p                = self::profile( $uid );
		self::$cookie_uid = isset( $p['devices'][ self::token_hash( $tok ) ] ) ? $uid : 0;
		return self::$cookie_uid;
	}

	/**
	 * Is this browser recognised for this account?
	 *
	 * @param WP_User $user Account.
	 * @return bool
	 */
	public static function recognised_for( $user ) {
		return ( $user instanceof WP_User ) && self::trusted_browsers_on() && self::cookie_user() === (int) $user->ID;
	}

	/**
	 * Is this browser recognised for whatever account a username/email names?
	 *
	 * @param string $username Username or email.
	 * @return bool
	 */
	public static function recognised_for_login( $username ) {
		if ( ! self::trusted_browsers_on() || 0 === self::cookie_user() ) {
			return false;
		}
		$user = self::user_for( (string) $username );
		return $user && self::cookie_user() === (int) $user->ID;
	}

	/**
	 * @param string $username Username or email.
	 * @return WP_User|null
	 */
	public static function user_for( $username ) {
		$username = trim( (string) $username );
		if ( '' === $username ) {
			return null;
		}
		$user = get_user_by( 'login', $username );
		if ( ! $user && is_email( $username ) ) {
			$user = get_user_by( 'email', $username );
		}
		return $user ? $user : null;
	}

	/**
	 * @param string $value   Cookie value.
	 * @param int    $expires Expiry timestamp.
	 */
	private static function send_cookie( $value, $expires ) {
		$_COOKIE[ self::COOKIE ] = $value;
		if ( headers_sent() ) {
			return;
		}
		$opts = array(
			'expires'  => (int) $expires,
			'path'     => COOKIEPATH ? COOKIEPATH : '/',
			'domain'   => COOKIE_DOMAIN ? COOKIE_DOMAIN : '',
			'secure'   => is_ssl(),
			'httponly' => true,
			'samesite' => 'Lax',
		);
		setcookie( self::COOKIE, $value, $opts );
		if ( SITECOOKIEPATH && SITECOOKIEPATH !== $opts['path'] ) {
			$opts['path'] = SITECOOKIEPATH;
			setcookie( self::COOKIE, $value, $opts );
		}
	}

	/**
	 * One-way fingerprints of the networks an address belongs to: the
	 * neighbourhood (/24, or /48 for IPv6) and the provider (/16 or /32).
	 *
	 * @param string $ip Address.
	 * @return array narrow, wide
	 */
	public static function net_keys( $ip ) {
		if ( ! filter_var( $ip, FILTER_VALIDATE_IP ) ) {
			return array();
		}
		$bin = inet_pton( $ip );
		if ( false === $bin ) {
			return array();
		}
		$v6     = ( 16 === strlen( $bin ) );
		$narrow = $v6 ? substr( $bin, 0, 6 ) : substr( $bin, 0, 3 );
		$wide   = $v6 ? substr( $bin, 0, 4 ) : substr( $bin, 0, 2 );
		return array(
			'narrow' => 'n' . substr( hash_hmac( 'sha256', 'n|' . bin2hex( $narrow ), wp_salt( 'nonce' ) ), 0, 16 ),
			'wide'   => 'w' . substr( hash_hmac( 'sha256', 'w|' . bin2hex( $wide ), wp_salt( 'nonce' ) ), 0, 16 ),
		);
	}

	/** @return array */
	private static function nets() {
		$n = get_option( self::OPT_NETS, array() );
		return is_array( $n ) ? $n : array();
	}

	/**
	 * A real person signed in from here.
	 *
	 * @param string $ip Address.
	 */
	private static function trust_net( $ip ) {
		$keys = self::net_keys( $ip );
		if ( empty( $keys ) ) {
			return;
		}
		$nets = self::nets();
		foreach ( $keys as $k ) {
			$prev       = isset( $nets[ $k ] ) && is_array( $nets[ $k ] ) ? (int) $nets[ $k ][0] : 0;
			$nets[ $k ] = array( $prev + 1, time() );
		}
		if ( count( $nets ) > self::MAX_NETS ) {
			uasort(
				$nets,
				function ( $x, $y ) {
					return (int) $y[1] <=> (int) $x[1];
				}
			);
			$nets = array_slice( $nets, 0, self::MAX_NETS - 200, true );
		}
		update_option( self::OPT_NETS, $nets, false );
	}

	/**
	 * How well real people know this address's networks.
	 *
	 * @param string $ip Address.
	 * @return int 2 = the same neighbourhood, 1 = the same provider, 0 = unknown.
	 */
	public static function net_trust( $ip ) {
		$keys = self::net_keys( $ip );
		if ( empty( $keys ) ) {
			return 0;
		}
		$nets = self::nets();
		if ( isset( $nets[ $keys['narrow'] ] ) && (int) $nets[ $keys['narrow'] ][0] >= 1 ) {
			return 2;
		}
		if ( isset( $nets[ $keys['wide'] ] ) && (int) $nets[ $keys['wide'] ][0] >= 2 ) {
			return 1;
		}
		return 0;
	}

	/* ──────────────────────────────────────────────────────────────────
		Bookkeeping, explanations and the first-day lesson
		────────────────────────────────────────────────────────────────── */

	/** @return array */
	public static function stats() {
		$s = get_option( self::OPT_STATS, array() );
		$s = is_array( $s ) ? $s : array();
		return wp_parse_args(
			$s,
			array(
				'sure'      => 0,
				'likely'    => 0,
				'spared'    => 0,
				'learned_h' => 0,
				'learned_a' => 0,
				'rescued'   => 0,
				'since'     => time(),
			)
		);
	}

	/**
	 * @param string $key Counter.
	 * @param int    $n   Amount.
	 */
	public static function bump( $key, $n = 1 ) {
		$s         = self::stats();
		$s[ $key ] = (int) ( isset( $s[ $key ] ) ? $s[ $key ] : 0 ) + (int) $n;
		update_option( self::OPT_STATS, $s, false );
	}

	/**
	 * Band and label for a score.
	 *
	 * @param int|null $p     Percent.
	 * @param string   $label Known truth ('h', 'a' or '').
	 * @return array array( band, label )
	 */
	public static function verdict( $p, $label = '' ) {
		if ( 'h' === $label ) {
			return array( 'person', __( 'Real person', 'dadsfam-login-security' ) );
		}
		if ( 'a' === $label ) {
			return array( 'bot', __( 'Attack', 'dadsfam-login-security' ) );
		}
		if ( null === $p || '' === $p ) {
			return array( 'none', '' );
		}
		$p = (int) $p;
		if ( $p >= self::SURE ) {
			/* translators: %d: percent. */
			return array( 'bot', sprintf( __( '%d%% bot', 'dadsfam-login-security' ), $p ) );
		}
		if ( $p >= self::LIKELY ) {
			return array( 'likely', __( 'Probably a bot', 'dadsfam-login-security' ) );
		}
		if ( $p >= 40 ) {
			return array( 'unsure', __( 'Can’t tell yet', 'dadsfam-login-security' ) );
		}
		return array( 'person', __( 'Looks like a person', 'dadsfam-login-security' ) );
	}

	/**
	 * One plain sentence explaining a judgement.
	 *
	 * @param string[] $tokens Signals.
	 * @return string
	 */
	public static function explain( array $tokens ) {
		$tokens = array_values( array_filter( array_map( 'strval', $tokens ) ) );
		if ( empty( $tokens ) ) {
			return '';
		}
		$score = self::score( $tokens );
		$bot   = array();
		$human = array();
		foreach ( $score['parts'] as $t => $w ) {
			if ( preg_match( '/^(form|woo|rest|other|email_login|h[0-7]|ua:.*)$/', $t ) || ( 'new_net' === $t && $w < 0 ) ) {
				continue; // Background detail, not a reason a person would recognise.
			}
			if ( $w >= 0.7 && count( $bot ) < 3 ) {
				$bot[] = self::describe( $t );
			} elseif ( $w <= -0.7 ) {
				$human[] = self::describe( $t );
			}
		}
		$human           = array_slice( $human, 0, 2 );
		list( , $label ) = self::verdict( $score['p'] );
		$why             = array();
		if ( $bot ) {
			$why[] = implode( ', ', $bot );
		}
		if ( $human ) {
			/* translators: %s: reasons it looks like a person. */
			$why[] = sprintf( __( 'but %s', 'dadsfam-login-security' ), implode( ', ', $human ) );
		}
		if ( ! $why ) {
			return $label;
		}
		/* translators: 1: verdict, 2: reasons. */
		return sprintf( __( '%1$s: %2$s.', 'dadsfam-login-security' ), $label, implode( '; ', $why ) );
	}

	/**
	 * The strongest signals as it currently weighs them.
	 *
	 * @param int $n How many of each side.
	 * @return array list of array( token, label, weight )
	 */
	public static function top_signals( $n = 5 ) {
		$m    = self::model();
		$pr   = self::priors();
		$hd   = self::PSEUDO_DOCS + (float) $m['docs']['h'];
		$ad   = self::PSEUDO_DOCS + (float) $m['docs']['a'];
		$all  = array_unique( array_merge( array_keys( $pr ), array_keys( $m['t'] ) ) );
		$bot  = array();
		$good = array();
		foreach ( $all as $t ) {
			if ( in_array( $t, array( 'form', 'woo', 'rest', 'other' ), true ) || preg_match( '/^h[0-7]$/', $t ) ) {
				continue;
			}
			$w = self::weight( $t, $m, $pr, $hd, $ad );
			if ( $w >= 0.5 ) {
				$bot[ $t ] = $w;
			} elseif ( $w <= -0.5 ) {
				$good[ $t ] = $w;
			}
		}
		arsort( $bot );
		asort( $good );
		$out = array();
		foreach ( array_slice( $bot, 0, $n, true ) + array_slice( $good, 0, $n, true ) as $t => $w ) {
			$out[] = array(
				'token'  => $t,
				'label'  => self::describe( $t ),
				'weight' => round( $w, 2 ),
			);
		}
		return $out;
	}

	/**
	 * People it recognises.
	 *
	 * @param int $limit Maximum.
	 * @return array list of array( user, profile )
	 */
	public static function people( $limit = 40 ) {
		global $wpdb;
		$rows = $wpdb->get_results( // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- reading one meta key for a list; no core API does this without loading every user.
			$wpdb->prepare( "SELECT user_id, meta_value FROM {$wpdb->usermeta} WHERE meta_key = %s LIMIT %d", self::META, 500 )
		);
		$out  = array();
		foreach ( (array) $rows as $r ) {
			$p = maybe_unserialize( $r->meta_value );
			if ( ! is_array( $p ) ) {
				continue;
			}
			$u = get_userdata( (int) $r->user_id );
			if ( ! $u ) {
				continue;
			}
			$out[] = array(
				'user'    => $u,
				'profile' => self::profile( (int) $r->user_id ),
			);
		}
		usort(
			$out,
			function ( $x, $y ) {
				return (int) $y['profile']['last'] <=> (int) $x['profile']['last'];
			}
		);
		return array_slice( $out, 0, (int) $limit );
	}

	/** @return array people, browsers, nets */
	public static function counts() {
		$people   = self::people( 500 );
		$browsers = 0;
		foreach ( $people as $p ) {
			$browsers += count( $p['profile']['devices'] );
		}
		$nets = 0;
		foreach ( array_keys( self::nets() ) as $k ) {
			if ( 'n' === substr( (string) $k, 0, 1 ) ) {
				++$nets;
			}
		}
		return array(
			'people'   => count( $people ),
			'browsers' => $browsers,
			'nets'     => $nets,
		);
	}

	/** Everything the screens need in one go. */
	public static function summary() {
		$m = self::model();
		$c = self::counts();
		return array(
			'on'        => self::enabled(),
			'acting'    => self::acting(),
			'browsers'  => $c['browsers'],
			'people'    => $c['people'],
			'nets'      => $c['nets'],
			'learned_h' => (int) round( (float) $m['docs']['h'] ),
			'learned_a' => (int) round( (float) $m['docs']['a'] ),
			'stats'     => self::stats(),
			'signals'   => self::top_signals( 5 ),
			'updated'   => (int) $m['updated'],
		);
	}

	/**
	 * First run: read the activity log the site already has, so the Brain
	 * recognises its people and the networks they sign in from on day one.
	 *
	 * Only people and networks are taken from old rows. Old rows lack most of
	 * what the Brain looks at (the request details were never recorded), and
	 * learning from half a picture would blunt its judgement.
	 *
	 * @param int $limit Rows to read.
	 * @return array array( people recognised, sign-ins read )
	 */
	public static function seed_from_log( $limit = 5000 ) {
		global $wpdb;
		if ( get_option( self::OPT_SEEDED ) ) {
			return array( 0, 0 );
		}
		update_option( self::OPT_SEEDED, time(), false );

		$rows   = $wpdb->get_results( // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- custom table, one-off.
			$wpdb->prepare(
				"SELECT ip, username, log_time FROM {$wpdb->prefix}dfls_log WHERE status = 'success' AND username <> '' ORDER BY id DESC LIMIT %d",
				(int) $limit
			)
		);
		$nets   = self::nets();
		$people = array();
		foreach ( (array) $rows as $r ) {
			$ts = (int) strtotime( (string) $r->log_time );
			foreach ( self::net_keys( (string) $r->ip ) as $k ) {
				$prev       = isset( $nets[ $k ] ) ? (int) $nets[ $k ][0] : 0;
				$nets[ $k ] = array( $prev + 1, max( $ts, isset( $nets[ $k ] ) ? (int) $nets[ $k ][1] : 0 ) );
			}
			$people[ strtolower( (string) $r->username ) ][] = $r;
		}
		update_option( self::OPT_NETS, array_slice( $nets, -self::MAX_NETS, null, true ), false );

		$known = 0;
		foreach ( $people as $login => $list ) {
			$user = self::user_for( $login );
			if ( ! $user ) {
				continue;
			}
			++$known;
			$p = self::profile( $user->ID );
			foreach ( $list as $r ) {
				$ts = (int) strtotime( (string) $r->log_time );
				foreach ( self::net_keys( (string) $r->ip ) as $k ) {
					$p['nets'][ $k ] = max( $ts, isset( $p['nets'][ $k ] ) ? (int) $p['nets'][ $k ] : 0 );
				}
				$hr                = (int) gmdate( 'G', $ts );
				$p['hours'][ $hr ] = (int) $p['hours'][ $hr ] + 1;
				$p['logins']       = (int) $p['logins'] + 1;
				$p['first']        = $p['first'] ? min( (int) $p['first'], $ts ) : $ts;
				$p['last']         = max( (int) $p['last'], $ts );
			}
			if ( count( $p['nets'] ) > self::MAX_USER_NETS ) {
				arsort( $p['nets'] );
				$p['nets'] = array_slice( $p['nets'], 0, self::MAX_USER_NETS, true );
			}
			update_user_meta( $user->ID, self::META, $p );
		}
		return array( $known, count( (array) $rows ) );
	}

	/**
	 * Start again from what it knew on day one.
	 *
	 * @param bool $forget_people Also forget people's browsers and networks.
	 */
	public static function reset( $forget_people = false ) {
		delete_option( self::OPT_MODEL );
		delete_option( self::OPT_STATS );
		self::$model = null;
		if ( $forget_people ) {
			delete_option( self::OPT_NETS );
			delete_metadata( 'user', 0, self::META, '', true );
			self::$cookie_uid = null;
		}
	}
}
