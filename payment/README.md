# Premium subscription page

`index.html` is a one-page subscription checkout with three ways to pay:

| Method | Provider | Renewal |
|---|---|---|
| Card (Visa, Mastercard, Amex, Apple Pay, Google Pay) | Stripe | Automatic |
| PayPal | PayPal Subscriptions | Automatic |
| M-Pesa | Safaricom Daraja (STK Push) | New PIN prompt each period |

Open `index.html` in a browser to try it in **demo mode**. Nothing is charged; test card `4242 4242 4242 4242`.

## Going live

Install Node.js 18+, then `npm install express stripe` and `node server.example.js`.
In `index.html` set `CONFIG.demoMode = false` and fill in the keys below.

### Stripe (cards)
1. Dashboard → Products: create one product per plan, with a monthly and a yearly recurring price.
2. Put the `price_...` IDs into `PLANS` in `server.example.js`.
3. Publishable key → `CONFIG.stripePublishableKey`. Secret key → `STRIPE_SECRET_KEY`.
4. Add a webhook to `https://yoursite/webhooks/stripe` for `invoice.paid` and
   `customer.subscription.deleted`; put its signing secret in `STRIPE_WEBHOOK_SECRET`.
5. Any extra methods you turn on in Stripe's payment-method settings appear in the card tab automatically.

### PayPal
1. developer.paypal.com → create a REST app (sandbox first). Client ID → `CONFIG.paypalClientId`
   and `PAYPAL_CLIENT_ID`; secret → `PAYPAL_CLIENT_SECRET`.
2. Create a product and a monthly + yearly billing plan for each tier (in USD).
3. Put the `P-...` plan IDs in **both** `index.html` (`paypalPlanId`) and `server.example.js` (`paypalPlan`).

### M-Pesa
1. developer.safaricom.co.ke → create an app with *M-Pesa Express (STK Push)*.
2. Set `MPESA_CONSUMER_KEY`, `MPESA_CONSUMER_SECRET`, `MPESA_SHORTCODE`, `MPESA_PASSKEY`.
3. `MPESA_CALLBACK_URL` must be a public **https** URL to `/api/mpesa/callback`
   (use a tunnel like ngrok while testing locally).
4. Going live requires Safaricom to approve your Paybill/Till for production.

M-Pesa can't charge a customer automatically like a card, so renewal means sending a new
STK prompt when the plan is due. That scheduled job isn't built yet (see the note at the
bottom of `server.example.js`).

## Before launch
- Replace `grantAccess` / `revokeAccess` in the server with real database code.
- Replace the in-memory `mpesaRequests` map with your database.
- Keep prices identical in `index.html` and the server: the server's copy is what gets charged.
