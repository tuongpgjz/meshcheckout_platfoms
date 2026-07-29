import { NextResponse } from 'next/server';
import { MeshCheckoutStripeAPI, MeshCheckoutPayPalAPI } from '../../../../';

// Configuration (Should match what's used in page.tsx / API init)
// In a real app, use environment variables.
// PayPal Configuration (Keep existing/default)
const PAYPAL_GATEWAY_URL = 'https://demo.safeinmesh.com';
const PAYPAL_TOKEN = process.env.MESH_PAYPAL_TOKEN || 'V8w6atAGQxSYKY1Aj0Fz';

// Stripe Configuration (User provided)
const STRIPE_GATEWAY_URL = 'https://demo.safeinmesh.com';
const STRIPE_TOKEN = process.env.MESH_STRIPE_TOKEN || 'V8w6atAGQxSYKY1Aj0Fz';

const GROUP = 'demo';
const MODE = 'dev';

const stripeApi = new MeshCheckoutStripeAPI({
  gateway_url: STRIPE_GATEWAY_URL,
  token: STRIPE_TOKEN,
  group: GROUP,
  mode: MODE,
  description_format: '[first_name] [last_name], Guest'
});

const paypalApi = new MeshCheckoutPayPalAPI({
  gateway_url: PAYPAL_GATEWAY_URL,
  token: PAYPAL_TOKEN,
  group: GROUP,
  mode: MODE,
  product_name_format: 'Product #[product_id]'
});

// Helper to decode mesh_{method}_data
function decodeMeshData(rawData: string | null) {
  if (!rawData) return null;
  try {
    const decoded = decodeURIComponent(rawData);
    // Try JSON parse directly
    try {
      return JSON.parse(decoded);
    } catch {
      // Fallback: try base64 decode if plain JSON fails (PHP logic does this)
      // In Node.js, atob equivalent is Buffer
      const b64 = Buffer.from(decoded, 'base64').toString('utf-8');
      return JSON.parse(b64);
    }
  } catch (e) {
    console.error('Failed to decode mesh data:', e);
    return null;
  }
}

export async function POST(request: Request) {
  try {
    const formData = await request.formData();
    console.log('API Confirm Received FormData:', Object.fromEntries(formData.entries()));
    const method = formData.get('method') as string;

    if (!method) {
      return NextResponse.json({ error: 'Missing method' }, { status: 400 });
    }

    // Extract common fields
    const orderId = `ORDER-${Date.now()}`;
    const currency = (formData.get('currency') as string) || 'USD';
    const totalAmount = 3557; // collect from order data - in cents

    const billingDetails = {
      firstName: formData.get('firstName') as string,
      email: formData.get('email') as string,
      phone: formData.get('phone') as string,
      address: {
        line1: formData.get('address1') as string,
        line2: formData.get('address2') as string,
        city: formData.get('city') as string,
        state: formData.get('state') as string,
        country: formData.get('country') as string,
        postal_code: formData.get('zip') as string,
      }
    };

    // Construct Payment Args (Mocking cart data for example)
    // In a real app, fetch this from your database/cart using orderId or session
    let paymentArgs = {
      currency_code: currency,
      total: totalAmount / 100, // Important: Mesh uses dollars, not cents
      store_url: 'http://demostore.com', // Dynamic in production
      order_id: orderId,
      invoice: `INV-${orderId}`,

      // Customer Data
      first_name: billingDetails.firstName,
      last_name: 'User', // Example default since form only has firstName
      email: billingDetails.email,
      phone: billingDetails.phone,
      address1: billingDetails.address.line1,
      address2: billingDetails.address.line2,
      city: billingDetails.address.city,
      state: billingDetails.address.state,
      zip: billingDetails.address.postal_code,
      country: billingDetails.address.country,

      // Mapped Addresses
      shipping_address: {
        first_name: billingDetails.firstName,
        last_name: 'User',
        address1: billingDetails.address.line1,
        city: billingDetails.address.city,
        state: billingDetails.address.state,
        country: billingDetails.address.country,
        zip: billingDetails.address.postal_code,
      },

      // Mock Products (should match what was sent in select or actual cart)
      products: [
        {
          name: 'Blue T-Shirt',
          sku: 'SKU-123',
          product_id: 123,
          quantity: 1,
          price: totalAmount.toString(), // Simplified for demo
          permalink: 'https://example.com/products/blue-tshirt'
        }
      ]
    };

    let response;

    if (method === 'stripe') {
      const rawStripeData = formData.get('mesh_stripe_data') as string;
      const meshData = decodeMeshData(rawStripeData);

      if (!meshData || !meshData.payment_intent || !meshData.payment_method_id || !meshData.site_id) {
        throw new Error('Invalid or missing mesh_stripe_data');
      }

      response = await stripeApi.confirm({
        total_price: totalAmount.toString(), // cents
        store_url: 'http://demostore.com',
        currency: currency,
        site_id: meshData.site_id,
        payment_args: JSON.stringify(paymentArgs),
        payment_method_id: meshData.payment_method_id,
        paymentintent: meshData.payment_intent,
        order_id: orderId,
        testmode: MODE === 'dev' ? 'yes' : 'no', // 'yes' matches PHP 'test' logic if MODE='test'. The example used 'dev' so assuming testmode=yes if dev? PHP check was ($CONFIG['mode'] === 'test') ? 'yes' : 'no'. Actually user said mode is dev. I will use yes if dev. 
        // The PHP example logic: ($CONFIG['mode'] === 'test') ? 'yes' : 'no'.
        // In checkout/page.tsx we set mode: 'dev'.
        // Let's assume 'dev' implies test mode for Mesh.
        group_id: GROUP,
        intent: 'capture',
        method: 'stripe',
        version: 'nextjs-example@1.0.0'
      });

    } else if (method === 'paypal') {
      const rawPayPalData = formData.get('mesh_paypal_data') as string;
      const meshData = decodeMeshData(rawPayPalData);

      if (!meshData || !meshData.order_id || !meshData.site_id) {
        throw new Error('Invalid or missing mesh_paypal_data');
      }

      // paypal data products
      let paypalPaymentArgs = {
        ...paymentArgs,
        paypal_order_id: meshData.order_id,

        // TODO: Add products from cart
        item_name_1: 'Blue T-Shirt',
        item_number_1: 'SKU-123',
        quantity_1: 1,
        amount_1: 35.57,

        /* add more products with this format
        item_name_x: 'Blue T-Shirt',
        item_number_x: 'SKU-123',
        quantity_x: 1,
        amount_x: 35.57,
        */

        /** Shipping Cost */
        shipping_1: 0,
        /** Total Discount Amount */
        discount_amount_cart: 0,
        /** Total Tax Amount */
        tax_cart: 0,
      }

      response = await paypalApi.confirm({
        total_price: totalAmount.toString(), // cents
        currency: currency,
        site_id: meshData.site_id,
        payment_args: JSON.stringify(paypalPaymentArgs), //Important: This is where you pass the products data
        store_url: 'http://demostore.com',
        paypal_order_id: meshData.order_id,
        order_id: orderId.toString(),
        testmode: MODE === 'dev' ? 'yes' : 'no',
        group_id: GROUP,
        intent: 'capture',
        method: 'paypal',
        version: 'nextjs-example@1.0.0'
      });

    } else {
      return NextResponse.json({ error: 'Invalid method' }, { status: 400 });
    }

    return NextResponse.json({ success: true, confirm: response });

  } catch (error: any) {

    return NextResponse.json({ success: false, error: error.message }, { status: 500 });
  }
}
