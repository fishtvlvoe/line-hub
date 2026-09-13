<?php
/**
 * SessionService + usage cap unit tests.
 *
 * @package VoiceHub\Tests
 */

namespace VoiceHub\Tests\Unit\Services;

use VoiceHub\Services\SessionService;
use VoiceHub\Services\SettingsService;
use VoiceHub\Services\UsageCapService;
use Yoast\PHPUnitPolyfills\TestCases\TestCase;

class SessionServiceTest extends TestCase {

    private string $apiKey = 'site-xai-api-key-NEVER-LEAK';

    protected function set_up() {
        parent::set_up();
        $GLOBALS['mock_options'] = [];
        $GLOBALS['mock_http_responses'] = [];
        UsageCapService::set_cas_override(null);
        SettingsService::set('xai_api_key', $this->apiKey);
        SettingsService::set('usage_cap', 2);
        SettingsService::set('usage_period', 'month');
    }

    protected function tear_down() {
        UsageCapService::set_cas_override(null);
        parent::tear_down();
    }

    public function test_successful_session_never_leaks_api_key() {
        $expires = time() + 900;
        $result = SessionService::create_session(function () use ($expires) {
            return [
                'response' => ['code' => 200],
                'body' => json_encode(['value' => 'ephemeral-secret', 'expires_at' => $expires]),
                'headers' => [],
            ];
        });

        $this->assertIsArray($result);
        $this->assertSame('ephemeral-secret', $result['clientSecret']);
        $this->assertSame($expires, $result['expiresAt']);

        $encoded = json_encode($result);
        $this->assertStringNotContainsString($this->apiKey, $encoded);
        $this->assertArrayNotHasKey('xai_api_key', $result);
        $this->assertArrayNotHasKey('apiKey', $result);
    }

    public function test_usage_cap_blocks_and_skips_xai_call() {
        $expires = time() + 900;
        $httpCalls = 0;
        $http = function () use (&$httpCalls, $expires) {
            $httpCalls++;
            return [
                'response' => ['code' => 200],
                'body' => json_encode(['value' => 'ephemeral-' . $httpCalls, 'expires_at' => $expires]),
            ];
        };

        $this->assertIsArray(SessionService::create_session($http));
        $this->assertIsArray(SessionService::create_session($http));
        $this->assertSame(2, $httpCalls);

        $blocked = SessionService::create_session($http);
        $this->assertTrue(is_wp_error($blocked));
        $this->assertSame('voice_hub_usage_cap', $blocked->get_error_code());
        $this->assertSame(2, $httpCalls, 'No xAI call after cap reached');
        $this->assertTrue(UsageCapService::is_capped());
    }

    public function test_usage_cap_one_atomic_reserve_blocks_second() {
        SettingsService::set('usage_cap', 1);

        $this->assertTrue(UsageCapService::try_reserve());
        $this->assertSame(1, UsageCapService::current()['count']);
        $this->assertFalse(UsageCapService::try_reserve());
        $this->assertSame(1, UsageCapService::current()['count']);
        $this->assertTrue(UsageCapService::is_capped());
    }

    public function test_usage_cap_cas_contention_cannot_exceed_cap() {
        SettingsService::set('usage_cap', 1);
        $period_key = UsageCapService::period_key('month');
        $casCalls = 0;

        UsageCapService::set_cas_override(function ($expected, array $new_value) use (&$casCalls, $period_key) {
            $casCalls++;
            // First attempt: another request already consumed the only slot.
            if ($casCalls === 1) {
                $GLOBALS['mock_options'][UsageCapService::COUNTER_OPTION] = [
                    'count' => 1,
                    'period_key' => $period_key,
                ];
                return false;
            }
            // Should not reach a successful write past the cap.
            $GLOBALS['mock_options'][UsageCapService::COUNTER_OPTION] = $new_value;
            return true;
        });

        $this->assertFalse(UsageCapService::try_reserve());
        $this->assertSame(1, UsageCapService::current()['count']);
        $this->assertSame(1, $casCalls, 'Retry should re-read and stop before a second CAS write');
    }

    public function test_failed_xai_exchange_releases_reserved_slot() {
        SettingsService::set('usage_cap', 1);

        $result = SessionService::create_session(function () {
            return new \WP_Error('http_request_failed', 'network down');
        });

        $this->assertTrue(is_wp_error($result));
        $this->assertSame(0, UsageCapService::current()['count']);
        $this->assertTrue(UsageCapService::try_reserve());
    }

    public function test_xai_failure_returns_distinct_error_without_secret() {
        $result = SessionService::create_session(function () {
            return new \WP_Error('http_request_failed', 'network down');
        });

        $this->assertTrue(is_wp_error($result));
        $this->assertSame('voice_hub_session_unavailable', $result->get_error_code());
        $this->assertNotSame('voice_hub_usage_cap', $result->get_error_code());
        $this->assertStringNotContainsString('clientSecret', $result->get_error_message());
    }

    public function test_invalid_xai_payload_returns_session_unavailable() {
        $result = SessionService::create_session(function () {
            return [
                'response' => ['code' => 401],
                'body' => json_encode(['error' => 'unauthorized']),
            ];
        });

        $this->assertTrue(is_wp_error($result));
        $this->assertSame('voice_hub_session_unavailable', $result->get_error_code());
    }
}
