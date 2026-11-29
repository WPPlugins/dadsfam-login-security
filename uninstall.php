<?php
/**
 * Removes everything DadsFam Login Security created, each item by name.
 *
 * @package DadsFam_Login_Security
 */

if ( ! defined( 'WP_UNINSTALL_PLUGIN' ) ) {
	exit;
}

global $wpdb;

// phpcs:disable WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching, WordPress.DB.DirectDatabaseQuery.SchemaChange -- removing this plugin's own two tables on uninstall.
$wpdb->query( "DROP TABLE IF EXISTS {$wpdb->prefix}dfls_lockouts" );
$wpdb->query( "DROP TABLE IF EXISTS {$wpdb->prefix}dfls_log" );
// phpcs:enable

delete_option( 'dfls_settings' );
delete_option( 'dfls_brain_helped' );
delete_option( 'dfls_brain_phrases' );
delete_option( 'dfls_brain_meant' );
delete_option( 'dfls_watch' );
delete_option( 'dfls_brain_names' );
delete_option( 'dfls_ap_caution' );
delete_option( 'dfls_version' );
delete_option( 'dfls_brain_model' );
delete_option( 'dfls_brain_nets' );
delete_option( 'dfls_brain_stats' );
delete_option( 'dfls_brain_seeded' );
delete_option( 'dfls_brain_tuning' );
delete_option( 'dfls_brain_names' );
delete_option( 'dfls_brain_spam_ips' );
delete_option( 'dfls_letter_sent' );
delete_transient( 'dfls_rhythm' );
delete_option( 'dfls_ap_state' );
delete_option( 'dfls_ap_bans' );
delete_option( 'dfls_ap_journal' );
delete_option( 'dfls_ap_passes' );
delete_option( 'dfls_doctor' );
delete_option( 'dfls_doctor_ver' );
delete_transient( 'dfls_ap_level' );
delete_transient( 'dfls_ap_review_lock' );

foreach ( array( 'dfls_prune_logs', 'dfls_autopilot_tick', 'dfls_doctor_daily' ) as $dfls_hook ) {
	wp_clear_scheduled_hook( $dfls_hook );
}

// Per-person records: sign-in addresses seen and the Brain's recognition data.
delete_metadata( 'user', 0, 'dfls_known_ips', '', true );
delete_metadata( 'user', 0, 'dfls_profile', '', true );
