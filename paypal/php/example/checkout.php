<?php
ini_set('display_errors', 1);
ini_set('display_startup_errors', 1); // Also useful for errors during PHP startup
error_reporting(E_ALL);
//declare(strict_types=1);

// Minimal demo checkout page for platforms integrating MeshCheckout PayPal.
// 1) Calls the select endpoint to obtain mcpaypal checkout config
// 2) Renders a simple checkout form and mounts the platform JS flow

require_once __DIR__ . '/../class-meshcheckout-paypal-api.php';

// --- Configure your environment ---
$CONFIG = [
    'gateway_url' => getenv('MESH_GATEWAY_URL') ?: 'https://demo.safeinmesh.com',
    'token'       => getenv('MESH_GATEWAY_TOKEN') ?: 'V8w6atAGQxSYKY1Aj0Fz',
    'group'       => getenv('MESH_GROUP') ?: 'demo',
    'mode'        => getenv('MESH_MODE') ?: 'dev', // 'live' or 'dev'
    'version'     => 'burgershop@1.0.0',
    'product_name_format' => 'Product #[product_id]'
];

$api = new MeshCheckoutPayPalAPI([
    'gateway_url' => $CONFIG['gateway_url'],
    'token'       => $CONFIG['token'],
    'group'       => $CONFIG['group'],
    'mode'        => $CONFIG['mode'],
    'product_name_format' => $CONFIG['product_name_format'],
]);

// Minimal cart totals used for both _mcOrderData and select

$system_order_id = 'ORDER-'.time();
$currency = 'USD';
$_mcOrderData = [
    'currency' => $currency,
    'amounts' => [
        'items_subtotal' => '34.98',
        'shipping'       => '3.49',
        'tax'            => '2.10',
        'discount'       => '5.00',
        'total'          => '35.57',
    ],
    'items' => [
        [ 'id' => 'SKU-123', 'sku' => 'SKU-123', 'name' => 'Blue T-Shirt', 'quantity' => 1, 'unit_amount' => '19.99'],
        [ 'id' => 'SKU-456', 'sku' => 'SKU-456', 'name' => 'Hat',          'quantity' => 1, 'unit_amount' => '14.99'],
    ],
];

// Prepare select payload
$storeUrl  = (isset($_SERVER['HTTPS']) && $_SERVER['HTTPS'] === 'on' ? 'https://' : 'http://') . ($_SERVER['HTTP_HOST'] ?? 'localhost');
$amount    = $_mcOrderData['amounts']['total'];

// import variable
$mcpaypal = [];

$selectError = '';
try {

    $mcpaypal = $api->select([
        'amount'   => $amount * 100, // cents
        'currency' => $currency,
        'version'  => $CONFIG['version'],
        'group'  => $CONFIG['group'],
        'store'    => $storeUrl,
        'mode' => $CONFIG['mode'],
    ]);
    
    // do other sutff here
    // do not show $mcpaypal['site_uri'] on frontend
} catch (Exception $e) {
    $selectError = $e->getMessage();
}

// Helper: safely fetch value
$get = function(array $arr, string $key, $default = '') { return isset($arr[$key]) ? $arr[$key] : $default; };

