<?php
/**
 * Fires when the user deletes the plugin from the WordPress admin.
 * Removes all data created by DadsFam Login Security.
 *
 * @package DadsFam_Login_Security
 */

// Exit if not called by WordPress uninstall.
if ( ! defined( 'WP_UNINSTALL_PLUGIN' ) ) {
	exit;
}

global $wpdb;

// Drop our tables.
$tables = array(
	$wpdb->prefix . 'dfls_lockouts',
	$wpdb->prefix . 'dfls_log',
);
foreach ( $tables as $table ) {
	// Table name is built from a trusted prefix + fixed string; safe to interpolate.
	$wpdb->query( "DROP TABLE IF EXISTS {$table}" ); // phpcs:ignore WordPress.DB.PreparedSQL.NotPrepared, WordPress.DB.PreparedSQL.InterpolatedNotPrepared, WordPress.DB.DirectDatabaseQuery -- table name is $wpdb->prefix plus a fixed string.
}

// Delete options.
delete_option( 'dfls_settings' );
delete_option( 'dfls_version' );

// Clear scheduled prune.
wp_clear_scheduled_hook( 'dfls_prune_logs' );

// Clean up any transient alert throttles (best effort).
$wpdb->query( "DELETE FROM {$wpdb->options} WHERE option_name LIKE '_transient_dfls_alert_%' OR option_name LIKE '_transient_timeout_dfls_alert_%'" ); // phpcs:ignore WordPress.DB.PreparedSQL.NotPrepared, WordPress.DB.DirectDatabaseQuery

// Remove per-user known-login IP history.
delete_metadata( 'user', 0, 'dfls_known_ips', '', true );
