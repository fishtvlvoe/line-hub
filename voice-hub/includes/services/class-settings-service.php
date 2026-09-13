<?php
/**
 * Per-site settings for Voice Hub (WordPress options).
 *
 * Mirrors Line Hub's get/set/encrypt pattern, but stores values in options
 * so each site can be configured without a code deploy.
 *
 * @package VoiceHub
 */

namespace VoiceHub\Services;

if (!defined('ABSPATH')) {
    exit;
}

class SettingsService {

    public const OPTION_KEY = 'voice_hub_settings';

    public const DEFAULTS = [
        'xai_api_key' => '',
        'usage_cap'   => 100,
        'usage_period' => 'month',
    ];

    /**
     * @return array{xai_api_key:string,usage_cap:int,usage_period:string}
     */
    public static function all(): array {
        $stored = get_option(self::OPTION_KEY, []);
        if (!is_array($stored)) {
            $stored = [];
        }

        $merged = array_merge(self::DEFAULTS, $stored);

        if (!empty($merged['xai_api_key']) && self::looks_encrypted($merged['xai_api_key'])) {
            $decrypted = self::decrypt($merged['xai_api_key']);
            $merged['xai_api_key'] = $decrypted === false ? '' : $decrypted;
        }

        $merged['usage_cap'] = (int) $merged['usage_cap'];
        $merged['usage_period'] = (string) $merged['usage_period'];

        return $merged;
    }

    /**
     * @param string $key
     * @param mixed  $default
     * @return mixed
     */
    public static function get($key, $default = null) {
        $all = self::all();
        if (!array_key_exists($key, $all)) {
            return $default;
        }
        return $all[$key];
    }

    /**
     * @param string $key
     * @param mixed  $value
     * @return bool
     */
    public static function set($key, $value) {
        if (!array_key_exists($key, self::DEFAULTS)) {
            return false;
        }

        $stored = get_option(self::OPTION_KEY, []);
        if (!is_array($stored)) {
            $stored = [];
        }

        if ($key === 'xai_api_key') {
            $encrypted = self::encrypt((string) $value);
            if ($encrypted === false) {
                return false;
            }
            $value = $encrypted;
        }

        if ($key === 'usage_cap') {
            $value = max(0, (int) $value);
        }

        $stored[$key] = $value;
        return update_option(self::OPTION_KEY, $stored, false);
    }

    /**
     * @param array<string,mixed> $settings
     * @return bool
     */
    public static function set_many(array $settings) {
        foreach ($settings as $key => $value) {
            if (!self::set($key, $value)) {
                return false;
            }
        }
        return true;
    }

    /**
     * @param mixed $value
     * @return string|false Encrypted payload, empty string for empty input, or false on key failure.
     */
    public static function encrypt($value) {
        if ($value === '' || $value === null) {
            return '';
        }

        $key = self::encryption_key();
        if ($key === null) {
            return false;
        }

        $iv = openssl_random_pseudo_bytes(16);
        $encrypted = openssl_encrypt((string) $value, 'AES-256-CBC', $key, 0, $iv);
        return $encrypted !== false ? base64_encode($iv . $encrypted) : false;
    }

    /**
     * @param mixed $encrypted_value
     * @return string|false Plaintext, empty string for empty input, or false on key/decrypt failure.
     */
    public static function decrypt($encrypted_value) {
        if ($encrypted_value === '' || $encrypted_value === null) {
            return '';
        }

        $key = self::encryption_key();
        if ($key === null) {
            return false;
        }

        $data = base64_decode((string) $encrypted_value, true);
        if ($data === false || strlen($data) < 17) {
            return false;
        }

        $iv = substr($data, 0, 16);
        $encrypted = substr($data, 16);
        $decrypted = openssl_decrypt($encrypted, 'AES-256-CBC', $key, 0, $iv);
        return $decrypted !== false ? $decrypted : false;
    }

    /**
     * Require a real WordPress salt — never fall back to a hardcoded key.
     */
    private static function encryption_key(): ?string {
        $default = (defined('NONCE_KEY') && is_string(NONCE_KEY) && NONCE_KEY !== '')
            ? NONCE_KEY
            : null;

        $key = apply_filters('voice_hub/settings/encryption_key', $default);
        if (!is_string($key) || $key === '') {
            return null;
        }

        return $key;
    }

    private static function looks_encrypted($value) {
        if (!is_string($value) || $value === '') {
            return false;
        }
        $decoded = base64_decode($value, true);
        return $decoded !== false && strlen($decoded) > 16;
    }
}
