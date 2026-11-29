<?php
/**
 * Plugin Name:       DadsFam Login Security
 * Plugin URI:        https://plugins.dadsfam.co.za/dadsfam-login-security-free-and-pro/
 * Description:       Keeps the wrong people out of your sign-in page, with its own self-learning Brain that recognises your real people, an Autopilot that raises the shields during attacks, self-repair, unlock-by-email, a full activity log and hardening. All free.
 * Version:           3.2.0
 * Requires at least: 6.0
 * Requires PHP:      7.4
 * Author:            DadsFam
 * Author URI:        https://plugins.dadsfam.co.za/
 * License:           GPL v2 or later
 * License URI:       https://www.gnu.org/licenses/gpl-2.0.html
 * Text Domain:       dadsfam-login-security
 * Domain Path:       /languages
 *
 * DadsFam Login Security is free software: you can redistribute it and/or modify
 * it under the terms of the GNU General Public License as published by
 * the Free Software Foundation, either version 2 of the License, or
 * any later version.
 */

defined( 'ABSPATH' ) || exit;

define( 'DFLS_VERSION', '3.2.0' );
define( 'DFLS_FILE', __FILE__ );
define( 'DFLS_DIR', plugin_dir_path( __FILE__ ) );
define( 'DFLS_URL', plugin_dir_url( __FILE__ ) );
define( 'DFLS_BASENAME', plugin_basename( __FILE__ ) );
define( 'DFLS_SLUG', 'dadsfam-login-security' );

require_once DFLS_DIR . 'includes/class-dfls-install.php';
require_once DFLS_DIR . 'includes/class-dfls-plugin.php';
require_once DFLS_DIR . 'includes/class-dfls-logger.php';
require_once DFLS_DIR . 'includes/class-dfls-brain.php';
require_once DFLS_DIR . 'includes/class-dfls-autopilot.php';
require_once DFLS_DIR . 'includes/class-dfls-doctor.php';
require_once DFLS_DIR . 'includes/class-dfls-rescue.php';
require_once DFLS_DIR . 'includes/class-dfls-protection.php';
require_once DFLS_DIR . 'includes/class-dfls-hardening.php';
require_once DFLS_DIR . 'includes/class-dfls-notifications.php';
require_once DFLS_DIR . 'includes/class-dfls-abilities.php';
require_once DFLS_DIR . 'includes/class-dfls-assistant.php';
require_once DFLS_DIR . 'includes/class-dfls-letter.php';
require_once DFLS_DIR . 'includes/class-dfls-changelog.php';
require_once DFLS_DIR . 'includes/class-dfls-meaning.php';
require_once DFLS_DIR . 'includes/class-dfls-mark.php';
require_once DFLS_DIR . 'includes/class-dfls-watch.php';

if ( is_admin() ) {
	require_once DFLS_DIR . 'includes/admin/class-dfls-admin.php';
	require_once DFLS_DIR . 'includes/admin/class-dfls-admin-brain.php';
}

register_activation_hook( __FILE__, array( 'DFLS_Install', 'activate' ) );
register_deactivation_hook( __FILE__, array( 'DFLS_Install', 'deactivate' ) );

add_action( 'plugins_loaded', 'dfls_boot', 5 );

/**
 * Boot the plugin. Translations load automatically (WordPress 4.6+).
 */
function dfls_boot() {
	DFLS_Plugin::instance();

	// Upgrades write translated notes, so they wait until translations can load.
	add_action( 'init', array( 'DFLS_Install', 'maybe_upgrade' ), 1 );

	/**
	 * Fires once the free plugin is fully loaded. The Pro add-on hooks here.
	 */
	do_action( 'dfls_loaded' );
}
