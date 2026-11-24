<?php
/**
 * Uninstall: remove the plugin's options, tables and transients.
 *
 * Only exact names and the plugin's own prefixes are removed (never a broad
 * "sellai_%" pattern), so other Sell.AI plugins keep their data.
 *
 * @package SellAI_Svc
 */

defined( 'WP_UNINSTALL_PLUGIN' ) || exit;

global $wpdb;

foreach ( array( 'sellai_svc_settings', 'sellai_svc_db_version', 'sellai_svc_last_api_error', 'sellai_svc_daily_usage', 'sellai_svc_services' ) as $sellai_svc_option ) {
	delete_option( $sellai_svc_option );
}

// phpcs:disable WordPress.DB.DirectDatabaseQuery,WordPress.DB.DirectDatabaseQuery.SchemaChange
foreach ( array( 'messages', 'conversations', 'enquiries', 'knowledge' ) as $sellai_svc_table ) {
	$wpdb->query( $wpdb->prepare( 'DROP TABLE IF EXISTS %i', $wpdb->prefix . 'sellai_svc_' . $sellai_svc_table ) );
}
$wpdb->query(
	$wpdb->prepare(
		'DELETE FROM %i WHERE option_name LIKE %s OR option_name LIKE %s',
		$wpdb->options,
		$wpdb->esc_like( '_transient_sellaisvc_' ) . '%',
		$wpdb->esc_like( '_transient_timeout_sellaisvc_' ) . '%'
	)
);
// phpcs:enable

wp_clear_scheduled_hook( 'sellai_svc_cleanup' );
