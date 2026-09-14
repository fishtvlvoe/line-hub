<?php
/**
 * PHPUnit bootstrap for Voice Hub unit tests (no WordPress runtime).
 *
 * @package VoiceHub\Tests
 */

require_once dirname(__DIR__) . '/vendor/autoload.php';

define('ABSPATH', dirname(__DIR__) . '/');
define('VOICE_HUB_PATH', dirname(__DIR__) . '/');
define('VOICE_HUB_VERSION', '0.1.0-test');
define('NONCE_KEY', 'test-nonce-key-for-encryption-32chars!!');
define('HOUR_IN_SECONDS', 3600);

$GLOBALS['mock_options'] = [];
$GLOBALS['mock_user_meta'] = [];
$GLOBALS['mock_actions'] = [];
$GLOBALS['mock_filters'] = [];
$GLOBALS['mock_filter_returns'] = [];
$GLOBALS['mock_http_responses'] = [];
$GLOBALS['mock_sequence'] = [];
$GLOBALS['mock_current_user_id'] = 0;
$GLOBALS['mock_nonces'] = [];
$GLOBALS['mock_action_callbacks'] = [];

if (!function_exists('get_option')) {
    function get_option($key, $default = false) {
        return array_key_exists($key, $GLOBALS['mock_options'])
            ? $GLOBALS['mock_options'][$key]
            : $default;
    }
}

if (!function_exists('update_option')) {
    function update_option($key, $value, $autoload = null) {
        $GLOBALS['mock_options'][$key] = $value;
        return true;
    }
}

if (!function_exists('add_option')) {
    function add_option($key, $value) {
        if (!array_key_exists($key, $GLOBALS['mock_options'])) {
            $GLOBALS['mock_options'][$key] = $value;
            return true;
        }
        return false;
    }
}

if (!function_exists('do_action')) {
    function do_action($tag, ...$args) {
        $GLOBALS['mock_sequence'][] = ['do_action', $tag];
        $GLOBALS['mock_actions'][] = ['tag' => $tag, 'args' => $args];

        if (!empty($GLOBALS['mock_action_callbacks'][$tag])) {
            foreach ($GLOBALS['mock_action_callbacks'][$tag] as $cb) {
                call_user_func_array($cb, $args);
            }
        }
    }
}

if (!function_exists('apply_filters')) {
    function apply_filters($tag, $value, ...$args) {
        $GLOBALS['mock_filters'][] = ['tag' => $tag, 'value' => $value, 'args' => $args];
        if (array_key_exists($tag, $GLOBALS['mock_filter_returns'] ?? [])) {
            return $GLOBALS['mock_filter_returns'][$tag];
        }
        return $value;
    }
}

if (!function_exists('add_action')) {
    function add_action($tag, $cb, $priority = 10, $accepted_args = 1) {
        return true;
    }
}

if (!function_exists('add_filter')) {
    function add_filter($tag, $cb, $priority = 10, $accepted_args = 1) {
        return true;
    }
}

if (!function_exists('home_url')) {
    function home_url($path = '') {
        $base = $GLOBALS['mock_home_url_base'] ?? 'https://example.test';
        return rtrim($base, '/') . '/' . ltrim((string) $path, '/');
    }
}

if (!function_exists('is_wp_error')) {
    function is_wp_error($thing) {
        return $thing instanceof WP_Error;
    }
}

if (!function_exists('wp_json_encode')) {
    function wp_json_encode($data, $options = 0, $depth = 512) {
        return json_encode($data, $options, $depth);
    }
}

if (!function_exists('wp_remote_post')) {
    function wp_remote_post($url, $args = []) {
        if (!empty($GLOBALS['mock_http_responses'])) {
            return array_shift($GLOBALS['mock_http_responses']);
        }
        return ['response' => ['code' => 200], 'body' => '{}'];
    }
}

if (!function_exists('wp_remote_retrieve_response_code')) {
    function wp_remote_retrieve_response_code($response) {
        if (is_wp_error($response)) {
            return 0;
        }
        return $response['response']['code'] ?? 200;
    }
}

if (!function_exists('wp_remote_retrieve_body')) {
    function wp_remote_retrieve_body($response) {
        if (is_wp_error($response)) {
            return '';
        }
        return $response['body'] ?? '';
    }
}

if (!function_exists('get_user_meta')) {
    function get_user_meta($user_id, $key = '', $single = false) {
        $val = $GLOBALS['mock_user_meta'][$user_id][$key] ?? ($single ? '' : []);
        return $single ? $val : (array) $val;
    }
}

if (!function_exists('update_user_meta')) {
    function update_user_meta($user_id, $meta_key, $meta_value, $prev_value = '') {
        $GLOBALS['mock_user_meta'][$user_id][$meta_key] = $meta_value;
        return true;
    }
}

if (!function_exists('delete_user_meta')) {
    function delete_user_meta($user_id, $meta_key, $meta_value = '') {
        $GLOBALS['mock_sequence'][] = ['delete_user_meta', $meta_key];
        unset($GLOBALS['mock_user_meta'][$user_id][$meta_key]);
        return true;
    }
}

if (!function_exists('is_user_logged_in')) {
    function is_user_logged_in() {
        return (int) ($GLOBALS['mock_current_user_id'] ?? 0) > 0;
    }
}

if (!function_exists('get_current_user_id')) {
    function get_current_user_id() {
        return (int) ($GLOBALS['mock_current_user_id'] ?? 0);
    }
}

if (!function_exists('wp_verify_nonce')) {
    function wp_verify_nonce($nonce, $action = -1) {
        $expected = $GLOBALS['mock_nonces'][$action] ?? null;
        return is_string($nonce) && $nonce !== '' && $expected !== null && hash_equals((string) $expected, (string) $nonce);
    }
}

if (!function_exists('wp_cache_delete')) {
    function wp_cache_delete($key, $group = '') {
        return true;
    }
}

if (!function_exists('maybe_serialize')) {
    function maybe_serialize($data) {
        if (is_array($data) || is_object($data)) {
            return serialize($data);
        }
        return $data;
    }
}

if (!function_exists('sanitize_text_field')) {
    function sanitize_text_field($str) {
        return htmlspecialchars(strip_tags((string) $str), ENT_QUOTES, 'UTF-8');
    }
}

if (!class_exists('WP_Error')) {
    class WP_Error {
        private $code;
        private $message;
        private $data;

        public function __construct($code = '', $message = '', $data = '') {
            $this->code = $code;
            $this->message = $message;
            $this->data = $data;
        }

        public function get_error_code() {
            return $this->code;
        }

        public function get_error_message() {
            return $this->message;
        }

        public function get_error_data($code = '') {
            return $this->data;
        }
    }
}

if (!class_exists('WP_REST_Request')) {
    class WP_REST_Request {
        private $headers = [];
        private $params = [];
        private $json = [];
        private $files = [];

        public function set_header($key, $value) {
            $this->headers[strtolower((string) $key)] = $value;
        }

        public function get_header($key) {
            $k = strtolower((string) $key);
            return $this->headers[$k] ?? '';
        }

        public function set_param($key, $value) {
            $this->params[$key] = $value;
        }

        public function get_param($key) {
            return $this->params[$key] ?? null;
        }

        public function get_json_params() {
            return $this->json;
        }

        public function get_file_params() {
            return $this->files;
        }
    }
}

require_once VOICE_HUB_PATH . 'includes/autoload.php';
