<?php
declare(strict_types=1);

/**
 * Lightweight SDK for MeshCheckout PayPal gateway API.
 *
 * Platform-agnostic: no WooCommerce/WordPress dependencies.
 * Uses cURL when available, otherwise falls back to PHP streams.
 *
 * Example:
 *
 * $api = new MeshCheckoutPayPalAPI([
 *     'gateway_url' => 'https://demo.safeinmesh.com',
 *     'token'       => 'YOUR_BEARER_TOKEN',
 *     'group'       => 'mobile_app',
 *     'mode'        => 'live', // or 'test'
 * ]);
 *
 * $resp = $api->select([
 *     'ip'       => '203.0.113.42',
 *     'amount'   => '35.57', // decimal major units; SDK converts to minor by x100 per flow
 *     'currency' => 'USD',
 *     'version'  => 'my_platform@1.0.0',
 *     'store'    => 'https://example.com',
 * ]);
 *
 * // $resp is decoded JSON array from gateway
 */

class MeshCheckoutPayPalAPIException extends \Exception {}

class MeshCheckoutPayPalAPI {
    private string $gatewayUrl;
    private string $token;
    private string $group;
    private string $mode; // 'live' | 'test'
    private int $timeout; // seconds
    private string $userAgent;
    private string $productNameFormat = 'Product #[product_id]';

    public function __construct(array $options)
    {
        $this->gatewayUrl = rtrim(self::requireOption($options, 'gateway_url'), '/');
        $this->token      = self::requireOption($options, 'token');
        $this->group      = self::requireOption($options, 'group');
        $this->mode       = strtolower(self::requireOption($options, 'mode'));
        if (!in_array($this->mode, ['live', 'dev', 'test'], true)) {
            throw new MeshCheckoutPayPalAPIException('Invalid mode, expected "live" or "test"');
        }
        $this->timeout   = isset($options['timeout']) ? (int) $options['timeout'] : 15;
        $this->userAgent = isset($options['user_agent']) && is_string($options['user_agent'])
            ? $options['user_agent']
            : 'MeshCheckoutSDK/1.0 (+PHP)';

        // Optional product name format, aligns with JS builder tags
        if (!empty($options['product_name_format']) && is_string($options['product_name_format'])) {
            $this->productNameFormat = $options['product_name_format'];
        } elseif (!empty($options['productNameFormat']) && is_string($options['productNameFormat'])) {
            $this->productNameFormat = $options['productNameFormat'];
        }
    }

    /**
     * Initialize checkout selection with the gateway.
     *
     * POST {gateway_url}/api/paypal/select
     * Body JSON:
     *   {
     *     ip (auto-detected if omitted), amount (value x100), group, mode, currency, version?, store?
     *   }
     *
     * @param array $payload [amount (major), currency, version?, store?, ip?]
     * @return array Decoded JSON response
     * @throws MeshCheckoutPayPalAPIException on HTTP/JSON error
     */
    public function select(array $payload): array
    {
        $ip       = isset($payload['ip']) ? (string)$payload['ip'] : $this->getClientIp();
        $amount   = self::requireOption($payload, 'amount'); // decimal major units string/number
        $currency = self::requireOption($payload, 'currency');

        $body = [
            'ip'       => (string) $ip,
            // Per documented flow, backend expects amount = price * 100
            'amount'   => $this->toMinorUnits($amount),
            'group'    => $this->group,
            'mode'     => $this->mode,
            'currency' => strtoupper((string) $currency),
        ];

        if (!empty($payload['version'])) {
            $body['version'] = (string) $payload['version'];
        }
        if (!empty($payload['store'])) {
            $body['store'] = (string) $payload['store'];
        }

        $url = $this->gatewayUrl . '/api/paypal/select?' . http_build_query($body);
        return $this->postJson($url, array());
    }

