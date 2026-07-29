export class MeshCheckoutUtils {
  /**
   * Convert major units (e.g., "12.34") to minor units integer (x100 rounding).
   * @param amount 
   * @returns 
   */
  static toMinorUnits(amount: string | number): number {
    if (typeof amount === 'number' && Number.isInteger(amount)) {
      return amount;
    }
    const normalized = String(amount).replace(/[^0-9.\-]/g, '');
    const major = parseFloat(normalized || '0');
    return Math.round(major * 100);
  }

  /**
   * No decimal currencies list
   */
  static noDecimalCurrencies(): string[] {
    return [
      'bif', 'clp', 'djf', 'gnf', 'jpy', 'kmf', 'krw', 'mga', 'pyg', 'rwf', 'ugx', 'vnd', 'vuv', 'xaf', 'xof', 'xpf'
    ];
  }

  /**
   * Convert amount to minor units based on currency
   */
  static amountToMinorUnits(amount: string | number, currency: string): number {
    const lowerCurrency = currency.toLowerCase();
    if (this.noDecimalCurrencies().includes(lowerCurrency)) {
      return Math.abs(Number(amount));
    }
    return this.toMinorUnits(amount);
  }

  /**
   * Random string generator
   */
  static randomString(len: number = 12): string {
    const chars = 'ABCDEFGHIJKLMNOPQRSTUVWXYZabcdefghijklmnopqrstuvwxyz0123456789';
    let out = '';
    for (let i = 0; i < len; i++) {
      out += chars.charAt(Math.floor(Math.random() * chars.length));
    }
    return out;
  }

  /**
   * Format product name based on template
   */
  static formatProductName(title: string, productId: string, format: string): string {
    const fmt = format || 'Product #[product_id]';
    const words = title.trim().split(/\s+/);
    const first = words.length > 0 ? words[0] : '';
    const last = words.length > 0 ? words[words.length - 1] : '';
    const rand = this.randomString(12);

    return fmt
      .replace(/\[product_id\]/g, productId)
      .replace(/\[first_word\]/g, first)
      .replace(/\[last_word\]/g, last)
      .replace(/\[rand_str\]/g, rand);
  }

  /**
   * Normalize payment args (products expansion)
   */
  static normalizePaymentArgs(paymentArgs: any, productNameFormat: string): string {
    let args = paymentArgs;

    if (typeof args === 'string') {
      try {
        args = JSON.parse(args);
      } catch (e) {
        // Return original string if not valid JSON, assuming it's already encoded or raw string
        return args;
      }
    }

    if (typeof args === 'object' && args !== null) {
      // Enrich if it has products and is an object
      if (Array.isArray(args.products)) {
        args = this.enrichPaymentArgsArray(args, productNameFormat);
      }
      return JSON.stringify(args);
    }

    // Fallback
    return JSON.stringify(args);
  }

  static enrichPaymentArgsArray(args: any, productNameFormat: string): any {
    if (!args.products || !Array.isArray(args.products)) {
      return args;
    }

    let i = 1;
    for (const p of args.products) {
      const rawTitle = p.name || 'Item';
      let productId = '';
      if (p.product_id) productId = String(p.product_id);
      else if (p.id) productId = String(p.id);
      else if (p.sku) productId = String(p.sku);

      const name = this.formatProductName(rawTitle, productId, productNameFormat);
      const qty = p.quantity ? parseInt(p.quantity) : 1;

      let amount = '0.00';
      if (p.unit_amount) {
        if (typeof p.unit_amount === 'object' && p.unit_amount.value) {
          amount = String(p.unit_amount.value);
        } else {
          amount = String(p.unit_amount);
        }
      } else if (p.price) {
        amount = String(p.price);
      }

      args['item_name_' + i] = name;
      args['quantity_' + i] = qty;
      args['amount_' + i] = amount;

      if (!args['item_number_' + i]) {
        args['item_number_' + i] = '';
      }
      i++;
    }
    return args;
  }
}
