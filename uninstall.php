<?php
/**
 * Uninstall: drop tables and options unless keep_data is set.
 *
 * @package Stalemender
 */

defined( 'WP_UNINSTALL_PLUGIN' ) || exit;

$stalemender_settings = get_option( 'stalemender_settings', array() );
if ( ! empty( $stalemender_settings['keep_data'] ) ) {
	return;
}

global $wpdb;
foreach ( array( 'scores', 'links', 'notes', 'scans', 'ai_usage' ) as $stalemender_table ) {
	$wpdb->query( $wpdb->prepare( 'DROP TABLE IF EXISTS %i', $wpdb->prefix . 'stalemender_' . $stalemender_table ) ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery
}
foreach ( array( 'stalemender_settings', 'stalemender_db_version', 'stalemender_scan_state', 'stalemender_gsc_credentials', 'stalemender_ai_key', 'stalemender_activated_at', 'stalemender_outbound_blocked', 'stalemender_gsc_last_sync', 'stalemender_gsc_unmatched', 'stalemender_scan_failures', 'stalemender_score_history' ) as $stalemender_option ) {
	delete_option( $stalemender_option );
}
delete_metadata( 'user', 0, 'stalemender_saved_views', '', true );
delete_metadata( 'user', 0, 'stalemender_dismissed_notices', '', true );
delete_metadata( 'post', 0, '_stalemender_ignored_mentions', '', true );
foreach ( array( 'stalemender_gsc_sync', 'stalemender_digest', 'stalemender_prune' ) as $stalemender_hook ) {
	wp_clear_scheduled_hook( $stalemender_hook );
}
wp_clear_scheduled_hook( 'stalemender_audit_batch' );
delete_option( 'stalemender_batch_lock' );
if ( function_exists( 'as_unschedule_all_actions' ) ) {
	as_unschedule_all_actions( 'stalemender_audit_batch' );
}
// The bundled Action Scheduler is not loaded during uninstall, so remove our queued rows directly when its tables exist.
$stalemender_as_actions = $wpdb->prefix . 'actionscheduler_actions';
$stalemender_as_logs    = $wpdb->prefix . 'actionscheduler_logs';
$stalemender_as_groups  = $wpdb->prefix . 'actionscheduler_groups';
if ( $wpdb->get_var( $wpdb->prepare( 'SHOW TABLES LIKE %s', $stalemender_as_actions ) ) === $stalemender_as_actions ) { // phpcs:ignore WordPress.DB.DirectDatabaseQuery
	$stalemender_action_ids = $wpdb->get_col( $wpdb->prepare( 'SELECT action_id FROM %i WHERE hook = %s', $stalemender_as_actions, 'stalemender_audit_batch' ) ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery
	foreach ( array_map( 'intval', (array) $stalemender_action_ids ) as $stalemender_action_id ) {
		$wpdb->delete( $stalemender_as_logs, array( 'action_id' => $stalemender_action_id ), array( '%d' ) ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery
		$wpdb->delete( $stalemender_as_actions, array( 'action_id' => $stalemender_action_id ), array( '%d' ) ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery
	}
	$wpdb->delete( $stalemender_as_groups, array( 'slug' => 'stalemender' ), array( '%s' ) ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery
}
$wpdb->query( $wpdb->prepare( 'DELETE FROM %i WHERE option_name LIKE %s OR option_name LIKE %s', $wpdb->options, $wpdb->esc_like( '_transient_stalemender_' ) . '%', $wpdb->esc_like( '_transient_timeout_stalemender_' ) . '%' ) ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery
