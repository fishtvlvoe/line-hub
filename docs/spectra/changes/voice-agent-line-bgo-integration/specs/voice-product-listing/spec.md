## Purpose

Voice product listing lets a merchant create a simple (non-variation) BuyGo+1 product by capturing a photo and speaking a description inside a LINE LIFF page, replacing manual typing with a spoken-then-confirmed flow, while reusing BuyGo+1's existing product-creation logic unchanged.

## ADDED Requirements

### Requirement: Photo capture inside the LIFF page

The voice-hub LIFF page SHALL let the user capture or select a product photo before starting a voice session, and SHALL stage that photo using the same user-meta convention (`pending_product_image`, `pending_product_type`, `pending_product_timestamp`) BuyGo+1's existing text-based listing flow uses.

#### Scenario: User selects a photo before speaking

- **WHEN** the user opens the voice product listing LIFF page and taps the photo picker
- **THEN** the selected image is uploaded as a WordPress media attachment and its ID is stored in `pending_product_image` for that user

#### Scenario: Voice session cannot start without a photo

- **WHEN** the user taps the microphone control before selecting or capturing a photo
- **THEN** the page SHALL block starting the voice session and SHALL prompt the user to add a photo first

### Requirement: Voice session establishes a short-lived xAI credential per request

The system SHALL expose a server-side endpoint that exchanges the site's stored `XAI_API_KEY` for a short-lived xAI Realtime client secret, and SHALL NOT transmit the underlying `XAI_API_KEY` to the browser at any point.

#### Scenario: Successful session token issuance

- **WHEN** the LIFF page requests a voice session token and the site has a valid, uncapped `XAI_API_KEY`
- **THEN** the endpoint returns a client secret and expiry, and no response body or header contains the underlying `XAI_API_KEY`

#### Scenario: Token exchange failure blocks voice session start

- **WHEN** the token exchange request to xAI fails (network error or invalid key)
- **THEN** the LIFF page SHALL show a retry prompt and SHALL NOT open a WebSocket connection

### Requirement: Per-site usage cap on voice sessions

Each WordPress site SHALL have an administrator-configurable usage cap on `XAI_API_KEY` voice sessions, and the system SHALL refuse to issue a new session token once that site's cap is reached within the configured period.

#### Scenario: Usage cap reached blocks new sessions

- **WHEN** a site's voice session usage has reached its configured cap for the current period
- **THEN** requesting a new session token SHALL fail with a usage-cap error, and the LIFF page SHALL display a "voice quota reached" message before attempting to open a WebSocket connection

#### Scenario: Usage below cap succeeds normally

- **WHEN** a site's voice session usage is below its configured cap
- **THEN** requesting a new session token SHALL succeed as normal

### Requirement: Third-party voice processing disclosure

The LIFF page SHALL display a disclosure that spoken audio is processed by a third-party voice API (xAI) before the user can start recording.

#### Scenario: Disclosure shown before first recording

- **WHEN** the user opens the voice product listing LIFF page for the first time in a session
- **THEN** the page SHALL display the third-party processing disclosure before the microphone control becomes usable

### Requirement: Voice output normalized to BuyGo+1's existing simple-product shape

Parsed voice input SHALL be normalized into the same data shape BuyGo+1's `ProductDataParser::parse()` produces for a simple product (`name`, `price`, `original_price`, `quantity`, `type: 'simple'`) before any product-creation call is made.

#### Scenario: Complete spoken description normalizes correctly

- **WHEN** the user speaks a product name, a price, and a quantity, and the xAI tool call returns all three values
- **THEN** the system SHALL produce a data object with `type: 'simple'`, the spoken `name`, `price`, and `quantity`, and `original_price` set to `null` when no discount price was spoken

##### Example: normalized voice output

- **GIVEN** the user says "藍色小提袋，價格三百元，庫存十個"
- **WHEN** the xAI tool call returns `{ name: "藍色小提袋", price: 300, quantity: 10 }`
- **THEN** the normalized data is `{ name: "藍色小提袋", price: 300, original_price: null, quantity: 10, type: "simple" }`

### Requirement: Text confirmation required before product creation

After voice parsing completes, the LIFF page SHALL display a text preview of the normalized name, price, and quantity, and SHALL require an explicit user confirmation action before calling BuyGo+1's product-creation service. No product SHALL be created directly from unconfirmed voice output.

#### Scenario: User confirms and product is created

- **WHEN** the user reviews the text preview and taps "Confirm"
- **THEN** the system calls BuyGo+1's `FluentCartService::create_product()` with the normalized data and the staged photo, and on success returns a LINE Flex confirmation message matching the existing text-based flow's format

#### Scenario: User edits a misheard value before confirming

- **WHEN** the text preview shows a price or quantity the user did not intend and the user edits that field on screen
- **THEN** the system SHALL use the edited value, not the originally parsed value, when the user subsequently taps "Confirm"

#### Scenario: User cancels without confirming

- **WHEN** the user closes the LIFF page or taps "Cancel" instead of "Confirm"
- **THEN** no product is created and no pending photo/voice state persists beyond the existing timeout already used by the text-based flow

### Requirement: Product creation failure is surfaced to the user

When BuyGo+1's product-creation call fails, the system SHALL surface the failure reason to the user in the same message format the existing text-based listing flow uses.

#### Scenario: Underlying product creation returns an error

- **WHEN** `FluentCartService::create_product()` returns a `WP_Error` after the user confirms
- **THEN** the user SHALL see a failure message in the form `❌ 商品建立失敗：<message>`, delivered as a LINE reply when a reply context is available, otherwise shown inline on the LIFF page

### Requirement: MVP scope excludes multi-variation products

The voice product listing capability SHALL only support creating simple (non-variation) products; it SHALL NOT attempt to create multi-variation products.

#### Scenario: Spoken description implies multiple variations

- **WHEN** the parsed voice output would require more than one variation (e.g. multiple colors or sizes mentioned)
- **THEN** the system SHALL NOT attempt automatic multi-variation creation, and SHALL direct the user to the existing text-based flow for multi-variation listings