    /**
     * Best-effort client IP detection (Cloudflare, reverse proxy, or direct).
     * Platform-agnostic alternative to WordPress helpers.
     */
    private function getClientIp(): string
    {
        // Prefer Cloudflare header
        if (!empty($_SERVER['HTTP_CF_CONNECTING_IP'])) {
            $ip = trim(stripslashes((string) $_SERVER['HTTP_CF_CONNECTING_IP']));
            if ($this->isValidIp($ip)) return $ip;
        }
        // Nginx/Proxy pass
        if (!empty($_SERVER['HTTP_X_REAL_IP'])) {
            $ip = trim(stripslashes((string) $_SERVER['HTTP_X_REAL_IP']));
            if ($this->isValidIp($ip)) return $ip;
        }
        // X-Forwarded-For may include a list: client, proxy1, proxy2
        if (!empty($_SERVER['HTTP_X_FORWARDED_FOR'])) {
            $raw = trim(stripslashes((string) $_SERVER['HTTP_X_FORWARDED_FOR']));
            $first = trim(explode(',', $raw)[0] ?? '');
            if ($this->isValidIp($first)) return $first;
        }
        if (!empty($_SERVER['REMOTE_ADDR'])) {
            $ip = trim(stripslashes((string) $_SERVER['REMOTE_ADDR']));
            if ($this->isValidIp($ip)) return $ip;
        }
        return '';
    }

    private function isValidIp(string $ip): bool
    {
        return (bool) filter_var($ip, FILTER_VALIDATE_IP, FILTER_FLAG_IPV4 | FILTER_FLAG_IPV6);
    }

    /**
     * Confirm a PayPal payment with the gateway.
     *
     * Endpoint: POST {gateway_url}/api/paypal/confirm/
     * Body (form-encoded):
     * - total_price (minor units), currency, restriction?, site_id,
     * - payment_args (JSON), store_url, paypal_order_id, order_id,
     * - testmode ('yes'|'no'), group_id, intent ('capture'|'authorize'),
     * - method ('paypal'), version
     *
     * @param array $payload Required: total_price (major units), currency, site_id, paypal_order_id, order_id, payment_args
     * @return array
     */
    public function confirm(array $payload): array
    {
        $currency      = strtoupper(self::requireOption($payload, 'currency'));
        $totalMajor    = self::requireOption($payload, 'total_price');
        $siteId        = self::requireOption($payload, 'site_id');
        $paypalOrderId = self::requireOption($payload, 'paypal_order_id');
        $orderId       = self::requireOption($payload, 'order_id');
        $paymentArgs   = self::requireOption($payload, 'payment_args');

        // Normalize payment_args: if it contains products[], add item_name_N, quantity_N, amount_N
        $paymentArgsEncoded = $this->normalizePaymentArgs($paymentArgs);

        $body = [
            'total_price'     => $this->amountToMinorUnits($totalMajor, $currency),
            'currency'        => $currency,
            'restriction'     => isset($payload['restriction']) ? (string)$payload['restriction'] : '',
            'site_id'         => (string)$siteId,
            'payment_args'    => $paymentArgsEncoded,
            'store_url'       => isset($payload['store_url']) ? (string)$payload['store_url'] : '',
            'paypal_order_id' => (string)$paypalOrderId,
            'order_id'        => (string)$orderId,
            'testmode'        => isset($payload['testmode']) ? (string)$payload['testmode'] : 'no',
            'group_id'        => isset($payload['group_id']) ? (string)$payload['group_id'] : $this->group,
            'intent'          => isset($payload['intent']) ? (string)$payload['intent'] : 'capture',
            'method'          => isset($payload['method']) ? (string)$payload['method'] : 'paypal',
            'version'         => isset($payload['version']) ? (string)$payload['version'] : '',
        ];

        $url = $this->gatewayUrl . '/api/paypal/confirm/';
        return $this->postForm($url, $body);
    }

    

    /**
     * Capture an authorized PayPal payment.
     * Endpoint: POST {gateway_url}/api/paypal/capture/
     * Body: order_id, store_url?
     */
    public function capture(array $payload): array
    {
        $orderId  = self::requireOption($payload, 'order_id');
        $body = [
            'order_id'  => (string) $orderId,
            'store_url' => isset($payload['store_url']) ? (string)$payload['store_url'] : '',
        ];
        $url = $this->gatewayUrl . '/api/paypal/capture/';
        return $this->postForm($url, $body);
    }

