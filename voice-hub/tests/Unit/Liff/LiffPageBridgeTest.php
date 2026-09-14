<?php
/**
 * LiffPage — LIFF 登入橋接單元測試
 *
 * 涵蓋 voice-agent-line-bgo-integration change 的 Fix：
 * 未登入 / 尚未綁定 LINE 時不再伺服器端 redirect 去 Line Hub
 * 共用登入 LIFF（會在 LINE in-app browser 內撞到「同一個 webview
 * 不能切換 liffId」的平台限制），改成自己用 UOZHSLxN 做橋接頁，
 * 透過 line_hub/liff/verify_* filters 把 access token 交回
 * Line Hub 既有的驗證/建帳/綁定流程。
 *
 * @package VoiceHub\Tests
 */

namespace VoiceHub\Tests\Unit\Liff;

use VoiceHub\Liff\LiffPage;
use Yoast\PHPUnitPolyfills\TestCases\TestCase;

class LiffPageBridgeTest extends TestCase {

    protected function set_up() {
        parent::set_up();
        $GLOBALS['mock_home_url_base'] = 'https://one.buygo.me';
        $GLOBALS['mock_filter_returns'] = [];
        $GLOBALS['mock_filters'] = [];
    }

    public function test_liff_id_defaults_to_voice_hub_own_liff_app() {
        $this->assertSame('2008791173-UOZHSLxN', LiffPage::liff_id());
    }

    public function test_liff_id_is_overridable_via_filter() {
        $GLOBALS['mock_filter_returns']['voice_hub/liff/id'] = '2008791173-OVERRIDE';
        $this->assertSame('2008791173-OVERRIDE', LiffPage::liff_id());
    }

    public function test_bridge_config_uses_voice_hub_own_liff_id_not_the_shared_login_liff() {
        $config = LiffPage::bridge_config();

        // 這是這次修復的核心斷言：橋接設定給前端的 liffId 必須是
        // voice-hub 自己的 UOZHSLxN，絕對不能是共用登入 LIFF
        // 的 ZMdQOyKL —— 用錯 ID 就是這次真機卡住的根因重演。
        $this->assertSame('2008791173-UOZHSLxN', $config['liffId']);
        $this->assertNotSame('2008791173-ZMdQOyKL', $config['liffId']);
    }

    public function test_bridge_config_reads_verify_endpoint_and_nonce_from_line_hub_filters() {
        $GLOBALS['mock_filter_returns']['line_hub/liff/verify_endpoint'] = 'https://one.buygo.me/line-hub/liff/';
        $GLOBALS['mock_filter_returns']['line_hub/liff/verify_nonce'] = 'abc123nonce';
        $GLOBALS['mock_filter_returns']['line_hub/liff/sdk_url'] = 'https://one.buygo.me/wp-content/plugins/line-hub/assets/js/vendor/liff-sdk-2.24.0.js';

        $config = LiffPage::bridge_config();

        $this->assertSame('https://one.buygo.me/line-hub/liff/', $config['verifyUrl']);
        $this->assertSame('abc123nonce', $config['verifyNonce']);
        $this->assertStringContainsString('liff-sdk-2.24.0.js', $config['sdkUrl']);
    }

    public function test_bridge_config_redirect_points_back_to_voice_hub_own_page() {
        $config = LiffPage::bridge_config();
        $this->assertSame('https://one.buygo.me/voice-hub/liff/', $config['redirect']);
    }

    public function test_bridge_config_never_points_redirect_at_shared_login_liff_url() {
        $config = LiffPage::bridge_config();
        $this->assertStringNotContainsString('line-hub/liff', $config['redirect']);
    }
}
