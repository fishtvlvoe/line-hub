<?php
/**
 * PSR-4 autoloader for VoiceHub.
 *
 * @package VoiceHub
 */

namespace VoiceHub;

if (!defined('ABSPATH')) {
    exit;
}

spl_autoload_register(function ($class) {
    $prefix = 'VoiceHub\\';
    $len = strlen($prefix);

    if (strncmp($prefix, $class, $len) !== 0) {
        return;
    }

    $relative_class = substr($class, $len);
    $parts = explode('\\', $relative_class);

    for ($i = 0; $i < count($parts) - 1; $i++) {
        $parts[$i] = strtolower($parts[$i]);
    }

    $class_name = array_pop($parts);
    $class_name = strtolower(preg_replace('/([a-z])([A-Z])/', '$1-$2', $class_name));
    $class_name = 'class-' . $class_name . '.php';

    $file = VOICE_HUB_PATH . 'includes/';
    if (!empty($parts)) {
        $file .= implode('/', $parts) . '/';
    }
    $file .= $class_name;

    if (file_exists($file)) {
        require_once $file;
    }
});
