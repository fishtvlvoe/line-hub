## Context

Line Hub (this repo) is a WordPress plugin exposing LINE messaging, LIFF pages, and OAuth login, with a documented rule that its own internal classes must never be `new`'d directly by another plugin — external plugins should only interact through `do_action`/`apply_filters` hooks (`line_hub/{action}/{type}`).

BuyGo+1 (`buygo-plus-one`) is a separate WordPress plugin with an existing LINE-chat product-listing flow: a user sends a photo, then a text message; `ProductDataParser::parse()` turns the text into a structured array (`name`, `price`, `original_price`, `quantity`, `type`), and `FluentCartService::create_product($product_data, $image_ids)` (a plain public method, confirmed in `includes/services/class-fluentcart-service.php`) creates the FluentCart product. The photo is staged beforehand via `pending_product_image` / `pending_product_type` / `pending_product_timestamp` user meta, consumed by `includes/services/class-line-product-creator.php::handleProductInfo()`.

Note: a sibling directory, `buygo-plus-one-sp-redesign`, contains an older sales-page project (not the live plugin) and also reaches into Line Hub via `class_exists('\LineHub\Services\...')` + direct instantiation. Confirmed with the project owner that `buygo-plus-one` (not the `-sp-redesign` variant) is the actively deployed plugin; this design targets `buygo-plus-one` exclusively and does not follow the `-sp-redesign` variant's direct-instantiation pattern. `buygo-plus-one-sp-redesign` is out of scope for this change and is a candidate for separate archival, not addressed here.

A separate, unrelated project (`bni-ai-saas`, Next.js/TypeScript) already implements a working voice-to-structured-data flow using xAI Grok Voice Realtime over a raw WebSocket, with a server endpoint that exchanges a stored `XAI_API_KEY` for a short-lived client secret so the real key never reaches the browser. The same session/reconnect/tool-call pattern was already validated on a real device inside a LINE in-app browser for a different capability (BNI one-on-one intake), confirming LIFF's WebSocket + microphone access is viable — this change ports the *pattern*, not the TypeScript code, into a new PHP + vanilla JS plugin.

This feature is being built for a paying client, so per-site configuration (not a single hardcoded key) is a hard requirement from the outset.

## Goals / Non-Goals

**Goals:**

- Let a merchant create a simple (non-variation) BGo product by taking/selecting a photo and speaking a description inside a LINE LIFF page, with no typing required.
- Reuse BGo's existing product-creation logic (`FluentCartService::create_product()`) and data shape (`ProductDataParser::parse()` output) unchanged.
- Keep the voice capability in its own plugin (`voice-hub`) so it is not permanently coupled to Line Hub's internal implementation, and so a third consumer could adopt it later without depending on Line Hub.
- Support one `XAI_API_KEY` (and related settings) per WordPress site, independent of any other project's key, with an admin-configurable usage cap.
- Require an explicit user confirmation step (text preview of parsed fields) before any product is created — never create a product directly from unconfirmed voice output.

**Non-Goals:**

- Multi-variation (multiple colors/sizes) voice listing — deferred to a future change.
- Phone-call voice intake (PSTN) — this is browser/LIFF microphone only, same as the validated BNI reference.
- Changing BGo's or Line Hub's existing LINE-chat text-based listing flow — it continues to work unmodified alongside the new voice flow.
- Sharing the `XAI_API_KEY` or usage quota with the unrelated BNI project.

## Decisions

### voice-hub is a new, independent plugin consumed by hook

