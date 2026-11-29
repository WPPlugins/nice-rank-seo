<?php
/**
 * Removes everything this plugin stored: its tables, options, scheduled tasks and per-page scan data.
 * Search titles and descriptions written into another SEO plugin's fields belong to that plugin and stay.
 */

if ( ! defined( 'WP_UNINSTALL_PLUGIN' ) ) {
	exit;
}

global $wpdb;

$wpdb->query( "DROP TABLE IF EXISTS {$wpdb->prefix}nrseo_leads" ); // phpcs:ignore WordPress.DB
$wpdb->query( "DROP TABLE IF EXISTS {$wpdb->prefix}nrseo_links" ); // phpcs:ignore WordPress.DB
$wpdb->query( "DROP TABLE IF EXISTS {$wpdb->prefix}nrseo_redirects" ); // phpcs:ignore WordPress.DB
$wpdb->query( "DROP TABLE IF EXISTS {$wpdb->prefix}nrseo_404" ); // phpcs:ignore WordPress.DB

foreach ( array( 'nrseo_settings', 'nrseo_connection', 'nrseo_db_version', 'nrseo_scan_state', 'nrseo_pages_cache', 'nrseo_heartbeat', 'nrseo_seo', 'nrseo_drafts_checked', 'nrseo_robots', 'nrseo_local', 'nrseo_import_last', 'nrseo_integrations', 'nrseo_welcome' ) as $nrseo_option ) {
	delete_option( $nrseo_option );
}
foreach ( array( '_nrseo_scan', '_nrseo_issues', '_nrseo_words', '_nrseo_title_hash', '_nrseo_desc_hash', '_nrseo_title', '_nrseo_description', '_nrseo_keyword', '_nrseo_noindex', '_nrseo_social', '_nrseo_social_state', '_nrseo_social_tries', '_nrseo_social_reason', '_nrseo_social_url' ) as $nrseo_key ) {
	delete_post_meta_by_key( $nrseo_key );
}
delete_metadata( 'user', 0, 'nrseo_pair_state', '', true );
foreach ( array( 'nrseo_sync_leads', 'nrseo_daily', 'nrseo_scan_batch', 'nrseo_social_send' ) as $nrseo_hook ) {
	wp_clear_scheduled_hook( $nrseo_hook );
}
