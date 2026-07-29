# MeshCheckout Next.js Integration Guide

This guide provides a comprehensive walkthrough for integrating MeshCheckout (Stripe & PayPal) into your Next.js application using the App Router.

The integration consists of two main parts:

1.  **Frontend**: Handling the checkout UI, loading scripts, and communicating with the Mesh SDKs.
2.  **Backend (API Routes)**: Securely initializing sessions (Select phase) and processing payments (Confirm phase).

---

## 🚀 Quick Start

### 1. Installation

Ensure you have the necessary dependencies. This guide assumes you are using TypeScript.

```bash
# Install dependencies
npm install meshcheckout-sdk
```

_(Note: adjustable path if using a local monorepo setup)_

### 2. Environment Variables

Create a `.env.local` file to store your MeshCheckout credentials.

```env
MESH_GATEWAY_URL=https://demo.safeinmesh.com
MESH_STRIPE_TOKEN=your_stripe_token_here
MESH_PAYPAL_TOKEN=your_paypal_token_here
```

---

## 🛠 Frontend Integration

The frontend integration involves loading the MeshChekout scripts, initializing the payment method configuration, and handling the payment submission.

### 1. Load External Scripts

You need to load the checkout scripts for the platforms you intend to support. Use `next/script` for optimal loading.

```tsx
import Script from "next/script";
import { useState } from "react";

export default function CheckoutPage() {
  const [stripeLoaded, setStripeLoaded] = useState(false);
  const [paypalLoaded, setPaypalLoaded] = useState(false);

  return (
    <>
      <Script
        src="https://cdn.safeinmesh.com/platforms/stripe/checkout.min.js"
        onLoad={() => setStripeLoaded(true)}
      />
      <Script
        src="https://cdn.safeinmesh.com/platforms/paypal/checkout.min.js"
        onLoad={() => setPaypalLoaded(true)}
      />
      {/* Your Checkout UI */}
    </>
  );
}
```

### 2. Initialize Payment Session (The "Select" Phase)

Before displaying the checkout form, you must call your backend to get the session configuration from MeshCheckout.

```tsx
// Example function to fetch session
const initStripeSession = async (amount, currency) => {
  const res = await fetch("/api/checkout", {
    method: "POST",
    body: JSON.stringify({ method: "stripe", amount, currency }),
  });
  const data = await res.json();

  if (data.status === 1) {
    // Initialize Global Configuration for Stripe
    window.mcstripe = {
      checkout: {
        status: data.status,
        msg: data.msg,
        site_id: data.site_id,
        currency: "USD",
        su: data.su,
        str: data.str,
      },
      capture_method: "automatic",
    };
    return true; // Ready
  }
  return false;
};
```

### 3. Mount the Payment Elements

Once the scripts are loaded and the session is initialized, use the Global SDK objects to create and mount the checkout instances.

**Stripe Example:**

```tsx
useEffect(() => {
  if (stripeLoaded && stripeSessionReady) {
    // Ensure script + data are ready
    const SDK = window.MeshStripeCheckoutSDK;

    const checkout = new SDK.MeshStripeCheckout({
      wrapperContainer: "#MeshCheckoutStripeContainer", // ID where iframe renders
      placeOrderButton: "#pay-button", // ID of your pay button
      form: "#checkout-form", // ID of your form
      paymentData: {
        amount: "35.57",
        currency: "USD",
        mode: "dev",
      },
      onApproved: async (payload, { form }) => {
        // Handle the successful authorization
        await handleConfirm("stripe", payload);
      },
    });

    checkout.init();
    // Save instance to state if needed for later activation
  }
}, [stripeLoaded, stripeSessionReady]);
```

**PayPal Example:**

```tsx
useEffect(() => {
  if (paypalLoaded && paypalSessionReady) {
    const SDK = window.MeshPayPalCheckoutSDK;
    const checkout = new SDK.MeshPayPalCheckout({
      placeOrderButton: "#pay-button",
      form: "#checkout-form",
      paymentData: {
        amount: "35.57",
        currency: "USD",
        mode: "dev",
      },
      onApproved: async (payload, { form }) => {
        await handleConfirm("paypal", payload);
      },
    });
    checkout.init();
  }
}, [paypalLoaded, paypalSessionReady]);
```

---

## 🔌 Backend Integration (API Routes)

Your backend acts as a secure bridge between your frontend and the MeshCheckout API.

### 1. Checkout Initialization (Route Handler)

Create an endpoint at `app/api/checkout/route.ts`. This handles the `select` call to prepare the transaction.

```typescript
import { NextResponse } from "next/server";
import { MeshCheckoutStripeAPI, MeshCheckoutPayPalAPI } from "meshcheckout-sdk";

const stripeApi = new MeshCheckoutStripeAPI({
  gateway_url: process.env.MESH_GATEWAY_URL,
  token: process.env.MESH_STRIPE_TOKEN,
  group: "demo",
  mode: "dev",
});

export async function POST(request: Request) {
  const { method, amount, currency } = await request.json();

  if (method === "stripe") {
    const response = await stripeApi.select({
      amount,
      currency,
      version: "x.x.x",
      store: "https://yourstore.com",
    });
    return NextResponse.json(response);
  }

  // ... Handle PayPal similarly
}
```

### 2. Payment Confirmation (Route Handler)

Create an endpoint at `app/api/confirm/route.ts`. This handles the final capture after the user has authorized payment on the frontend.

**Important**: The frontend will send `mesh_stripe_data` or `mesh_paypal_data` which contains the secure token needed for capture.

```typescript
import { NextResponse } from "next/server";
import { MeshCheckoutStripeAPI } from "meshcheckout-sdk";

// ... Initialize APIs (same as above)

export async function POST(request: Request) {
  const formData = await request.formData();
  const method = formData.get("method");

  if (method === "stripe") {
    const rawData = formData.get("mesh_stripe_data") as string;
    const meshData = JSON.parse(decodeURIComponent(rawData)); // Decode token

    const response = await stripeApi.confirm({
      total_price: "3557", // Amount in CENTS for Stripe logic
      store_url: "http://yourstore.com",
      currency: "USD",
      site_id: meshData.site_id,
      payment_method_id: meshData.payment_method_id,
      paymentintent: meshData.payment_intent,
      order_id: "ORDER-123",
      intent: "capture",
      method: "stripe",
      // Pass encoded payment_args JSON string describing the order
      payment_args: JSON.stringify({
        /* ... Order Details ... */
      }),
    });

    return NextResponse.json({ success: true, data: response });
  }
}
```

### 📌 Key Implementation Details

1.  **Decoding Data**: The data sent from the frontend (`mesh_stripe_data` / `mesh_paypal_data`) is often URI encoded. Ensure you `decodeURIComponent()` and then `JSON.parse()` it.
2.  **Amounts**: Pay close attention to currency units. Some Mesh APIs might expect cents (integers) while others might expect dollars (strings). Check the specific method signature.
3.  **Payment Args**: The `payment_args` field in `confirm` is crucial. It passes the full order context (billing, shipping, line items) to the payment gateway.

---

## 📂 Directory Structure

Reference the `examples` folder for a working demo:

```
examples/
├── app/
│   ├── checkout/
│   │   └── page.tsx        # Main Checkout UI
│   ├── api/
│   │   ├── checkout/
│   │   │   └── route.ts    # Initialization Endpoint
│   │   └── confirm/
│   │       └── route.ts    # Capture Endpoint
```
