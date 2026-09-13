<?php
/**
 * REST: POST /voice-hub/v1/session
 *
 * @package VoiceHub
 */

namespace VoiceHub\Api;

use VoiceHub\Services\SessionService;
use WP_REST_Request;
use WP_REST_Response;

if (!defined('ABSPATH')) {
    exit;
}

class SessionApi {

    public static function register_routes(): void {
        register_rest_route('voice-hub/v1', '/session', [
            'methods' => 'POST',
            'callback' => [self::class, 'create_session'],
            'permission_callback' => [RestAuth::class, 'permission_check'],
        ]);
    }

    /**
     * @param WP_REST_Request $request
     * @return WP_REST_Response|\WP_Error
     */
    public static function create_session(WP_REST_Request $request) {
        $result = SessionService::create_session();

        if (is_wp_error($result)) {
            $data = $result->get_error_data();
            $status = is_array($data) && isset($data['status']) ? (int) $data['status'] : 500;
            return new WP_REST_Response([
                'code' => $result->get_error_code(),
                'message' => $result->get_error_message(),
            ], $status);
        }

        $response = new WP_REST_Response([
            'clientSecret' => $result['clientSecret'],
            'expiresAt' => $result['expiresAt'],
        ], 200);
        $response->header('Cache-Control', 'no-store');
        return $response;
    }
}
