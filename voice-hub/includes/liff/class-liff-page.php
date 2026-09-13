<?php
/**
 * Voice product listing LIFF page routes and render.
 *
 * @package VoiceHub
 */

namespace VoiceHub\Liff;

use VoiceHub\Services\LineUserGuard;

if (!defined('ABSPATH')) {
    exit;
}

class LiffPage {

    public static function register_routes(): void {
        add_rewrite_rule('^voice-hub/liff/?$', 'index.php?voice_hub_liff=1', 'top');
        add_filter('query_vars', function ($vars) {
            $vars[] = 'voice_hub_liff';
            return $vars;
        });
    }

    public static function page_url(): string {
        return home_url('/voice-hub/liff/');
    }

    /**
     * Hook filter: voice_hub/liff/page_url
     */
    public static function filter_page_url($url = '') {
        return self::page_url();
    }

    public static function intercept_request(\WP $wp): void {
        $request = trim($wp->request ?? '', '/');
        if ($request !== 'voice-hub/liff') {
            return;
        }
        $wp->query_vars['voice_hub_liff'] = '1';
        self::render();
        exit;
    }

    public static function handle_request(): void {
        if (empty(get_query_var('voice_hub_liff'))) {
            return;
        }
        self::render();
        exit;
    }

    public static function render(): void {
        if (!is_user_logged_in()) {
            // Prefer Line Hub LIFF login when available (hook-only, no class instantiation).
            $login_url = apply_filters(
                'line_hub/liff/login_url',
                home_url('/line-hub/liff/?redirect=' . rawurlencode(self::page_url()))
            );
            wp_safe_redirect($login_url);
            exit;
        }

        $user_id = get_current_user_id();
        $line_uid = LineUserGuard::resolve_line_uid($user_id);
        if ($line_uid === '') {
            $login_url = apply_filters(
                'line_hub/liff/login_url',
                home_url('/line-hub/liff/?redirect=' . rawurlencode(self::page_url()))
            );
            wp_safe_redirect($login_url);
            exit;
        }

        $ver = defined('VOICE_HUB_VERSION') ? VOICE_HUB_VERSION : '0.1.0';
        wp_enqueue_style('voice-hub-product', VOICE_HUB_URL . 'assets/css/voice-product.css', [], $ver);
        wp_enqueue_script('voice-hub-schema', VOICE_HUB_URL . 'assets/js/product-schema.js', [], $ver, true);
        wp_enqueue_script('voice-hub-client', VOICE_HUB_URL . 'assets/js/voice-agent-client.js', ['voice-hub-schema'], $ver, true);
        wp_enqueue_script('voice-hub-page', VOICE_HUB_URL . 'assets/js/voice-product-page.js', ['voice-hub-client'], $ver, true);
        wp_localize_script('voice-hub-page', 'voiceHubConfig', [
            'restUrl' => esc_url_raw(rest_url('voice-hub/v1')),
            'nonce' => wp_create_nonce('wp_rest'),
            'userId' => $user_id,
        ]);

        include VOICE_HUB_PATH . 'templates/voice-product-listing.php';
    }
}
