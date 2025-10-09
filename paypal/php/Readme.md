# MeshCheckout PayPal – PHP Integration Guide

This guide shows how to embed MeshCheckout’s PayPal flow in a non‑WooCommerce PHP platform using the lightweight SDK and the platform JS bundle.

## Overview
- Server:
  - Use the PHP SDK to call the gateway `select` endpoint and render JS config to the checkout page.
  - On form submit (after PayPal approval), call the SDK `confirm` endpoint to finalize the order.
- Client:
  - Load the platform JS bundle `platforms/paypal/php/checkout.min.js` (UMD).
  - Initialize the iframe flow and handle the `onApproved` callback to submit your form.

## Requirements
- PHP 7.4+ with cURL enabled (or streams fallback).
- Node v20 if you want to rebuild the JS bundle (already committed in the repo).

## Files
- SDK: `platforms/paypal/php/class-meshcheckout-paypal-api.php`
- Web example – Checkout page: `platforms/paypal/php/example/checkout.php`
- Web example – Process page: `platforms/paypal/php/example/process.php`
- Platform JS bundle (UMD): `platforms/paypal/php/checkout.min.js`

## 1) Include the SDK
```php
require_once __DIR__ . '/../class-meshcheckout-paypal-api.php';

$api = new MeshCheckoutPayPalAPI([
  'gateway_url'          => 'https://demo.safeinmesh.com',
  'token'                => 'YOUR_BEARER_TOKEN',
  'group'                => 'your_platform',
  'mode'                 => 'live', // or 'test' / 'dev'
  // Optional: applies to item_name_N expansion during confirm
  'product_name_format'  => 'Product #[product_id]',
]);
```

## 2) Checkout page (select + render config)
- Build a normalized cart summary for the iframe via `window._mcOrderData`.
- Call `$api->select([...])` to initialize the session. The SDK auto‑detects the client IP; you only pass `amount` (major units) and `currency`.
- Render `window.mcpaypal` (intent, checkout.su/str/site_id/currency, etc.).
- Embed the UMD bundle and initialize the flow.

Minimal pattern:
```php
$select = $api->select([
  'amount'   => '35.57',
  'currency' => 'USD',
  'version'  => 'my_platform@1.0.0',
  'store'    => 'https://example.com',
]);

// On the page
?>
<script>
  window._mcOrderData = {
    currency: 'USD',
    amounts: { items_subtotal: '34.98', shipping: '3.49', tax: '2.10', discount: '5.00', total: '35.57' },
    items: [
      { id: 'SKU-123', sku: 'SKU-123', name: 'Blue T-Shirt', quantity: 1, unit_amount: '19.99' },
      { id: 'SKU-456', sku: 'SKU-456', name: 'Hat',          quantity: 1, unit_amount: '14.99' },
    ],
  };

  window.mcpaypal = {
    intent: 'capture',
    checkout: {
      status: <?php echo (int)($select['status'] ?? 0); ?>,
      msg: <?php echo json_encode($select['msg'] ?? ''); ?>,
      site_id: <?php echo json_encode($select['site_id'] ?? ''); ?>,
      currency: 'USD',
      su: <?php echo json_encode($select['su'] ?? ''); ?>,
      str: <?php echo json_encode($select['str'] ?? ''); ?>,
    },
    hide_funding_methods: ['VENMO'],
    button_label: 'checkout',
    // Optional global format for item names in both JS and PHP SDK
    product_name_format: 'Product #[product_id]'
  };
</script>
<script src="../checkout.min.js"></script>
<script>
  (function(){
    var SDK = window.MeshPayPalCheckoutSDK;
    var checkout = new SDK.MeshPayPalCheckout({
      placeOrderButton: '#submit-button',   // selector of your form submit button
      form: '#checkout-form',               // form to submit on approval
      paymentData: {
        amount: String(window._mcOrderData.amounts.total),
        currency: window._mcOrderData.currency,
        mode: 'live',
      },
      onApproved: function(_payload, ctx){
        var btn = document.querySelector('#submit-button');
        if (btn) btn.style.display = '';
        var form = ctx.form || document.getElementById('checkout-form');
        if (form) {
          var evt = new Event('submit', { bubbles: true, cancelable: true });
          if (!form.dispatchEvent(evt)) form.submit();
        }
      }
    });
    checkout.init();
  })();
</script>
<?php
```

