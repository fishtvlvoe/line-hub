<?php
/**
 * Line Hub LIFF entry point for Voice Hub product listing.
 *
 * Loads the voice-hub LIFF page through hooks only — never instantiates
 * VoiceHub internal classes directly.
 *
 * @package LineHub
 */

namespace LineHub\Liff;

if (!defined('ABSPATH')) {
    exit;
}

class VoiceProductEntry {

    public static function register(): void {
        add_action('init', [self::class, 'register_routes'], 16);
        add_action('parse_request', [self::class, 'intercept'], 1);
        add_action('template_redirect', [self::class, 'handle'], 10);
    }

    public static function register_routes(): void {
        add_rewrite_rule('^line-hub/liff/voice-product/?$', 'index.php?line_hub_voice_product=1', 'top');
        add_filter('query_vars', function ($vars) {
            $vars[] = 'line_hub_voice_product';
            return $vars;
        });
    }

    public static function entry_url(): string {
        return home_url('/line-hub/liff/voice-product/');
    }

    public static function intercept(\WP $wp): void {
        $request = trim($wp->request ?? '', '/');
        if ($request !== 'line-hub/liff/voice-product') {
            return;
        }
        $wp->query_vars['line_hub_voice_product'] = '1';
        self::dispatch();
        exit;
    }

    public static function handle(): void {
        if (empty(get_query_var('line_hub_voice_product'))) {
            return;
        }
        self::dispatch();
        exit;
    }

    /**
     * Prefer voice-hub's render action; fall back to redirecting to its page URL filter.
     *
     * Login/auth is entirely voice-hub's own concern now — do NOT redirect
     * unauthenticated users to Line Hub's shared login LIFF here. That
     * redirect used to run inside the same LINE in-app browser session the
     * user opened via voice-hub's own LIFF app (2008791173-UOZHSLxN), and
     * switching to a different LIFF ID (the shared login LIFF) mid-session
     * is rejected by the LIFF SDK as "Invalid LIFF ID" — a LINE platform
     * limitation, not a bug in the redirect target itself. voice-hub's
     * `render()` (wired to voice_hub/liff/render below) already handles
     * both the unauthenticated and the authenticated-but-unbound cases via
     * its own bridge page (liff.init()+liff.login() with its own LIFF ID),
     * so it's safe — and correct — to dispatch to it unconditionally.
     */
    private static function dispatch(): void {
        // voice-hub registers: add_action('voice_hub/liff/render', ...)
        if (has_action('voice_hub/liff/render')) {
            do_action('voice_hub/liff/render');
            return;
        }

        $page_url = apply_filters('voice_hub/liff/page_url', '');
        if (is_string($page_url) && $page_url !== '') {
            wp_safe_redirect($page_url);
            return;
        }

        wp_die(
            esc_html__('Voice Hub is not active. Please activate the Voice Hub plugin.', 'buygo-hub-for-line'),
            esc_html__('Voice Hub unavailable', 'buygo-hub-for-line'),
            ['response' => 503]
        );
    }
}
