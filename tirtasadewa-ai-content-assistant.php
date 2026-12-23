<?php
/**
 * Plugin Name:       TirtaSadewa AI Content Assistant
 * Plugin URI:        https://tirtasadewa.cv/wordpress-plugin-developer/
 * Description:       Complete AI content and SEO assistant: editor helpers, full SEO article generator (1,200-2,500 words), SEO-gated scheduling, bulk audit, topic clusters, self-healing content, fact guard, spreadsheet-to-SEO drafts, author style DNA, optional full-page templates, and an AI agent foundation. Works locally, with the WordPress core AI Client, or with your own OpenAI-compatible provider.
 * Version:           2.0.0
 * Author:            Rahman Tirta Anugrah
 * Author URI:        https://tirtasadewa.cv
 * License:           GPL-2.0-or-later
 * License URI:       https://www.gnu.org/licenses/gpl-2.0.html
 * Text Domain:       tirtasadewa-ai-content-assistant
 * Domain Path:       /languages
 * Requires at least: 6.0
 * Requires PHP:      7.4
 *
 * @package TirtaSadewa_AI_Content_Assistant
 */

if ( ! defined( 'ABSPATH' ) ) { exit; }

// Another edition of this plugin shares the same class names; running both
// would fatal, so this copy stands down with an explanation instead.
if ( class_exists( 'TACA_Settings' ) ) {
	add_action( 'admin_notices', static function () {
		echo '<div class="notice notice-warning"><p>' . esc_html__( 'TirtaSadewa AI Content Assistant: another edition of this plugin is already active. Please deactivate the other edition so this one can run. Your settings and post meta are kept.', 'tirtasadewa-ai-content-assistant' ) . '</p></div>';
	} );
	return;
}

define( 'TACA_VERSION', '2.0.0' );
define( 'TACA_FILE', __FILE__ );
define( 'TACA_DIR', plugin_dir_path( __FILE__ ) );
define( 'TACA_URL', plugin_dir_url( __FILE__ ) );

require_once TACA_DIR . 'includes/class-settings.php';
require_once TACA_DIR . 'includes/class-local-engine.php';
require_once TACA_DIR . 'includes/class-seo.php';
require_once TACA_DIR . 'includes/class-pro.php';
require_once TACA_DIR . 'includes/class-ai-client.php';
require_once TACA_DIR . 'includes/class-editor.php';
require_once TACA_DIR . 'includes/class-ajax.php';
require_once TACA_DIR . 'includes/class-audit.php';
require_once TACA_DIR . 'includes/class-schedule.php';
require_once TACA_DIR . 'includes/class-template.php';
require_once TACA_DIR . 'includes/class-article.php';
require_once TACA_DIR . 'includes/class-intelligence.php';
require_once TACA_DIR . 'includes/class-agent-foundation.php';

add_action( 'plugins_loaded', static function () {
	TACA_Settings::init();
	TACA_Editor::init();
	TACA_Ajax::init();
	TACA_Pro::init();
	TACA_Audit::init();
	TACA_Schedule::init();
	TACA_Template::init();
	TACA_Article::init();
	TACA_Intelligence::init();
	TACA_Agent_Foundation::init();
} );

register_activation_hook( __FILE__, static function () {
	if ( false === get_option( 'taca_settings' ) ) {
		add_option( 'taca_settings', array(
			'base_url' => 'https://api.openai.com/v1',
			'api_key'  => '',
			'model'    => 'gpt-4o-mini',
			'social'   => 1,
			'article'  => 1,
			// Templates replace the theme's front end, so they are opt-in:
			// never switch a site's appearance on activation or upgrade.
			'template' => 0,
			'tpl_style' => 'klasik',
			'tpl_accent' => '#2563eb',
			'tpl_header' => '#0f2a5c',
		) );
	}
} );

register_deactivation_hook( __FILE__, static function () {
	wp_clear_scheduled_hook( 'taca_recheck_scheduled' );
	wp_clear_scheduled_hook( 'taca_heal_weekly_scan' );
} );

add_filter( 'plugin_action_links_' . plugin_basename( __FILE__ ), static function ( $links ) {
	$links[] = '<a href="' . esc_url( admin_url( 'admin.php?page=tirtasadewa-ai-content-assistant-audit' ) ) . '">' . esc_html__( 'Audit SEO', 'tirtasadewa-ai-content-assistant' ) . '</a>';
	$links[] = '<a href="' . esc_url( admin_url( 'admin.php?page=tirtasadewa-ai-content-assistant-settings' ) ) . '">' . esc_html__( 'Pengaturan', 'tirtasadewa-ai-content-assistant' ) . '</a>';
	return $links;
} );
