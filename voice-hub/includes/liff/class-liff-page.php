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

    /**
     * Voice Hub 自己的 LIFF app ID（Endpoint URL 指向 /voice-hub/liff/）。
     * 可用 filter 覆寫，不需要另外做後台設定頁。
     */
    private const LIFF_ID = '2008791173-UOZHSLxN';

    public static function liff_id(): string {
        return (string) apply_filters('voice_hub/liff/id', self::LIFF_ID);
    }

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
            self::render_bridge();
            return;
        }

        $user_id = get_current_user_id();
        $line_uid = LineUserGuard::resolve_line_uid($user_id);
        if ($line_uid === '') {
            self::render_bridge();
            return;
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

    /**
     * 未登入 / 尚未綁定 LINE 時的橋接頁設定。
     *
     * 不能再用伺服器端 redirect 把使用者導去 Line Hub 共用登入 LIFF
     * （2008791173-ZMdQOyKL）——使用者是從這個 LIFF app 自己的
     * https://liff.line.me/2008791173-UOZHSLxN 進來的，在 LINE App
     * 內建瀏覽器（LIFF in-app browser）裡，同一個 webview session
     * 只能綁定第一次進入時的 LIFF ID，中途換成另一個 LIFF ID 呼叫
     * liff.init() 會被 LIFF SDK 拒絕，丟出「Invalid LIFF ID」
     * （這是 LINE 平台本身的限制，不是設定值或程式碼寫錯）。
     *
     * 改成：voice-hub 自己用 UOZHSLxN 做 liff.init()+liff.login()，
     * 登入完成後把 access token 用一般 HTML form POST 交回 Line Hub
     * 既有的驗證/建帳/綁定端點（line_hub/liff/verify_* filters），
     * 全程都不再對同一個 webview 呼叫第二個 liffId 的 init()。
     *
     * @return array{liffId:string,verifyUrl:string,verifyNonce:string,sdkUrl:string,redirect:string}
     */
    public static function bridge_config(): array {
        return [
            'liffId'      => self::liff_id(),
            'verifyUrl'   => (string) apply_filters('line_hub/liff/verify_endpoint', ''),
            'verifyNonce' => (string) apply_filters('line_hub/liff/verify_nonce', ''),
            'sdkUrl'      => (string) apply_filters('line_hub/liff/sdk_url', ''),
            'redirect'    => self::page_url(),
        ];
    }

    private static function render_bridge(): void {
        $config = self::bridge_config();

        if ($config['verifyUrl'] === '' || $config['sdkUrl'] === '') {
            wp_die(
                esc_html__('Voice Hub 需要 Line Hub 外掛才能完成 LINE 登入，請聯絡管理員確認 Line Hub 是否已啟用。', 'voice-hub'),
                esc_html__('LINE 登入設定錯誤', 'voice-hub'),
                ['response' => 500]
            );
        }

        $ver = defined('VOICE_HUB_VERSION') ? VOICE_HUB_VERSION : '0.1.0';
        wp_enqueue_script('voice-hub-liff-sdk', $config['sdkUrl'], [], '2.24.0', true);
        wp_enqueue_script('voice-hub-liff-bridge', VOICE_HUB_URL . 'assets/js/liff-bridge.js', ['voice-hub-liff-sdk'], $ver, true);
        wp_localize_script('voice-hub-liff-bridge', 'voiceHubLiffBridgeConfig', $config);

        include VOICE_HUB_PATH . 'templates/liff-bridge.php';
        exit;
    }
}
