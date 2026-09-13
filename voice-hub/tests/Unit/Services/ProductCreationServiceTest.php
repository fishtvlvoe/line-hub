<?php
/**
 * ProductCreationService failure + hook tests.
 *
 * @package VoiceHub\Tests
 */

namespace VoiceHub\Tests\Unit\Services;

use VoiceHub\Services\ProductCreationService;
use Yoast\PHPUnitPolyfills\TestCases\TestCase;

class ProductCreationServiceTest extends TestCase {

    protected function set_up() {
        parent::set_up();
        $GLOBALS['mock_actions'] = [];
        $GLOBALS['mock_filters'] = [];
        $GLOBALS['mock_filter_returns'] = [];
        $GLOBALS['mock_user_meta'] = [];
        $GLOBALS['mock_sequence'] = [];
        $GLOBALS['mock_action_callbacks'] = [];
    }

    public function test_format_failure_message() {
        $this->assertSame(
            '❌ 商品建立失敗：FluentCart 未安裝',
            ProductCreationService::format_failure_message('FluentCart 未安裝')
        );
    }

    public function test_create_failure_surfaces_sanitized_message_and_fires_failed_hook() {
        $fake = new class {
            public function create_product($product_data, $image_ids = []) {
                return new \WP_Error('boom', 'WordPress database error: SELECT * FROM wp_posts');
            }
        };

        $result = ProductCreationService::create_confirmed_product(
            [
                'name' => '測試商品',
                'price' => 100,
                'original_price' => null,
                'quantity' => 1,
                'type' => 'simple',
            ],
            55,
            7,
            'U123',
            $fake,
            null
        );

        $this->assertTrue(is_wp_error($result));
        $this->assertSame(ProductCreationService::public_failure_message(), $result->get_error_message());
        $this->assertStringNotContainsString('database', $result->get_error_message());
        $this->assertStringNotContainsString('SELECT', $result->get_error_message());
        $data = $result->get_error_data();
        $this->assertSame('liff', $data['channel']);

        $tags = array_column($GLOBALS['mock_actions'], 'tag');
        $this->assertContains('voice_hub/product/failed', $tags);
        $this->assertNotContains('voice_hub/product/submitted', $tags);

        // Internal hook still receives the original WP_Error for operators.
        $failedArgs = null;
        foreach ($GLOBALS['mock_actions'] as $action) {
            if ($action['tag'] === 'voice_hub/product/failed') {
                $failedArgs = $action['args'];
            }
        }
        $this->assertInstanceOf(\WP_Error::class, $failedArgs[0]);
        $this->assertStringContainsString('database', $failedArgs[0]->get_error_message());
    }

    public function test_create_success_fires_submitted_hook_after_cleanup() {
        $fake = new class {
            public function create_product($product_data, $image_ids = []) {
                return 999;
            }
        };

        $GLOBALS['mock_user_meta'][7] = [
            'pending_product_image' => 55,
            'pending_product_type' => 'simple',
            'pending_product_timestamp' => time(),
        ];

        $pendingDuringHook = null;
        $GLOBALS['mock_action_callbacks']['voice_hub/product/submitted'] = [
            function () use (&$pendingDuringHook) {
                $pendingDuringHook = $GLOBALS['mock_user_meta'][7]['pending_product_image'] ?? null;
            },
        ];

        $result = ProductCreationService::create_confirmed_product(
            [
                'name' => '測試商品',
                'price' => 100,
                'original_price' => null,
                'quantity' => 1,
                'type' => 'simple',
            ],
            55,
            7,
            'U123',
            $fake
        );

        $this->assertSame(999, $result['product_id']);
        $this->assertSame('none', $result['channel']);
        $this->assertNull($pendingDuringHook, 'pending meta must be cleared before submitted hook');

        $submitted = null;
        foreach ($GLOBALS['mock_actions'] as $action) {
            if ($action['tag'] === 'voice_hub/product/submitted') {
                $submitted = $action['args'];
            }
        }
        $this->assertSame([999, 7, 'U123'], $submitted);
        $this->assertArrayNotHasKey('pending_product_image', $GLOBALS['mock_user_meta'][7] ?? []);

        $filterTags = array_column($GLOBALS['mock_filters'], 'tag');
        $this->assertContains('voice_hub/notify/line_success', $filterTags);

        $cleanupIdx = null;
        $successNotifyIdx = null;
        $submittedIdx = null;
        foreach ($GLOBALS['mock_sequence'] as $i => $event) {
            if ($event[0] === 'delete_user_meta' && $event[1] === 'pending_product_image') {
                $cleanupIdx = $i;
            }
            if ($event[0] === 'do_action' && $event[1] === 'voice_hub/product/submitted') {
                $submittedIdx = $i;
            }
        }
        foreach ($GLOBALS['mock_filters'] as $i => $filter) {
            if ($filter['tag'] === 'voice_hub/notify/line_success') {
                $successNotifyIdx = $i;
            }
        }
        $this->assertNotNull($cleanupIdx);
        $this->assertNotNull($submittedIdx);
        $this->assertLessThan($submittedIdx, $cleanupIdx);
        $this->assertNotNull($successNotifyIdx);
    }

