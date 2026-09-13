<?php
/**
 * Per-site voice session usage counter and cap enforcement.
 *
 * Reservation is atomic (compare-and-swap) so concurrent requests cannot
 * overshoot the configured cap.
 *
 * @package VoiceHub
 */

namespace VoiceHub\Services;

if (!defined('ABSPATH')) {
    exit;
}

class UsageCapService {

    public const COUNTER_OPTION = 'voice_hub_usage_counter';

    /** @var callable|null Test seam: function($expected, array $new_value): bool */
    private static $cas_override = null;

    /**
     * @param callable|null $override
     */
    public static function set_cas_override($override): void {
        self::$cas_override = $override;
    }

    /**
     * @return array{count:int,period:string,period_key:string}
     */
    public static function current(): array {
        $period = (string) SettingsService::get('usage_period', 'month');
        $period_key = self::period_key($period);
        $stored = get_option(self::COUNTER_OPTION, []);
        if (!is_array($stored) || ($stored['period_key'] ?? '') !== $period_key) {
            return [
                'count' => 0,
                'period' => $period,
                'period_key' => $period_key,
            ];
        }
        return [
            'count' => (int) ($stored['count'] ?? 0),
            'period' => $period,
            'period_key' => $period_key,
        ];
    }

    public static function is_capped(): bool {
        $cap = (int) SettingsService::get('usage_cap', 100);
        if ($cap <= 0) {
            // Cap of 0 means hard-block all sessions.
            return true;
        }
        return self::current()['count'] >= $cap;
    }

    /**
     * Atomically reserve one usage slot if under the cap.
     *
     * @return bool True when a slot was reserved and the counter incremented.
     */
    public static function try_reserve(): bool {
        $cap = (int) SettingsService::get('usage_cap', 100);
        if ($cap <= 0) {
            return false;
        }

        $period = (string) SettingsService::get('usage_period', 'month');
        $period_key = self::period_key($period);

        for ($attempt = 0; $attempt < 8; $attempt++) {
            $stored = get_option(self::COUNTER_OPTION, null);
            $count = 0;

            if (is_array($stored) && ($stored['period_key'] ?? '') === $period_key) {
                $count = (int) ($stored['count'] ?? 0);
            }

            if ($count >= $cap) {
                return false;
            }

            $new_value = [
                'count' => $count + 1,
                'period_key' => $period_key,
            ];

            if (self::compare_and_swap($stored, $new_value)) {
                return true;
            }

            self::bust_option_cache();
        }

        return false;
    }

    /**
     * Release a previously reserved slot (e.g. after upstream token exchange fails).
     *
     * @return int New count (never below 0)
     */
    public static function release(): int {
        $period = (string) SettingsService::get('usage_period', 'month');
        $period_key = self::period_key($period);

        for ($attempt = 0; $attempt < 8; $attempt++) {
            $stored = get_option(self::COUNTER_OPTION, null);
            $count = 0;

            if (is_array($stored) && ($stored['period_key'] ?? '') === $period_key) {
                $count = (int) ($stored['count'] ?? 0);
            } else {
                return 0;
            }

            $new_count = max(0, $count - 1);
            $new_value = [
                'count' => $new_count,
                'period_key' => $period_key,
            ];

            if (self::compare_and_swap($stored, $new_value)) {
                return $new_count;
            }

            self::bust_option_cache();
        }

        return self::current()['count'];
    }

    /**
     * @deprecated Use try_reserve() for atomic check+increment.
     * @return int New count
     */
    public static function increment(): int {
        if (!self::try_reserve()) {
            return self::current()['count'];
        }
        return self::current()['count'];
    }

    public static function period_key(string $period): string {
        $now = time();
        if ($period === 'day') {
            return gmdate('Y-m-d', $now);
        }
        if ($period === 'week') {
            return gmdate('o-\WW', $now);
        }
        return gmdate('Y-m', $now);
    }

    /**
     * @param mixed $expected Current option value as returned by get_option (array|null|false)
     * @param array{count:int,period_key:string} $new_value
     */
    private static function compare_and_swap($expected, array $new_value): bool {
        if (is_callable(self::$cas_override)) {
            return (bool) call_user_func(self::$cas_override, $expected, $new_value);
        }

        global $wpdb;

        if (isset($wpdb) && is_object($wpdb) && isset($wpdb->options) && method_exists($wpdb, 'query')) {
            return self::compare_and_swap_wpdb($expected, $new_value);
        }

        // Unit-test path: still compare before write so contention can be simulated.
        $current = get_option(self::COUNTER_OPTION, null);
        if (!self::option_values_equal($current, $expected)) {
            return false;
        }

        update_option(self::COUNTER_OPTION, $new_value, false);
        return self::option_values_equal(get_option(self::COUNTER_OPTION, null), $new_value);
    }

    /**
     * @param mixed $expected
     * @param array{count:int,period_key:string} $new_value
     */
    private static function compare_and_swap_wpdb($expected, array $new_value): bool {
        global $wpdb;

        $option_name = self::COUNTER_OPTION;
        $new_serialized = maybe_serialize($new_value);

        if ($expected === null || $expected === false) {
            return (bool) add_option($option_name, $new_value, '', 'no');
        }

        $expected_serialized = maybe_serialize($expected);
        $rows = $wpdb->query(
            $wpdb->prepare(
                "UPDATE {$wpdb->options} SET option_value = %s WHERE option_name = %s AND option_value = %s",
                $new_serialized,
                $option_name,
                $expected_serialized
            )
        );

        if ((int) $rows === 1) {
            self::bust_option_cache();
            return true;
        }

        return false;
    }

    /**
     * @param mixed $a
     * @param mixed $b
     */
    private static function option_values_equal($a, $b): bool {
        if ($a === null || $a === false) {
            return $b === null || $b === false;
        }
        return $a === $b;
    }

    private static function bust_option_cache(): void {
        if (function_exists('wp_cache_delete')) {
            wp_cache_delete(self::COUNTER_OPTION, 'options');
            wp_cache_delete('alloptions', 'options');
        }
    }
}
