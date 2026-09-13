## Why

Merchants using Line Hub + BuyGo+1 (BGo) currently list products by sending a photo then typing product details as text in a LINE chat. Typing product name, price, and quantity by phone is slow and error-prone for merchants who are often on the move. Voice input, already proven viable on real devices for a different product (BNI one-on-one intake form, using xAI Grok Voice Realtime through a LIFF page), can replace the typing step with a spoken description that is parsed into the same structured fields BGo already accepts. This is being built as a sellable feature for a new client engagement, so it must support per-site configuration from the start.

## What Changes

- New shared plugin `voice-hub` hosting the voice session client (xAI Grok Voice Realtime WebSocket), a LIFF page for capturing product photo + spoken description, and a text confirmation screen before submission.
- `voice-hub` exposes a WordPress hook that Line Hub and BGo each consume; no direct class instantiation across plugin boundaries.
- Line Hub provides the LIFF container/login flow that `voice-hub`'s page loads inside (reusing `includes/liff/`).
- `voice-hub` output is normalized to the same shape as BGo's `ProductDataParser::parse()` output, and calls BGo's existing `FluentCartService::create_product()` — no new product-creation logic is written.
- Photo capture happens inside the `voice-hub` LIFF page (camera/gallery picker) and is stored using the same `pending_product_image` user-meta mechanism BGo's `LineProductCreator` already uses, so both the LINE-chat photo-then-text flow and the new voice flow feed the same downstream creation path.
- A new server-side endpoint (in `voice-hub`) exchanges BGo/Line Hub's own `XAI_API_KEY` for a short-lived xAI client secret per session; the real key never reaches the browser.
- `XAI_API_KEY` and related settings are stored per-site in WordPress options (pattern matching Line Hub's `class-settings-service.php`), independent of the key used by the unrelated BNI project, so usage/billing is isolated per client site.
- After voice capture completes, the LIFF page shows a text preview of the parsed product data (name, price, quantity) and requires explicit user confirmation before `create_product()` is called; no product is created directly from voice output.
- MVP scope covers only simple (non-variation) products. Multi-variation voice listing is out of scope for this change.
- Per-site usage guardrail: an admin-configurable usage cap/alert for `XAI_API_KEY` calls (modeled after the existing `handleXaiUsageDashboard` usage-query pattern in the unrelated BNI project) to prevent runaway third-party API cost on a client site.
- The LIFF confirmation/voice screen discloses that spoken input is processed by a third-party voice API (xAI).
- LINE LIFF Channel setup for each client site is performed by the development team, not the client, and the completed channel/account is handed to the client after setup.

## Capabilities

### New Capabilities

- `voice-product-listing`: End-to-end capability for creating a BGo product from a spoken description captured through a LINE LIFF page, including photo capture, xAI Grok Voice Realtime session handling, per-site API key configuration, usage capping, text-confirmation-before-submit, and handoff into BGo's existing product-creation service.

### Modified Capabilities

(none — BGo's product creation and Line Hub's LIFF container are consumed as-is; no changes to their existing requirements)

## Impact

- New plugin directory (sibling to `line-hub` and `buygo-plus-one` under `8-外掛/`): `voice-hub/` — new WordPress plugin bootstrap, LIFF page assets, xAI session-token endpoint, settings storage, usage-cap logic.
- `line-hub` (this repo): exposes/loads the `voice-hub` LIFF entry point through `includes/liff/`; no changes to existing LINE messaging or webhook logic.
- `buygo-plus-one`: no code changes required for MVP — `voice-hub` calls the existing public methods `FluentCartService::create_product()` and follows the data shape of `ProductDataParser::parse()` and the `pending_product_image` user-meta convention already used by `includes/services/class-line-product-creator.php`. If those methods' signatures are not already safe to call from another plugin, that gap must be confirmed during design/tasks.
- Third-party dependency: xAI Grok Voice Realtime API (`wss://api.x.ai/v1/realtime`), billed per client site via an independently issued `XAI_API_KEY`.
- Reference implementation (not reused directly, ported concepts only): `bni-ai-saas/src/voice/` (TypeScript/Next.js) and the real-device-tested LIFF + xAI microphone flow documented for the unrelated BNI project.
