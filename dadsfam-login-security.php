<?php
/**
 * Plugin Name:       DadsFam Login Security
 * Plugin URI:        https://plugins.dadsfam.co.za/dadsfam-login-security-free-and-pro/
 * Description:       Hardens your WordPress login against brute-force attacks, bots and username scanning. Smart lockouts, IP allow/deny lists, a full login activity log, email alerts and built-in hardening — all free, no forced upsells.
 * Version:           1.7.1
 * Requires at least: 6.0
 * Requires PHP:      7.4
 * Author:            DadsFam
 * Author URI:        https://plugins.dadsfam.co.za/
 * License:           GPL v2 or later
 * License URI:       https://www.gnu.org/licenses/gpl-2.0.html
 * Text Domain:       dadsfam-login-security
 *
 * DadsFam Login Security is free software: you can redistribute it and/or modify
 * it under the terms of the GNU General Public License as published by
 * the Free Software Foundation, either version 2 of the License, or
 * any later version.
 */

defined( 'ABSPATH' ) || exit;

/* ─────────────────────────────────────────────────────────────────────────
   Constants
   ───────────────────────────────────────────────────────────────────────── */
define( 'DFLS_VERSION',  '1.7.1' );
define( 'DFLS_FILE',     __FILE__ );
define( 'DFLS_DIR',      plugin_dir_path( __FILE__ ) );
define( 'DFLS_URL',      plugin_dir_url( __FILE__ ) );
define( 'DFLS_BASENAME', plugin_basename( __FILE__ ) );
define( 'DFLS_SLUG',     'dadsfam-login-security' );

/* ─────────────────────────────────────────────────────────────────────────
   Includes
   ───────────────────────────────────────────────────────────────────────── */
require_once DFLS_DIR . 'includes/class-dfls-install.php';
require_once DFLS_DIR . 'includes/class-dfls-plugin.php';
require_once DFLS_DIR . 'includes/class-dfls-logger.php';
require_once DFLS_DIR . 'includes/class-dfls-protection.php';
require_once DFLS_DIR . 'includes/class-dfls-hardening.php';
require_once DFLS_DIR . 'includes/class-dfls-notifications.php';

if ( is_admin() ) {
	require_once DFLS_DIR . 'includes/admin/class-dfls-admin.php';
}

/* ─────────────────────────────────────────────────────────────────────────
   Activation / Deactivation
   ───────────────────────────────────────────────────────────────────────── */
register_activation_hook( __FILE__,   array( 'DFLS_Install', 'activate' ) );
register_deactivation_hook( __FILE__, array( 'DFLS_Install', 'deactivate' ) );

/* ─────────────────────────────────────────────────────────────────────────
   Boot
   ───────────────────────────────────────────────────────────────────────── */
add_action( 'plugins_loaded', 'dfls_boot', 5 );
function dfls_boot() {
	// Translations load automatically (WordPress 4.6+); WordPress.org serves them.
	DFLS_Install::maybe_upgrade();
	DFLS_Plugin::instance();

	/**
	 * Fires once the free plugin is fully loaded.
	 * The Pro add-on hooks here to extend functionality.
	 */
	do_action( 'dfls_loaded' );
}
