<?php
/**
 * Sends LINE Flex confirmation after voice-hub product creation succeeds.
 *
 * Listens to voice_hub/notify/line_success (hook-only; no VoiceHub class new).
 * Builds the same Flex payload as BuyGo+1's text listing flow and sends via
 * LineMessagingFacade (Reply → Push fallback). LIFF has no reply_token, so
 * empty token correctly falls through to Push by line_uid.
 *
 * @package LineHub
 */

namespace LineHub\Liff;

if (!defined('ABSPATH')) {
    exit;
}

class VoiceProductConfirmation {

    public static function register(): void {
        add_filter('voice_hub/notify/line_success', [self::class, 'filter_line_success'], 10, 5);
    }

    /**
     * @param mixed               $handled
     * @param array<string,mixed> $payload
     * @param string              $line_uid
     * @param string|null         $reply_token
     * @param int                 $user_id
     */
    public static function filter_line_success(
        $handled,
        $payload,
        $line_uid = '',
        $reply_token = null,
        $user_id = 0
    ): bool {
        if ($handled) {
            return true;
        }

        if (!is_array($payload) || !is_string($line_uid) || $line_uid === '') {
            return false;
        }

        if ((int) $user_id > 0 && empty($payload['user_id'])) {
            $payload['user_id'] = (int) $user_id;
        }

        return self::send_confirmation($payload, $line_uid, $reply_token);
    }

    /**
     * Build confirm_data + Flex and send. Callables are injectable for unit tests.
     *
     * @param array<string,mixed> $payload
     * @param callable|null       $send_flex       fn(string $reply_token, array $flex, string $line_uid, string $alt): bool
     * @param callable|null       $build_url       fn(int $product_id): string
     * @param callable|null       $attachment_url  fn(int $attachment_id): string|false
     * @param callable|null       $get_flex        fn(array $confirm_data, string $type): array
     * @param callable|null       $logger          fn(string $event_type, array $event_data, ?int $user_id, ?string $line_uid): void
     */
    public static function send_confirmation(
        array $payload,
        string $line_uid,
        ?string $reply_token = null,
        $send_flex = null,
        $build_url = null,
        $attachment_url = null,
        $get_flex = null,
        $logger = null
    ): bool {
        $product_id = (int) ($payload['product_id'] ?? 0);
        if ($product_id <= 0 || $line_uid === '') {
            return false;
        }

        if ($build_url === null) {
            if (!class_exists('\\BuyGoPlus\\Services\\LineProductCreator')) {
                return false;
            }
            $build_url = ['\\BuyGoPlus\\Services\\LineProductCreator', 'buildProductUrl'];
        }

        if ($get_flex === null) {
            if (!class_exists('\\BuyGoPlus\\Services\\LineFlexTemplates')) {
                return false;
            }
            $get_flex = ['\\BuyGoPlus\\Services\\LineFlexTemplates', 'getProductConfirmation'];
        }

        if ($attachment_url === null) {
            $attachment_url = 'wp_get_attachment_url';
        }

        if ($send_flex === null) {
            if (!class_exists('\\BuyGoPlus\\Services\\LineMessagingFacade')) {
                return false;
            }
            $send_flex = static function ($token, $flex_contents, $uid, $alt) {
                $facade = new \BuyGoPlus\Services\LineMessagingFacade();
                return (bool) $facade->send_flex($token, $flex_contents, $uid, $alt);
            };
        }

        if ($logger === null) {
            $logger = [self::class, 'default_logger'];
        }

        $image_id = (int) ($payload['image_attachment_id'] ?? 0);
        $image_url = '';
        if ($image_id > 0) {
            $resolved = call_user_func($attachment_url, $image_id);
            $image_url = is_string($resolved) ? $resolved : '';
        }

        $type = isset($payload['type']) && is_string($payload['type']) && $payload['type'] !== ''
            ? $payload['type']
            : 'simple';

        $confirm_data = [
            'name' => (string) ($payload['name'] ?? ''),
            'url' => (string) call_user_func($build_url, $product_id),
            'image_url' => $image_url,
            'price' => $payload['price'] ?? null,
            'original_price' => $payload['original_price'] ?? null,
            'quantity' => $payload['quantity'] ?? null,
        ];

        $flex_contents = call_user_func($get_flex, $confirm_data, $type);
        if (!is_array($flex_contents) || $flex_contents === []) {
            return false;
        }

        // Empty reply_token is expected for LIFF; facade Push-fallback uses line_uid.
        $token = is_string($reply_token) ? $reply_token : '';
        $channel = $token !== '' ? 'reply' : 'push';
        $user_id = (int) ($payload['user_id'] ?? 0);
        $masked_uid = self::mask_line_uid($line_uid);

        $ok = (bool) call_user_func($send_flex, $token, $flex_contents, $line_uid, '商品上架成功');

        $event_type = $ok ? 'voice_hub_push_success' : 'voice_hub_push_failed';
        $event_data = [
            'product_id' => $product_id,
            'user_id' => $user_id,
            'line_uid' => $masked_uid,
            'channel' => $channel,
            'timestamp' => function_exists('current_time') ? current_time('mysql') : gmdate('Y-m-d H:i:s'),
        ];

        call_user_func(
            $logger,
            $event_type,
            $event_data,
            $user_id > 0 ? $user_id : null,
            $masked_uid
        );

        return $ok;
    }

    /**
     * Default audit logger: prefer BGo WebhookLogger, fall back to Line Hub.
     *
     * @param string      $event_type
     * @param array       $event_data
     * @param int|null    $user_id
     * @param string|null $masked_line_uid
     */
    public static function default_logger(
        string $event_type,
        array $event_data,
        $user_id = null,
        $masked_line_uid = null
    ): void {
        if (class_exists('\\BuyGoPlus\\Services\\WebhookLogger')) {
            \BuyGoPlus\Services\WebhookLogger::get_instance()->log(
                $event_type,
                $event_data,
                $user_id,
                $masked_line_uid
            );
            return;
        }

        if (class_exists('\\LineHub\\Webhook\\WebhookLogger')) {
            \LineHub\Webhook\WebhookLogger::log($event_type, $event_data, $masked_line_uid);
        }
    }

    /**
     * Mask LINE UID as Uxxx…xxxx (first 4 + last 4). Same rules as UserApi::mask_line_uid.
     */
    public static function mask_line_uid(string $line_uid): string {
        $length = strlen($line_uid);

        if ($length <= 8) {
            return str_repeat('*', $length);
        }

        $prefix = substr($line_uid, 0, 4);
        $suffix = substr($line_uid, -4);

        return $prefix . str_repeat('*', $length - 8) . $suffix;
    }
}
