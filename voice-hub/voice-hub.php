<?php
/**
 * Plugin Name: Voice Hub
 * Plugin URI: https://github.com/fishtvlvoe/line-hub
 * Description: Voice product listing for LINE LIFF — xAI Grok Voice Realtime session, photo capture, and confirmed product creation via BuyGo+1.
 * Version: 0.1.0
 * Requires at least: 6.5
 * Requires PHP: 8.1
 * Author: BuyGo
 * Author URI: https://buygo.me
 * License: GPL-2.0-or-later
 * License URI: https://www.gnu.org/licenses/gpl-2.0.html
 * Text Domain: voice-hub
 * Domain Path: /languages
 *
 * @package VoiceHub
 */

namespace VoiceHub;

if (!defined('ABSPATH')) {
    exit;
}

define('VOICE_HUB_VERSION', '0.1.0');
define('VOICE_HUB_FILE', __FILE__);
define('VOICE_HUB_PATH', plugin_dir_path(__FILE__));
define('VOICE_HUB_URL', plugin_dir_url(__FILE__));
define('VOICE_HUB_BASENAME', plugin_basename(__FILE__));

require_once VOICE_HUB_PATH . 'includes/autoload.php';

register_activation_hook(__FILE__, function () {
    if (!get_option('voice_hub_version')) {
        add_option('voice_hub_version', VOICE_HUB_VERSION);
    }

    flush_rewrite_rules();
});

register_deactivation_hook(__FILE__, function () {
    flush_rewrite_rules();
});

add_action('plugins_loaded', function () {
    Plugin::instance()->init();
}, 20);
