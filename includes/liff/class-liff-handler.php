<?php
/**
 * LIFF Handler
 *
 * 處理 LIFF 登入流程：路由分發、頁面渲染
 * 用戶驗證和建帳邏輯委派給 LiffUserProcessor
 *
 * @package LineHub
 */

namespace LineHub\Liff;

use LineHub\Services\SettingsService;
use LineHub\Services\UserService;

if (!defined('ABSPATH')) {
    exit;
}

/**
 * LiffHandler 類別
 *
 * LIFF 登入流程：
 * 1. GET  /line-hub/liff/           → 渲染 LIFF 頁面（含 LIFF SDK）
 * 2. POST /line-hub/liff/           → 驗證 Access Token（委派 LiffUserProcessor）
 * 3. POST /line-hub/liff/ (email)   → 收到 Email 後建立帳號（委派 LiffUserProcessor）
 */
class LiffHandler {

    private LiffUserProcessor $processor;

    public function __construct() {
        $this->processor = new LiffUserProcessor($this);
    }

    /**
     * 處理 LIFF 請求
     */
    public function handleRequest(): void {
        // phpcs:ignore WordPress.PHP.DevelopmentFunctions.error_log_error_log
        error_log('[LINE Hub] LIFF handleRequest: method=' . sanitize_text_field(wp_unslash($_SERVER['REQUEST_METHOD'] ?? 'unknown')) . ' logged_in=' . (is_user_logged_in() ? 'yes' : 'no'));

        // phpcs:ignore WordPress.Security.ValidatedSanitizedInput.InputNotValidated
        if ($_SERVER['REQUEST_METHOD'] === 'POST') {
            // phpcs:ignore WordPress.Security.NonceVerification.Missing -- Routing only; nonce verified in LiffUserProcessor::handleEmailSubmit() / handleVerify()
            if (!empty($_POST['liff_email_token'])) {
                $this->processor->handleEmailSubmit();
                return;
            }
            $this->processor->handleVerify();
            return;
        }

        $this->renderPage();
    }

    /**
     * 渲染 LIFF 登入頁面
     */
    private function renderPage(): void {
        $liff_id = SettingsService::get('general', 'liff_id', '');

        if (empty($liff_id)) {
            wp_die(
                esc_html__('LIFF is not configured. Please contact the administrator.', 'buygo-hub-for-line'),
                esc_html__('Configuration Error', 'buygo-hub-for-line'),
                ['response' => 500]
            );
        }

        // phpcs:ignore WordPress.Security.NonceVerification.Recommended -- Public LIFF page, redirect is validated by resolveRedirectUrl() via wp_validate_redirect()
        $redirect = isset($_GET['redirect']) ? sanitize_text_field(wp_unslash($_GET['redirect'])) : '';
        if (empty($redirect) && !empty($_COOKIE['liff_redirect'])) {
            $redirect = sanitize_text_field(wp_unslash($_COOKIE['liff_redirect']));
            setcookie('liff_redirect', '', time() - 3600, '/', '', is_ssl(), true);
        }
        $redirect = $this->resolveRedirectUrl($redirect);

        // 已登入且已綁定 → 直接重定向
        if (is_user_logged_in()) {
            $current_user_id = get_current_user_id();
            if (UserService::hasDirectBinding($current_user_id)) {
                wp_safe_redirect($redirect);
                exit;
            }
        }

        $nonce = wp_create_nonce('line_hub_liff_verify');

        // 註冊樣式和腳本（模板中透過 wp_head/wp_footer 輸出）
        $lh_ver = defined('LINE_HUB_VERSION') ? LINE_HUB_VERSION : '1.0.0';
        wp_enqueue_style('line-hub-liff-login', plugins_url('assets/css/liff-login.css', dirname(dirname(__FILE__))), [], $lh_ver);
        // LIFF SDK 2.20.0–2.31.0 已於 2026-11-25 由 LINE 停用（固定版網址回 403、自放檔 liff.login() 回 400），
        // 一律載 edge/2 最新版；不要把 SDK 檔複製進外掛，否則安全更新進不來。
        wp_enqueue_script('line-sdk', 'https://static.line-scdn.net/liff/edge/2/sdk.js', [], null, true);
        wp_enqueue_script('line-hub-liff-login', plugins_url('assets/js/liff-login.js', dirname(dirname(__FILE__))), ['line-sdk'], $lh_ver, true);
        wp_localize_script('line-hub-liff-login', 'lineHubLiffConfig', [
            'liffId'   => $liff_id,
            'redirect' => $redirect,
        ]);

        include LINE_HUB_PATH . 'includes/liff/liff-template.php';
        exit;
    }

    /**
     * 渲染 Email 收集表單
     */
    public function renderEmailForm(
        string $token,
        string $display_name,
        string $picture_url,
        string $redirect,
        string $error = ''
    ): void {
        $nonce = wp_create_nonce('line_hub_liff_email');

        // 註冊樣式和腳本（模板中透過 wp_head/wp_footer 輸出）
        $lh_ver = defined('LINE_HUB_VERSION') ? LINE_HUB_VERSION : '1.0.0';
        wp_enqueue_style('line-hub-liff-email', plugins_url('assets/css/liff-email.css', dirname(dirname(__FILE__))), [], $lh_ver);
        wp_enqueue_script('line-hub-liff-email', plugins_url('assets/js/liff-email.js', dirname(dirname(__FILE__))), [], $lh_ver, true);

        include LINE_HUB_PATH . 'includes/liff/liff-email-template.php';
        exit;
    }

    /**
     * 將 redirect 參數轉為完整的絕對 URL
     */
    public function resolveRedirectUrl(string $redirect): string {
        $redirect = trim($redirect);

        if (empty($redirect)) {
            return home_url('/');
        }

        if (strpos($redirect, 'http') !== 0) {
            $redirect = home_url($redirect);
        }

        return wp_validate_redirect($redirect, home_url('/'));
    }

    /**
     * 回應錯誤
     */
    public function respondError(string $message): void {
        // phpcs:ignore WordPress.PHP.DevelopmentFunctions.error_log_error_log
        error_log('[LINE Hub] LIFF error: ' . $message);

        wp_die(
            esc_html($message),
            esc_html__('Login Failed', 'buygo-hub-for-line'),
            ['response' => 400, 'back_link' => true]
        );
    }
}
