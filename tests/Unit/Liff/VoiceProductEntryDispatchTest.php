<?php
/**
 * VoiceProductEntry::dispatch() 單元測試
 *
 * 涵蓋 voice-agent-line-bgo-integration change 的第二輪 Fix：
 * `/line-hub/liff/voice-product/` 這條入口原本未登入時也會伺服器端
 * redirect 去共用登入 LIFF，跟 voice-hub 自己的 /voice-hub/liff/
 * 入口一樣會撞到「同一個 LIFF in-app browser session 不能切換
 * liffId」的平台限制。修法：不再檢查 is_user_logged_in()，一律
 * dispatch 給 voice_hub/liff/render（voice-hub 自己的 LiffPage::render()
 * 已經處理未登入 / 未綁定的橋接頁邏輯）。
 *
 * @package LineHub\Tests
 */

namespace LineHub\Tests\Unit\Liff;

use LineHub\Liff\VoiceProductEntry;
use LineHubTestWpDieException;
use Yoast\PHPUnitPolyfills\TestCases\TestCase;

class VoiceProductEntryDispatchTest extends TestCase {

    private $reflection_dispatch;

    protected function set_up() {
        parent::set_up();
        $GLOBALS['mock_home_url_base'] = 'https://one.buygo.me';
        $GLOBALS['mock_has_action'] = [];
        $GLOBALS['mock_actions'] = [];
        $GLOBALS['mock_redirects'] = [];
        $GLOBALS['mock_filter_returns'] = [];

        $ref = new \ReflectionClass(VoiceProductEntry::class);
        $this->reflection_dispatch = $ref->getMethod('dispatch');
    }

    private function dispatch(): void {
        $this->reflection_dispatch->invoke(null);
    }

    public function test_dispatch_delegates_to_voice_hub_render_action_even_when_not_logged_in() {
        // 這是這次修復的核心斷言：即使 is_user_logged_in() 會是 false，
        // dispatch() 也絕對不能再自己伺服器端 redirect 去共用登入 LIFF
        // —— 必須整段交給 voice_hub/liff/render 自己的橋接頁處理。
        $GLOBALS['mock_has_action']['voice_hub/liff/render'] = true;

        $this->dispatch();

        $this->assertSame([], $GLOBALS['mock_redirects'], 'dispatch() 不該再自己發出任何 redirect');
        $fired = array_column($GLOBALS['mock_actions'], 'tag');
        $this->assertContains('voice_hub/liff/render', $fired);
    }

    public function test_dispatch_never_redirects_to_shared_login_liff_url() {
        $GLOBALS['mock_has_action']['voice_hub/liff/render'] = true;

        $this->dispatch();

        $this->assertSame([], $GLOBALS['mock_redirects']);
        foreach ($GLOBALS['mock_redirects'] as $url) {
            $this->assertStringNotContainsString('line-hub/liff/?redirect', $url);
        }
    }

    public function test_dispatch_falls_back_to_page_url_redirect_when_render_action_not_registered() {
        $GLOBALS['mock_has_action']['voice_hub/liff/render'] = false;
        $GLOBALS['mock_filter_returns']['voice_hub/liff/page_url'] = 'https://one.buygo.me/voice-hub/liff/';

        $this->dispatch();

        $this->assertSame(['https://one.buygo.me/voice-hub/liff/'], $GLOBALS['mock_redirects']);
    }

    public function test_dispatch_dies_when_voice_hub_completely_unavailable() {
        $GLOBALS['mock_has_action']['voice_hub/liff/render'] = false;
        $GLOBALS['mock_filter_returns']['voice_hub/liff/page_url'] = '';

        $this->expectException(LineHubTestWpDieException::class);
        $this->dispatch();
    }
}
