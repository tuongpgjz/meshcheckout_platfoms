import { MeshCheckoutUtils } from '../../common/src/MeshCheckoutUtils';

export interface MeshCheckoutPayPalOptions {
  gateway_url: string;
  token: string;
  group: string;
  mode: 'live' | 'test' | 'dev';
  timeout?: number;
  user_agent?: string;
  product_name_format?: string;
}

export interface PayPalSelectPayload {
  amount: string | number;
  currency: string;
  ip?: string;
  version?: string;
  store?: string;
}

export interface PayPalConfirmPayload {
  total_price: string | number;
  currency: string;
  site_id: string | number;
  paypal_order_id: string; // Specific to PayPal
  order_id: string | number;
  payment_args: any;
  restriction?: string;
  store_url?: string;
  testmode?: string;
  group_id?: string;
  intent?: string; // 'capture' | 'authorize'
  method?: string;
  version?: string;
}

export interface PayPalCapturePayload {
  order_id: string | number;
  store_url?: string;
}

export interface PayPalVoidPayload {
  order_id: string | number;
  store_url?: string;
}

export interface PayPalRefundPayload {
  token: string;
  txn_id: string;
  order_id: string | number;
  amount: string | number;
  currency_code: string;
  reason?: string;
  method?: string;
  testmode?: string;
  group?: string;
  store_url?: string;
}

export class MeshCheckoutPayPalAPI {
  private gatewayUrl: string;
  private token: string;
  private group: string;
  private mode: string;
  private timeout: number;
  private userAgent: string;
  private productNameFormat: string;

  constructor(options: MeshCheckoutPayPalOptions) {
    this.gatewayUrl = options.gateway_url.replace(/\/$/, '');
    this.token = options.token;
    this.group = options.group;
    this.mode = options.mode.toLowerCase();

    if (!['live', 'dev', 'test'].includes(this.mode)) {
      throw new Error('Invalid mode, expected "live" or "test"');
    }

    this.timeout = options.timeout || 15;
    this.userAgent = options.user_agent || 'MeshCheckoutSDK/1.0 (+NextJS)';
    this.productNameFormat = options.product_name_format || 'Product #[product_id]';
  }

  /**
   * Initialize checkout selection with the gateway.
   */
  async select(payload: PayPalSelectPayload): Promise<any> {
    const ip = payload.ip || '';
    const amount = payload.amount;
    const currency = payload.currency;

    const body: any = {
      ip: String(ip),
      amount: MeshCheckoutUtils.toMinorUnits(amount),
      group: this.group,
      mode: this.mode,
      currency: String(currency).toUpperCase(),
      store: payload.store || '',
    };

    if (payload.version) body.version = String(payload.version);
    // build query string from body
    const queryString = Object.entries(body).map(([key, value]) => `${key}=${value}`).join('&');
    const url = `${this.gatewayUrl}/api/paypal/select?${queryString}`;

    return this.postJson(url, {});
  }

  /**
   * Confirm a PayPal payment with the gateway.
   */
  async confirm(payload: PayPalConfirmPayload): Promise<any> {
    const currency = String(payload.currency).toUpperCase();
    const siteId = payload.site_id;
    const paypalOrderId = payload.paypal_order_id;
    const orderId = payload.order_id;

    const body: any = {
      total_price: payload.total_price,
      currency: currency,
      restriction: payload.restriction || '',
      site_id: String(siteId),
      order_id: String(orderId),
      payment_args: payload.payment_args,
      store_url: payload.store_url || '',
      paypal_order_id: String(paypalOrderId),
      testmode: payload.testmode || 'no',
      group_id: payload.group_id || this.group,
      intent: payload.intent || 'capture',
      method: payload.method || 'paypal',
      version: payload.version || ''
    };


    const url = `${this.gatewayUrl}/api/paypal/confirm/`;
    return this.postForm(url, body);
  }

  /**
   * Capture an authorized PayPal payment.
   */
  async capture(payload: PayPalCapturePayload): Promise<any> {
    const body = {
      order_id: String(payload.order_id),
      store_url: payload.store_url || ''
    };
    const url = `${this.gatewayUrl}/api/paypal/capture/`;
    return this.postForm(url, body);
  }

  /**
   * Void an authorized PayPal payment.
   */
  async void(payload: PayPalVoidPayload): Promise<any> {
    const body = {
      order_id: String(payload.order_id),
      store_url: payload.store_url || ''
    };
    const url = `${this.gatewayUrl}/api/paypal/void/`;
    return this.postForm(url, body);
  }

  /**
   * Refund a PayPal payment (full or partial).
   */
  async refund(payload: PayPalRefundPayload): Promise<any> {
    const dataRefund = {
      token: String(payload.token),
      txn_id: String(payload.txn_id),
      order_id: String(payload.order_id),
      amount: String(payload.amount),
      currency_code: String(payload.currency_code).toUpperCase(),
      reason: payload.reason || ''
    };

    const body = {
      method: payload.method || 'paypal',
      testmode: payload.testmode || 'no',
      group: payload.group || this.group,
      data_refund: JSON.stringify(dataRefund),
      store_url: payload.store_url || '',
      order_id: String(payload.order_id)
    };

    const url = `${this.gatewayUrl}/api/paypal/refund/`;
    return this.postForm(url, body);
  }

  private async postJson(url: string, body: any): Promise<any> {
    const headers = {
      'Authorization': `Bearer ${this.token}`,
      'Content-Type': 'application/json',
      'Accept': 'application/json',
      'User-Agent': this.userAgent
    };

    try {
      const response = await fetch(url, {
        method: 'POST',
        headers: headers,
        body: JSON.stringify(body)
      });

      return this.handleResponse(response);
    } catch (error: any) {
      throw new Error(`HTTP Request Failed: ${error.message}`);
    }
  }

  private async postForm(url: string, fields: any): Promise<any> {
    const headers = {
      'Authorization': `Bearer ${this.token}`,
      'Content-Type': 'application/x-www-form-urlencoded',
      'Accept': 'application/json',
      'User-Agent': this.userAgent
    };

    const formBody = new URLSearchParams(fields).toString();

    try {
      const response = await fetch(url, {
        method: 'POST',
        headers: headers,
        body: formBody
      });

      return this.handleResponse(response);
    } catch (error: any) {
      throw new Error(`HTTP Request Failed: ${error.message}`);
    }
  }

  private async handleResponse(response: Response): Promise<any> {
    if (!response.ok) {
      throw new Error(`HTTP error status: ${response.status}`);
    }

    const text = await response.text();
    try {
      return JSON.parse(text);
    } catch (e) {
      throw new Error('Invalid JSON response');
    }
  }
}
