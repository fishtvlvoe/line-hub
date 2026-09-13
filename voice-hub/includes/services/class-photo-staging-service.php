<?php
/**
 * Stage a product photo into pending_product_* user meta (BuyGo+1 convention).
 *
 * @package VoiceHub
 */

namespace VoiceHub\Services;

if (!defined('ABSPATH')) {
    exit;
}

class PhotoStagingService {

    /**
     * @param int    $user_id
     * @param int    $attachment_id
     * @param string $product_type
     * @return true|\WP_Error
     */
    public static function stage(int $user_id, int $attachment_id, string $product_type = 'simple') {
        if ($user_id <= 0) {
            return new \WP_Error('voice_hub_invalid_user', 'User ID is required.');
        }
        if ($attachment_id <= 0) {
            return new \WP_Error('voice_hub_invalid_attachment', 'Attachment ID is required.');
        }

        update_user_meta($user_id, 'pending_product_image', $attachment_id);
        update_user_meta($user_id, 'pending_product_type', $product_type);
        update_user_meta($user_id, 'pending_product_timestamp', time());

        return true;
    }

    public static function get_staged_image_id(int $user_id): int {
        return (int) get_user_meta($user_id, 'pending_product_image', true);
    }
}