    /**
     * Void an authorized PayPal payment.
     * Endpoint: POST {gateway_url}/api/paypal/void/
     * Body: order_id, store_url?
     */
    public function void(array $payload): array
    {
        $orderId  = self::requireOption($payload, 'order_id');
        $body = [
            'order_id'  => (string) $orderId,
            'store_url' => isset($payload['store_url']) ? (string)$payload['store_url'] : '',
        ];
        $url = $this->gatewayUrl . '/api/paypal/void/';
        return $this->postForm($url, $body);
    }

    /**
     * Refund a PayPal payment (full or partial).
     * Endpoint: POST {gateway_url}/api/paypal/refund/
     * Body: method, testmode, group, data_refund (JSON), store_url, order_id
     * data_refund: { token, txn_id, order_id, amount, currency_code, reason }
     */
    public function refund(array $payload): array
    {
        $token        = self::requireOption($payload, 'token');
        $txnId        = self::requireOption($payload, 'txn_id');
        $orderId      = self::requireOption($payload, 'order_id');
        $amount       = self::requireOption($payload, 'amount'); // major units
        $currencyCode = strtoupper(self::requireOption($payload, 'currency_code'));
        $reason       = isset($payload['reason']) ? (string)$payload['reason'] : '';

        $dataRefund = [
            'token'         => (string) $token,
            'txn_id'        => (string) $txnId,
            'order_id'      => (string) $orderId,
            'amount'        => (string) $amount,
            'currency_code' => $currencyCode,
            'reason'        => $reason,
        ];

        $body = [
            'method'     => isset($payload['method']) ? (string)$payload['method'] : 'paypal',
            'testmode'   => isset($payload['testmode']) ? (string)$payload['testmode'] : 'no',
            'group'      => isset($payload['group']) ? (string)$payload['group'] : $this->group,
            'data_refund'=> json_encode($dataRefund),
            'store_url'  => isset($payload['store_url']) ? (string)$payload['store_url'] : '',
            'order_id'   => (string) $orderId,
        ];

        $url = $this->gatewayUrl . '/api/paypal/refund/';
        return $this->postForm($url, $body);
    }

    /**
     * Convert major units (e.g., "12.34") to minor units integer per flow (x100 rounding).
     *
     * @param string|int|float $amount
     */
    private function toMinorUnits($amount): int
    {
        if (is_int($amount)) {
            return $amount; // assume already minor units
        }
        $normalized = is_string($amount) ? trim($amount) : (string) $amount;
        // Remove currency symbols/commas/spaces
        $normalized = preg_replace('/[^0-9.\-]/', '', $normalized ?? '0');
        if ($normalized === '' || $normalized === null) {
            $normalized = '0';
        }
        $major = (float) $normalized;
        return (int) round($major * 100);
    }

    /**
     * POST JSON and return decoded array. Throws on non-2xx or invalid JSON.
     *
     * @param string $url
     * @param array $body
     * @return array
     * @throws MeshCheckoutPayPalAPIException
     */
    private function postJson(string $url, array $body): array
    {
        $headers = [
            'Authorization: Bearer ' . $this->token,
            'Content-Type: application/json',
            'Accept: application/json',
            'User-Agent: ' . $this->userAgent,
        ];
        $json = json_encode($body);
        if ($json === false) {
            throw new MeshCheckoutPayPalAPIException('Failed to encode JSON body');
        }

        if (function_exists('curl_init')) {
            return $this->postJsonCurl($url, $json, $headers);
        }
        return $this->postJsonStream($url, $json, $headers);
    }

    private function postJsonCurl(string $url, string $json, array $headers): array
    {
        $ch = curl_init($url);
        curl_setopt($ch, CURLOPT_RETURNTRANSFER, true);
        curl_setopt($ch, CURLOPT_POST, true);
        curl_setopt($ch, CURLOPT_POSTFIELDS, $json);
        curl_setopt($ch, CURLOPT_HTTPHEADER, $headers);
        curl_setopt($ch, CURLOPT_TIMEOUT, $this->timeout);
        curl_setopt($ch, CURLOPT_CONNECTTIMEOUT, $this->timeout);
        curl_setopt($ch, CURLOPT_SSL_VERIFYPEER, true);
        curl_setopt($ch, CURLOPT_SSL_VERIFYHOST, 2);

        $response = curl_exec($ch);
        $errno    = curl_errno($ch);
        $error    = curl_error($ch);
        $status   = (int) curl_getinfo($ch, CURLINFO_HTTP_CODE);
        curl_close($ch);

        if ($errno) {
            throw new MeshCheckoutPayPalAPIException('cURL error: ' . $error, $errno);
        }
        return $this->decodeJsonResponse($response, $status);
    }

