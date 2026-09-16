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

		// Block ?author=N enumeration + REST /wp/v2/users scraping.
		if ( DFLS_Plugin::get( 'block_user_enum' ) ) {
			add_action( 'template_redirect', array( $this, 'block_author_scan' ) );
			add_filter( 'rest_endpoints', array( $this, 'filter_rest_user_endpoints' ) );
			add_filter( 'rest_authentication_errors', array( $this, 'maybe_block_users_route' ), 99 );
			// Strip the oembed author URL too (leaks the author slug).
			add_filter( 'oembed_response_data', array( $this, 'strip_oembed_author' ) );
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

	/**
	 * Redirect ?author=N (and /?author=N) probes used to harvest usernames.
	 * Logged-in users are unaffected so author archives still work in-admin.
	 */
	public function block_author_scan() {
		if ( is_user_logged_in() ) {
			return;
		}
		// Only care about the front end author probe.
		if ( ! isset( $_REQUEST['author'] ) ) { // phpcs:ignore WordPress.Security.NonceVerification.Recommended
			return;
		}
		$author = sanitize_text_field( wp_unslash( $_REQUEST['author'] ) ); // phpcs:ignore WordPress.Security.NonceVerification.Recommended
		// A numeric author param is the tell-tale enumeration attempt.
		if ( is_array( $author ) ) {
			$author = reset( $author );
		}
		if ( preg_match( '/^\s*\d+/', (string) $author ) ) {
			wp_safe_redirect( home_url( '/' ), 301 );
			exit;
		}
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
