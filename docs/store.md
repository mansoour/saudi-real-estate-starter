# The store

The online store: physical products shipped to an address, digital products delivered
straight after payment, and everything between the cart and the refund. It is built on the
starter's accounts, payments, notifications, settings, roles and translations, so the rest of
the docs still apply ([architecture.md](architecture.md)).

## Setting up a new store

1. **Store → Settings.** Tax (VAT percent, whether prices include it, the VAT number and
   registered seller name printed on invoices), the ways to pay, guest checkout, the default
   country, stock warnings, returns and download limits. A Saudi VAT number (15 digits, starting
   and ending with 3) makes invoices simplified tax invoices with ZATCA's phase 1 QR code
   (`App\Store\Invoices\ZatcaQr`); phase 2 (sending invoices to ZATCA) is not included.
2. **Ways to pay.** Online payment: set up Paymob (or Tuwaiq Pay) in Admin → Integrations.
   Instalments: Tabby (secret key and merchant code) and Tamara (API and notification tokens,
   sandbox or live) in Admin → Integrations, each switched on there, then register its webhook
   with the button beside it. Bank transfer: list your accounts in Billing → Payment accounts.
   Cash on delivery: allow it on the shipping methods that should offer it.
3. **Store setup → Shipping.** Add a zone (countries, optionally only some cities), its methods
   (fixed price, price plus per kilogram, or free; free above an amount; delivery days; cash on
   delivery and its fee; pickup) and your carriers with their tracking address (`{number}` is
   replaced by the tracking number).
4. **Catalog.** Categories (one level of sub-categories), brands, then products: by hand, or
   many at once from a CSV file (Products → Import from CSV, `App\Store\Catalog\ProductImport`;
   start from its template). The file is checked row by row before anything changes: a row
   whose SKU is a product's changes only the cells it fills, any other row adds a draft (or an
   active product when its status says so); categories and brands are found by address or name;
   a stock change is counted in the stock history. Pictures and options are added on each
   product's page.
5. **Homepage.** The "Shop categories" and "Featured products" sections are on; plan pricing is
   off until you switch it on (subscriptions still work, for stores that sell memberships too).

## Products

| | Physical | Digital |
|---|---|---|
| Delivered | Shipped in one or more parcels with tracking | Once paid, by its delivery mode |
| Stock | Counted per product or per variant (optional) | Not counted, except license keys |
| Shipping | Weight counts towards the rate | None; an all-digital order needs no address |

Every product has names and descriptions in each language, pictures (the first is the cover),
a price with an optional "was" price, a cost (for your own figures), a SKU, VAT on or off, a
per-order limit, featured and publishing dates, and its own search title and description.

**Options and variants.** Up to three options (size, colour…) with values in each language;
saving makes every combination a variant with its own SKU, price, stock, weight and picture.
Variants that already exist keep their stock when options change.

**Digital delivery modes.**

- **Download links:** upload the files on the product's Delivery tab (kept privately on the
  uploads disk or R2). Each customer gets their own link per file, limited in downloads and
  days (the store's settings, or the product's own).
- **License keys:** paste codes one per line; each unit sold takes one, never given twice. The
  codes left are the stock. When the pool runs out, paid orders wait for staff, who are alerted.
- **Instant text:** the same text for everyone (an access link, instructions), copied into each
  order as it is when ordered.
- **Delivered by staff:** staff write what each customer gets from the order's page (an account,
  a booking); it is emailed and kept, encrypted, with the order.

Everything delivered is in the payment email (or a delivery email when it comes later), on the
customer's order page, and under Account → Downloads for members.

## Cart and checkout

- Carts belong to the visitor (a cookie) or the member; a visitor's cart joins the member's
  when they sign in.
- Coupons: a percentage (with an optional cap) or an amount off, or free shipping; a minimum
  cart; only some products or categories; dates; uses in all and per customer (by email).
- Checkout asks for an address only when something is shipped, offers the methods of the first
  zone that covers the address, and works out shipping, the cash on delivery fee and VAT as the
  customer chooses (`POST /cart/checkout/quote`).
- Everything is checked again when the order is placed, with today's prices, and stock is taken
  in the same transaction, so two customers can never buy the last one.

## Orders

| Status | Means |
|---|---|
| Waiting for payment | Placed with online payment or bank transfer; lapses after Store → Settings → hours to pay (online) or the transfer days, and its stock goes back |
| Being prepared | Paid, or cash on delivery |
| Shipped | Every physical item is in a parcel (partly shipped orders stay "being prepared") |
| Delivered | Every parcel is delivered; completed automatically after the store's days |
| Completed | Closed; all-digital orders complete once everything is delivered |
| Cancelled / Refunded | Stock goes back, open payments close, download links stop |

Payment status (not paid, pay on delivery, paid, partly refunded, refunded) and shipping status
are kept on their own. Every step is in the order's history; public steps show to the customer.

**Payments** use the starter's providers and transfer review: an order's payment is an ordinary
`Payment` with `order_id`, confirmed by `PaymentSync` (webhook, the return page or the scheduled
check), which hands it to `App\Store\Orders\OrderPayments::paid()`. A transfer receipt is checked
in Billing → Payments like a plan's. An order paid after it lapsed opens again (staff are alerted
to check its stock).

