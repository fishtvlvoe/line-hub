<?php
/**
 * RestAuth + LineUserGuard unit tests.
 *
 * @package VoiceHub\Tests
 */

namespace VoiceHub\Tests\Unit\Api;

use VoiceHub\Api\RestAuth;
use VoiceHub\Services\LineUserGuard;
use Yoast\PHPUnitPolyfills\TestCases\TestCase;

class RestAuthTest extends TestCase {

    protected function set_up() {
        parent::set_up();
        $GLOBALS['mock_current_user_id'] = 0;
        $GLOBALS['mock_nonces'] = [];
        $GLOBALS['mock_user_meta'] = [];
        $GLOBALS['mock_filter_returns'] = [];
        $GLOBALS['mock_filters'] = [];
    }

    public function test_permission_requires_login_nonce_and_line_binding() {
        $request = new \WP_REST_Request();
        $request->set_header('X-WP-Nonce', 'bad-nonce');
        $this->assertFalse(RestAuth::permission_check($request));

        $GLOBALS['mock_current_user_id'] = 9;
        $GLOBALS['mock_nonces']['wp_rest'] = 'good-nonce';
        $request = new \WP_REST_Request();
        $request->set_header('X-WP-Nonce', 'good-nonce');
        $denied = RestAuth::permission_check($request);
        $this->assertTrue(is_wp_error($denied));
        $this->assertSame('voice_hub_line_binding_required', $denied->get_error_code());

        $GLOBALS['mock_user_meta'][9]['line_uid'] = 'U-bound-user';
        $this->assertTrue(RestAuth::permission_check($request));
    }

    public function test_line_uid_prefers_line_hub_filter_over_meta() {
        $GLOBALS['mock_user_meta'][3]['line_uid'] = 'U-from-meta';
        $GLOBALS['mock_filter_returns']['line_hub/user/get_line_uid'] = 'U-from-filter';
        $this->assertSame('U-from-filter', LineUserGuard::resolve_line_uid(3));
    }

    public function test_invalid_nonce_is_rejected_even_when_bound() {
        $GLOBALS['mock_current_user_id'] = 4;
        $GLOBALS['mock_user_meta'][4]['line_uid'] = 'U4';
        $GLOBALS['mock_nonces']['wp_rest'] = 'expected';
        $request = new \WP_REST_Request();
        $request->set_header('X-WP-Nonce', 'wrong');
        $result = RestAuth::permission_check($request);
        $this->assertTrue(is_wp_error($result));
        $this->assertSame('voice_hub_invalid_nonce', $result->get_error_code());
    }
}
