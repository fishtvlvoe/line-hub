<?php
/**
 * Shared REST permission checks for Voice Hub routes.
 *
 * @package VoiceHub
 */

namespace VoiceHub\Api;

use VoiceHub\Services\LineUserGuard;
use WP_REST_Request;

if (!defined('ABSPATH')) {
    exit;
}

class RestAuth {

    /**
     * Logged-in cookie/session user + wp_rest nonce + LINE binding ownership.
     *
     * @param WP_REST_Request|null $request
     * @return bool|\WP_Error
     */
    public static function permission_check($request = null) {
        if (!is_user_logged_in()) {
            return false;
        }

        $nonce = self::extract_nonce($request);
        if ($nonce === '' || !wp_verify_nonce($nonce, 'wp_rest')) {
            return new \WP_Error(
                'voice_hub_invalid_nonce',
                'Invalid or missing REST nonce.',
                ['status' => 403]
            );
        }

        $user_id = get_current_user_id();
        if (!LineUserGuard::user_has_line_binding($user_id)) {
            return new \WP_Error(
                'voice_hub_line_binding_required',
                'LINE account binding is required.',
                ['status' => 403]
            );
        }

        return true;
    }

    /**
     * @param WP_REST_Request|null $request
     */
    private static function extract_nonce($request): string {
        if ($request instanceof WP_REST_Request) {
            $header = (string) $request->get_header('X-WP-Nonce');
            if ($header !== '') {
                return $header;
            }
            $param = $request->get_param('_wpnonce');
            if (is_string($param) && $param !== '') {
                return $param;
            }
        }

        return '';
    }
}
