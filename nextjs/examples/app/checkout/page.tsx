"use client";

import { useState, useEffect, useRef } from "react";
import Script from "next/script";

// Define window types for TypeScript
declare global {
  interface Window {
    _mcOrderData: any;
    mcstripe: any;
    mcpaypal: any;
    MeshPayPalCheckoutSDK: any;
    MeshStripeCheckout: any; // Add this
    MeshStripeCheckoutSDK: any; // Add this
    mcstripecheckout: any; 
  }
}

export default function CheckoutPage() {
  const [loading, setLoading] = useState(false);
  const [method, setMethod] = useState<"stripe" | "paypal">("stripe");
  const [readyToMount, setReadyToMount] = useState(false); // Restore this
  const [stripeLoaded, setStripeLoaded] = useState(false);
  const [paypalLoaded, setPaypalLoaded] = useState(false);

  const [mcPayPalCheckout, setMcPayPalCheckout] = useState<any>(null);
  const [mcStripeCheckout, setMcStripeCheckout] = useState<any>(null);

  // Initial dummy order data for the example
  const initialOrderData = {
    amount: "35.57",
    currency: "USD",
    items: [
      { id: "123", name: "T-Shirt", quantity: 1, unit_amount: "35.57" }
    ]
  };

  // Form State
  const [billing, setBilling] = useState({
    email: 'abc@abc.com',
    firstName: 'Summer',
    lastName: 'Stark',
    phone: '+1937826374',
    country: 'US',
    address1: '2053 Branch Rd',
    address2: '',
    city: 'Flint',
    state: 'MI',
    zip: '48506'
  });

  const [shipping, setShipping] = useState({
    email: 'abc@abc.com',
    firstName: 'Summer',
    lastName: 'Stark',
    phone: '+1937826374',
    country: 'US',
    address1: '2053 Branch Rd',
    address2: '',
    city: 'Flint',
    state: 'MI',
    zip: '48506'
  });

  const handleInputChange = (e: React.ChangeEvent<HTMLInputElement | HTMLSelectElement>) => {
    const { name, value } = e.target;
    setBilling(prev => ({ ...prev, [name]: value }));
  };

  // State to track if session data is fetched
  const [stripeSessionReady, setStripeSessionReady] = useState(false);
  const [paypalSessionReady, setPaypalSessionReady] = useState(false);
  
  // Refs to store checkout instances
  const stripeRef = useRef<any>(null);
  const paypalRef = useRef<any>(null);

  // Ref to store current checkout instance to call destroy() (deprecated, using individual refs now)
  // const activeCheckoutRef = useRef<any>(null);

  const initialized = useRef(false);

  useEffect(() => {
    // Prevent double execution in Strict Mode
    if (initialized.current) return;
    initialized.current = true;

    // 1. Fetch Session Data Once on Mount
    const initSessions = async () => {
        console.log("Initializing Sessions...");
        
        // Setup Initial Window Data
        window._mcOrderData = {
            currency: initialOrderData.currency,
            amounts: { total: initialOrderData.amount },
            items: initialOrderData.items,
            billing: {
                first_name: billing.firstName,
                last_name: billing.lastName,
                email: billing.email,
                phone: billing.phone,
                address: { 
                    line1: billing.address1, 
                    line2: billing.address2,
                    city: billing.city, 
                    country: billing.country,
                    postal_code: billing.zip,
                    state: billing.state
                }
            },
            shipping: {
                first_name: shipping.firstName,
                last_name: shipping.lastName,
                phone: shipping.phone,
                address: { 
                    line1: shipping.address1, 
                    line2: shipping.address2,
                    city: shipping.city, 
                    country: shipping.country,
                    postal_code: shipping.zip,
                    state: shipping.state
                }
            }
        };

        // Fetch Stripe Data
        try {
            const stripeRes = await fetch("/api/checkout", {
                method: "POST",
                headers: { "Content-Type": "application/json" },
                body: JSON.stringify({
                    method: 'stripe',
                    amount: initialOrderData.amount,
                    currency: initialOrderData.currency,
                }),
            });
            const stripeData = await stripeRes.json();
            console.log("Stripe Data", stripeData);
            if (stripeData && stripeData.status === 1) {
                window.mcstripe = {
                    checkout: {
                        status: stripeData.status,
                        msg: stripeData.msg,
                        site_id: stripeData.site_id,
                        currency: "USD",
                        su: stripeData.su,
                        str: stripeData.str,
                    },
                    capture_method: "automatic",
                };
                setStripeSessionReady(true);
            } else {
                console.error("Stripe init failed", stripeData);
            }
        } catch (e) {
            console.error("Stripe fetch error", e);
        }

        // Fetch PayPal Data
        try {
            const paypalRes = await fetch("/api/checkout", {
                method: "POST",
                headers: { "Content-Type": "application/json" },
                body: JSON.stringify({
                    method: 'paypal',
                    amount: initialOrderData.amount,
                    currency: initialOrderData.currency,
                }),
            });
            const paypalData = await paypalRes.json();
            
            if (paypalData && paypalData.status === 1) {
                window.mcpaypal = {
                    intent: 'capture',
                    checkout: {
                        status: paypalData.status,
                        msg: paypalData.msg,
                        site_id: paypalData.site_id,
                        currency: 'USD',
                        su: paypalData.su,
                        str: paypalData.str,
                    },
                    hide_funding_methods: [],
                    button_label: 'checkout',
                };
                setPaypalSessionReady(true);
            } else {
                console.error("PayPal init failed", paypalData);
            }
        } catch (e) {
            console.error("PayPal fetch error", e);
        }
        
        setLoading(false);
    };

    setLoading(true);
    initSessions();
  }, []); 

  // Update window._mcOrderData when billing changes
  useEffect(() => {
     if (typeof window !== 'undefined') {
         // Construct new order data with updated billing, shipping, total,...
         const newOrderData = {
            ...window._mcOrderData,

         };
         window._mcOrderData = newOrderData;
         
         // Update SDK instances if they exist so they have latest data
         // Note: SDKs usually pull from window._mcOrderData on mount/activate, 
         // but if they have a specific update method we might need it.
         // Based on code reading, they read window._mcOrderData on mount/activation.
         // Stripe SDK has setPaymentData() but mostly relies on window._mcOrderData during flow.
         // We might trigger a re-mount if needed, but simple update here is fine for now.
     }
  }, [billing]);

  // Init objects
  useEffect(() => {
    if (mcStripeCheckout == null && stripeSessionReady && stripeLoaded) {
      var SDK = window.MeshStripeCheckoutSDK;
      if (!SDK || !SDK.MeshStripeCheckout) {
        console.error('MeshStripeCheckoutSDK not found');
        return;
      }
      let stripeCheckout = new SDK.MeshStripeCheckout({
        wrapperContainer: '#MeshCheckoutStripeContainer', // The container where the iframe will be inserted
        placeOrderButton: '#pay-button', // selector of your form place order button
        form: '#checkout-form', // form to submit on approval
        paymentData: {
          amount: (window._mcOrderData?.amounts?.total || '').toString(),
          currency: window._mcOrderData?.currency || 'USD',
          mode: 'dev', // mode: dev or live (default: dev). Should be set based on method config
        },
        onError: (msg, extra) => {
          console.error('Mesh Stripe error:', msg, extra);
          alert('Mesh Stripe Error: ' + msg + ' - ' + JSON.stringify(extra));
        },
        // Ensure button reappears and submit happens after approval
        onApproved: async (_payload, { form }) => {
          // submit form
          await handleConfirm('stripe', _payload);
        },
      });
      stripeCheckout.init();
      setMcStripeCheckout(stripeCheckout);
    }
  }, [stripeSessionReady, stripeLoaded]);

  useEffect(() => {
    if (mcPayPalCheckout == null && paypalSessionReady) {
      var SDK = window.MeshPayPalCheckoutSDK;
      if (!SDK || !SDK.MeshPayPalCheckout) {
        console.error('MeshPayPalCheckoutSDK not found');
        return;
      }
      let paypalCheckout = new SDK.MeshPayPalCheckout({
        placeOrderButton: '#pay-button',
        form: '#checkout-form',
        paymentData: {
          amount: (window._mcOrderData?.amounts?.total || '').toString(),
          currency: window._mcOrderData?.currency || 'USD',
          mode: 'dev', // mode: dev or live (default: dev). Should be set based on method config
        },
        onError: (msg, extra) => console.error('Mesh PayPal error:', msg, extra),
        // Ensure button reappears and submit happens after approval
        onApproved: async (_payload, { form }) => {
          await handleConfirm('paypal', _payload);
        },
      });
      paypalCheckout.init();
      setMcPayPalCheckout(paypalCheckout);
    }
  }, [paypalSessionReady]);



  // switch between stripe and paypal via method selected
  useEffect(() => {
    if (method === 'stripe') {
      console.log('Activating stripe');
      mcStripeCheckout?.activate();
      // deactive paypal first
      mcPayPalCheckout?.deactivate();
      
    } else if (method === 'paypal') {
      // deactive stripe first
      mcStripeCheckout?.deactivate();
      console.log('Activating paypal');
      mcPayPalCheckout?.activate();
    }
  }, [method, mcStripeCheckout, mcPayPalCheckout]);
  


  // submit checkout #checkout-form
  const handleConfirm = async (gatewayMethod: string, payload: any) => {
      try {
            const formData = new FormData(document.querySelector('#checkout-form') as HTMLFormElement);
            
            
            if (payload) {
                console.log('Payload from SDK:', payload);
                for (const key in payload) {
                    if (Object.prototype.hasOwnProperty.call(payload, key)) {
                        formData.append(key, payload[key]);
                    }
                }
            }
            formData.set('method', gatewayMethod);
            console.log('Sending FormData keys:', Array.from(formData.keys()));
            
            const res = await fetch('/api/confirm', {
                method: 'POST',
                body: formData
            });
            const result = await res.json();
            console.log('API Result:', result);
            if(result.success) alert('Payment Successful!');
            else alert('Payment Failed: ' + JSON.stringify(result));
      } catch(e: any) {
          alert("Confirm Error: " + e.message);
      }
  };

  return (
    <div className="p-10 max-w-lg mx-auto">
        <h1 className="text-2xl font-bold mb-4">MeshCheckout Next.js Example</h1>
        
        {/* Eager Load Scripts */}
        <Script 
            src="https://cdn.safeinmesh.com/platforms/stripe/checkout.min.js"
            onLoad={() => setStripeLoaded(true)} 
        />
        <Script 
            src="https://cdn.safeinmesh.com/platforms/paypal/checkout.min.js"
            onLoad={() => setPaypalLoaded(true)} 
        />

        {/* Checkout Form */}
        <form className="mb-6 space-y-4" id="checkout-form">
            <div className="flex gap-4">
                <div className="flex-1">
                    <label className="block text-sm font-medium text-gray-700">Email</label>
                    <input type="email" name="email" value={billing.email} onChange={handleInputChange} className="mt-1 block w-full rounded-md border-gray-300 shadow-sm p-2 border" required />
                </div>
                <div className="flex-1">
                    <label className="block text-sm font-medium text-gray-700">Full Name</label>
                    <input type="text" name="firstName" value={billing.firstName} onChange={handleInputChange} className="mt-1 block w-full rounded-md border-gray-300 shadow-sm p-2 border" required />
                </div>
            </div>

            <div className="flex gap-4">
                 <div className="flex-1">
                    <label className="block text-sm font-medium text-gray-700">Phone</label>
                    <input type="text" name="phone" value={billing.phone} onChange={handleInputChange} className="mt-1 block w-full rounded-md border-gray-300 shadow-sm p-2 border" />
                </div>
                 <div className="flex-1">
                    <label className="block text-sm font-medium text-gray-700">Country</label>
                    <select name="country" value={billing.country} onChange={handleInputChange} className="mt-1 block w-full rounded-md border-gray-300 shadow-sm p-2 border">
                        <option value="US">United States</option>
                    </select>
                </div>
            </div>

            <div className="flex gap-4">
                 <div className="flex-1">
                    <label className="block text-sm font-medium text-gray-700">Address Line 1</label>
                    <input type="text" name="address1" value={billing.address1} onChange={handleInputChange} className="mt-1 block w-full rounded-md border-gray-300 shadow-sm p-2 border" required />
                </div>
                 <div className="flex-1">
                    <label className="block text-sm font-medium text-gray-700">Address Line 2</label>
                    <input type="text" name="address2" value={billing.address2} onChange={handleInputChange} className="mt-1 block w-full rounded-md border-gray-300 shadow-sm p-2 border" />
                </div>
            </div>

            <div className="flex gap-4">
                 <div className="flex-1">
                    <label className="block text-sm font-medium text-gray-700">City</label>
                    <input type="text" name="city" value={billing.city} onChange={handleInputChange} className="mt-1 block w-full rounded-md border-gray-300 shadow-sm p-2 border" required />
                </div>
                 <div className="flex-1">
                    <label className="block text-sm font-medium text-gray-700">State</label>
                    <input type="text" name="state" value={billing.state} onChange={handleInputChange} className="mt-1 block w-full rounded-md border-gray-300 shadow-sm p-2 border" required />
                </div>
                 <div className="flex-1">
                    <label className="block text-sm font-medium text-gray-700">Zip Code</label>
                    <input type="text" name="zip" value={billing.zip} onChange={handleInputChange} className="mt-1 block w-full rounded-md border-gray-300 shadow-sm p-2 border" required />
                </div>
            </div>
        </form>

        <div className="mb-4">
            <h3 className="font-bold">Payment Method</h3>
            <label className="flex items-center gap-2 ml-0">
                <input type="radio" name="method" value="stripe" checked={method === 'stripe'} onChange={() => { setMethod('stripe'); }} />
                Stripe
            </label>
            <label className="flex items-center gap-2 ml-0">
                <input type="radio" name="method" value="paypal" checked={method === 'paypal'} onChange={() => { setMethod('paypal'); }} />
                PayPal
            </label>
        </div>
        
        {/* Stripe Iframe Container */}
        <div id="wrpMeshCheckoutStripe"></div>
        
        {/* PayPal Iframe Container */}
        <div id="wrpMeshCheckoutPayPal"></div>
        
        <button 
            id="pay-button" 
            className="bg-blue-600 text-white px-4 py-2 rounded disabled:opacity-50 w-full mt-4 font-bold text-lg"
        >
            {loading ? 'Loading Session...' : 'Place Your Order'}
        </button>

    </div>
  );
}