    public function test_create_success_with_line_success_filter_sets_line_channel() {
        $fake = new class {
            public function create_product($product_data, $image_ids = []) {
                return 501;
            }
        };

        $GLOBALS['mock_filter_returns']['voice_hub/notify/line_success'] = true;

        $result = ProductCreationService::create_confirmed_product(
            [
                'name' => '藍色小提袋',
                'price' => 300,
                'original_price' => null,
                'quantity' => 10,
                'type' => 'simple',
            ],
            88,
            3,
            'U-LINE-1',
            $fake,
            null
        );

        $this->assertSame(501, $result['product_id']);
        $this->assertSame('line', $result['channel']);

        $successFilter = null;
        foreach ($GLOBALS['mock_filters'] as $filter) {
            if ($filter['tag'] === 'voice_hub/notify/line_success') {
                $successFilter = $filter;
            }
        }
        $this->assertNotNull($successFilter);
        $this->assertFalse($successFilter['value']);
        $this->assertSame('U-LINE-1', $successFilter['args'][1]);
        $this->assertNull($successFilter['args'][2]);
        $this->assertSame(3, $successFilter['args'][3]);
        $this->assertSame(
            [
                'product_id' => 501,
                'name' => '藍色小提袋',
                'price' => 300,
                'original_price' => null,
                'quantity' => 10,
                'type' => 'simple',
                'image_attachment_id' => 88,
                'user_id' => 3,
            ],
            $successFilter['args'][0]
        );
    }

    public function test_submitted_hook_exception_does_not_break_success_result() {
        $fake = new class {
            public function create_product($product_data, $image_ids = []) {
                return 42;
            }
        };

        $GLOBALS['mock_action_callbacks']['voice_hub/product/submitted'] = [
            function () {
                throw new \RuntimeException('listener blew up');
            },
        ];

        $result = ProductCreationService::create_confirmed_product(
            [
                'name' => 'X',
                'price' => 1,
                'original_price' => null,
                'quantity' => null,
                'type' => 'simple',
            ],
            1,
            1,
            'U1',
            $fake
        );

        $this->assertSame(42, $result['product_id']);
    }

    public function test_failure_with_reply_token_prefers_line_channel_when_filter_handles() {
        $fake = new class {
            public function create_product($product_data, $image_ids = []) {
                return new \WP_Error('boom', '失敗');
            }
        };

        $GLOBALS['mock_filters'] = [];
        $GLOBALS['mock_filter_returns']['voice_hub/notify/line_reply'] = true;

        $result = ProductCreationService::create_confirmed_product(
            [
                'name' => 'X',
                'price' => 1,
                'original_price' => null,
                'quantity' => null,
                'type' => 'simple',
            ],
            1,
            1,
            'U1',
            $fake,
            'reply-token-abc'
        );

        $this->assertTrue(is_wp_error($result));
        $filterTags = array_column($GLOBALS['mock_filters'], 'tag');
        $this->assertContains('voice_hub/notify/line_reply', $filterTags);
        $this->assertSame('line', $result->get_error_data()['channel']);
        $this->assertSame(ProductCreationService::public_failure_message(), $result->get_error_message());
    }
}