The example page `platforms/paypal/php/example/checkout.php` implements this pattern and posts the form to `platforms/paypal/php/example/process.php` (user is redirected there after submit).

## 3) Process page (confirm)
On POST, decode `mesh_paypal_data` (written by the platform script on approval), then call `confirm`:

```php
require_once __DIR__ . '/../class-meshcheckout-paypal-api.php';

$api = new MeshCheckoutPayPalAPI([
  'gateway_url' => 'https://demo.safeinmesh.com',
  'token'       => 'YOUR_BEARER_TOKEN',
  'group'       => 'your_platform',
  'mode'        => 'live',
  'product_name_format' => 'Product #[product_id]',
]);

$orderId      = $_POST['order_id'];
$orderTotal   = $_POST['order_total'];    // major units e.g. "35.57"
$currency     = $_POST['currency'];       // e.g. "USD"
$meshDataTxt  = $_POST['mesh_paypal_data'] ?? '';
$mesh         = json_decode(rawurldecode($meshDataTxt), true);

$paymentArgs = [
  // Other importan params ...
  
  // Build from your order; example below mirrors Woo fields
  'currency_code' => $currency,
  'return'        => 'https://example.com/checkout/return',
  'cancel_return' => 'https://example.com/checkout/cancel',
  'invoice'       => 'INV-' . $orderId,
  'custom'        => json_encode(['order_id' => $orderId, 'order_key' => 'demo_key_' . $orderId]),
  'products'      => [
    [ 'name' => 'Blue T-Shirt', 'sku' => 'SKU-123', 'product_id' => 123, 'quantity' => 1, 'price' => '19.99' ],
    [ 'name' => 'Hat',          'sku' => 'SKU-456', 'product_id' => 456, 'quantity' => 1, 'price' => '14.99' ],
  ],
  // more fields
];

$confirm = $api->confirm([
  'total_price'     => $orderTotal,
  'currency'        => $currency,
  'site_id'         => $mesh['site_id'],
  'paypal_order_id' => $mesh['order_id'],
  'order_id'        => $orderId,
  'payment_args'    => $paymentArgs, // SDK expands products[] → item_name_N/quantity_N/amount_N
  'store_url'       => 'https://example.com',
  'testmode'        => 'no',
  'intent'          => 'capture',
  'method'          => 'paypal',
  'version'         => 'sdk@1.0.0',
]);
```

The sample process page at `platforms/paypal/php/example/process.php` shows this end‑to‑end.

## 4) Optional: capture, void, refund
```php
// Capture an authorized order
$api->capture([ 'order_id' => $orderId, 'store_url' => 'https://example.com' ]);

// Void an authorization
$api->void([ 'order_id' => $orderId, 'store_url' => 'https://example.com' ]);

// Refund (full/partial)
$api->refund([
  'token'         => 'MESHCHECKOUT-TOKEN',
  'txn_id'        => 'GATEWAY-TXN-ID',
  'order_id'      => $orderId,
  'amount'        => '10.00',
  'currency_code' => 'USD',
  'reason'        => 'Customer request',
  'testmode'      => 'no',
  'group'         => 'your_platform',
  'store_url'     => 'https://example.com',
]);
```

## Configuration Notes
- `product_name_format` (global): applies to both frontend (JS) and backend (SDK confirm expansion)
  - Tags: `[product_id]`, `[first_word]`, `[last_word]`, `[rand_str]`
  - Default: `Product #[product_id]`
- The SDK auto‑detects IP for `select` (Cloudflare `HTTP_CF_CONNECTING_IP`, `X-Real-IP`, first `X-Forwarded-For`, or `REMOTE_ADDR`).
- To hide funding methods or change the PayPal button label, set `hide_funding_methods` and `button_label` in `window.mcpaypal`.

## Build the JS bundle (optional)
Already committed, but if you need to rebuild:
```bash
nvm use && npm ci
npm run build:platforms    # outputs platforms/paypal/checkout.min.js
```

## Flow Recap
1) Checkout page calls `select` and renders `window._mcOrderData` + `window.mcpaypal`.
2) Load `platforms/paypal/checkout.min.js`. The iframe handles PayPal.
3) On approval, the script writes `mesh_paypal_data` to the form and submits.
4) `process.php` receives the POST and calls `confirm`.

That’s it — your platform can now use MeshCheckout’s PayPal across a standard PHP stack without WooCommerce.
