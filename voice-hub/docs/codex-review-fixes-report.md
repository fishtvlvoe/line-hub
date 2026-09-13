# Codex review fixes report

## Fixes

1. Usage cap race: `UsageCapService::try_reserve()` / `release()` use compare-and-swap (wpdb CAS in production; equality check + override seam in unit tests). `SessionService` reserves before xAI exchange and releases on failure.
2. REST auth: `RestAuth::permission_check` requires login + `wp_rest` nonce + LINE binding. Applied to session/photo/products routes. LIFF page also requires LINE binding.
3. `line_uid` / `reply_token` / attachment id: resolved server-side via `LineUserGuard` + staged meta only; client body values ignored. Frontend no longer sends `line_uid` / `image_attachment_id`.
4. Price validation: reject non-finite, non-positive, and > `MAX_PRICE` (99999999) values; never coerce INF to 0.
5. `voice_hub/product/submitted` fires only after pending meta cleanup; handler exceptions are isolated.
6. Public product errors use a fixed sanitized message; raw BGo/WPDB details stay on the internal failed hook only.
7. AES encrypt/decrypt requires a real key (`NONCE_KEY` / filter); hardcoded fallback key removed; missing key fails closed.

## New / updated tests

- `SessionServiceTest`: atomic reserve with cap=1, CAS contention, release on xAI failure
- `ProductNormalizerTest`: `1e309` / INF / NaN / max / zero / negative
- `ProductCreationServiceTest`: sanitized errors, cleanup-before-hook order, hook exception isolation
- `SettingsServiceTest`: encrypt fails without key
- `RestAuthTest` (new): nonce + LINE binding permission checks

## PHPUnit

```text
cd voice-hub && vendor/bin/phpunit -c phpunit-unit.xml
# OK — 25 tests, 79 assertions
```
