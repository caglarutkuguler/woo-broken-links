<?php
/**
 * Removes stored data, only when the shop asked for it.
 *
 * @package Megventure\Woo\BrokenLinks
 */

defined( 'WP_UNINSTALL_PLUGIN' ) || exit;

if ( function_exists( 'as_unschedule_all_actions' ) ) {
	as_unschedule_all_actions( '', array(), 'megv_bl' );
}

if ( 'yes' !== get_option( 'megv_bl_delete_data' ) ) {
	return;
}

global $wpdb;

foreach ( array( 'report', 'missing', 'redirect', 'link' ) as $megv_bl_table ) {
	$wpdb->query( $wpdb->prepare( 'DROP TABLE IF EXISTS %i', $wpdb->prefix . 'megv_bl_' . $megv_bl_table ) ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery
}

foreach ( array( 'product_button', 'notfound_button', 'footer_link', 'guests', 'ask_email', 'consent_text', 'log_404', 'log_bots', 'keep_query', 'ignore', 'max_404', 'days_404', 'max_reports', 'days_reports', 'hourly_reports', 'ceiling_noticed', 'external', 'weekly_scan', 'delete_data', 'schema', 'scan', 'summary_sent' ) as $megv_bl_key ) {
	delete_option( 'megv_bl_' . $megv_bl_key );
}

foreach ( array( 'megv_bl_report', 'megv_bl_summary', 'megv_bl_limit' ) as $megv_bl_mail ) {
	delete_option( 'woocommerce_' . $megv_bl_mail . '_settings' );
}