    private function postJsonStream(string $url, string $json, array $headers): array
    {
        $opts = [
            'http' => [
                'method'  => 'POST',
                'header'  => implode("\r\n", $headers),
                'content' => $json,
                'timeout' => $this->timeout,
            ],
        ];
        $context  = stream_context_create($opts);
        $response = @file_get_contents($url, false, $context);
        // Try to parse status from $http_response_header
        $status = 0;
        if (isset($http_response_header) && is_array($http_response_header)) {
            foreach ($http_response_header as $line) {
                if (preg_match('#^HTTP/\S+\s+(\d{3})#', $line, $m)) {
                    $status = (int) $m[1];
                    break;
                }
            }
        }
        if ($response === false) {
            throw new MeshCheckoutPayPalAPIException('HTTP request failed');
        }
        return $this->decodeJsonResponse($response, $status);
    }

    /**
     * POST form-encoded fields and decode JSON response.
     * @throws MeshCheckoutPayPalAPIException
     */
    private function postForm(string $url, array $fields): array
    {
        $headers = [
            'Authorization: Bearer ' . $this->token,
            'Content-Type: application/x-www-form-urlencoded',
            'Accept: application/json',
            'User-Agent: ' . $this->userAgent,
        ];
        $encoded = http_build_query($fields, '', '&');

        if (function_exists('curl_init')) {
            $ch = curl_init($url);
            curl_setopt($ch, CURLOPT_RETURNTRANSFER, true);
            curl_setopt($ch, CURLOPT_POST, true);
            curl_setopt($ch, CURLOPT_POSTFIELDS, $encoded);
            curl_setopt($ch, CURLOPT_HTTPHEADER, $headers);
            curl_setopt($ch, CURLOPT_TIMEOUT, $this->timeout);
            curl_setopt($ch, CURLOPT_CONNECTTIMEOUT, $this->timeout);
            curl_setopt($ch, CURLOPT_SSL_VERIFYPEER, true);
            curl_setopt($ch, CURLOPT_SSL_VERIFYHOST, 2);
            $response = curl_exec($ch);
            $errno    = curl_errno($ch);
            $error    = curl_error($ch);
            $status   = (int) curl_getinfo($ch, CURLINFO_HTTP_CODE);
            curl_close($ch);
            if ($errno) {
                throw new MeshCheckoutPayPalAPIException('cURL error: ' . $error, $errno);
            }
            return $this->decodeJsonResponse($response, $status);
        }

        $opts = [
            'http' => [
                'method'  => 'POST',
                'header'  => implode("\r\n", $headers),
                'content' => $encoded,
                'timeout' => $this->timeout,
            ],
        ];
        $context  = stream_context_create($opts);
        $response = @file_get_contents($url, false, $context);
        $status = 0;
        if (isset($http_response_header) && is_array($http_response_header)) {
            foreach ($http_response_header as $line) {
                if (preg_match('#^HTTP/\S+\s+(\d{3})#', $line, $m)) {
                    $status = (int) $m[1];
                    break;
                }
            }
        }
        if ($response === false) {
            throw new MeshCheckoutPayPalAPIException('HTTP request failed');
        }
        return $this->decodeJsonResponse($response, $status);
    }

    private function amountToMinorUnits($amount, string $currency): int
    {
        $currency = strtolower($currency);
        if (in_array($currency, self::noDecimalCurrencies(), true)) {
            return (int) abs($amount);
        }
        return $this->toMinorUnits($amount);
    }

    private static function noDecimalCurrencies(): array
    {
        return [
            'bif', 'clp', 'djf', 'gnf', 'jpy', 'kmf', 'krw', 'mga', 'pyg', 'rwf', 'ugx', 'vnd', 'vuv', 'xaf', 'xof', 'xpf'
        ];
    }

