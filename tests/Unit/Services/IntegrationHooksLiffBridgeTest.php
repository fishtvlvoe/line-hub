<?php
/**
 * IntegrationHooks — LIFF 登入橋接 filters 單元測試
 *
 * 涵蓋 voice-agent-line-bgo-integration change 的 Fix：
 * 讓有自己 LIFF app 的外掛（如 voice-hub）不必被伺服器端 redirect
 * 到 Line Hub 共用登入 LIFF（會撞到「同一個 LIFF in-app browser
 * session 內不能切換 LIFF ID」的平台限制），改成自己完成
 * liff.init()+liff.login() 後，用一般 HTML form POST 把
 * access token 交回這裡新增的三個 filter 對外提供的端點/nonce。
 *
 * @package LineHub\Tests
 */

namespace LineHub\Tests\Unit\Services;

use LineHub\Services\IntegrationHooks;
use Yoast\PHPUnitPolyfills\TestCases\TestCase;

class IntegrationHooksLiffBridgeTest extends TestCase {

    protected function set_up() {
        parent::set_up();
        $GLOBALS['mock_home_url_base'] = 'https://one.buygo.me';
    }

    public function test_filter_liff_verify_endpoint_returns_line_hub_liff_url() {
        $endpoint = IntegrationHooks::filter_liff_verify_endpoint('');
        $this->assertSame('https://one.buygo.me/line-hub/liff/', $endpoint);
    }

    public function test_filter_liff_verify_nonce_returns_nonce_for_verify_action() {
        $nonce = IntegrationHooks::filter_liff_verify_nonce('');
        $this->assertSame(wp_create_nonce('line_hub_liff_verify'), $nonce);
        $this->assertNotSame('', $nonce);
    }

    public function test_filter_liff_sdk_url_points_at_local_vendored_sdk_file() {
        $sdk_url = IntegrationHooks::filter_liff_sdk_url('');
        $this->assertStringEndsWith('assets/js/vendor/liff-sdk-2.24.0.js', $sdk_url);
        $this->assertStringStartsWith(LINE_HUB_URL, $sdk_url);
    }

    public function test_init_registers_all_three_liff_bridge_filters() {
        // add_filter() 在單元測試 bootstrap 是 no-op（只回傳 true），
        // 這裡只驗證 init() 呼叫過程不會拋錯、且三個 filter 方法本身可用。
        IntegrationHooks::init();
        $this->assertTrue(method_exists(IntegrationHooks::class, 'filter_liff_verify_endpoint'));
        $this->assertTrue(method_exists(IntegrationHooks::class, 'filter_liff_verify_nonce'));
        $this->assertTrue(method_exists(IntegrationHooks::class, 'filter_liff_sdk_url'));
    }
}
