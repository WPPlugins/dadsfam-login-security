<?php
/**
 * Login / site hardening: blocks user enumeration, optionally disables
 * XML-RPC, and kills the XML-RPC pingback amplification vector.
 *
 * Every measure here is settings-gated so admins stay in control.
 *
 * @package DadsFam_Login_Security
 */

defined( 'ABSPATH' ) || exit;

class DFLS_Hardening {

	public function __construct() {
		// The Sign in button can't be pressed twice (one tap, one sign-in, one emailed code).
		add_action( 'login_enqueue_scripts', array( $this, 'enqueue_login_guard' ) );

		// Block ?author=N enumeration + REST /wp/v2/users scraping.
		if ( DFLS_Plugin::get( 'block_user_enum' ) ) {
			// Priority 1: WordPress's own redirect_canonical (priority 10, added first) would
			// otherwise turn ?author=1 into /author/<username>/ before this ever ran.
			add_action( 'template_redirect', array( $this, 'block_author_scan' ), 1 );
			add_filter( 'rest_endpoints', array( $this, 'filter_rest_user_endpoints' ) );
			add_filter( 'rest_authentication_errors', array( $this, 'maybe_block_users_route' ), 99 );
			// Strip the oembed author URL too (leaks the author slug).
			add_filter( 'oembed_response_data', array( $this, 'strip_oembed_author' ) );
			// The user sitemap lists every author page, and that address is the username.
			add_filter( 'wp_sitemaps_add_provider', array( $this, 'drop_user_sitemap' ), 10, 2 );
			// Registered users' comments carry a "comment-author-<username>" class.
			add_filter( 'comment_class', array( $this, 'strip_comment_author_class' ) );
		}

		// Fully disable XML-RPC.
		if ( DFLS_Plugin::get( 'disable_xmlrpc' ) ) {
			add_filter( 'xmlrpc_enabled', '__return_false' );
			add_filter( 'xmlrpc_methods', array( $this, 'kill_all_xmlrpc_methods' ) );
			add_action( 'init', array( $this, 'block_xmlrpc_request' ), 1 );
			// Remove the RSD link that advertises XML-RPC.
			remove_action( 'wp_head', 'rsd_link' );
		}

		// Disable just the pingback methods (amplification / DDoS reflection).
		if ( DFLS_Plugin::get( 'disable_pingback' ) ) {
			add_filter( 'xmlrpc_methods', array( $this, 'remove_pingback_methods' ) );
			add_filter( 'wp_headers', array( $this, 'remove_x_pingback_header' ) );
			add_action( 'xmlrpc_call', array( $this, 'block_pingback_call' ) );
		}
	}

	/* ──────────────────────────────────────────────────────────────────
		User enumeration
		────────────────────────────────────────────────────────────────── */

	/** The sign-in page's one-tap guard: after the first tap the button says "Signing you in…". */
	public function enqueue_login_guard() {
		wp_enqueue_script( 'dfls-login-guard', DFLS_URL . 'assets/js/login-guard.js', array(), DFLS_VERSION, true );
		wp_localize_script( 'dfls-login-guard', 'dflsLoginGuard', array( 'busy' => __( 'Signing you in…', 'dadsfam-login-security' ) ) );
	}

	/**
	 * Keep usernames out of reach. ?author=N probes and author pages (whose address is the
	 * username) send anyone who can't write posts to the home page, and so do made-up
	 * author addresses, so nothing confirms that a username exists. People who write
	 * (authors, editors, admins) still get author pages as normal.
	 */
	public function block_author_scan() {
		if ( current_user_can( 'edit_posts' ) ) {
			return;
		}
		$probe = false;
		if ( isset( $_REQUEST['author'] ) ) { // phpcs:ignore WordPress.Security.NonceVerification.Recommended
			// Only ever compared with a digit pattern, never used or printed.
			$raw    = wp_unslash( $_REQUEST['author'] ); // phpcs:ignore WordPress.Security.NonceVerification.Recommended, WordPress.Security.ValidatedSanitizedInput.InputNotSanitized
			$author = is_array( $raw ) ? reset( $raw ) : $raw;
			// A numeric author parameter is the tell-tale enumeration attempt.
			$probe = is_scalar( $author ) && 1 === preg_match( '/^\s*\d+/', (string) $author );
		}
		// A made-up author address is a 404 by now (WordPress has already cleared is_author()),
		// so look at the requested name too; real and made-up answer the same.
		if ( ! $probe && ! is_author() && '' === (string) get_query_var( 'author_name' ) ) {
			return;
		}
		// 302, not 301: browsers keep a 301 for good, and the setting can be switched off.
		wp_safe_redirect( home_url( '/' ), 302 );
		exit;
	}

