<?php
/**
 * Voice Hub plugin bootstrap.
 *
 * @package VoiceHub
 */

namespace VoiceHub;

use VoiceHub\Api\ProductApi;
use VoiceHub\Api\SessionApi;
use VoiceHub\Liff\LiffPage;

if (!defined('ABSPATH')) {
    exit;
}

final class Plugin {

    private static ?Plugin $instance = null;

    public static function instance(): Plugin {
        if (self::$instance === null) {
            self::$instance = new self();
        }
        return self::$instance;
    }

    private function __construct() {}

    public function init(): void {
        add_action('rest_api_init', [SessionApi::class, 'register_routes']);
        add_action('rest_api_init', [ProductApi::class, 'register_routes']);
        add_action('init', [LiffPage::class, 'register_routes'], 15);
        add_action('template_redirect', [LiffPage::class, 'handle_request'], 10);
        add_action('parse_request', [LiffPage::class, 'intercept_request'], 1);

        // Hook-only entry for consumers (Line Hub must not `new` VoiceHub classes).
        add_filter('voice_hub/liff/page_url', [LiffPage::class, 'filter_page_url']);
        add_action('voice_hub/liff/render', [LiffPage::class, 'render']);
    }
}