**Tabby and Tamara** (`App\Store\Orders\InstalmentPayments`, shop orders only): the customer is
sent to the provider's page; the payment is then read back from the provider's API (the return
page, the webhook or the scheduled check) and counts as paid only once captured. Tabby's
authorized payment is captured in full at once; Tamara's approved order is authorised, then
captured. Tabby's webhooks are not signed, so they only name the payment to read back; Tamara's
carry a token signed with the notification token. The amounts sent add up to the order's total:
each line after its share of the coupon, plus shipping, plus VAT only when prices exclude it. An
order the provider turns down at checkout is withdrawn quietly (stock back) and its items go back
in the cart, to choose another way to pay. Refunds go back through the provider. Before going
live, run a test order with each provider's test keys: their limits (minimum and maximum order)
and what Tabby expects as the address of an all-digital order are set per merchant.

**Staff, on the order's page:** mark paid (cash collected), ship in parcels with a carrier and
tracking number, update a parcel (out for delivery, delivered, returned), deliver digital items
by hand, reset download links, send the order email again, complete, cancel, refund (in full or
in part, for chosen items, putting them back in stock, through Paymob when it took the money),
notes for the team and messages to the customer, the tax invoice and the packing slip.

**Customers** open their order from the link in every email (it carries the order's key; no
account needed), or from Account → Orders. Guests can also find an order at `/orders/track` with
its number and email. From there they pay again, upload a transfer receipt, follow parcels,
download what they bought, print the invoice, and ask to cancel (an unpaid or cash on delivery
order is cancelled at once) or to return items within the return days. Guest orders join an
account once its email is verified.

## Emails and alerts

Customers get: order placed (with bank details for a transfer), payment received (with digital
items), shipped (with tracking), shipment updates, delivered, digital items ready, cancelled,
refunded, messages from the store, answers to requests, and cart reminders (optional). Members
receive them on their chosen channels; guests by email in the language they ordered in. The
wording of each is in Admin → Email templates (group "Orders").

**On WhatsApp** (`App\Store\Orders\OrderWhatsApp`, Store → Settings → WhatsApp), for customers who
tick checkout's box (WhatsApp only allows business messages people agreed to, and only as
approved templates, each paid):

- **Order updates** (the types chosen) go to the order's phone as the template set in Admin →
  Chats → Channels, with two values: the update's title, and its text with the order link. A
  member who gets notifications on WhatsApp already is left to those.
- **Cash on delivery confirmation**: right after the order, the customer gets the confirmation
  template, whose text has three values (first name, order number, total) and two quick reply
  buttons, Confirm then Cancel. Each button carries a code signed for that order, accepted only
  from the order's number: Confirm marks it confirmed, Cancel cancels it (stock back). Orders
  not confirmed, or whose message WhatsApp refused, are under Orders → Not confirmed, where staff
  can mark one confirmed after a call.

Messages go out in the background (`SendOrderWhatsApp`); a refused one is noted in the order's
history. Example templates to submit in YCloud (category Utility, in the language set in
Channels): updates `{{1}}: {{2}}`; confirmation `Hello {{1}}, please confirm your order {{2}} of
{{3}}, paid in cash on delivery.` with the buttons "Confirm" and "Cancel".

Staff alerts (Members → Staff alerts): new orders, orders paid late, items to deliver by hand,
customer requests, low stock and new product reviews.

## Marketing tags

Settings → Tracking (`App\Support\Tracking`, `<x-tracking />`): Google Analytics 4 and the Meta,
TikTok and Snap pixels, each on once its id is entered. They send page views and the shop's
events in each one's own words: a product viewed, added to the cart (sent on the page that
follows), checkout started, and the purchase (on the order page right after it is placed, or
paid on the provider's page; once per order). Nothing loads before the visitor chooses "Accept
all": as soon as one tag is set, the cookie notice asks (Accept all, Only necessary), also when
it is switched off in Branding, and an earlier "OK" counts as not yet asked. Name the tags on
your cookie policy page. Check each in its own tool (Google Analytics DebugView, Meta Pixel
Helper, TikTok Pixel Helper, Snap Pixel Helper) before running ads.

## Roles

| Permission | Lets staff |
|---|---|
| `store.view` | See orders, products, stock and sales |
| `store.orders` | Process orders: mark paid, ship, deliver, cancel, answer requests |
| `store.refunds` | Refund orders (and cancel paid ones) |
| `store.products` | Edit the catalog: products, categories, brands, stock, reviews |
| `store.setup` | Shipping, coupons and the store's settings |

Seeded roles: **Store manager** (all of them, and billing view for receipts) and **Order
fulfilment** (view and process orders).

## Scheduled

`store:tick` every ten minutes: lapses unpaid orders past their time, completes delivered
orders, and sends cart reminders. Payments are checked by `saas:check-payments` as before.

## Code map

```
app/Store/
  Store.php                 the store's settings and ways to pay
  Cart/CartService.php      the cart, merging on sign-in, today's prices and problems
  Checkout/Totals.php       subtotal, coupon share per line, shipping, cash fee, VAT
  Checkout/OrderPlacement.php   cart to order, stock taken, payment started
  Coupons.php, Inventory.php, Shipping/ShippingRates.php
  Orders/OrderManager.php   paid, ship, deliver, complete, cancel, lapse, refund, notes, requests
  Orders/OrderPayments.php  online and transfer payments for orders
  Orders/DigitalDelivery.php    downloads, keys, texts, manual delivery
  Orders/OrderNotifier.php, OrderMail.php, OrderHistory.php
app/Http/Controllers/Store/         shop, cart, checkout, orders, downloads, wishlist, reviews
app/Http/Controllers/Admin/Store/   the admin's Orders, Catalog and Store setup sections
resources/views/store/, resources/views/admin/store/
lang/*/store.php
tests/Feature/Store/
```
