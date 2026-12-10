// Backend for index.html: subscriptions via Stripe (cards), PayPal and M-Pesa.
// Node.js 18+ (uses built-in fetch). See README.md for setup.
//
//   npm install express stripe
//   node server.example.js
//
// Environment variables:
//   STRIPE_SECRET_KEY, STRIPE_WEBHOOK_SECRET
//   PAYPAL_CLIENT_ID, PAYPAL_CLIENT_SECRET, PAYPAL_ENV (sandbox | live)
//   MPESA_CONSUMER_KEY, MPESA_CONSUMER_SECRET, MPESA_SHORTCODE, MPESA_PASSKEY,
//   MPESA_CALLBACK_URL (public https URL ending in /api/mpesa/callback), MPESA_ENV (sandbox | production)

const express = require("express");
const Stripe = require("stripe");

const env = process.env;
const stripe = env.STRIPE_SECRET_KEY ? Stripe(env.STRIPE_SECRET_KEY) : null;
const app = express();

/* ------------------------------------------------------------------ */
/* Plans: the server's own source of truth for prices and plan IDs.   */
/* ------------------------------------------------------------------ */
const PLANS = {
  basic: {
    kes: { monthly: 1200, yearly: 11520 },
    stripePrice: { monthly: "price_BASIC_MONTHLY", yearly: "price_BASIC_YEARLY" },
    paypalPlan: { monthly: "P-BASIC-MONTHLY", yearly: "P-BASIC-YEARLY" },
  },
  pro: {
    kes: { monthly: 2500, yearly: 24000 },
    stripePrice: { monthly: "price_PRO_MONTHLY", yearly: "price_PRO_YEARLY" },
    paypalPlan: { monthly: "P-PRO-MONTHLY", yearly: "P-PRO-YEARLY" },
  },
  business: {
    kes: { monthly: 6500, yearly: 62400 },
    stripePrice: { monthly: "price_BUSINESS_MONTHLY", yearly: "price_BUSINESS_YEARLY" },
    paypalPlan: { monthly: "P-BUSINESS-MONTHLY", yearly: "P-BUSINESS-YEARLY" },
  },
};
const validPlan = (planId, billing) =>
  Object.hasOwn(PLANS, planId) && (billing === "monthly" || billing === "yearly");

// Replace with your database: record who has premium and until when.
function grantAccess({ email, planId, billing, provider, until, reference }) {
  console.log("GRANT ACCESS", { email, planId, billing, provider, until, reference });
}
function revokeAccess({ email, provider, reference }) {
  console.log("REVOKE ACCESS", { email, provider, reference });
}

/* ------------------------------------------------------------------ */
/* Stripe webhook (must be registered BEFORE express.json)            */
/* ------------------------------------------------------------------ */
app.post("/webhooks/stripe", express.raw({ type: "application/json" }), async (req, res) => {
  let event;
  try {
    event = stripe.webhooks.constructEvent(req.body, req.headers["stripe-signature"], env.STRIPE_WEBHOOK_SECRET);
  } catch (err) {
    return res.status(400).send(`Webhook error: ${err.message}`);
  }

  if (event.type === "invoice.paid") {
    // Fires for the first payment AND every renewal: extend access each time.
    const invoice = event.data.object;
    const line = invoice.lines.data[0];
    grantAccess({
      email: invoice.customer_email,
      provider: "stripe",
      until: new Date(line.period.end * 1000),
      reference: invoice.id,
    });
  } else if (event.type === "customer.subscription.deleted") {
    const sub = event.data.object;
    revokeAccess({ email: sub.metadata.email, provider: "stripe", reference: sub.id });
  }
  res.json({ received: true });
});

app.use(express.json());
app.use(express.static(__dirname)); // serves index.html

/* ------------------------------------------------------------------ */
/* Stripe: create a subscription for the card form                    */
/* ------------------------------------------------------------------ */
app.post("/api/stripe/create-subscription", async (req, res) => {
  const { planId, billing, email, name } = req.body || {};
  if (!validPlan(planId, billing) || !email) return res.status(400).json({ error: "Invalid request" });

  try {
    const existing = await stripe.customers.list({ email, limit: 1 });
    const customer = existing.data[0] || (await stripe.customers.create({ email, name }));

    const subscription = await stripe.subscriptions.create({
      customer: customer.id,
      items: [{ price: PLANS[planId].stripePrice[billing] }],
      payment_behavior: "default_incomplete",
      payment_settings: { save_default_payment_method: "on_subscription" },
      metadata: { planId, billing, email },
      expand: ["latest_invoice.confirmation_secret"],
    });

    // Stripe API 2025-03-31 and newer. On older API versions use
    // expand ["latest_invoice.payment_intent"] and latest_invoice.payment_intent.client_secret.
    res.json({ clientSecret: subscription.latest_invoice.confirmation_secret.client_secret });
  } catch (err) {
    res.status(500).json({ error: err.message });
  }
});

/* ------------------------------------------------------------------ */
/* PayPal: verify an approved subscription                            */
/* ------------------------------------------------------------------ */
const PAYPAL_API = env.PAYPAL_ENV === "live" ? "https://api-m.paypal.com" : "https://api-m.sandbox.paypal.com";

async function paypalToken() {
  const auth = Buffer.from(`${env.PAYPAL_CLIENT_ID}:${env.PAYPAL_CLIENT_SECRET}`).toString("base64");
  const r = await fetch(`${PAYPAL_API}/v1/oauth2/token`, {
    method: "POST",
    headers: { Authorization: `Basic ${auth}`, "Content-Type": "application/x-www-form-urlencoded" },
    body: "grant_type=client_credentials",
  });
  if (!r.ok) throw new Error("PayPal authentication failed");
  return (await r.json()).access_token;
}