    /**
     * Ensure payment_args (array|string) contains PayPal item_name_N, quantity_N, amount_N entries
     * built from any products[] entries. Returns JSON string suitable for API.
     */
    private function normalizePaymentArgs($paymentArgs): string
    {
        if (is_array($paymentArgs)) {
            $enriched = $this->enrichPaymentArgsArray($paymentArgs);
            $json = json_encode($enriched);
            if ($json === false) {
                throw new MeshCheckoutPayPalAPIException('Failed to encode payment_args JSON');
            }
            return $json;
        }

        if (is_string($paymentArgs)) {
            $decoded = json_decode($paymentArgs, true);
            if (is_array($decoded)) {
                $enriched = $this->enrichPaymentArgsArray($decoded);
                $json = json_encode($enriched);
                if ($json === false) {
                    throw new MeshCheckoutPayPalAPIException('Failed to encode payment_args JSON');
                }
                return $json;
            }
            return $paymentArgs;
        }

        $json = json_encode($paymentArgs);
        if ($json === false) {
            throw new MeshCheckoutPayPalAPIException('Unsupported payment_args type');
        }
        return $json;
    }

    private function enrichPaymentArgsArray(array $args): array
    {
        if (empty($args['products']) || !is_array($args['products'])) {
            return $args;
        }
        $i = 1;
        foreach ($args['products'] as $p) {
            $rawTitle = isset($p['name']) ? (string) $p['name'] : 'Item';
            $productId = '';
            if (isset($p['product_id'])) { $productId = (string) $p['product_id']; }
            elseif (isset($p['id'])) { $productId = (string) $p['id']; }
            elseif (isset($p['sku'])) { $productId = (string) $p['sku']; }
            $name = $this->formatProductName($rawTitle, $productId);
            $qty  = isset($p['quantity']) ? (int) $p['quantity'] : 1;
            $amount = null;
            if (isset($p['unit_amount'])) {
                if (is_array($p['unit_amount']) && isset($p['unit_amount']['value'])) {
                    $amount = (string) $p['unit_amount']['value'];
                } else {
                    $amount = (string) $p['unit_amount'];
                }
            } elseif (isset($p['price'])) {
                $amount = (string) $p['price'];
            } else {
                $amount = '0.00';
            }

            $args['item_name_' . $i] = $name;
            $args['quantity_'  . $i] = $qty;
            $args['amount_'    . $i] = $amount;
            if (!isset($args['item_number_' . $i])) {
                $args['item_number_' . $i] = '';
            }
            $i++;
        }
        return $args;
    }

    private function formatProductName(string $title, string $productId): string
    {
        $fmt = $this->productNameFormat ?: 'Product #[product_id]';
        $words = preg_split('/\s+/', trim($title)) ?: [];
        $first = $words ? (string) $words[0] : '';
        $last  = $words ? (string) $words[count($words)-1] : '';
        $rand  = $this->randomString(12);
        $search = ['[product_id]', '[first_word]', '[last_word]', '[rand_str]'];
        $replace = [$productId, $first, $last, $rand];
        return str_replace($search, $replace, $fmt);
    }

    private function randomString(int $len = 12): string
    {
        $chars = 'ABCDEFGHIJKLMNOPQRSTUVWXYZabcdefghijklmnopqrstuvwxyz0123456789';
        $out = '';
        for ($i = 0; $i < $len; $i++) {
            $out .= $chars[random_int(0, strlen($chars) - 1)];
        }
        return $out;
    }

    private function decodeJsonResponse(string $response, int $status): array
    {
        if ($status && $status >= 400) {
            throw new MeshCheckoutPayPalAPIException('HTTP error status: ' . $status);
        }
        $data = json_decode($response, true);
        if (!is_array($data)) {
            throw new MeshCheckoutPayPalAPIException('Invalid JSON response');
        }
        return $data;
    }

    private static function requireOption(array $arr, string $key): string
    {
        if (!isset($arr[$key]) || $arr[$key] === '') {
            throw new MeshCheckoutPayPalAPIException('Missing required option: ' . $key);
        }
        return (string) $arr[$key];
    }
}
