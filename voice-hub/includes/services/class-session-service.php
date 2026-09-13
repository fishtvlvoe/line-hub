<?php
/**
 * Exchange site XAI_API_KEY for a short-lived xAI Realtime client secret.
 *
 * @package VoiceHub
 */

namespace VoiceHub\Services;

if (!defined('ABSPATH')) {
    exit;
}

class SessionService {

    public const XAI_CLIENT_SECRETS_URL = 'https://api.x.ai/v1/realtime/client_secrets';

    /**
     * @param callable|null $http_post Optional injectable HTTP client for tests.
     *        Signature: function(string $url, array $args): array|\WP_Error
     * @return array{clientSecret:string,expiresAt:int}|\WP_Error
     */
    public static function create_session(?callable $http_post = null) {
        if (!UsageCapService::try_reserve()) {
            return new \WP_Error(
                'voice_hub_usage_cap',
                'Voice session usage cap reached for this site.',
                ['status' => 429]
            );
        }

        $api_key = trim((string) SettingsService::get('xai_api_key', ''));
        if ($api_key === '') {
            UsageCapService::release();
            return new \WP_Error(
                'voice_hub_session_unavailable',
                'XAI API key is not configured.',
                ['status' => 503]
            );
        }

        $post = $http_post ?? function ($url, $args) {
            return wp_remote_post($url, $args);
        };

        $response = $post(self::XAI_CLIENT_SECRETS_URL, [
            'timeout' => 15,
            'headers' => [
                'Authorization' => 'Bearer ' . $api_key,
                'Content-Type'  => 'application/json',
            ],
            'body' => wp_json_encode([
                'expires_after' => ['seconds' => 900],
            ]),
        ]);

        if (is_wp_error($response)) {
            UsageCapService::release();
            return new \WP_Error(
                'voice_hub_session_unavailable',
                'xAI token exchange failed.',
                ['status' => 502, 'upstream' => $response->get_error_message()]
            );
        }

        $code = (int) wp_remote_retrieve_response_code($response);
        $body = (string) wp_remote_retrieve_body($response);
        $data = json_decode($body, true);

        if ($code < 200 || $code >= 300 || !is_array($data)) {
            UsageCapService::release();
            return new \WP_Error(
                'voice_hub_session_unavailable',
                'xAI token exchange failed.',
                ['status' => 502]
            );
        }

        $secret = $data['value'] ?? null;
        $expires_at = $data['expires_at'] ?? null;
        $now = time();

        if (
            !is_string($secret)
            || $secret === ''
            || $secret === $api_key
            || !is_int($expires_at)
            || $expires_at <= $now + 30
            || $expires_at > $now + 960
        ) {
            UsageCapService::release();
            return new \WP_Error(
                'voice_hub_session_unavailable',
                'xAI returned an invalid client secret.',
                ['status' => 502]
            );
        }

        return [
            'clientSecret' => $secret,
            'expiresAt' => $expires_at,
        ];
    }
}