?><!doctype html>
<html>
<head>
  <meta charset="utf-8" />
  <meta name="viewport" content="width=device-width, initial-scale=1" />
  <title>MeshCheckout PayPal – Example Checkout</title>
  <style>
    body { font-family: system-ui, -apple-system, Segoe UI, Roboto, sans-serif; margin: 20px; }
    .row { display: flex; gap: 12px; }
    .col { flex: 1; }
    input, select { width: 100%; padding: 8px; margin: 6px 0; }
    label { display: block; font-size: 12px; color: #555; }
    #submit-button { padding: 12px 16px; font-size: 16px; }
    .notice { padding: 10px; background: #ffe7e7; color: #a40000; margin-bottom: 12px; }
  </style>
</head>
<body>
  <h2>Example Checkout (Platform)</h2>

  <?php if ($selectError): ?>
    <div class="notice">Failed to initialize PayPal: <?php echo htmlspecialchars($selectError, ENT_QUOTES); ?></div>
  <?php endif; ?>

  <form id="checkout-form" method="post" action="process.php">
    <!-- Minimal shipping/contact fields used by the JS builder when _mcOrderData lacks payer/shipping -->
    <div class="row">
      <div class="col">
        <label for="order-email">Email</label>
        <input type="email" id="order-email" name="order-email" value="abc@abc.com" required />
      </div>
      <div class="col">
        <label for="order-name">Full name</label>
        <input type="text" id="order-name" name="order-name" value="Summer Stark" required />
      </div>
    </div>
    <div class="row">
      <div class="col">
        <label for="order-phone">Phone</label>
        <input type="text" id="order-phone" name="order-phone" value="+1937826374" />
      </div>
      <div class="col">
        <label for="order-country">Country</label>
        <select id="order-country" name="order-country">
          <option value="US" selected>United States</option>
        </select>
      </div>
    </div>
    <div class="row">
      <div class="col">
        <label for="order-address-line1">Address line 1</label>
        <input type="text" id="order-address-line1" name="order-address-line1" value="2053 Branch Rd" required />
      </div>
      <div class="col">
        <label for="order-address-line2">Address line 2</label>
        <input type="text" id="order-address-line2" name="order-address-line2" />
      </div>
    </div>
    <div class="row">
      <div class="col">
        <label for="order-city">City</label>
        <input type="text" id="order-city" name="order-city" value="Flint" required />
      </div>
      <div class="col">
        <label for="order-state">State</label>
        <input type="text" id="order-state" name="order-state" value="MI" required />
      </div>
      <div class="col">
        <label for="order-postal-code">Zip code</label>
        <input type="text" id="order-postal-code" name="order-postal-code" value="48506" required />
      </div>
    </div>

    <!-- Sample local order id and total for demo purposes -->
    <input type="hidden" name="order_id" value="<?php echo $system_order_id;?>" />
    <input type="hidden" name="order_total" value="<?php echo htmlspecialchars($_mcOrderData['amounts']['total'], ENT_QUOTES); ?>" />
    <input type="hidden" name="currency" value="<?php echo htmlspecialchars($currency, ENT_QUOTES); ?>" />

    <!-- Place Order button (PayPal flow mounts right after this) -->
    <button id="submit-button" type="submit">Place Your Order</button>
  </form>

  <script>
    // Render minimal cart as standardized structure for the JS helper
    window._mcOrderData = <?php echo json_encode($_mcOrderData, JSON_UNESCAPED_SLASHES); ?>;

    // Initialize mcpaypal from select response
    window.mcpaypal = {
      intent: 'capture',
      checkout: {
        status: <?php echo (int) $get($mcpaypal, 'status', 0); ?>,
        msg: <?php echo json_encode($get($mcpaypal, 'msg', '')); ?>,
        site_id: <?php echo json_encode($get($mcpaypal, 'site_id', '')); ?>,
        currency: <?php echo json_encode($currency); ?>,
        su: <?php echo json_encode($get($mcpaypal, 'su', '')); ?>,
        str: <?php echo json_encode($get($mcpaypal, 'str', '')); ?>
      },
      hide_funding_methods: ['VENMO'],
      button_label: 'checkout',
      // Optional: control how product names are formatted for PayPal items
      // Supported tags: [product_id], [first_word], [last_word], [rand_str]
      product_name_format: '<?php echo $CONFIG['product_name_format'];?>'
    };
  </script>

  <!-- Mount platform PayPal flow (webpacked UMD) -->
  <script src="../checkout.min.js"></script>
  <script>
    (function() {
      var SDK = window.MeshPayPalCheckoutSDK;
      if (!SDK || !SDK.MeshPayPalCheckout) {
        console.error('MeshPayPalCheckoutSDK not found');
        return;
      }
      const checkout = new SDK.MeshPayPalCheckout({
        placeOrderButton: '#submit-button',
        form: '#checkout-form',
        paymentData: {
          amount: (window._mcOrderData?.amounts?.total || '').toString(),
          currency: window._mcOrderData?.currency || 'USD',
          mode: <?php echo json_encode($CONFIG['mode']); ?>,
        },
        onError: (msg, extra) => console.error('Mesh PayPal error:', msg, extra),
        // Ensure button reappears and submit happens after approval
        onApproved: (_payload, { form }) => {

          // submit form checkout here
          const btn = document.querySelector('#submit-button');
          if (btn) btn.style.display = '';
          if (form && typeof form.submit === 'function') {
            const evt = new Event('submit', { bubbles: true, cancelable: true });
            if (!form.dispatchEvent(evt)) {
              form.submit();
            }
          }
        },
      });
      checkout.init();
    })();
  </script>
</body>
</html>
