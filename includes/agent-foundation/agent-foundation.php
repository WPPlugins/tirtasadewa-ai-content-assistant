<?php
/**
 * TirtaSadewa Agent Foundation — loader pustaka pondasi AI Agent untuk plugin WordPress.
 *
 * Tanam folder ini di dalam plugin Anda (mis. includes/agent-foundation/),
 * lalu require berkas ini sekali:
 *
 *   require_once __DIR__ . '/includes/agent-foundation/agent-foundation.php';
 *
 *   $agent = new \TirtaSadewa\AgentFoundation\Foundation(array(...));
 *   $agent->register_action('status.read', array(...));
 *   $agent->init();
 *
 * PHP >= 7.4, WordPress >= 6.0, tanpa dependensi eksternal.
 * Tidak ada kredensial penyedia AI / pembuat plugin yang tertanam:
 * token & webhook selalu milik pengguna situs.
 */

if (!defined('ABSPATH') && !defined('TAF_ALLOW_STANDALONE') && php_sapi_name() !== 'cli') {
    exit;
}

if (!defined('TAF_FOUNDATION_VERSION')) {
    define('TAF_FOUNDATION_VERSION', '1.0.0');
}

if (!class_exists('Tirta\\AgentFoundation\\Foundation', false)) {
    require_once __DIR__ . '/src/AdminUi.php';
    require_once __DIR__ . '/src/Foundation.php';
}
