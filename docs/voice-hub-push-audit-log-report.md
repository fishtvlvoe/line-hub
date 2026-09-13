▋ voice-agent 審計日誌補洞報告

• 位置：`includes/liff/class-voice-product-confirmation.php` 的 `send_confirmation()`，在 `LineMessagingFacade::send_flex()`（或 injectable `$send_flex`）回傳後一律寫 log。

• 事件類型：
  - `voice_hub_push_success`（send_flex 回傳 true）
  - `voice_hub_push_failed`（send_flex 回傳 false）

• 記錄內容：`product_id`、`user_id`、遮罩後 `line_uid`（同 UserApi 前4後4）、`channel`（有 reply_token → `reply`，空 → `push`）、`timestamp`。

• Logger：優先 `BuyGoPlus\Services\WebhookLogger::get_instance()->log()`（對齊文字上架 product_created 寫法）；沒有 BGo 時退回 `LineHub\Webhook\WebhookLogger::log()`。單元測試透過 injectable `$logger` mock。

• 成功/失敗判斷：`LineMessagingFacade::send_flex()` 回傳 `bool`（`!is_wp_error($result)`），所以可以真實分辨成功/失敗，不是只能記 attempted。限制：`channel` 依「有無 reply_token」推斷；若 reply 失敗後 push fallback 成功，facade 仍回 true，本層可能標成 `reply`（LIFF 語音路徑通常 token 為空，實際是 push）。HTTP 狀態碼沒有額外往上透傳，沒有重構 MessagingService。

• 測試：`tests/Unit/Liff/VoiceProductConfirmationTest.php` 新增 success/failed log 觸發與 mask 測試。

• 結果：
  - line-hub `vendor/bin/phpunit -c phpunit-unit.xml`：31 tests OK
  - voice-hub `vendor/bin/phpunit -c phpunit-unit.xml`：26 tests OK
