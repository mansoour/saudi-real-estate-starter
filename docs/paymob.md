# Paymob online payments

Paymob (Saudi Arabia) takes card and Apple Pay payments beside Tuwaiq Pay. One provider is in use
at a time; the other stays configured and switched off, so the site can move between them from
Admin > Integrations without a deploy.

## Decisions

- **Two providers, one in use.** `payments.provider` (`tuwaiqpay` by default, or `paymob`) picks
  the provider members pay with. Every `Payment` records its own `provider`, so earlier payments,
  renewals and refunds always go back to the one that took them.
- **Paymob starts switched off** (`paymob.enabled`). Turn it on in Admin > Integrations > Paymob.
- **Only the signed callback grants anything.** A payment becomes paid only when Paymob's
  transaction callback carries a valid HMAC-SHA512 (our HMAC secret) and its reference, amount and
  currency match the payment. The member's return to our page grants nothing.
- **Keys live in the database, encrypted** (ADR-013), shown masked. `.env` holds only an optional
  `PAYMOB_BASE_URL` (default `https://ksa.paymob.com`).
- **Members never see a provider name** on checkout, the payment page, receipts or invoices. Only
  the footer line (Branding > Footer, switchable) names the provider in use.
- **Bank and e-wallet transfers are unchanged.**

## How a payment goes

1. Checkout: the member picks a plan or extra-use pack and a method (mada, Visa, Mastercard,
   Apple Pay).
2. `Checkout::openOnline()` creates a pending payment with `provider = 'paymob'` and
   `openPaymob()` creates a payment intention (`POST {base}/v1/intention/`, header
   `Authorization: Token <secret key>`, amount in halalas, every configured integration ID). Paymob's
   order id is kept in `bill_id` and the Unified Checkout address in `payment_link`.
3. The member lands on our payment page. For an hour after the intention, Paymob's card form
   (Pixel, `paymob-pixel@1.2.8`, pinned) shows inside the page in its language; "Or pay on the payment
   provider's page" opens Unified Checkout. After the hour only that button shows.
4. Paymob posts the transaction to `POST /webhooks/paymob?hmac=…`. `PaymobWebhookController` refuses
   unsigned calls (403), finds the payment by `obj.order.merchant_order_id` or `obj.order.id`, and
   `PaymentSync::applyPaymob()` marks it paid only when `success` is true, `pending`, `is_voided` and
   `is_refunded` are false, and reference, `amount_cents` and `currency` match (otherwise the payment
   fails with `mismatch_<field>`, logged and audited). Then the shared `activate()` starts the plan
   (subscription `source = 'paymob'`) or adds the pack's uses, and the member gets the payment
   confirmation by email with the invoice.
5. The payment page checks every few seconds and shows "paid".

**HMAC:** join these 20 `obj` values in order with no separator (booleans as `true`/`false`, missing
values empty): `amount_cents, created_at, currency, error_occured, has_parent_transaction, id,
integration_id, is_3d_secure, is_auth, is_capture, is_refunded, is_standalone_payment, is_voided,
order.id, owner, pending, source_data.pan, source_data.sub_type, source_data.type, success`;
HMAC-SHA512 with the HMAC secret, lowercase hex, compared with `hash_equals`. A test checks it against
Paymob's documented sample.

## Refunds

Staff confirm a refund from a payment (Admin > Payments) or a refund request (Admin > Refund
requests). For a Paymob payment with a transaction ID, a ticked box "Send the amount back through
Paymob now" calls `POST {base}/api/acceptance/void_refund/refund` with `transaction_id` and
`amount_cents` as strings. Nothing is recorded unless Paymob answers `success: true`; staff see
Paymob's own message when it refuses. Refunds come out of the settled Paymob balance, so a same-day
cancellation is a void in Paymob's dashboard: untick the box and record it.

## Apple Pay

Offered at checkout only when the Apple Pay integration ID is saved and Apple Pay is ticked in
Admin > Payment accounts > Payment methods. For Apple Pay inside the card form on your own domain,
Apple needs domain verification: download `apple-developer-merchantid-domain-association` from your
Apple Developer account (Merchant IDs > Merchant Domains), upload it in the Paymob tab (served at
`/.well-known/…`), then click Verify at Apple. Apple Pay shows only on Apple devices.

## Settings and keys (Admin > Integrations > Paymob)

| Field | From Paymob's dashboard | Needed |
| --- | --- | --- |
| Secret key, public key, HMAC secret | Developers > API Keys | Yes |
| Card integration ID (mada, Visa, Mastercard) | Developers > Payment Integrations | Yes |
| Apple Pay integration ID | Developers > Payment Integrations | For Apple Pay (live only) |
| API key | Developers > API Keys | Optional: reads a transaction back if a callback is late |

Keys and integration IDs must be in the same mode (test or live), or Paymob answers "Integration
ID/Name does not exist".

## Going live

1. Save the live keys and integration IDs in Admin > Integrations > Paymob, tick "Take payments
   through Paymob" and choose Paymob as the provider in use.
2. Tick mada, Visa, Mastercard and Apple Pay in Admin > Payment accounts > Payment methods.
3. Make one small real payment: the page turns paid, Admin > Payments shows `paymob` with a
   transaction ID, the plan starts and the confirmation email arrives. Void it the same day in Paymob's
   dashboard (and record it with the box unticked), or refund it through Paymob once it has settled.

To sell outside Saudi Arabia, set `PAYMOB_BASE_URL` to that region (for example
`https://uae.paymob.com`) and adjust `country` in the intention's `billing_data`.
