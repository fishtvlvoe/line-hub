<?php
/**
 * VoiceProductConfirmation unit tests (mocked LINE / BGo send path).
 *
 * @package LineHub\Tests
 */

namespace LineHub\Tests\Unit\Liff;

use LineHub\Liff\VoiceProductConfirmation;
use Yoast\PHPUnitPolyfills\TestCases\TestCase;

class VoiceProductConfirmationTest extends TestCase {

    protected function set_up() {
        parent::set_up();
        require_once LINE_HUB_PATH . 'includes/liff/class-voice-product-confirmation.php';
    }

    public function test_filter_short_circuits_when_already_handled() {
        $ok = VoiceProductConfirmation::filter_line_success(
            true,
            ['product_id' => 1],
            'U1',
            null,
            1
        );
        $this->assertTrue($ok);
    }

    public function test_send_confirmation_builds_confirm_data_and_calls_send_flex_without_reply_token() {
        $sent = null;

        $ok = VoiceProductConfirmation::send_confirmation(
            [
                'product_id' => 42,
                'name' => '藍色小提袋',
                'price' => 300,
                'original_price' => null,
                'quantity' => 10,
                'type' => 'simple',
                'image_attachment_id' => 9,
                'user_id' => 7,
            ],
            'U-VOICE-USER',
            null,
            function ($token, $flex, $line_uid, $alt) use (&$sent) {
                $sent = compact('token', 'flex', 'line_uid', 'alt');
                return true;
            },
            function ($product_id) {
                return 'https://example.test/item/' . $product_id;
            },
            function ($attachment_id) {
                return 'https://cdn.example.test/img/' . $attachment_id . '.jpg';
            },
            function ($confirm_data, $type) {
                return [
                    'type' => 'bubble',
                    'confirm' => $confirm_data,
                    'product_type' => $type,
                ];
            }
        );

        $this->assertTrue($ok);
        $this->assertNotNull($sent);
        $this->assertSame('', $sent['token']);
        $this->assertSame('U-VOICE-USER', $sent['line_uid']);
        $this->assertSame('商品上架成功', $sent['alt']);
        $this->assertSame('simple', $sent['flex']['product_type']);
        $this->assertSame(
            [
                'name' => '藍色小提袋',
                'url' => 'https://example.test/item/42',
                'image_url' => 'https://cdn.example.test/img/9.jpg',
                'price' => 300,
                'original_price' => null,
                'quantity' => 10,
            ],
            $sent['flex']['confirm']
        );
    }

    public function test_send_confirmation_returns_false_when_send_flex_fails() {
        $ok = VoiceProductConfirmation::send_confirmation(
            [
                'product_id' => 1,
                'name' => 'X',
                'price' => 1,
                'original_price' => null,
                'quantity' => 1,
                'type' => 'simple',
                'image_attachment_id' => 0,
            ],
            'U1',
            'reply-abc',
            function ($token, $flex, $line_uid, $alt) {
                return false;
            },
            function ($id) {
                return 'https://example.test/item/' . $id;
            },
            function () {
                return false;
            },
            function ($confirm, $type) {
                return ['type' => 'bubble'];
            }
        );

        $this->assertFalse($ok);
    }

    public function test_send_confirmation_logs_success_via_webhook_logger() {
        $logged = null;

        $ok = VoiceProductConfirmation::send_confirmation(
            [
                'product_id' => 42,
                'name' => '藍色小提袋',
                'price' => 300,
                'original_price' => null,
                'quantity' => 10,
                'type' => 'simple',
                'image_attachment_id' => 0,
                'user_id' => 7,
            ],
            'U1234567890abcdef',
            null,
            function ($token, $flex, $line_uid, $alt) {
                return true;
            },
            function ($product_id) {
                return 'https://example.test/item/' . $product_id;
            },
            function () {
                return false;
            },
            function ($confirm_data, $type) {
                return ['type' => 'bubble'];
            },
            function ($event_type, $event_data, $user_id, $line_uid) use (&$logged) {
                $logged = compact('event_type', 'event_data', 'user_id', 'line_uid');
            }
        );

        $this->assertTrue($ok);
        $this->assertNotNull($logged);
        $this->assertSame('voice_hub_push_success', $logged['event_type']);
        $this->assertSame(7, $logged['user_id']);
        $this->assertSame('U123*********cdef', $logged['line_uid']);
        $this->assertSame(42, $logged['event_data']['product_id']);
        $this->assertSame(7, $logged['event_data']['user_id']);
        $this->assertSame('U123*********cdef', $logged['event_data']['line_uid']);
        $this->assertSame('push', $logged['event_data']['channel']);
        $this->assertArrayHasKey('timestamp', $logged['event_data']);
        $this->assertStringNotContainsString('4567890', $logged['event_data']['line_uid']);
    }

    public function test_send_confirmation_logs_failure_via_webhook_logger() {
        $logged = null;

        $ok = VoiceProductConfirmation::send_confirmation(
            [
                'product_id' => 9,
                'name' => 'X',
                'price' => 1,
                'original_price' => null,
                'quantity' => 1,
                'type' => 'simple',
                'image_attachment_id' => 0,
                'user_id' => 3,
            ],
            'Uabcdefghijklmnop',
            'reply-token-xyz',
            function ($token, $flex, $line_uid, $alt) {
                return false;
            },
            function ($id) {
                return 'https://example.test/item/' . $id;
            },
            function () {
                return false;
            },
            function ($confirm, $type) {
                return ['type' => 'bubble'];
            },
            function ($event_type, $event_data, $user_id, $line_uid) use (&$logged) {
                $logged = compact('event_type', 'event_data', 'user_id', 'line_uid');
            }
        );

        $this->assertFalse($ok);
        $this->assertNotNull($logged);
        $this->assertSame('voice_hub_push_failed', $logged['event_type']);
        $this->assertSame('reply', $logged['event_data']['channel']);
        $this->assertSame('Uabc*********mnop', $logged['line_uid']);
        $this->assertSame(9, $logged['event_data']['product_id']);
        $this->assertSame(3, $logged['event_data']['user_id']);
    }

    public function test_mask_line_uid_hides_middle() {
        $this->assertSame('Uxxx****zzzz', VoiceProductConfirmation::mask_line_uid('UxxxMIDDzzzz'));
        $this->assertSame('****', VoiceProductConfirmation::mask_line_uid('abcd'));
    }

    public function test_send_confirmation_rejects_empty_line_uid() {
        $ok = VoiceProductConfirmation::send_confirmation(
            ['product_id' => 1, 'name' => 'X', 'type' => 'simple'],
            '',
            null,
            function () {
                return true;
            },
            function ($id) {
                return 'https://x/' . $id;
            },
            function () {
                return '';
            },
            function () {
                return ['type' => 'bubble'];
            }
        );

        $this->assertFalse($ok);
    }
}