	/**
	 * Leave the user sitemap out: it lists every author page, and that address is the username.
	 *
	 * @param WP_Sitemaps_Provider|false $provider Sitemap provider.
	 * @param string                     $name     Provider name.
	 * @return WP_Sitemaps_Provider|false
	 */
	public function drop_user_sitemap( $provider, $name ) {
		return 'users' === $name ? false : $provider;
	}

	/**
	 * Drop the "comment-author-<username>" class WordPress puts on registered users' comments,
	 * for anyone who can't write posts.
	 *
	 * @param string[] $classes Comment classes.
	 * @return string[]
	 */
	public function strip_comment_author_class( $classes ) {
		if ( current_user_can( 'edit_posts' ) ) {
			return $classes;
		}
		return array_values(
			array_filter(
				(array) $classes,
				static function ( $css ) {
					return 0 !== strpos( (string) $css, 'comment-author-' );
				}
			)
		);
	}

	/**
	 * Remove the /wp/v2/users collection + single-user endpoints for
	 * anonymous requests so the REST API can't list accounts.
	 *
	 * @param array $endpoints
	 * @return array
	 */
	public function filter_rest_user_endpoints( $endpoints ) {
		if ( is_user_logged_in() ) {
			return $endpoints;
		}
		if ( isset( $endpoints['/wp/v2/users'] ) ) {
			unset( $endpoints['/wp/v2/users'] );
		}
		if ( isset( $endpoints['/wp/v2/users/(?P<id>[\d]+)'] ) ) {
			unset( $endpoints['/wp/v2/users/(?P<id>[\d]+)'] );
		}
		return $endpoints;
	}

	/**
	 * Belt-and-braces: hard-deny any anonymous hit to a users route even if
	 * another plugin re-registers it.
	 *
	 * @param WP_Error|null|bool $result
	 * @return WP_Error|null|bool
	 */
	public function maybe_block_users_route( $result ) {
		if ( ! empty( $result ) ) {
			return $result; // Respect an existing auth decision.
		}
		if ( is_user_logged_in() ) {
			return $result;
		}
		$route = isset( $GLOBALS['wp']->query_vars['rest_route'] ) ? (string) $GLOBALS['wp']->query_vars['rest_route'] : '';
		if ( '' === $route && isset( $_SERVER['REQUEST_URI'] ) ) {
			$route = sanitize_text_field( wp_unslash( $_SERVER['REQUEST_URI'] ) );
		}
		if ( $route && false !== stripos( $route, '/wp/v2/users' ) ) {
			return new WP_Error(
				'dfls_rest_no_users',
				__( 'User listing is not available.', 'dadsfam-login-security' ),
				array( 'status' => 401 )
			);
		}
		return $result;
	}

	/**
	 * Strip the author URL from oEmbed responses.
	 *
	 * @param array $data
	 * @return array
	 */
	public function strip_oembed_author( $data ) {
		if ( is_array( $data ) ) {
			unset( $data['author_url'], $data['author_name'] );
		}
		return $data;
	}

	/* ──────────────────────────────────────────────────────────────────
		XML-RPC
		────────────────────────────────────────────────────────────────── */

	public function kill_all_xmlrpc_methods() {
		return array();
	}

	/**
	 * Short-circuit a direct POST to xmlrpc.php with a 403.
	 */
	public function block_xmlrpc_request() {
		$script = isset( $_SERVER['SCRIPT_NAME'] ) ? sanitize_text_field( wp_unslash( $_SERVER['SCRIPT_NAME'] ) ) : '';
		$uri    = isset( $_SERVER['REQUEST_URI'] ) ? sanitize_text_field( wp_unslash( $_SERVER['REQUEST_URI'] ) ) : '';
		if ( false !== strpos( $script, 'xmlrpc.php' ) || false !== strpos( $uri, 'xmlrpc.php' ) ) {
			status_header( 403 );
			exit( 'XML-RPC services are disabled on this site.' );
		}
	}

	/* ──────────────────────────────────────────────────────────────────
		Pingback
		────────────────────────────────────────────────────────────────── */

	/**
	 * @param array $methods
	 * @return array
	 */
	public function remove_pingback_methods( $methods ) {
		unset( $methods['pingback.ping'], $methods['pingback.extensions.getPingbacks'] );
		return $methods;
	}

	/**
	 * @param array $headers
	 * @return array
	 */
	public function remove_x_pingback_header( $headers ) {
		if ( isset( $headers['X-Pingback'] ) ) {
			unset( $headers['X-Pingback'] );
		}
		return $headers;
	}

	/**
	 * @param string $method
	 */
	public function block_pingback_call( $method ) {
		if ( 'pingback.ping' === $method ) {
			wp_die( 'Pingbacks are disabled on this site.', 'Pingback disabled', array( 'response' => 403 ) );
		}
	}
}
