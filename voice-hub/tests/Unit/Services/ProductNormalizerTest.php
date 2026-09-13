<?php
/**
 * ProductNormalizer unit tests (spec example).
 *
 * @package VoiceHub\Tests
 */

namespace VoiceHub\Tests\Unit\Services;

use VoiceHub\Services\ProductNormalizer;
use Yoast\PHPUnitPolyfills\TestCases\TestCase;

class ProductNormalizerTest extends TestCase {

    public function test_spec_example_blue_bag() {
        $result = ProductNormalizer::normalize([
            'name' => '藍色小提袋',
            'price' => 300,
            'quantity' => 10,
        ]);

        $this->assertSame([
            'name' => '藍色小提袋',
            'price' => 300,
            'original_price' => null,
            'quantity' => 10,
            'type' => 'simple',
        ], $result);
    }

    public function test_missing_price_is_error() {
        $result = ProductNormalizer::normalize(['name' => '只有名字']);
        $this->assertTrue(is_wp_error($result));
    }

    public function test_rejects_non_finite_price() {
        $result = ProductNormalizer::normalize([
            'name' => '爆炸價',
            'price' => '1e309',
        ]);
        $this->assertTrue(is_wp_error($result));
        $this->assertSame('voice_hub_invalid_product', $result->get_error_code());
        $this->assertStringContainsString('out of range', $result->get_error_message());
    }

    public function test_rejects_price_above_max() {
        $result = ProductNormalizer::normalize([
            'name' => '天價',
            'price' => ProductNormalizer::MAX_PRICE + 1,
        ]);
        $this->assertTrue(is_wp_error($result));
    }

    public function test_rejects_zero_and_negative_price() {
        $zero = ProductNormalizer::normalize(['name' => '零元', 'price' => 0]);
        $neg = ProductNormalizer::normalize(['name' => '負價', 'price' => -10]);
        $this->assertTrue(is_wp_error($zero));
        $this->assertTrue(is_wp_error($neg));
    }

    public function test_rejects_nan_price() {
        $result = ProductNormalizer::normalize([
            'name' => 'NaN',
            'price' => NAN,
        ]);
        $this->assertTrue(is_wp_error($result));
    }
}
