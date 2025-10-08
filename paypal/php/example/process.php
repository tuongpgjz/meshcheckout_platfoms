<?php
ini_set('display_errors', 1);
ini_set('display_startup_errors', 1); // Also useful for errors during PHP startup
error_reporting(E_ALL);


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

function response_json($data, int $status = 200) {
    http_response_code($status);
    header('Content-Type: application/json');
    echo json_encode($data, JSON_UNESCAPED_SLASHES | JSON_PRETTY_PRINT);
    exit;
}

// Read posted values
$orderId      = $_POST['order_id']      ?? '';
$orderTotal   = $_POST['order_total']   ?? '';
$currency     = $_POST['currency']      ?? 'USD';
$rawPayPal    = $_POST['mesh_paypal_data'] ?? '';

if ($orderTotal === '' || $currency === '') {
    response_json(['error' => 'Missing required parameters'], 400);
}

// generate order ID if place order without have order id
if ( $orderId === '' ) {
    $orderId = 'ORDER-'.time();
}

// Decode mesh_paypal_data from frontend approval (populated by MeshPayPalCheckout on mcPayPalApproved)
$mesh = null;
if ($rawPayPal !== '') {
    $decoded = rawurldecode($rawPayPal);
    $mesh = json_decode($decoded, true);
    if (!is_array($mesh)) {
        // try base64 decode fallback
        $mesh = json_decode(base64_decode($decoded), true);
    }
}

if (!$mesh || !isset($mesh['order_id'], $mesh['site_id'])) {
    response_json(['error' => 'Invalid or missing mesh_paypal_data'], 400);
}

$paypalOrderId = (string) $mesh['order_id'];
$siteId        = (string) $mesh['site_id'];

// Build example payment_args (based on platforms/platforms.md backend example)
// In production, construct this from your platform’s order/cart.
$firstName = 'Summer';
$lastName  = 'Stark';

$paymentArgs = [
    /**
     * important, update this price in case cart updated after customer confirm payment
     */
    'shipping_1' => '3.49',
    'tax_cart' => '2.10',
    'discount_amount_cart' => '5.00',
    'discount_amount_cart' => '5.00',
    'products'      => [
        [
            'name'        => 'Blue T-Shirt',
            'sku'         => 'SKU-123',
            'product_id'  => 123,
            'variation_id'=> 0,
            'quantity'    => 1,
            'price'       => '19.99',
            'permalink'   => 'https://example.com/products/blue-tshirt'
        ],
        [
            'name'        => 'Hat',
            'sku'         => 'SKU-456',
            'product_id'  => 456,
            'variation_id'=> 0,
            'quantity'    => 1,
            'price'       => '14.99',
            'permalink'   => 'https://example.com/products/hat'
        ],
    ],


    /** common data */
    'currency_code' => $currency,
    'return'        => 'https://example.com/checkout/return', // thank you page after paymetn sucess
    'cancel_return' => 'https://example.com/checkout/cancel', // cancel order
    'invoice'       => 'INV-' . $orderId,
    'custom'        => json_encode(['order_id' => $orderId, 'order_key' => 'demo_key_' . $orderId]),
    'notify_url'    => 'https://example.com/ipn',
    
    /** Customer Data */
    'first_name'    => $firstName,
    'last_name'     => $lastName,
    'address1'      => '2053 Branch Rd',
    'address2'      => '',
    'city'          => 'Flint',
    'state'         => 'MI',
    'zip'           => '48506',
    'country'       => 'US',
    'email'         => 'abc@abc.com',
    'order_id'      => $orderId,
    'billing_address_index'  => 'Summer Stark  2053 Branch Rd  Flint MI 48506 US abc@abc.com +1937826374',
    'shipping_address_index' => 'Summer Stark  2053 Branch Rd  Flint MI 48506 US',
    'ip_address'    => $_SERVER['REMOTE_ADDR'] ?? '127.0.0.1',
    'user_agent'    => $_SERVER['HTTP_USER_AGENT'] ?? 'Mozilla/5.0',
    
    'no_shipping'   => 0,
    'shipping_address' => [
        'first_name' => $firstName,
        'last_name'  => $lastName,
        'address1'   => '2053 Branch Rd',
        'address2'   => '',
        'city'       => 'Flint',
        'state'      => 'MI',
        'country'    => 'US',
        'zip'        => '48506',
    ],
    'total'         => $orderTotal,
    'store_url'     => (isset($_SERVER['HTTPS']) && $_SERVER['HTTPS'] === 'on' ? 'https://' : 'http://') . ($_SERVER['HTTP_HOST'] ?? 'localhost'),
    'intent'        => 'capture',
    'paypal_order_id' => $paypalOrderId,
    'authorization_id' => isset($mesh['authorization_id']) ? (string)$mesh['authorization_id'] : '',
    'total_price'     => null,
    'currency'        => $currency,
    'paymentSource'   => 'paypal',
];

try {
    $api = new MeshCheckoutPayPalAPI([
        'gateway_url' => $CONFIG['gateway_url'],
        'token'       => $CONFIG['token'],
        'group'       => $CONFIG['group'],
        'mode'        => $CONFIG['mode'],
        'product_name_format' => $CONFIG['product_name_format'],
    ]);

    $confirm = $api->confirm([
        'total_price'     => $orderTotal * 100, // must be in cents unit
        'currency'        => $currency,
        'site_id'         => $siteId,
        'payment_args'    => json_encode($paymentArgs), // should be stringify
        'store_url'       => (isset($_SERVER['HTTPS']) && $_SERVER['HTTPS'] === 'on' ? 'https://' : 'http://') . ($_SERVER['HTTP_HOST'] ?? 'localhost'),
        'paypal_order_id' => $paypalOrderId,
        'order_id'        => $orderId,
        'testmode'        => ($CONFIG['mode'] === 'test') ? 'yes' : 'no',
        'group_id'        => $CONFIG['group'],
        'intent'          => 'capture',
        'method'          => 'paypal',
        'version'         => $CONFIG['version'],
    ]);

    response_json(['ok' => true, 'confirm' => $confirm]);
} catch (Exception $e) {
    response_json(['ok' => false, 'error' => $e->getMessage()], 500);
}

