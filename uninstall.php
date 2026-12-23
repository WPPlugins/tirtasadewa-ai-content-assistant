<?php
/**
 * Uninstall: hapus opsi dan meta plugin. Konten artikel tidak disentuh.
 *
 * @package TirtaSadewa_AI_Content_Assistant
 */

if ( ! defined( 'WP_UNINSTALL_PLUGIN' ) ) { exit; }

delete_option( 'taca_settings' );
delete_option( 'taca_style_dna' );
delete_option( 'taca_heal_queue' );
foreach ( array( 'db_version', 'webhook_url', 'webhook_secret' ) as $taca_agentf_opt ) {
	delete_option( 'taca_agentf_' . $taca_agentf_opt );
}
global $wpdb;
// phpcs:ignore WordPress.DB.DirectDatabaseQuery -- uninstall cleanup of own tables.
foreach ( array( 'tokens', 'tasks', 'approvals', 'audit', 'rate' ) as $taca_agentf_table ) {
	// phpcs:ignore WordPress.DB.DirectDatabaseQuery, WordPress.DB.PreparedSQL -- table name is built from the plugin's own fixed prefix.
	$wpdb->query( 'DROP TABLE IF EXISTS ' . $wpdb->prefix . 'taca_agentf_' . $taca_agentf_table );
}
wp_clear_scheduled_hook( 'taca_heal_weekly_scan' );
wp_clear_scheduled_hook( 'taca_recheck_scheduled' );
foreach ( array( '_taca_meta_description', '_taca_focus_keyword', '_taca_faq_schema', '_taca_article_schema', '_taca_social_meta', '_taca_fact_guard', '_taca_excel_hash', '_taca_excel_source', '_taca_seo_gate', '_taca_schedule_warning', '_taca_generated_article' ) as $taca_meta_key ) {
	delete_post_meta_by_key( $taca_meta_key );
}
