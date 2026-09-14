<!DOCTYPE html>
<html <?php language_attributes(); ?>>
<head>
    <meta charset="<?php bloginfo('charset'); ?>">
    <meta name="viewport" content="width=device-width, initial-scale=1, maximum-scale=1">
    <title><?php echo esc_html(get_bloginfo('name')); ?> - LINE 登入</title>
    <?php wp_head(); ?>
    <style>
        .vh-bridge { display: flex; flex-direction: column; align-items: center; justify-content: center; min-height: 60vh; padding: 24px; text-align: center; font-family: -apple-system, BlinkMacSystemFont, "Segoe UI", sans-serif; }
        .vh-bridge-status { color: #666; margin-top: 12px; }
        .vh-bridge-error { display: none; margin-top: 16px; padding: 12px 16px; background: #fdecea; color: #c0392b; border-radius: 8px; max-width: 320px; }
        .vh-bridge-retry { display: none; margin-top: 12px; padding: 10px 24px; background: #06c755; color: #fff; border: none; border-radius: 8px; font-size: 15px; }
    </style>
</head>
<body class="voice-hub-liff-bridge">
<main class="vh-bridge">
    <p class="vh-bridge-status" id="vhBridgeStatus"><?php echo esc_html__('正在連接 LINE...', 'voice-hub'); ?></p>
    <p class="vh-bridge-error" id="vhBridgeError"></p>
    <button class="vh-bridge-retry" id="vhBridgeRetry" onclick="location.reload()"><?php echo esc_html__('重新嘗試', 'voice-hub'); ?></button>
</main>
<?php wp_footer(); ?>
</body>
</html>