Alternatives considered: (a) build the voice module inside Line Hub, have BGo consume it via Line Hub's `line_hub/{action}/{type}` hooks; (b) build it inside BGo directly.
Chosen: a third plugin, `voice-hub`, because the capability (LIFF page + xAI session + confirmation UI) is conceptually independent of both LINE messaging (Line Hub) and product catalog management (BGo), and a future consumer should not have to depend on either. Line Hub and BGo each consume `voice-hub` through WordPress hooks it exposes (naming convention `voice_hub/{action}/{type}`, mirroring Line Hub's own convention) — never through direct class instantiation, consistent with Line Hub's documented hook-only contract. Cost of this choice is one extra plugin scaffold (composer.json, autoloader, main bootstrap file); the BGo-side hook-listening code is the same amount of work under any of the three alternatives.

### Voice output is normalized to ProductDataParser's existing shape

Alternative considered: define a new, voice-specific data contract and have BGo add a second code path to consume it.
Chosen: the xAI tool-call schema in `voice-hub` is written to emit exactly the fields `ProductDataParser::parse()` already produces for a simple product (`name`, `price`, `original_price`, `quantity`, `type: 'simple'`), so `voice-hub` can call `FluentCartService::create_product($product_data, $image_ids)` directly with no new BGo code. This is the smallest change that reuses proven product-creation logic (price-in-cents conversion, null-vs-zero quantity handling, FluentCart variation table writes) instead of re-implementing it.

### Photo capture reuses the pending_product_image user-meta convention

The `voice-hub` LIFF page uploads the photo to a WordPress media attachment and writes `pending_product_image` / `pending_product_type` / `pending_product_timestamp` user meta using the same keys BGo's `LineProductCreator` already reads, so the same downstream creation call works whether the photo arrived via LINE chat or via the voice-hub LIFF page.

### Per-site XAI_API_KEY stored as a WordPress option, not a constant

Alternative considered: `define('XAI_API_KEY', ...)` in `wp-config.php` per site, matching how `bni-ai-saas` currently holds its key.
Chosen: store the key (and a usage cap value) as a WordPress option managed by a `voice-hub` settings service, following Line Hub's own `class-settings-service.php` pattern, because this change must be resold to multiple client sites without a code deploy per site, and each site's usage must be attributable and cappable independently.

### Text confirmation is mandatory before product creation

The xAI tool-call flow completes into a client-side preview state, not directly into `create_product()`. The LIFF page renders the parsed name/price/quantity and requires an explicit "confirm" tap; only that tap triggers the server call that creates the product. This mirrors the equivalent confirmation step already used in the reference voice-intake project.

## Implementation Contract

**Behavior**: A LINE user opens a LIFF entry point (surfaced by Line Hub) for "voice product listing." They capture or select a photo, tap a microphone control, speak a product name, price, and (optionally) quantity, and the page shows a text preview of the three parsed fields. Tapping "Confirm" creates a simple BGo product with that photo and those fields and returns a LINE Flex confirmation message, exactly as the existing text-based flow does. Canceling or closing the page without confirming creates nothing.

**Interface / data shape**:
- `voice-hub` exposes a REST route (e.g. `POST /wp-json/voice-hub/v1/session`) that returns `{ clientSecret: string, expiresAt: number }`, obtained by exchanging the site's stored `XAI_API_KEY` for a short-lived xAI Realtime client secret. The real `XAI_API_KEY` never leaves the server.
- The voice tool-call schema's arguments, once parsed, MUST match the shape BGo's `ProductDataParser::parse()` returns for `type: 'simple'`: `{ name: string, price: number, original_price: number|null, quantity: int|null, type: 'simple' }`.
- After user confirmation, `voice-hub` calls `\BuyGoPlus\Services\FluentCartService::create_product($product_data, $image_ids)` with that shape plus `image_attachment_id`, `user_id`, `line_uid` merged in, matching `class-line-product-creator.php`'s existing call convention.
- `voice-hub` fires a `voice_hub/product/submitted` action (product_id, user_id, line_uid) after successful creation, and `voice_hub/product/failed` (error, user_id, line_uid) on failure, so Line Hub (or any consumer) can react without depending on `voice-hub`'s internal classes.

**Failure modes**:
- xAI session token exchange fails (network/auth) → LIFF page shows a retry prompt; no product-creation attempt is made.
- Speech parses to an incomplete or invalid shape (e.g. missing price) → confirmation screen shows the field as empty/invalid and blocks the "Confirm" button until the user fixes it via on-screen edit, not by re-speaking the whole entry.
- `create_product()` returns `WP_Error` → same failure message pattern the existing text flow uses (`❌ 商品建立失敗：<message>`), delivered as a LINE reply if a `replyToken`/`line_uid` context is available, otherwise shown inline on the LIFF page.
- Usage cap for the site's `XAI_API_KEY` is reached → LIFF page shows a clear "voice quota reached" message before opening a WebSocket session; no session token is issued.

**Acceptance criteria**:
- A manual end-to-end test on a real device inside the LINE app: open the LIFF page, capture a photo, speak a complete simple-product description, confirm, and verify the product exists in BGo/FluentCart with the spoken name/price/quantity.
- Automated test coverage for the pure-PHP pieces: tool-call-argument-to-`ProductDataParser`-shape normalization, the session-token exchange endpoint (mocked xAI response), and the usage-cap check — each independent of a live xAI connection or LINE runtime, consistent with Line Hub's existing test convention of not depending on the WordPress runtime for pure logic tests.
- `spectra validate` passes for this change with the `voice-product-listing` spec's scenarios all represented by at least one such test or the documented manual E2E step.

**Scope boundaries**:
- In scope: `voice-hub` plugin (LIFF page, xAI session client, settings/usage-cap service, hook API), Line Hub's LIFF entry-point wiring to load that page, and any BGo-side confirmation that `FluentCartService::create_product()` and `ProductDataParser`'s output shape are safe to depend on externally (read-only verification, not modification).
- Out of scope: any change to BGo's or Line Hub's existing code paths; multi-variation product support; phone-call (PSTN) voice intake; sharing infrastructure or quota with the unrelated BNI project.

## Risks / Trade-offs

- [Speech-to-number misrecognition on price/quantity (e.g. "300" heard as "3000")] → Mandatory text-confirmation screen with inline edit before any product is created (see Decisions).
- [Runaway xAI API cost from a client site] → Per-site usage cap enforced before a session token is issued, with an admin-visible usage counter.
- [Client's spoken product data is sent to a third-party API (xAI)] → LIFF page discloses this before recording starts.
- [Porting xAI Realtime WebSocket handling from TypeScript to PHP + vanilla JS may not preserve reconnect/tool-call edge-case behavior identical to `bni-ai-saas`] → Treat the ported client as new code requiring its own test coverage and a real-device verification pass; do not assume TS-parity without testing.
- [BGo's `FluentCartService`/`ProductDataParser` are plain public methods, not hook-gated, so `voice-hub` calling them directly is a tighter coupling than Line Hub's own hook convention] → Confirm during tasks whether these methods' current signatures are safe to call from `voice-hub` as-is; if not stable, consider requesting or adding a thin BGo-side action/filter as a follow-up rather than pinning to internal method signatures long-term.
- [LINE LIFF Channel setup is manual per client site] → Development team performs and verifies this setup before handoff; not something `voice-hub`'s code can automate away.

## Open Questions

- Should BGo eventually expose `create_product` via an action/filter hook instead of a plain public method, to match Line Hub's architecture convention? Not required for this change's MVP but noted as a follow-up candidate.
