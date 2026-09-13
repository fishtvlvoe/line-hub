# vhConfirmBtn click no-op investigation

## Verdict

Not an application bug. Frontend event binding is correct. Observed ego-browser symptom matches clicking `#vhConfirmBtn` while ancestor `#vhConfirm` still has the HTML `hidden` attribute (display:none, 0×0 hit box). Native CDP `page.click` then times out with "element is hidden or inert"; `#vhSuccess` / `#vhError` stay hidden. Direct `Element.click()` or the same `fetch` from console still works — matching the coordinator's REST success (product_id 223).

## Code review findings

### Template (`voice-hub/templates/voice-product-listing.php`)

- No `<form>` wraps the confirm section.
- Button is `<button type="button" id="vhConfirmBtn">` — not submit.
- Confirm block starts as `<section id="vhConfirm" hidden>`.

### JS (`voice-hub/assets/js/voice-product-page.js`)

- Listener registered at load: `els.confirmBtn.addEventListener("click", … → confirmProduct())`.
- `confirmProduct` clears error/success, POSTs `cfg.restUrl + "/products"`, then shows success or error.
- No early throw before the confirm listener in the binding chain (disclosure → photo → mic → confirm → cancel).
- Script enqueued in footer after DOM (`class-liff-page.php`); syntax OK.
- Live `https://one.buygo.me/wp-content/plugins/voice-hub/assets/js/voice-product-page.js` matches worktree; Local Sites plugin copy identical.

### CSS (`voice-hub/assets/css/voice-product.css`)

- No `pointer-events: none`, no covering `position:fixed` / z-index overlay on the confirm button.
- Only opacity rule is `.vh-btn:disabled { opacity: 0.45 }` (mic gate), not confirm.

## Reproduction evidence (ego-browser fixture)

Fixture mirrored the template: `#vhConfirm[hidden]` + `#vhConfirmBtn` with a click listener that unhides `#vhSuccess`.

| Case | Action | Result |
|------|--------|--------|
| A | `page.click('#vhConfirmBtn')` while parent hidden | Timeout: "matched 1 elements, but none can receive input; element is hidden or inert"; clicks=0; success stays hidden; btnRect 0×0 |
| B | `element.click()` via `page.evaluate` while parent hidden | Listener fires; success shown |
| C | Fill inputs but leave `#vhConfirm.hidden=true`, then `page.click` | Same failure as A |
| D | Set `#vhConfirm.hidden=false`, then `page.click` | Listener fires; success shown |

Node unit probe of the real IIFE: after unhide + fill, synthetic `.click()` → 1 fetch → success text `商品已建立 #999`.

## Why this looks like "button broken"

1. Injecting fake `submit_product` args by DOM fill without `vhConfirm.hidden = false` (or without going through `showConfirm`) leaves the button non-hittable.
2. ego-browser / CDP `page.click` requires a usable hit target; it does not fall back to `HTMLElement.click()`.
3. Snapshot/DOM inspection can still list the button text while `hidden` is set, so automation may believe the confirm UI is "shown".
4. Re-running the fetch in console bypasses the click path entirely — proves backend only.

## Code changes

None. No frontend fix required for real finger/touch clicks on a properly shown confirm panel (`showConfirm` already clears `hidden`).

## Tests

```
cd voice-hub && vendor/bin/phpunit -c phpunit-unit.xml
# OK — Tests: 25, Assertions: 79
```

(Root `vendor/bin/phpunit -c phpunit-unit.xml` has no root vendor; voice-hub suite is the relevant one.)

## Recommended automation probe (future E2E)

Before `page.click('#vhConfirmBtn')`:

```js
await page.evaluate(() => {
  const c = document.getElementById('vhConfirm');
  return { hidden: c.hidden, rect: document.getElementById('vhConfirmBtn').getBoundingClientRect() };
});
// Expect hidden===false and width/height > 0
// Prefer: call the same path as voice tool — set values then c.hidden = false
// Or: page.evaluate(() => document.getElementById('vhConfirmBtn').click())
```
