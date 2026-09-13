<?php
/**
 * Resolve and verify LINE-bound WordPress users.
 *
 * @package VoiceHub
 */

namespace VoiceHub\Services;

if (!defined('ABSPATH')) {
    exit;
}

class LineUserGuard {

    /**
     * Resolve the LINE UID for a WP user from verified server-side sources only.
     *
     * Prefers Line Hub's hook contract; falls back to user meta written by LIFF flows.
     */
    public static function resolve_line_uid(int $user_id): string {
        if ($user_id <= 0) {
            return '';
        }

        $from_filter = apply_filters('line_hub/user/get_line_uid', '', $user_id);
        if (is_string($from_filter) && $from_filter !== '') {
            return $from_filter;
        }

        $from_meta = get_user_meta($user_id, 'line_uid', true);
        return is_string($from_meta) ? $from_meta : '';
    }

    public static function user_has_line_binding(int $user_id): bool {
        return self::resolve_line_uid($user_id) !== '';
    }
}
