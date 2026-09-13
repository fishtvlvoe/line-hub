<?php
/**
 * Confirmed product creation via BuyGo+1 FluentCartService.
 *
 * @package VoiceHub
 */

namespace VoiceHub\Services;

if (!defined('ABSPATH')) {
    exit;
}

class ProductCreationService {

    public const PUBLIC_FAILURE_MESSAGE = '系統暫時無法建立商品，請稍後再試。';

    /**
     * Format create_product failure for LINE reply or LIFF inline display.
     */
    public static function format_failure_message(string $message): string {
        return '❌ 商品建立失敗：' . $message;
    }

    /**
     * Public-facing failure text that never leaks DB / WPDB / stack details.
     */
    public static function public_failure_message(): string {
        return self::format_failure_message(self::PUBLIC_FAILURE_MESSAGE);
    }

    /**
     * @param array<string,mixed> $normalized From ProductNormalizer::normalize()
     * @param int                 $image_attachment_id
     * @param int                 $user_id
     * @param string              $line_uid
     * @param object|null         $fluentcart_service Injectable for tests (must expose create_product)
     * @return array{product_id:int,channel:string,message:?string}|\WP_Error
     */
    public static function create_confirmed_product(
        array $normalized,
        int $image_attachment_id,
        int $user_id,
        string $line_uid,
        $fluentcart_service = null,
        ?string $reply_token = null
    ) {
        if (!class_exists('\\BuyGoPlus\\Services\\FluentCartService') && $fluentcart_service === null) {
            $error = new \WP_Error('voice_hub_bgo_missing', 'BuyGo+1 FluentCartService is not available.');
            self::fire_failed($error, $user_id, $line_uid);
            return new \WP_Error(
                'voice_hub_bgo_missing',
                self::public_failure_message(),
                ['status' => 503, 'channel' => 'liff']
            );
        }

        $product_data = array_merge($normalized, [
            'image_attachment_id' => $image_attachment_id,
            'user_id' => $user_id,
            'line_uid' => $line_uid,
        ]);

        // Confirmed signature (buygo-plus-one): instance method
        // public function create_product( $product_data, $image_ids = array() )
        $service = $fluentcart_service ?? new \BuyGoPlus\Services\FluentCartService();
        $product_id = $service->create_product($product_data, [$image_attachment_id]);

        if (is_wp_error($product_id)) {
            $formatted = self::public_failure_message();
            $channel = self::deliver_failure($formatted, $line_uid, $reply_token);
            self::fire_failed($product_id, $user_id, $line_uid);
            return new \WP_Error(
                'voice_hub_product_create_failed',
                $formatted,
                [
                    'status' => 400,
                    'channel' => $channel,
                    'message' => $formatted,
                ]
            );
        }

        // Clear pending_* before notifying consumers (same cleanup as LineProductCreator).
        delete_user_meta($user_id, 'pending_product_image');
        delete_user_meta($user_id, 'pending_product_type');
        delete_user_meta($user_id, 'pending_product_timestamp');

        $product_id = (int) $product_id;
        $channel = self::deliver_success(
            $product_id,
            $normalized,
            $image_attachment_id,
            $user_id,
            $line_uid,
            $reply_token
        );

        self::fire_submitted($product_id, $user_id, $line_uid);

        return [
            'product_id' => $product_id,
            'channel' => $channel,
            'message' => null,
        ];
    }

    private static function fire_failed($error, int $user_id, string $line_uid): void {
        try {
            do_action('voice_hub/product/failed', $error, $user_id, $line_uid);
        } catch (\Throwable $e) {
            self::log_hook_error('voice_hub/product/failed', $e);
        }
    }

    private static function fire_submitted(int $product_id, int $user_id, string $line_uid): void {
        try {
            do_action('voice_hub/product/submitted', $product_id, $user_id, $line_uid);
        } catch (\Throwable $e) {
            self::log_hook_error('voice_hub/product/submitted', $e);
        }
    }

    private static function log_hook_error(string $hook, \Throwable $e): void {
        if (defined('VOICE_HUB_VERSION') && VOICE_HUB_VERSION === '0.1.0-test') {
            return;
        }
        if (function_exists('error_log')) {
            error_log('[Voice Hub] ' . $hook . ' handler error: ' . $e->getMessage());
        }
    }

    /**
     * Prefer LINE reply when a reply context exists; otherwise LIFF inline.
     *
     * @return string 'line'|'liff'
     */
    private static function deliver_failure(string $message, string $line_uid, ?string $reply_token): string {
        if ($reply_token !== null && $reply_token !== '') {
            /**
             * Allow Line Hub (or another plugin) to send the failure as a LINE reply
             * without Voice Hub instantiating Line Hub classes.
             *
             * @param bool   $handled
             * @param string $reply_token
             * @param string $message
             * @param string $line_uid
             */
            $handled = apply_filters('voice_hub/notify/line_reply', false, $reply_token, $message, $line_uid);
            if ($handled) {
                return 'line';
            }
        }
        return 'liff';
    }

    /**
     * Ask Line Hub (or another consumer) to push/reply a product-confirmation Flex.
     * LIFF flows often have no reply_token — consumers should Push by line_uid.
     *
     * @param array<string,mixed> $normalized
     * @return string 'line'|'none'
     */
    private static function deliver_success(
        int $product_id,
        array $normalized,
        int $image_attachment_id,
        int $user_id,
        string $line_uid,
        ?string $reply_token
    ): string {
        if ($line_uid === '') {
            return 'none';
        }

        $payload = [
            'product_id' => $product_id,
            'name' => $normalized['name'] ?? '',
            'price' => $normalized['price'] ?? null,
            'original_price' => $normalized['original_price'] ?? null,
            'quantity' => $normalized['quantity'] ?? null,
            'type' => $normalized['type'] ?? 'simple',
            'image_attachment_id' => $image_attachment_id,
            'user_id' => $user_id,
        ];

        /**
         * Allow Line Hub to send the same Flex confirmation as BGo's text listing flow
         * without Voice Hub instantiating Line Hub / BuyGo+1 classes.
         *
         * @param bool               $handled
         * @param array<string,mixed> $payload
         * @param string             $line_uid
         * @param string|null        $reply_token May be empty on LIFF; Push fallback expected
         * @param int                $user_id
         */
        $handled = apply_filters(
            'voice_hub/notify/line_success',
            false,
            $payload,
            $line_uid,
            $reply_token,
            $user_id
        );

        return $handled ? 'line' : 'none';
    }
}
