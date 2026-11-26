<div align="center">

<img src="screenshots/banner.png" alt="Store Laravel Starter: admin dashboard, landing page and community in English and Arabic" width="100%">

# Store Laravel Starter

**A production-grade, bilingual (English and Arabic) online store on Laravel 13, ready for Saudi Arabia and the Gulf.**<br>
Physical products shipped with tracking, digital products delivered the moment they are paid, and every way Gulf shoppers pay:
cards and mada, Apple Pay, Tabby, Tamara, bank transfer and cash on delivery confirmed on WhatsApp.<br>
Built on a full SaaS starter, so accounts, memberships, a community, a blog, chat bots and a complete administration come with it.

[![PHP 8.3](https://img.shields.io/badge/PHP-8.3-777BB4?logo=php&logoColor=white)](https://www.php.net/)
[![Laravel 13](https://img.shields.io/badge/Laravel-13-FF2D20?logo=laravel&logoColor=white)](https://laravel.com/)
[![Vue 3](https://img.shields.io/badge/Vue-3-4FC08D?logo=vuedotjs&logoColor=white)](https://vuejs.org/)
[![TypeScript](https://img.shields.io/badge/TypeScript-strict-3178C6?logo=typescript&logoColor=white)](https://www.typescriptlang.org/)
[![Tailwind CSS 3](https://img.shields.io/badge/Tailwind_CSS-3-06B6D4?logo=tailwindcss&logoColor=white)](https://tailwindcss.com/)
[![Tests](https://img.shields.io/badge/tests-833_PHPUnit_%2B_95_Vitest-4F46E5)](#testing)
[![Languages](https://img.shields.io/badge/languages-English_%7C_Arabic-0EA5E9)](#localization)

[The store](#the-store) ·
[Payments](#payments) ·
[Made for Saudi Arabia](#made-for-saudi-arabia-and-the-gulf) ·
[Quick start](#quick-start) ·
[Setting up a store](#setting-up-a-store) ·
[Integrations](#integrations) ·
[Architecture](#architecture) ·
[Testing](#testing) ·
[Deployment](#deployment) ·
[Roadmap](#roadmap) ·
[Docs](#documentation)

</div>

---

## Contents

1. [Why this starter](#why-this-starter)
2. [The store](#the-store)
3. [Payments](#payments)
4. [Made for Saudi Arabia and the Gulf](#made-for-saudi-arabia-and-the-gulf)
5. [Everything else that comes with it](#everything-else-that-comes-with-it)
6. [Screenshots](#screenshots)
7. [Tech stack](#tech-stack)
8. [Quick start](#quick-start)
9. [Configuration](#configuration)
10. [Setting up a store](#setting-up-a-store)
11. [Integrations](#integrations)
12. [Rebranding](#rebranding)
13. [Architecture](#architecture)
14. [Localization](#localization)
15. [Building on the starter](#building-on-the-starter)
16. [Testing](#testing)
17. [Deployment](#deployment)
18. [Roadmap](#roadmap)
19. [Documentation](#documentation)
20. [Troubleshooting](#troubleshooting)

---

## Why this starter

Most store templates stop at a product grid and a card form. This one ships what a real store
needs on day one, already wired together and tested:

- **Two full languages, not a translation layer bolted on.** English is the source language and
  Arabic is complete, right to left, with every visible string behind a stable translation key.
  Search understands Arabic as people type it (أحمر finds احمر).
- **Money handled carefully.** Stock is taken in the same transaction as the order, so two
  customers can never buy the last one; payments are confirmed only by the provider's API; every
  refund is recorded before anything else changes.
- **Every way to pay in the Gulf.** Cards, mada and Apple Pay (Paymob or Tuwaiq Pay), Tabby and
  Tamara instalments, bank transfer with a receipt, and cash on delivery confirmed on WhatsApp.
- **Tax and invoices for Saudi Arabia.** VAT included or added, simplified tax invoices with
  ZATCA's QR code.
- **An administration you would actually use.** Orders, catalog, stock, shipping, coupons,
  requests, sales, roles for a store manager and order fulfilment, and an audit log of every
  staff action.
- **One brand setting.** The store's name lives in configuration and every translation uses
  `:brand`, so rebranding is a settings change, not a search-and-replace.

The product name in this repository is **Starter**, a placeholder: see [Rebranding](#rebranding).

---

## The store

The full guide is [docs/store.md](docs/store.md).

### Catalog

| Feature | What you get |
|---|---|
| Products | Physical and digital, with names, summaries and descriptions per language, pictures (the first is the cover), a price with an optional "was" price, a cost for your own figures, a SKU, VAT on or off, a per-order limit, featured and scheduled publishing, and their own search title and description |
| Options and variants | Up to three options (size, colour…) with values per language; every combination becomes a variant with its own SKU, price, stock, weight and picture |
| Categories and brands | Categories with one level of sub-categories, brands with logos, each with its own page |
| Digital delivery | Personal download links (limited in downloads and days), license keys from a pool (never given twice), an instant text such as an access link, or delivery by staff (kept encrypted) |
| Stock | Counted per product or per variant, with backorders, low-stock alerts to staff, and a history of every change with its reason |
| CSV import | Add or change up to 2,000 products from a file: checked row by row before anything changes, matched by SKU, categories and brands found by name, stock changes counted in the history; Excel files with `;` and a BOM read as they are |
| CSV export | Products and orders, safe against spreadsheet formula injection |

### Shop

| Feature | What you get |
|---|---|
| Search | In every language, ignoring Arabic diacritics and treating alef forms, taa marbuta and alef maqsura as one; variant SKUs found too; the same rules in the shop, the admin and the API |
| Filters and sorting | Category, brand, type, price (any variant's price counts), in stock, on sale; featured, newest, price, best selling, top rated |
| Product page | Gallery, options with each variant's price, stock left (optional), reviews from customers who bought it, related products, structured data for search engines |
| Wishlist | Saved products in the account |
| Reviews | From verified buyers, moderated by staff, with replies |
| Homepage | Shop categories and featured products sections, beside the starter's editable homepage |

### Cart and checkout

| Feature | What you get |
|---|---|
| Carts | For visitors (a cookie) and members; a visitor's cart joins the member's on sign-in; cart reminders for members |
| Coupons | Percentage (with a cap), fixed amount or free shipping; minimum cart; only some products or categories; dates; uses in all and per customer, held under a lock so a coupon's last use can't be taken twice |
| Shipping | Zones by country and city; flat, per-kilogram or free methods, free above an amount, delivery days, pickup, cash on delivery with its own fee and limit; carriers with tracking links |
| Tax | VAT included in prices or added on top, with decimals (15%, 7.5%…), on shipping when you choose |
| Guest checkout | On or off; guest orders join an account once its email is verified |
| Saved addresses | Members keep up to 20 in Account → Addresses, pick one at checkout, and can save a new one with one tick (never saved twice) |
| WhatsApp opt-in | Customers choose to get their order updates on WhatsApp |
| Safety | Everything checked again when the order is placed, with today's prices; stock locked in a fixed order so orders never wait on each other |

### Orders

| Feature | What you get |
|---|---|
| Statuses | Waiting for payment, being prepared, shipped, delivered, completed, cancelled, refunded; payment and shipping status kept on their own; unpaid orders lapse and their stock goes back |
| Shipping | In one or more parcels with a carrier and tracking number; parcel updates; delivered orders completed after the store's days |
| Refunds | In full or in part, for chosen items, back in stock; sent back through Paymob, Tabby or Tamara when they took the money, written to the audit log first |
| Requests | Customers ask to cancel (an unpaid or cash on delivery order is cancelled at once) or to return items within the return days |
| Cash on delivery confirmation | Customers confirm or cancel on WhatsApp with one tap; staff see unconfirmed orders and can confirm after a call |
| Customer page | By its link (no account needed) or from the account: pay again, upload a transfer receipt, follow parcels, download what was bought, print the invoice; guests find an order by number and email |
| Documents | Tax invoice (a simplified tax invoice with ZATCA's QR for a Saudi VAT number) and packing slip |
| History | Every step recorded; the public ones show to the customer |

### Messages and alerts

- **Customers** get: order placed, payment received (with digital items), shipped (with tracking),
  shipment updates, delivered, digital items ready, cancelled, refunded, messages from the store,
  answers to requests, and cart reminders. Members get them on their chosen channels (in the
  app, email, Telegram, WhatsApp); guests by email in the language they ordered in. Every text is
  editable in Admin → Email templates.
- **On WhatsApp**, for customers who opted in: the updates you choose, as an approved template,
  and the cash on delivery confirmation with Confirm and Cancel buttons.
- **Staff alerts**: new orders, orders paid late, items to deliver by hand, customer requests,
  low stock, new reviews, transfer receipts to check.

### Marketing

- **Tags**: Google Analytics 4 and the Meta, TikTok and Snap pixels, each on once its id is
  entered in Settings → Tracking.
- **Shop events** sent to every tag in its own words: product viewed, added to cart, checkout
  started, purchase (once per order, with its number, total, tax, shipping and items).
- **Consent first**: nothing loads before the visitor chooses "Accept all" in the cookie notice,
  which asks as soon as one tag is set.
- **From the starter**: SEO (canonical URLs, `hreflang`, Open Graph, structured data, sitemap,
  IndexNow), campaign links, newsletter, blog, social posts studio.

### Administration of the store

| Section | Pages |
|---|---|
| Orders | All, to prepare, waiting for payment, cash to collect, not confirmed, shipped, completed, cancelled; search and dates; CSV export; customer requests |
| Catalog | Products (with import and export), categories, brands, stock and its history, reviews |
| Store setup | Shipping zones, methods and carriers; coupons; store settings in tabs (shop, checkout, payments, tax, WhatsApp, orders and delivery) |
| Sales | Sales by day, best sellers, store figures on the dashboard |

| Permission | Lets staff |
|---|---|
| `store.view` | See orders, products, stock and sales |
| `store.orders` | Process orders: mark paid, ship, deliver, cancel, confirm cash on delivery, answer requests |
| `store.refunds` | Refund orders (and cancel paid ones) |
| `store.products` | Edit the catalog: products, import, categories, brands, stock, reviews |
| `store.setup` | Shipping, coupons and the store's settings |

Seeded roles: **Store manager** (all of them, and billing view for receipts) and **Order
fulfilment** (view and process orders).

---

## Payments

Every payment is an ordinary `Payment` record tied to its order. Only the provider's API is
trusted to say it is paid: webhooks and the return page just ask for a fresh look.

| Way to pay | How it works | Confirmed by | Refunds |
|---|---|---|---|
| Card, mada, Apple Pay (Paymob) | Paymob's Unified Checkout, optionally embedded in our page | Paymob's HMAC-signed callback, checked against the order | Sent back through Paymob |
| Card, mada (Tuwaiq Pay) | Tuwaiq Pay bill link | Read back from Tuwaiq Pay's API | Recorded by hand |
| Tabby (pay in 4) | Tabby's page; declined orders go back to the cart | Read back from Tabby's API, then captured in full | Sent back through Tabby |
| Tamara (instalments) | Tamara's page; declined orders go back to the cart | Signed notification, read back, authorised and captured | Sent back through Tamara |
| Bank transfer or e-wallet | Bank details shown; customer uploads the receipt | Staff check it in Billing → Payments | Recorded by hand |
| Cash on delivery | Its own fee and limit, per shipping method | Staff mark it collected | Recorded by hand |
| Nothing to pay | A coupon covers the order | At once | — |

Amounts must match the order (reference, amount, currency) or the payment fails and is recorded.
A payment that arrives after an order lapsed opens it again and alerts staff to check its stock.

---

## Made for Saudi Arabia and the Gulf

| Need | In the starter |
|---|---|
| VAT at 15%, included in prices | Store → Settings → Tax; any rate with decimals; on shipping or not |
| ZATCA e-invoicing (phase 1) | With a Saudi VAT number (15 digits starting and ending with 3), invoices become simplified tax invoices with ZATCA's QR code (seller, VAT number, time, total, VAT as base64 TLV), under your registered seller name |
| mada and Apple Pay | Through Paymob or Tuwaiq Pay |
| Buy now, pay later | Tabby and Tamara, with capture and refunds |
| Cash on delivery | Its own fee and limit, confirmed by the customer on WhatsApp before it is prepared |
| WhatsApp first | Order updates and confirmations through YCloud; a WhatsApp chat with AI answers from the starter |
| Arabic | Complete and right to left; Arabic search; Arabic and Persian digits read as Western ones |
| Saudi mobiles | `05…`, `5…`, `9665…` and `+9665…` all accepted and stored as `+9665…` |
| SAR | The default currency |

---

## Everything else that comes with it

The store is built on a complete SaaS starter. All of it stays available; switch off what a store
does not need.

<details>
<summary><b>Public website</b></summary>

| Area | What you get |
|---|---|
| Homepage | Animated hero with scenes and pictures you edit in admin, statistics, feature cards, plans, reviews, community highlights, FAQs and a closing call to action; each section can be switched off and edited per language |
| Pages | About, pricing, help centre built from FAQs, contact form, reviews, newsletter, Chrome extension page, and custom pages from admin |
| Legal | Placeholder privacy policy, terms, cookie policy and refund policy, shown with a "draft" notice until you set `LEGAL_DRAFT=false` |
| Blog | Categories, rich articles with a table of contents, comments, AI-assisted ideas and drafts, a cover-image studio, scheduled publishing |
| Engagement | Live activity cards, WhatsApp button, cookie notice, light and dark themes |

</details>

<details>
<summary><b>Accounts and security</b></summary>

- Registration and sign-in with email, plus optional Google and Apple sign-in.
- Email verification, password rules set in admin, lockout after failed attempts.
- Two-factor sign-in (authenticator app and recovery codes) for members and staff, required for
  administration when `SAAS_ADMIN_TWO_FACTOR=true`.
- Sessions and devices, data export (JSON, including orders and saved addresses) and account deletion.
- Security headers, rate limits, encrypted integration keys, and an audit log of staff actions.

</details>

<details>
<summary><b>Memberships, billing and growth</b></summary>

- Free, Pro and Team plans with monthly and yearly prices, free trials, metered features
  (counts, monthly and daily allowances), extra-use packs.
- Payments by card through Paymob or Tuwaiq Pay, or by bank transfer with receipt review; PDF
  invoices in both languages.
- Promo codes, a partner (referral) programme with commissions and payouts, refunds and
  cancellation requests, renewal and abandoned-checkout reminders, follow-up emails.

</details>

<details>
<summary><b>Member app, community, chats and the Chrome extension</b></summary>

- **Member app** (Vue 3 single-page app): dashboard, guided onboarding, the *Tasks* example
  feature, and an AI assistant (Gemini) answering from a knowledge base of the site's content.
- **Community**: forums with sections, labels, mentions, pictures, helpful votes, accepted
  answers, reports and moderation; questions asked in the chats reach the forums once answered.
- **Notifications and chats**: in the app, by email, on Telegram (bots for news and a member
  app) and on WhatsApp through YCloud, each member choosing per type; one inbox for every channel.
- **Chrome extension** (Manifest V3): linked with a one-time code; getting-started steps,
  notifications and plan usage.

</details>

<details>
<summary><b>The rest of the administration</b></summary>

| Section | Pages |
|---|---|
| Members | Members and roles, visits and live visitors, usage, campaign links |
| Billing | Plans and features, payments, payment accounts, promo codes, extra-use packs, partners, refunds, abandoned checkouts, AI costs |
| Content | Homepage and hero editor, pages and site menu, blog, social posts studio, reviews, FAQs |
| Knowledge | Questions, sources, staff notes, a test chat with the assistant |
| Community | Forum sections, reports and moderation |
| Messages | Support inbox, chats (Telegram and WhatsApp), announcements, newsletter, email templates, staff alerts |
| Appearance | Branding, styling (colours and fonts, light and dark), footer |
| Languages | Translation editor with drafts and publishing, missing-translation report, language management |
| System | Settings (including Tracking), integrations, site health, backups, audit log |

</details>

<details>
<summary><b>Operations</b></summary>

Encrypted backups to S3-compatible storage with a weekly restore check, health checks with email
alerts, data retention jobs, media optimisation, and CI for PHP (SQLite and MariaDB), the Vue app
and the extension.

</details>

---

## Screenshots

These show the starter's homepage and administration in both languages. Store screenshots are on
the [roadmap](docs/roadmap.md).

<div align="center">
<img src="screenshots/overview.png" alt="Landing page, hero and admin dashboard, each in English and Arabic" width="100%">
</div>

<table>
  <tr>
    <td width="50%" align="center"><b>Landing page</b><br><img src="screenshots/landing-page.png" alt="English landing page with hero, statistics and feature cards"></td>
    <td width="50%" align="center"><b>Landing page (Arabic)</b><br><img src="screenshots/landing-page-arabic.png" alt="Arabic landing page, right to left"></td>
  </tr>
  <tr>
    <td align="center"><b>Hero section</b><br><img src="screenshots/hero.png" alt="Animated homepage hero in English"></td>
    <td align="center"><b>Hero section (Arabic)</b><br><img src="screenshots/hero-arabic.png" alt="Animated homepage hero in Arabic"></td>
  </tr>
  <tr>
    <td align="center"><b>Admin dashboard</b><br><img src="screenshots/admin-dashboard.png" alt="Administration overview with key figures, sign-ups chart and items needing attention"></td>
    <td align="center"><b>Admin dashboard (Arabic)</b><br><img src="screenshots/admin-dashboard-arabic.png" alt="Administration overview in Arabic"></td>
  </tr>
  <tr>
    <td colspan="2" align="center"><b>About page (Arabic)</b><br><img src="screenshots/about-arabic.png" alt="Arabic About page with mission, offers, steps and principles" width="60%"></td>
  </tr>
</table>

---

## Tech stack

| Layer | Technology |
|---|---|
| Backend | Laravel 13, PHP 8.3, Sanctum, spatie/laravel-permission, spatie/laravel-backup |
| Public site, shop and admin | Blade, Alpine.js, Tailwind CSS 3 with logical (RTL-safe) utilities |
| Member app | Vue 3, TypeScript, Pinia, vue-i18n, Vite |
| Chrome extension | Manifest V3, TypeScript, Vite |
| Database | MariaDB 10.6+ or MySQL 8 (SQLite in memory for tests) |
| Payments | Paymob, Tuwaiq Pay, Tabby, Tamara, bank transfer, cash on delivery |
| Other integrations | Resend (email), Gemini (AI), Telegram, YCloud (WhatsApp), S3 or Cloudflare R2, Google and Apple sign-in, reCAPTCHA, Google Analytics 4 and the Meta, TikTok and Snap pixels |
| Quality | PHPUnit 12, Vitest, vue-tsc, Laravel Pint, translation and catalog checks |

---

## Quick start

### Requirements

- PHP **8.3** with the extensions Laravel needs
- Composer **2**
- Node **22.12+**
- MariaDB **10.6+** or MySQL **8**

Optional: keys for the services you use (payments, email, WhatsApp, AI, storage). Every one is
entered later in *Admin > Integrations*.

### Install

```bash
git clone https://github.com/mansoour/store-laravel-starter.git my-store
cd my-store

composer install
cp .env.example .env              # set DB_* and the SAAS_* values
php artisan key:generate
php artisan migrate --seed        # roles, plans, settings, starter content, plus demo data locally

npm ci
npm run build
php artisan serve --port=8010
```

Open <http://localhost:8010> and the shop at <http://localhost:8010/shop>. In another terminal,
run the queue worker so emails, notifications and WhatsApp messages go out, and the scheduler
for lapsing unpaid orders and checking payments:

```bash
php artisan queue:work
php artisan schedule:work
```

### Demo accounts and demo store

Created by the demo seeder on local and staging only. The password for all three is `password`.

| Email | Role | Use it to try |
|---|---|---|
| `admin@demo.example.test` | Owner | The whole administration, the store's orders and catalog |
| `member@demo.example.test` | Member, free plan | Shopping as a member, saved addresses, the member app |
| `customer@demo.example.test` | Member, Pro plan | A paid plan, invoices, extra-use packs |

The demo store has fictional categories (clothing, bags, digital), a brand, a carrier, a Saudi
shipping zone with standard (free over 300, cash on delivery) and express delivery, and four
products: a T-shirt with sizes and colours, a tote bag, an online course delivered as text, and a
gift card delivered as a license key. Everything is labelled "(demo)".

Remove all demo data at any time with `php artisan saas:remove-sample-data`.

> [!IMPORTANT]
> **Two-factor for administration is off by default** so a fresh install opens straight away.
> Before going live set `SAAS_ADMIN_TWO_FACTOR=true` in `.env` (or turn it on in *Admin > Settings >
> Security*). Lost device? `php artisan saas:reset-two-factor you@example.com`.

---

## Configuration

Infrastructure settings live in `.env`. Everything else (integration keys, branding, the store's
settings, content) is managed in the admin area and stored in the database, with keys encrypted.

| Variable | Default | What it does |
|---|---|---|
| `APP_NAME` | `Starter` | Laravel's application name |
| `APP_URL` | `http://localhost:8010` | The site's main address |
| `SAAS_NAME_EN` / `SAAS_NAME_AR` | `APP_NAME` | The store's name in each language |
| `SAAS_DOMAIN` | host of `APP_URL` | Domain used in emails and links |
| `SAAS_SUPPORT_EMAIL` | `support@example.com` | Where support mail goes |
| `SAAS_DEFAULT_LOCALE` | `en` | Site language until staff choose one |
| `SAAS_BUSINESS_TIMEZONE` | `UTC` | Timezone for schedules, reports, invoices and daily allowances |
| `SAAS_CURRENCY` | `SAR` | Currency for the store, plans and invoices |
| `SAAS_COLOR_PRIMARY` / `SAAS_COLOR_ACCENT` | `#4f46e5` / `#0ea5e9` | Default theme colours (Styling can change them) |
| `SAAS_ADMIN_TWO_FACTOR` | `false` | Require two-factor sign-in for administration |
| `LEGAL_DRAFT` | `true` | Show a "draft" notice on the legal pages |
| `LEGAL_UPDATED_ON` | | Date shown on the legal pages |
| `TABBY_BASE_URL` | `https://api.tabby.sa` | Tabby's API for your region (`https://api.tabby.ai` for the UAE) |
| `PAYMOB_BASE_URL` | `https://ksa.paymob.com` | Paymob's region |
| `BACKUP_NAME` | `saas` | Name of the backup archives |
| `OPS_ALERT_EMAIL` | | Receives health-check alerts |
| `DB_*`, `MAIL_*`, `AWS_*` | | Database, mail and storage, as in any Laravel app |

See [`.env.example`](.env.example) for the full, commented list.

---

## Setting up a store

A checklist from a fresh install to the first order. Each step is in the admin area.

1. **Branding**: the store's name per language, logos, colours (Appearance).
2. **Store → Settings**:
   - *Shop*: open or catalog only, stock shown, wishlist, reviews.
   - *Checkout*: guest checkout, phone required, default country, minimum order, hours to pay.
   - *Payments*: which ways to pay are offered.
   - *Tax*: VAT rate, included or added, on shipping, VAT number and registered seller name.
   - *WhatsApp*: order updates, which ones, cash on delivery confirmation and its template.
   - *Orders and delivery*: completing delivered orders, cancel requests, return days, download
     limits.
3. **Ways to pay** (Admin → Integrations, then Billing → Payment accounts): Paymob or Tuwaiq Pay;
   Tabby and Tamara with their webhooks registered; bank accounts for transfers; cash on
   delivery allowed on the shipping methods that offer it.
4. **Shipping** (Store setup → Shipping): zones, methods and carriers with their tracking links.
5. **Catalog**: categories, brands, then products by hand or from a CSV file (start from the
   template on the import page).
6. **WhatsApp** (optional): YCloud's key in Integrations, the number and the update template in
   Chats → Channels, and the two templates approved in YCloud (wording in
   [docs/store.md](docs/store.md)).
7. **Tracking** (optional): tag ids in Settings → Tracking, then name them on your cookie policy
   page.
8. **Legal pages**: replace the placeholders and set `LEGAL_DRAFT=false`.
9. **Test**: one order with each way to pay, using each provider's test keys (see
   [docs/roadmap.md](docs/roadmap.md#before-going-live-checks-against-the-real-services)).

---

## Integrations

Keys are entered in *Admin > Integrations*, stored encrypted with `APP_KEY` (`App\Settings\SecretStore`),
never shown again, and changing one asks for your password. Webhook addresses are shown on the
same page.

| Service | Keys | Webhook | Notes |
|---|---|---|---|
| Paymob | Secret key, public key, HMAC secret, API key; card and Apple Pay integration ids | `/webhooks/paymob` | Sent with every payment; Apple Pay domain file served at `/.well-known/` |
| Tuwaiq Pay | Username, password, webhook token | `/webhooks/tuwaiqpay/{token}` | Kept switched off until chosen |
| Tabby | Secret key, merchant code | `/webhooks/tabby` | Registered with a button; webhooks only name the payment to read back |
| Tamara | API token, notification token, environment | `/webhooks/tamara` | Notifications must carry a token signed with the notification token |
| YCloud (WhatsApp) | API key, webhook secret | `/webhooks/ycloud` | Signed with HMAC-SHA256; number and templates in Chats → Channels |
| Telegram | Bot tokens in Chats | `/webhooks/telegram/{bot}` | News posting and a member app inside the bot |
| Resend | API key, webhook secret | `/webhooks/resend` | Sending and receiving email (support inbox) |
| Gemini | API key, model | | The assistant, blog ideas and drafts, learning answers from conversations |
| Cloudflare R2 or S3 | Access key, secret | | Uploads, pictures and backups, per kind |
| Google and Apple sign-in | Client ids and secrets | Shown per provider | |
| reCAPTCHA | Site key, secret key | | Contact, registration and comments |
| Marketing tags | Ids in Settings → Tracking (not secret) | | GA4, Meta, TikTok, Snap; consent first |

---

## Rebranding

Turning *Starter* into your store takes five steps. No code changes are needed for the name.

1. **Name, domain and defaults** in `.env`: `APP_NAME`, `SAAS_NAME_EN`, `SAAS_NAME_AR`,
   `SAAS_DOMAIN`, `SAAS_SUPPORT_EMAIL`, `MAIL_FROM_ADDRESS`, `SAAS_DEFAULT_LOCALE`,
   `SAAS_BUSINESS_TIMEZONE`, `SAAS_CURRENCY`, `SAAS_COLOR_PRIMARY`, `SAAS_COLOR_ACCENT`,
   `SAAS_ADMIN_TWO_FACTOR`. Every translation names the store with `:brand`.
2. **In the admin area:** Branding (names, logos, favicon, cookie notice), Styling (colours and
   fonts), Homepage (sections and hero), Footer, Pages (legal pages and the site menu), Settings
   (contact details, search wording), Store → Settings, and Integrations.
3. **Pictures** in `public/`: `images/logo-mark.svg`, `images/logo-loader.svg`, `icons/*`,
   `favicon.ico`, `images/share/share.png` (link previews), `images/headings/*.svg`,
   `images/features/*.svg`, `hero/web/*` (or upload new ones in *Homepage > Hero*) and
   `site.webmanifest`.
4. **Copy:** the placeholder marketing text in `lang/en/public.php` and `lang/ar/public.php`, the
   placeholder legal pages in `lang/*/legal.php`, and the starter FAQs, categories and plans in
   `database/seeders/ProductionSeeder.php`. Run `php artisan catalog:export` after editing
   `lang/*/app.php`, `errors.php`, `notifications.php` or `extension.php`.
5. **Chrome extension** (if you keep it): its name in `extension/public/_locales/*/messages.json`,
   its icons in `extension/public/icons/`, and the version in `extension/vite.config.ts`.

---

## Architecture

```mermaid
flowchart LR
    subgraph Clients
        S["Shop and checkout<br/>Blade + Alpine"]
        A["Admin<br/>Blade + Alpine"]
        V["Member app<br/>Vue 3 SPA"]
        X["Chrome extension"]
        B["WhatsApp and<br/>Telegram"]
    end

    subgraph Laravel
        R["Web routes<br/>session auth"]
        API["/api/v1<br/>Sanctum"]
        WH["Webhooks<br/>payments, chats, mail"]
        ST["Store<br/>cart, checkout, orders,<br/>stock, delivery"]
        SV["Services<br/>billing, knowledge,<br/>community, AI"]
        Q["Queue and<br/>scheduler"]
    end

    DB[("MariaDB")]
    EXT[("Paymob, Tuwaiq Pay, Tabby, Tamara,<br/>YCloud, Resend, Gemini, S3 or R2")]

    S --> R
    A --> R
    V --> API
    X --> API
    B --> WH
    R --> ST
    R --> SV
    API --> ST
    API --> SV
    WH --> ST
    WH --> SV
    Q --> ST
    Q --> SV
    ST --> DB
    SV --> DB
    ST --> EXT
    SV --> EXT
```

**Conventions that hold everywhere:**

- **API** under `/api/v1` with Form Requests, explicit API Resources, and policies on every
  member-owned record. Failures use stable error codes with parameters
  (`App\Exceptions\ApiException`), translated on the client.
- **Money and stock** change inside transactions with row locks taken in a fixed order; payments
  are confirmed only from the provider's API; refunds sent to a provider are recorded first.
- **Every visible string** uses a stable key (`area.item.detail`). Layouts use logical Tailwind
  utilities (`ms-`, `pe-`, `start-`, `text-start`), so right to left works without extra CSS.
- **Integration keys** are entered in admin and encrypted; infrastructure secrets stay in `.env`.
- **The cache holds plain arrays only**, never models or collections.
- **No emoji or decorative symbols** in the website, admin or emails; icons are SVG components.

Read more in [docs/architecture.md](docs/architecture.md) and the decision records in
[docs/decisions.md](docs/decisions.md).

### The store's code

```text
app/Store/
  Store.php                       the store's settings and the ways to pay offered now
  AddressBook.php                 members' saved addresses
  Cart/CartService.php            carts, merging on sign-in, today's prices and problems
  Checkout/Totals.php             subtotal, coupon share per line, shipping, cash fee, VAT
  Checkout/OrderPlacement.php     cart to order: checked again, coupon and stock locked, payment started
  Catalog/ProductImport.php       products from a CSV file
  Coupons.php, Inventory.php      coupon rules; stock taken, given back and counted
  Shipping/ShippingRates.php      the methods and prices for an address
  Invoices/ZatcaQr.php            ZATCA's QR code on simplified tax invoices
  Orders/OrderManager.php         paid, ship, deliver, complete, cancel, lapse, refund, requests
  Orders/OrderPayments.php        card and transfer payments for orders
  Orders/InstalmentPayments.php   Tabby and Tamara: sessions, checks, capture, refunds
  Orders/OrderWhatsApp.php        order updates and the cash on delivery confirmation on WhatsApp
  Orders/DigitalDelivery.php      downloads, license keys, texts, delivery by staff
  Orders/OrderNotifier.php        customer messages and staff alerts
app/Billing/Payments/             Paymob, Tuwaiq Pay, Tabby and Tamara clients; payment sync
app/Support/Tracking.php          marketing tags and the shop's events
app/Http/Controllers/Store/       shop, cart, checkout, orders, downloads, addresses, wishlist, reviews
app/Http/Controllers/Admin/Store/ orders, catalog, import, stock, shipping, coupons, requests, sales
resources/views/store/            the shop's pages, invoice and emails
resources/views/admin/store/      the store's administration
lang/en/store.php, lang/ar/store.php
tests/Feature/Store/
```

### Project structure

```text
app/
  Billing/            plans, metering, payments (all providers), invoices, refunds
  Branding/           brand name, homepage, hero, styling, footer
  Http/               controllers (web, shop, admin, API v1, webhooks), requests, middleware
  Models/             Eloquent models
  Services/           AI, knowledge base, community, chats, Telegram, WhatsApp, analytics
  Settings/           settings registry and the encrypted secret store
  Store/              the store (see above)
database/
  migrations/         grouped by area
  seeders/            ProductionSeeder (always) and DemoSeeder (local and staging)
docs/                 store, architecture, decisions, development, deployment, operations, roadmap
extension/            Chrome extension (Manifest V3, TypeScript)
lang/en, lang/ar      every visible string, in both languages
resources/
  app/                Vue 3 member app and its tests
  views/              Blade views for the shop, public site, admin and emails
routes/               web, api, console (schedule)
tests/                PHPUnit feature and unit tests
```

### Scheduled tasks

| Command | When | What it does |
|---|---|---|
| `store:tick` | Every 10 minutes | Cancels unpaid orders past their time (stock back), completes delivered orders, sends cart reminders |
| `saas:check-payments` | Scheduled | Asks the providers about payments still waiting (a webhook can be missed), expires old ones |
| Others | See `routes/console.php` | Renewals, follow-ups, health checks, backups, knowledge sync, Telegram posts, daily report |

---

## Localization

- **English** is the source language; **Arabic** is complete and right to left. Any language can
  be switched off in *Admin > Languages & Translations*, as long as one stays on: a store can run
  in Arabic only.
- Strings live in `lang/en/*.php` and `lang/ar/*.php`. The Vue app and the extension use catalogs
  exported from them (`php artisan catalog:export`).
- Staff can edit translations in admin, save drafts and publish them; published edits layer over
  the files without changing them.
- Products, categories, brands, shipping methods and option values keep a text per language.
- `php artisan translations:check` fails when a key is missing in either language.
- Adding a language: see [docs/localization.md](docs/localization.md).

---

## Building on the starter

Follow the **Tasks** example for a member feature: model, policy, Form Request, controller,
resource, plan limit, Vue page, translations and tests. For the store, follow how saved addresses
were added: model and factory, policy, `App\Store\AddressBook`, a controller with a Form Request,
Blade pages, both languages, and a feature test.

| Part | Tasks example | Store example |
|---|---|---|
| Model and factory | `app/Models/Task.php` | `app/Models/CustomerAddress.php` |
| Policy | `app/Policies/TaskPolicy.php` | `app/Policies/CustomerAddressPolicy.php` |
| Logic | `app/Billing/FeatureCatalog.php` | `app/Store/AddressBook.php` |
| Controller | `app/Http/Controllers/Api/V1/TaskController.php` | `app/Http/Controllers/Store/AddressController.php` |
| Page | `resources/app/src/pages/TasksPage.vue` | `resources/views/store/addresses.blade.php` |
| Tests | `tests/Feature/Api/TaskApiTest.php` | `tests/Feature/Store/AddressBookTest.php` |

The full walkthrough is in [docs/adding-a-feature.md](docs/adding-a-feature.md).

---

## Testing

```bash
php artisan test                         # PHPUnit (SQLite in memory)
php artisan test tests/Feature/Store     # the store only
npm run typecheck && npm test            # Vue: vue-tsc and Vitest
npm run extension:typecheck && npm run extension:test
vendor/bin/pint --test                   # code style
php artisan translations:check           # both languages complete
php artisan catalog:export --check       # Vue and extension catalogs up to date
```

Current state: **833 PHPUnit tests**, **85 Vitest tests** for the member app and **10** for the
extension, all passing. CI runs the PHP suite on SQLite and on MariaDB.

The store's tests cover the whole order lifecycle: stock under concurrent orders, coupon limits,
VAT included and added (with decimals), shares of a coupon per line, cash on delivery, transfers,
lapsed orders paid late, license key pools running out, partial refunds and sold counts, Arabic
search, the price filter on variants, ZATCA's QR fields, Tabby and Tamara (session, capture,
decline, mismatch, signed notifications, refunds), WhatsApp updates and confirmations through the
signed webhook, saved addresses, the CSV import, and the marketing tags' consent. Every provider
is faked; no test calls a real API.

---

## Deployment

1. Provision PHP 8.3, MariaDB, a web server pointing at `public/`, and a process manager for the
   queue worker.
2. Set the production `.env` (`APP_ENV=production`, `APP_DEBUG=false`, `APP_URL` on HTTPS,
   `SANCTUM_STATEFUL_DOMAINS`, `SAAS_ADMIN_TWO_FACTOR=true`).
3. Install and build:
   ```bash
   composer install --no-dev --optimize-autoloader
   npm ci && npm run build
   php artisan migrate --force
   php artisan db:seed --class=ProductionSeeder --force
   php artisan optimize
   ```
4. Run the scheduler every minute (`php artisan schedule:run`) and a queue worker.
5. Register, confirm your email, then make yourself the owner:
   `php artisan saas:grant-role you@example.com owner`.
6. Follow [Setting up a store](#setting-up-a-store).

The full guide is in [docs/deployment.md](docs/deployment.md), and day-to-day running in
[docs/operations.md](docs/operations.md).

<details>
<summary><b>Useful Artisan commands</b></summary>

| Command | What it does |
|---|---|
| `store:tick` | Lapse unpaid orders, complete delivered ones, send cart reminders (scheduled) |
| `saas:check-payments` | Ask the providers about waiting payments (scheduled) |
| `saas:grant-role {email} {role}` | Give an existing account an administrative role (audited) |
| `saas:reset-two-factor {email}` | Remove two-factor from an account that lost its authenticator |
| `saas:remove-sample-data` | Remove the labelled demo data |
| `saas:knowledge-sync` | Bring the assistants' knowledge base up to date |
| `saas:ops-check` | Run the health checks and email new failures |
| `saas:backup-verify` | Restore the newest backup into a scratch database and compare |
| `saas:staff-daily-report` | Yesterday in numbers, for staff who receive it |
| `saas:indexnow-sitemap` | Tell search engines about every address in the sitemap |
| `saas:transfer-media` | Copy uploads to Cloudflare R2, or back to the server |

Run `php artisan list saas` and `php artisan list store` for every command.

</details>

---

## Roadmap

What is not built yet, with more ideas, is in [docs/roadmap.md](docs/roadmap.md): the checks to
run against the real payment and WhatsApp services before going live, then product feeds for
Google and Meta, back in stock alerts, guest cart reminders, automatic discounts, orders taken by
staff, a shipping company connection, gift cards, bundles, ZATCA phase 2, server-side conversion
events, and more.

---

## Documentation

| Guide | Covers |
|---|---|
| [docs/store.md](docs/store.md) | The store: setting it up, products, delivery, checkout, payments, orders, WhatsApp, tags, roles |
| [docs/roadmap.md](docs/roadmap.md) | Checks before going live, future work and ideas |
| [docs/paymob.md](docs/paymob.md) | Paymob: keys, integrations, Apple Pay, refunds |
| [docs/development.md](docs/development.md) | Local setup, demo data, checks before committing |
| [docs/architecture.md](docs/architecture.md) | Surfaces, backend layout, API conventions, auth, plans, roles |
| [docs/ai-and-plan-usage.md](docs/ai-and-plan-usage.md) | AI features, the knowledge base and plan allowances |
| [docs/localization.md](docs/localization.md) | Translation keys, language choice, catalogs |
| [docs/adding-a-feature.md](docs/adding-a-feature.md) | Building your own feature on the starter |
| [docs/deployment.md](docs/deployment.md) | First deploy and production settings |
| [docs/operations.md](docs/operations.md) | Scheduler, queue, backups, alerts, updates |
| [docs/decisions.md](docs/decisions.md) | Architecture decision records |

---

## Troubleshooting

<details>
<summary><b>"Unable to locate file in Vite manifest"</b></summary>

Run `npm run build` (or `npm run dev` while developing).
</details>

<details>
<summary><b>I am locked out of the admin area</b></summary>

If two-factor is required and you lost your authenticator and recovery codes, run
`php artisan saas:reset-two-factor you@example.com`. If you have no admin role yet, run
`php artisan saas:grant-role you@example.com owner`.
</details>

<details>
<summary><b>Emails, notifications or WhatsApp messages are not sent</b></summary>

A queue worker must be running (`php artisan queue:work`), and the keys must be set in
*Admin > Integrations*. For WhatsApp, the channel must be on in Chats → Channels with its number
and template, and the templates approved in YCloud; a refused message is noted in the order's
history. *Admin > Site health* shows what is missing.
</details>

<details>
<summary><b>A way to pay does not show at checkout</b></summary>

It must be switched on in Store → Settings → Payments and set up: Paymob or Tuwaiq Pay switched
on in Integrations; Tabby with its key and merchant code and switched on; Tamara with both tokens
and switched on; a bank account listed for transfers; cash on delivery allowed on the chosen
shipping method and under its limit. Tabby takes SAR and AED, Tamara the Gulf currencies.
</details>

<details>
<summary><b>Unpaid orders are not cancelled, or payments stay waiting</b></summary>

The scheduler must run every minute (`php artisan schedule:run` from cron, or
`php artisan schedule:work` while developing): it runs `store:tick` and `saas:check-payments`.
</details>

<details>
<summary><b>Running a second Laravel app on the same machine</b></summary>

Browsers share cookies across ports on `localhost`. Serve this app on another port and open it as
`http://127.0.0.1:PORT`, or give it its own `SESSION_COOKIE` name in `.env`.
</details>

---

<div align="center">

**Private. Not open source.** All rights reserved.

</div>
