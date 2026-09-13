<?php
/**
 * Normalize xAI tool-call args into BuyGo+1 simple-product shape.
 *
 * Target shape (design/spec): name, price, original_price, quantity, type=simple.
 * Note: ProductDataParser::parseSimpleProduct() uses compare_price internally;
 * the legacy flat parse() output merges raw fields. Voice Hub emits the
 * design-contract shape with original_price=null when no discount was spoken.
 *
 * @package VoiceHub
 */

namespace VoiceHub\Services;

if (!defined('ABSPATH')) {
    exit;
}

class ProductNormalizer {

    /**
     * Hard ceiling for product prices (TWD-scale). Blocks INF / absurd floats.
     */
    public const MAX_PRICE = 99999999;

    /**
     * @param array<string,mixed> $tool_args
     * @return array{name:string,price:float|int,original_price:null|float|int,quantity:int|null,type:string}|\WP_Error
     */
    public static function normalize(array $tool_args) {
        $name = isset($tool_args['name']) ? trim((string) $tool_args['name']) : '';
        if ($name === '') {
            return new \WP_Error('voice_hub_invalid_product', 'Product name is required.');
        }

        if (!isset($tool_args['price']) || !is_numeric($tool_args['price'])) {
            return new \WP_Error('voice_hub_invalid_product', 'Product price is required.');
        }

        $price = self::validate_price_number($tool_args['price'], true);
        if (is_wp_error($price)) {
            return $price;
        }

        $quantity = null;
        if (array_key_exists('quantity', $tool_args) && $tool_args['quantity'] !== '' && $tool_args['quantity'] !== null) {
            if (!is_numeric($tool_args['quantity'])) {
                return new \WP_Error('voice_hub_invalid_product', 'Product quantity is invalid.');
            }
            $quantity = (int) $tool_args['quantity'];
            if ($quantity < 0) {
                return new \WP_Error('voice_hub_invalid_product', 'Product quantity cannot be negative.');
            }
        }

        $original_price = null;
        if (isset($tool_args['original_price']) && $tool_args['original_price'] !== '' && $tool_args['original_price'] !== null) {
            if (!is_numeric($tool_args['original_price'])) {
                return new \WP_Error('voice_hub_invalid_product', 'Original price is invalid.');
            }
            $original_price = self::validate_price_number($tool_args['original_price'], false);
            if (is_wp_error($original_price)) {
                return $original_price;
            }
        }

        return [
            'name' => $name,
            'price' => $price,
            'original_price' => $original_price,
            'quantity' => $quantity,
            'type' => 'simple',
        ];
    }

    /**
     * @param mixed $raw
     * @return float|int|\WP_Error
     */
    private static function validate_price_number($raw, bool $require_positive) {
        if (is_string($raw)) {
            $raw = trim($raw);
        }

        if (!is_numeric($raw)) {
            return new \WP_Error('voice_hub_invalid_product', 'Product price is invalid.');
        }

        $price = 0 + $raw;

        if (!is_finite($price)) {
            return new \WP_Error('voice_hub_invalid_product', 'Product price is out of range.');
        }

        if ($require_positive && $price <= 0) {
            return new \WP_Error('voice_hub_invalid_product', 'Product price must be positive.');
        }

        if (!$require_positive && $price < 0) {
            return new \WP_Error('voice_hub_invalid_product', 'Original price cannot be negative.');
        }

        if ($price > self::MAX_PRICE) {
            return new \WP_Error('voice_hub_invalid_product', 'Product price is out of range.');
        }

        return $price;
    }
}
