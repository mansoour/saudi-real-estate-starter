# Roadmap: future work and ideas

What the store does not do yet, roughly in the order it would pay off for a typical store in
Saudi Arabia and the Gulf. Nothing here is built; each item notes where it would plug into the
existing code. Finished work is described in [store.md](store.md).

## Before going live: checks against the real services

These integrations are built and tested against faked APIs. Each needs one real test before it
takes money or messages customers.

| Check | How | What it confirms |
|---|---|---|
| Tabby | Sandbox key in Admin → Integrations → Tabby; one order with `otp.success@tabby.ai`, phone `+966500000001`, OTP `8888` | The session is accepted, the payment is captured, a refund goes back; whether Tabby wants VAT-inclusive prices sent differently; what it accepts as the address of an all-digital order |
| Tamara | Sandbox tokens and environment in Admin → Integrations → Tamara; one order with a random valid Saudi mobile | Authorise and capture, the notification token, refunds; what the return addresses carry |
| WhatsApp templates | Submit the order update and COD confirmation templates in YCloud (wording in [store.md](store.md)) | Approval, and that the buttons come back as Confirm and Cancel |
| Marketing tags | Enter one id, choose "Accept all", check in GA DebugView, Meta Pixel Helper, TikTok Pixel Helper, Snap Pixel Helper | Page views and the four shop events arrive |
| ZATCA QR | Scan a simplified tax invoice with ZATCA's own app | The five fields decode as expected |
| Cookie policy | Edit the cookie policy page (Pages) | It names the tags you switched on |

## Next up

1. **Product feeds for Google Merchant Center and the Meta catalog.** A URL per feed (XML for
   Google, CSV or XML for Meta, also read by TikTok and Snap catalogs) listing visible products
   with price, sale price, stock, picture, brand and link, in each language. Products then show
   in Google Shopping and in catalog ads. Plugs into `Product::visible()` and the sitemap's
   caching.
2. **Back in stock alerts.** "Notify me" on a sold-out product or variant, by email (and
   WhatsApp for those who opted in). Sent once when `Inventory` takes the stock back above zero.
3. **Cart reminders for guests.** Capture the email or phone early in checkout (with consent),
   then remind like members' carts already are (`store:tick`), optionally with a coupon.
4. **Automatic discounts.** Buy X get Y, spend over an amount for a percentage off, quantity
   breaks, and timed sales on a category, without a coupon code. They would sit beside
   `App\Store\Coupons` in `Totals`, sharing the line-discount logic.
5. **Orders taken by staff.** For phone and WhatsApp sales: staff pick products, the customer
   and the delivery, then send a payment link or mark cash on delivery. Reuses
   `OrderPlacement` with a staff cart.
6. **A shipping company connection (Torod or OTO aggregators, or SMSA, Aramex, SPL directly).**
   Live rates at checkout, labels printed from the order page, and tracking updates by webhook
   instead of typed tracking numbers. A `ShippingProvider` beside `ShippingRates`.

## Selling more

- **Gift cards and store credit**, including refunds to store credit instead of the card.
- **Bundles** (several products sold together at one price) and **"frequently bought together"**.
- **Chosen upsells and cross-sells** on the product and cart pages, beside today's related
  products.
- **Recently viewed products**, kept in the browser.
- **Product questions and answers**, and **pictures in reviews**.
- **Specifications you can filter by** (material, fit, capacity), **size charts**, and
  **tags or collections** beyond one category per product.
- **Customer groups and B2B prices** (a wholesale price list, tax-exempt customers with a VAT
  number on the invoice).
- **Loyalty points and a customer referral programme**, reusing the partner programme's
  commission logic.
- **Subscriptions for products** (a monthly box), reusing the plan billing's renewal reminders.
- **Pre-orders**, with an expected date shown and stock taken when it arrives.

## Saudi Arabia and the Gulf

- **ZATCA e-invoicing phase 2** (integration with the Fatoora platform): signed XML invoices,
  clearance or reporting, and **credit notes for refunds**. Phase 1's QR is done.
- **Saudi National Address short codes** (for example `RRRD2929`) at checkout, turned into the
  full address.
- **Sign in with a mobile number and a one-time code** by SMS or WhatsApp, common with Gulf
  shoppers.
- **Rules for cash on delivery**: a list of numbers that refused deliveries, a limit per new
  customer, and a deposit for high-value orders.
- **More currencies and countries**: prices shown in the visitor's currency, and tax per country
  in the Gulf (today one currency and one VAT rate).

## Running the store

- **Server-side conversion events** (Meta Conversions API, TikTok Events API, GA4 Measurement
  Protocol) beside the browser tags, so ad platforms still count purchases blocked by browsers.
  The purchase already carries an event id for deduplication.
- **A sales dashboard with a funnel**: visits, carts, checkouts and orders by day and by
  campaign link, from the analytics the starter already keeps.
- **Purchase orders and suppliers**: stock received against an order, with costs, feeding the
  margin figures.
- **More than one warehouse or branch**, with stock per place and pickup from a branch.
- **Returns with labels and exchanges**, building on today's return requests.
- **Server-made PDF invoices** (today the invoice is printed or saved as PDF from the browser).
- **Faster search for large catalogs** (Meilisearch or Typesense through Laravel Scout), keeping
  the Arabic spelling rules of `Product::searchable()`.
- **An API for a mobile app**: cart, checkout and payment under `/api/v1`, with push
  notifications. The catalog and a member's orders are already there.

## Quality and housekeeping

- **Browser tests for checkout** (Laravel Dusk or Playwright) covering each way to pay.
- **An accessibility and speed pass** on the shop pages (Lighthouse, keyboard use, contrast in
  both themes).
- **New screenshots of the store** for the README (the current ones show the starter's
  homepage and admin).
- **Pictures in the CSV import** (by URL), and **variants in the import**.
