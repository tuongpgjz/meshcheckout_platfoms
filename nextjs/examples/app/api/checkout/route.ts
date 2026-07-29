import { NextResponse } from 'next/server';
import { MeshCheckoutStripeAPI, MeshCheckoutPayPalAPI } from '../../../../';

// Initialize SDKs
// In a real app, strict typing and environment variables should be used
const stripeApi = new MeshCheckoutStripeAPI({
  gateway_url: 'https://demo.safeinmesh.com',
  token: 'V8w6atAGQxSYKY1Aj0Fz',
  group: 'demo',
  mode: 'dev'
});

const paypalApi = new MeshCheckoutPayPalAPI({
  gateway_url: 'https://demo.safeinmesh.com',
  token: 'V8w6atAGQxSYKY1Aj0Fz',
  group: 'demo',
  mode: 'dev'
});

export async function POST(request: Request) {
  try {
    const body = await request.json();
    const { method, amount, currency } = body;

    let response;

    if (method === 'stripe') {
      response = await stripeApi.select({
        amount: amount,
        currency: currency,
        version: 'nextjs-example@1.0.0',
        store: 'https://demostore.com',
        // ip: request.headers.get('x-forwarded-for') || ... 
      });
      console.log(`StripeAPI.select response: ${JSON.stringify(response)}`);
    } else if (method === 'paypal') {
      response = await paypalApi.select({
        amount: amount,
        currency: currency,
        version: 'nextjs-example@1.0.0',
        store: 'https://demostore.com',
      });

    } else {
      return NextResponse.json({ error: 'Invalid method' }, { status: 400 });
    }

    return NextResponse.json(response);

  } catch (error: any) {
    return NextResponse.json({ error: error.message }, { status: 500 });
  }
}
