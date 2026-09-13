<?php
/**
 * REST: photo upload staging + confirmed product creation.
 *
 * @package VoiceHub
 */

namespace VoiceHub\Api;

use VoiceHub\Services\LineUserGuard;
use VoiceHub\Services\PhotoStagingService;
use VoiceHub\Services\ProductCreationService;
use VoiceHub\Services\ProductNormalizer;
use WP_REST_Request;
use WP_REST_Response;

if (!defined('ABSPATH')) {
    exit;
}

class ProductApi {

    public static function register_routes(): void {
        register_rest_route('voice-hub/v1', '/photo', [
            'methods' => 'POST',
            'callback' => [self::class, 'upload_photo'],
            'permission_callback' => [RestAuth::class, 'permission_check'],
        ]);

        register_rest_route('voice-hub/v1', '/products', [
            'methods' => 'POST',
            'callback' => [self::class, 'confirm_product'],
            'permission_callback' => [RestAuth::class, 'permission_check'],
        ]);
    }

    /**
     * Accept multipart file `photo`, create media attachment, stage pending_product_* meta.
     *
     * @param WP_REST_Request $request
     * @return WP_REST_Response|\WP_Error
     */
    public static function upload_photo(WP_REST_Request $request) {
        $user_id = get_current_user_id();
        $files = $request->get_file_params();
        if (empty($files['photo']) || !is_array($files['photo'])) {
            return new \WP_Error('voice_hub_missing_photo', 'Photo file is required.', ['status' => 400]);
        }

        require_once ABSPATH . 'wp-admin/includes/file.php';
        require_once ABSPATH . 'wp-admin/includes/media.php';
        require_once ABSPATH . 'wp-admin/includes/image.php';

        $attachment_id = media_handle_upload('photo', 0);
        if (is_wp_error($attachment_id)) {
            return new \WP_Error(
                'voice_hub_photo_upload_failed',
                'Photo upload failed.',
                ['status' => 400]
            );
        }

        $staged = PhotoStagingService::stage($user_id, (int) $attachment_id, 'simple');
        if (is_wp_error($staged)) {
            return new \WP_Error(
                'voice_hub_photo_stage_failed',
                'Photo staging failed.',
                ['status' => 400]
            );
        }

        return new WP_REST_Response([
            'attachmentId' => (int) $attachment_id,
            'pendingProductImage' => PhotoStagingService::get_staged_image_id($user_id),
        ], 200);
    }

    /**
     * Confirm edited product fields and create via BuyGo+1.
     *
     * line_uid / reply_token are never taken from the client body.
     *
     * @param WP_REST_Request $request
     * @return WP_REST_Response|\WP_Error
     */
    public static function confirm_product(WP_REST_Request $request) {
        $user_id = get_current_user_id();
        $params = $request->get_json_params();
        if (!is_array($params)) {
            $params = [];
        }

        $normalized = ProductNormalizer::normalize([
            'name' => $params['name'] ?? '',
            'price' => $params['price'] ?? null,
            'quantity' => $params['quantity'] ?? null,
            'original_price' => $params['original_price'] ?? null,
        ]);
        if (is_wp_error($normalized)) {
            return $normalized;
        }

        // Only trust the staged image for this authenticated user (ignore client IDs).
        $image_id = PhotoStagingService::get_staged_image_id($user_id);
        if ($image_id <= 0) {
            return new \WP_Error('voice_hub_missing_photo', 'Staged product photo is required.', ['status' => 400]);
        }

        $line_uid = LineUserGuard::resolve_line_uid($user_id);
        if ($line_uid === '') {
            return new \WP_Error(
                'voice_hub_line_binding_required',
                'LINE account binding is required.',
                ['status' => 403]
            );
        }

        $result = ProductCreationService::create_confirmed_product(
            $normalized,
            $image_id,
            $user_id,
            $line_uid,
            null,
            null
        );

        if (is_wp_error($result)) {
            $data = $result->get_error_data();
            $status = is_array($data) && isset($data['status']) ? (int) $data['status'] : 400;
            return new WP_REST_Response([
                'code' => $result->get_error_code(),
                'message' => ProductCreationService::public_failure_message(),
                'channel' => is_array($data) ? ($data['channel'] ?? 'liff') : 'liff',
            ], $status);
        }

        return new WP_REST_Response($result, 200);
    }
}