app.post("/api/paypal/activate", async (req, res) => {
  const { subscriptionID, planId, billing, email } = req.body || {};
  if (!subscriptionID || !validPlan(planId, billing)) return res.status(400).json({ error: "Invalid request" });

  try {
    const token = await paypalToken();
    const r = await fetch(`${PAYPAL_API}/v1/billing/subscriptions/${encodeURIComponent(subscriptionID)}`, {
      headers: { Authorization: `Bearer ${token}` },
    });
    const sub = await r.json();

    // Never trust the browser: confirm the subscription is real, active and for the right plan.
    if (!r.ok || sub.status !== "ACTIVE" || sub.plan_id !== PLANS[planId].paypalPlan[billing]) {
      return res.status(400).json({ error: "PayPal subscription could not be verified." });
    }

    grantAccess({
      email, planId, billing, provider: "paypal",
      until: sub.billing_info?.next_billing_time,
      reference: sub.id,
    });
    res.json({ ok: true });
  } catch (err) {
    res.status(500).json({ error: err.message });
  }
});
// For renewals/cancellations, add a PayPal webhook for
// PAYMENT.SALE.COMPLETED (extend access) and BILLING.SUBSCRIPTION.CANCELLED / EXPIRED (revoke).

/* ------------------------------------------------------------------ */
/* M-Pesa: STK Push via Safaricom Daraja                              */
/* ------------------------------------------------------------------ */
const MPESA_API = env.MPESA_ENV === "production" ? "https://api.safaricom.co.ke" : "https://sandbox.safaricom.co.ke";
const mpesaRequests = new Map(); // CheckoutRequestID -> { status, ... }  (use your DB in production)

async function mpesaToken() {
  const auth = Buffer.from(`${env.MPESA_CONSUMER_KEY}:${env.MPESA_CONSUMER_SECRET}`).toString("base64");
  const r = await fetch(`${MPESA_API}/oauth/v1/generate?grant_type=client_credentials`, {
    headers: { Authorization: `Basic ${auth}` },
  });
  if (!r.ok) throw new Error("M-Pesa authentication failed");
  return (await r.json()).access_token;
}

// Daraja expects YYYYMMDDHHmmss in Kenyan time (UTC+3)
const mpesaTimestamp = () =>
  new Date(Date.now() + 3 * 3600 * 1000).toISOString().replace(/\D/g, "").slice(0, 14);

async function sendStkPush({ phone, amount, planId }) {
  const timestamp = mpesaTimestamp();
  const password = Buffer.from(env.MPESA_SHORTCODE + env.MPESA_PASSKEY + timestamp).toString("base64");
  const r = await fetch(`${MPESA_API}/mpesa/stkpush/v1/processrequest`, {
    method: "POST",
    headers: { Authorization: `Bearer ${await mpesaToken()}`, "Content-Type": "application/json" },
    body: JSON.stringify({
      BusinessShortCode: env.MPESA_SHORTCODE,
      Password: password,
      Timestamp: timestamp,
      TransactionType: "CustomerPayBillOnline", // use "CustomerBuyGoodsOnline" for a Till number
      Amount: amount,
      PartyA: phone,
      PartyB: env.MPESA_SHORTCODE,
      PhoneNumber: phone,
      CallBackURL: env.MPESA_CALLBACK_URL,
      AccountReference: `Premium-${planId}`.slice(0, 12),
      TransactionDesc: "Premium plan",
    }),
  });
  const data = await r.json();
  if (!r.ok || data.ResponseCode !== "0") {
    throw new Error(data.errorMessage || data.ResponseDescription || "Could not send the M-Pesa prompt.");
  }
  return data.CheckoutRequestID;
}

app.post("/api/mpesa/stk-push", async (req, res) => {
  const { planId, billing, phone, email } = req.body || {};
  if (!validPlan(planId, billing) || !/^254[17]\d{8}$/.test(phone || "")) {
    return res.status(400).json({ error: "Invalid plan or phone number." });
  }
  try {
    const amount = PLANS[planId].kes[billing];
    const checkoutRequestId = await sendStkPush({ phone, amount, planId });
    mpesaRequests.set(checkoutRequestId, { status: "pending", planId, billing, email, phone });
    res.json({ checkoutRequestId });
  } catch (err) {
    res.status(502).json({ error: err.message });
  }
});

// Safaricom calls this when the customer enters their PIN (or cancels).
app.post("/api/mpesa/callback", (req, res) => {
  const cb = req.body?.Body?.stkCallback;
  const record = cb && mpesaRequests.get(cb.CheckoutRequestID);

  if (record) {
    if (cb.ResultCode === 0) {
      const items = cb.CallbackMetadata?.Item || [];
      const receipt = items.find((i) => i.Name === "MpesaReceiptNumber")?.Value;
      const until = new Date();
      if (record.billing === "monthly") until.setMonth(until.getMonth() + 1);
      else until.setFullYear(until.getFullYear() + 1);

      record.status = "success";
      grantAccess({ ...record, provider: "mpesa", until, reference: receipt });
    } else {
      record.status = "failed";
      record.message = cb.ResultDesc || "The M-Pesa payment was cancelled or failed.";
    }
  }
  res.json({ ResultCode: 0, ResultDesc: "Accepted" });
});

app.get("/api/mpesa/status/:id", (req, res) => {
  const record = mpesaRequests.get(req.params.id);
  if (!record) return res.status(404).json({ error: "Unknown request" });
  res.json({ status: record.status, message: record.message });
});

// M-Pesa has no automatic card-style billing, so renewals are re-prompted:
// run a daily job that finds M-Pesa users whose access ends within a day and
// calls sendStkPush() for them (and emails a reminder). If they don't pay, access lapses.

app.listen(3000, () => console.log("Running on http://localhost:3000"));
