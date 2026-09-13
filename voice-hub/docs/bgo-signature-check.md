# BuyGo+1 signature verification (task 8.1)

Read-only check against `/Users/fishtv/Development/Z-封存待分類/8-外掛/buygo-plus-one/` (not `buygo-plus-one-sp-redesign`).

## FluentCartService::create_product

File: `includes/services/class-fluentcart-service.php`

```php
public function create_product( $product_data, $image_ids = array() )
```

- Instance method (not static). Callers must `new FluentCartService()` then `->create_product(...)`.
- Confirmed caller convention in `class-line-product-creator.php`:

```php
$service = new FluentCartService();
$product_data = array_merge( $parsed, array(
    'image_attachment_id' => $image_id,
    'user_id'             => $user_id,
    'line_uid'            => $line_uid,
) );
$product_id = $service->create_product( $product_data, array( $image_id ) );
```

- Return: `int|\WP_Error` (product ID or error).

Task/design text that writes `FluentCartService::create_product(...)` as a static call is **notation only**; runtime must use the instance method above. Voice Hub `ProductCreationService` follows the instance convention.

## ProductDataParser::parse

File: `includes/services/class-product-data-parser.php`

```php
public function parse( $message )
```

- Instance method. Returns legacy flat array (raw fields + `type`) or `WP_Error`.
- Nested `data`/`variations` is built internally but the method returns the **legacy flat** merge.
- `parseSimpleProduct()` uses `compare_price` (not `original_price`) for optional discount.

Voice Hub normalizer (task 4.3 / design contract) emits:

`{ name, price, original_price: null, quantity, type: 'simple' }`

which is then merged with `image_attachment_id` / `user_id` / `line_uid` before `create_product()`, matching LineProductCreator's merge pattern. `original_price` is the design/spec field name for "no spoken discount"; FluentCart create path primarily consumes `name`, `price`, `quantity`, `user_id`, `line_uid`, `image_attachment_id`.

## pending_product_* keys

Confirmed used by BuyGo+1:

- `pending_product_image`
- `pending_product_type` (`simple` | `variable`)
- `pending_product_timestamp`

Voice Hub photo staging writes the same three keys with `type=simple`.
