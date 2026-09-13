<!DOCTYPE html>
<html <?php language_attributes(); ?>>
<head>
    <meta charset="<?php bloginfo('charset'); ?>">
    <meta name="viewport" content="width=device-width, initial-scale=1, maximum-scale=1">
    <title><?php echo esc_html__('語音上架商品', 'voice-hub'); ?></title>
    <?php wp_head(); ?>
</head>
<body class="voice-hub-liff">
<main class="vh-page" id="vhPage">
    <h1 class="vh-title"><?php echo esc_html__('語音上架商品', 'voice-hub'); ?></h1>
    <p class="vh-hint"><?php echo esc_html__('先拍照，再說出商品名稱、價格與數量。', 'voice-hub'); ?></p>

    <section class="vh-disclosure" id="vhDisclosure" hidden>
        <p><?php echo esc_html__('語音內容會送到第三方語音服務（xAI）處理。同意後才能開始錄音。', 'voice-hub'); ?></p>
        <button type="button" id="vhDisclosureAccept" class="vh-btn"><?php echo esc_html__('我了解了', 'voice-hub'); ?></button>
    </section>

    <section class="vh-photo">
        <label class="vh-photo-label">
            <span><?php echo esc_html__('商品照片', 'voice-hub'); ?></span>
            <input type="file" id="vhPhotoInput" accept="image/*" capture="environment">
        </label>
        <div class="vh-photo-preview" id="vhPhotoPreview" aria-live="polite"></div>
        <p class="vh-status" id="vhPhotoStatus"></p>
    </section>

    <section class="vh-mic">
        <button type="button" id="vhMicBtn" class="vh-btn vh-btn-mic" disabled aria-disabled="true">
            <?php echo esc_html__('開始語音輸入', 'voice-hub'); ?>
        </button>
        <p class="vh-status" id="vhMicStatus"></p>
        <p class="vh-prompt" id="vhPhotoPrompt" hidden><?php echo esc_html__('請先新增商品照片，才能開始語音輸入。', 'voice-hub'); ?></p>
    </section>

    <section class="vh-confirm" id="vhConfirm" hidden>
        <h2><?php echo esc_html__('確認商品資料', 'voice-hub'); ?></h2>
        <label>名稱 <input type="text" id="vhName"></label>
        <label>價格 <input type="number" id="vhPrice" min="1" step="1"></label>
        <label>數量 <input type="number" id="vhQuantity" min="0" step="1"></label>
        <div class="vh-confirm-actions">
            <button type="button" id="vhConfirmBtn" class="vh-btn"><?php echo esc_html__('確認上架', 'voice-hub'); ?></button>
            <button type="button" id="vhCancelBtn" class="vh-btn vh-btn-secondary"><?php echo esc_html__('取消', 'voice-hub'); ?></button>
        </div>
        <p class="vh-status vh-error" id="vhError" hidden></p>
        <p class="vh-status vh-success" id="vhSuccess" hidden></p>
    </section>
</main>
<?php wp_footer(); ?>
</body>
</html>
