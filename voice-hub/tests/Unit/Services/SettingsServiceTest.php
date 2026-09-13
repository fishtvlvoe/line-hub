<?php
/**
 * SettingsService unit tests.
 *
 * @package VoiceHub\Tests
 */

namespace VoiceHub\Tests\Unit\Services;

use VoiceHub\Services\SettingsService;
use Yoast\PHPUnitPolyfills\TestCases\TestCase;

class SettingsServiceTest extends TestCase {

    protected function set_up() {
        parent::set_up();
        $GLOBALS['mock_options'] = [];
        $GLOBALS['mock_filter_returns'] = [];
    }

    public function test_set_and_get_roundtrip_xai_key_and_usage_cap() {
        $ok = SettingsService::set_many([
            'xai_api_key' => 'sk-test-secret-key-abc',
            'usage_cap' => 42,
        ]);
        $this->assertTrue($ok);

        $this->assertSame('sk-test-secret-key-abc', SettingsService::get('xai_api_key'));
        $this->assertSame(42, SettingsService::get('usage_cap'));

        // Stored option must not keep the plaintext key.
        $stored = get_option(SettingsService::OPTION_KEY);
        $this->assertIsArray($stored);
        $this->assertNotSame('sk-test-secret-key-abc', $stored['xai_api_key']);
    }

    public function test_encrypt_decrypt_roundtrip() {
        $original = 'xai-api-key-value-12345';
        $encrypted = SettingsService::encrypt($original);
        $this->assertNotSame($original, $encrypted);
        $this->assertNotFalse($encrypted);
        $this->assertSame($original, SettingsService::decrypt($encrypted));
    }

    public function test_encrypt_fails_without_encryption_key() {
        $GLOBALS['mock_filter_returns']['voice_hub/settings/encryption_key'] = '';
        $this->assertFalse(SettingsService::encrypt('sk-should-not-encrypt'));
        $this->assertFalse(SettingsService::set('xai_api_key', 'sk-should-not-store'));
    }

    public function test_set_rejects_unknown_key() {
        $this->assertFalse(SettingsService::set('not_a_real_key', 'x'));
    }
}
