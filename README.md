<div align="center">

<img src="screenshots/banner.png" alt="Store Laravel Starter: admin dashboard, landing page and community in English and Arabic" width="100%">

# Store Laravel Starter

**A production-grade, bilingual (English and Arabic) online store starter on Laravel 13.**<br>
Sell physical products with shipping and tracking, and digital products delivered by email the moment they are paid.<br>
Built on the Subscription Laravel SaaS Starter, so memberships, a community, a blog and chat bots come with it.

[![PHP 8.3](https://img.shields.io/badge/PHP-8.3-777BB4?logo=php&logoColor=white)](https://www.php.net/)
[![Laravel 13](https://img.shields.io/badge/Laravel-13-FF2D20?logo=laravel&logoColor=white)](https://laravel.com/)
[![Vue 3](https://img.shields.io/badge/Vue-3-4FC08D?logo=vuedotjs&logoColor=white)](https://vuejs.org/)
[![TypeScript](https://img.shields.io/badge/TypeScript-strict-3178C6?logo=typescript&logoColor=white)](https://www.typescriptlang.org/)
[![Tailwind CSS 3](https://img.shields.io/badge/Tailwind_CSS-3-06B6D4?logo=tailwindcss&logoColor=white)](https://tailwindcss.com/)
[![Tests](https://img.shields.io/badge/tests-739_PHPUnit_%2B_95_Vitest-4F46E5)](#testing)
[![Languages](https://img.shields.io/badge/languages-English_%7C_Arabic-0EA5E9)](#localization)

[Screenshots](#screenshots) ·
[The store](#the-store) ·
[Features](#whats-included) ·
[Quick start](#quick-start) ·
[Configuration](#configuration) ·
[Rebranding](#rebranding) ·
[Architecture](#architecture) ·
[Testing](#testing) ·
[Deployment](#deployment) ·
[Docs](#documentation)

</div>

---

## Why this starter

Most SaaS starters stop at sign-in and a pricing page. This one ships the parts a real subscription
product needs on day one, already wired together and tested:

- **Two full languages, not a translation layer bolted on.** English is the source language and
  Arabic ships complete, right to left, with every visible string behind a stable translation key.
- **Plans that mean something.** Features are metered per plan (counts, monthly and daily
  allowances), with free trials, extra-use packs, promo codes, partners and refunds.
- **An administration you would actually use.** Members, billing, content, community moderation,
  translations, styling, integrations, health checks, backups and an audit log.
- **One brand setting.** The product name lives in configuration and every translation uses
  `:brand`, so renaming is a settings change, not a search-and-replace.
- **A worked example to copy.** *Tasks* is a complete metered feature (model, policy, API, Vue page,
  plan limit, translations and tests) that shows the shape of every feature you add.

The product name in this repository is **Starter**. It is a placeholder: see [Rebranding](#rebranding).

---

## Screenshots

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

## The store

Everything an online store needs, in both languages, from the first product to the last refund.
The full guide is [docs/store.md](docs/store.md).

| Area | What you get |
|---|---|
| Catalog | Physical and digital products with names and descriptions per language, pictures, a "was" price, cost, SKU, VAT on or off, featured and scheduled products, categories with sub-categories, brands, and up to three options (size, colour…) whose combinations are variants with their own price, stock, weight and picture. |
| Shop | Search in every language, filters (category, brand, type, price, in stock, on sale), sorting, product pages with a gallery, options, stock left, reviews from customers who bought it, related products and structured data; a wishlist; the homepage shows categories and featured products. |
| Cart and checkout | Visitor and member carts that join on sign-in, coupons (percent, amount, free shipping, minimums, products or categories, dates, limits), guest checkout, an address only when something ships, shipping zones by country and city with flat, per-kilogram and free rates, VAT included or added, a minimum order. |
| Payment | Online (Paymob or Tuwaiq Pay: cards, mada, Apple Pay), instalments with Tabby or Tamara, bank transfer with a receipt staff confirm, cash on delivery with its own fee and limit; nothing to pay when a coupon covers it. |
| Digital delivery | Personal download links (limited in downloads and days), license keys from a pool (never given twice), an instant text such as an access link, or delivery by staff; all by email, on the order page and under Downloads. |
| Orders | Stock taken when ordered and given back when an unpaid order lapses or is cancelled; parcels with carriers and tracking links; delivered and completed; cancel and return requests; full and partial refunds with restocking (sent back through Paymob when it took the money); a history the customer sees; tax invoices and packing slips; order lookup for guests. |
| Admin | Orders (to prepare, waiting for payment, cash to collect…), requests, sales by day with best sellers, products, categories, brands, stock with every change and its reason, reviews, shipping, coupons and store settings; store figures on the dashboard; CSV exports; roles for a store manager and order fulfilment. |
| Emails and alerts | Order placed, paid, shipped, delivered, digital items ready, cancelled, refunded and messages, to members on their channels and to guests by email, editable under Email templates; staff alerts for new orders, items to deliver by hand, requests, low stock and reviews. |

## What's included

### Public website

| Area | What you get |
|---|---|
| Homepage | Animated hero with scenes and pictures you edit in admin, statistics, feature cards, plans, reviews, community highlights, FAQs and a closing call to action. Each section can be switched off and edited per language. |
| Pages | About, pricing (monthly or yearly), help centre built from FAQs, contact form, reviews, newsletter, Chrome extension page, and custom pages from admin. |
| Legal | Placeholder privacy policy, terms, cookie policy and refund policy, shown with a "draft" notice until you set `LEGAL_DRAFT=false`. |
| Blog | Categories, rich articles with a table of contents, styled tables, quotes and highlights, comments, AI-assisted article ideas and drafts, a cover-image studio, scheduled publishing. |
| SEO | Canonical URLs, `hreflang`, Open Graph and Twitter cards, structured data, sitemap, robots, IndexNow. |
| Engagement | Live activity cards (real sign-ups and new topics, optional samples), WhatsApp button, cookie notice, light and dark themes. |

### Accounts and security

- Registration and sign-in with email, plus optional Google and Apple sign-in.
- Email verification, password rules set in admin, lockout after failed attempts.
- Two-factor sign-in (authenticator app and recovery codes) for members and staff.
  **Required for administration when `SAAS_ADMIN_TWO_FACTOR=true`** (off by default so a fresh
  install opens straight away).
- Sessions and devices, data export (JSON) and account deletion.
- Security headers, rate limits, encrypted integration keys, and an audit log of staff actions.

### Plans, billing and growth

- **Free / Pro / Team** plans with monthly and yearly prices.
- **Free trials** set by staff: the free plan's trial length for new accounts (Settings > Trials,
  0 for none), and a trial per paid plan started from its card (days set on each plan; one per
  account or one per plan).
- **Follow-up emails** (Settings > Follow-ups) for an unconfirmed email, an unfinished start, a trial
  ending or ended, a paid plan ended and members away for long, each with suggested timings.
- **Metered features** with three meters: `count` (what exists now), `monthly` and `daily`.
- **Extra-use packs** spent after the monthly allowance, valid until the plan ends.
- **Payments** by card and Apple Pay through Tuwaiq Pay or Paymob (one in use, switched in Admin >
  Integrations; Paymob's card form can show inside the payment page, and refunds can be sent back
  through it: [docs/paymob.md](docs/paymob.md)), or by bank transfer and e-wallet with receipt upload and
  staff review. PDF invoices in both languages.
- **Promo codes**, a **partner (referral) programme** with commissions and payouts, refunds and
  cancellation requests, renewal reminders and abandoned-checkout reminders.

### Member app (Vue 3 single-page app)

- Dashboard with getting-started steps and plan usage.
- Guided onboarding that asks a few questions and suggests a plan.
- **Tasks**: the example metered feature.
- **AI assistant** (Gemini): explain, translate, write and review texts, and "Ask", answered from a
  knowledge base of the site's own content.
- Connected devices, notifications bell and language switch, all in both languages.

### Community

Forums with sections, labels, mentions, pictures, helpful votes and accepted answers; reports and
moderation; member profiles with comments. **Questions asked in the chats** (Telegram, WhatsApp and
the app's assistant) reach the forums through the knowledge base, once per question, with the answer
staff verified or one members rated helpful. Staff review them in *Admin > Knowledge > Forum*.

### Notifications and chat channels

- Notifications in the app, by email, on Telegram, on WhatsApp and in the Chrome extension, each
  member choosing per type. Staff alerts by permission, plus a daily report.
- **Telegram bots**: news posting to channels and groups on a schedule, and a member app inside
  the bot.
- **WhatsApp** through YCloud. One inbox and one knowledge base for every channel; pictures people
  send show in their chat, kept privately (on Cloudflare R2 when chosen).
- **Learn from a conversation**: AI turns the questions the team answered in a chat into general
  questions with the team's answers; staff edit and keep them as verified answers.

### Chrome extension (Manifest V3)

Linked to an account with a one-time code. Shows getting-started steps, notifications with desktop
alerts, and plan usage, in English or Arabic.

### Administration

<details>
<summary><b>Everything in the admin area</b> (click to expand)</summary>

| Section | Pages |
|---|---|
| Members | Members and roles, visits and live visitors, usage, campaign links |
| Billing | Plans and features, payments, payment accounts, promo codes, extra-use packs, partners, refunds, abandoned checkouts, AI costs |
| Content | Homepage and hero editor, pages and site menu, blog (ideas, drafts, cover studio, comments), Studio for social posts, reviews, FAQs |
| Knowledge | Questions (with "Sync and answer again"), sources, staff notes, a test chat with the assistant, settings, and chat questions on their way to the forums |
| Community | Forum sections, reports and moderation |
| Messages | Support inbox, chats (Telegram and WhatsApp), announcements, newsletter, email templates, staff alerts |
| Appearance | Branding (names, logos, favicon, cookie notice), styling (colours and fonts, light and dark), footer |
| Languages | Translation editor with drafts and publishing, missing-translation report, language management |
| System | Settings, integrations (encrypted keys), site health, backups, audit log, Chrome extension settings |

</details>

### Operations

Encrypted backups to S3-compatible storage with a weekly restore check, health checks with email
alerts, data retention jobs, media optimisation, and CI for PHP (SQLite and MariaDB), the Vue app and
the extension.

---

## Tech stack

| Layer | Technology |
|---|---|
| Backend | Laravel 13, PHP 8.3, Sanctum, spatie/laravel-permission, spatie/laravel-backup |
| Public site and admin | Blade, Alpine.js, Tailwind CSS 3 with logical (RTL-safe) utilities |
| Member app | Vue 3, TypeScript, Pinia, vue-i18n, Vite |
| Chrome extension | Manifest V3, TypeScript, Vite |
| Database | MariaDB 10.6+ or MySQL 8 (SQLite in memory for tests) |
| Integrations | Resend (email), Gemini (AI), Tuwaiq Pay or Paymob (cards), Telegram, YCloud (WhatsApp), S3 or Cloudflare R2 |
| Quality | PHPUnit 12, Vitest, vue-tsc, Laravel Pint, translation and catalog checks |

---

## Quick start

### Requirements

- PHP **8.3** with the extensions Laravel needs
- Composer **2**
- Node **22.12+**
- MariaDB **10.6+** or MySQL **8**

Optional: an S3-compatible bucket, and keys for Resend, Gemini, Tuwaiq Pay or Paymob, Telegram and YCloud.
Every one of them is entered later in *Admin > Integrations*.

### Install

```bash
git clone https://github.com/mansoour/subscription-laravel-saas-starter.git my-saas
cd my-saas

composer install
cp .env.example .env              # set DB_* and the SAAS_* values
php artisan key:generate
php artisan migrate --seed        # roles, plans, settings, starter content, plus demo data locally

npm ci
npm run build
php artisan serve --port=8010
```

Open <http://localhost:8010>. In another terminal, run the queue worker so emails and notifications
go out:

```bash
php artisan queue:work
```

### Demo accounts

Created by the demo seeder on local and staging only. The password for all three is `password`.

| Email | Role | Use it to try |
|---|---|---|
| `admin@demo.example.test` | Owner | The whole administration |
| `member@demo.example.test` | Member, free plan | Tasks, onboarding, the assistant, usage limits |
| `customer@demo.example.test` | Member, Pro plan | A paid plan, invoices, extra-use packs |

Remove all demo data at any time with `php artisan saas:remove-sample-data`.

> [!IMPORTANT]
> **Two-factor for administration is off by default** so a fresh install opens straight away.
> Before going live set `SAAS_ADMIN_TWO_FACTOR=true` in `.env` (or turn it on in *Admin > Settings >
> Security*). Staff then set up an authenticator app on their next visit to `/admin`. Lost device?
> `php artisan saas:reset-two-factor you@example.com`.

---

## Configuration

Infrastructure settings live in `.env`. Everything else (integration keys, branding, plans,
content) is managed in the admin area and stored in the database, with keys encrypted.

| Variable | Default | What it does |
|---|---|---|
| `APP_NAME` | `Starter` | Laravel's application name |
| `APP_URL` | `http://localhost:8010` | The site's main address |
| `SAAS_NAME_EN` / `SAAS_NAME_AR` | `APP_NAME` | The product name in each language |
| `SAAS_DOMAIN` | host of `APP_URL` | Domain used in emails and links |
| `SAAS_SUPPORT_EMAIL` | `support@example.com` | Where support mail goes |
| `SAAS_DEFAULT_LOCALE` | `en` | Site language until staff choose one |
| `SAAS_BUSINESS_TIMEZONE` | `UTC` | Timezone for schedules, reports and daily allowances |
| `SAAS_CURRENCY` | `SAR` | Currency for plans and invoices |
| `SAAS_COLOR_PRIMARY` / `SAAS_COLOR_ACCENT` | `#4f46e5` / `#0ea5e9` | Default theme colours (Styling can change them) |
| `SAAS_ADMIN_TWO_FACTOR` | `false` | Require two-factor sign-in for administration |
| `LEGAL_DRAFT` | `true` | Show a "draft" notice on the legal pages |
| `LEGAL_UPDATED_ON` | | Date shown on the legal pages |
| `BACKUP_NAME` | `saas` | Name of the backup archives |
| `OPS_ALERT_EMAIL` | | Receives health-check alerts |
| `DB_*`, `MAIL_*`, `AWS_*` | | Database, mail and storage, as in any Laravel app |

See [`.env.example`](.env.example) for the full, commented list.

---

## Rebranding

Turning *Starter* into your product takes five steps. No code changes are needed for the name.

1. **Name, domain and defaults** in `.env`: `APP_NAME`, `SAAS_NAME_EN`, `SAAS_NAME_AR`,
   `SAAS_DOMAIN`, `SAAS_SUPPORT_EMAIL`, `MAIL_FROM_ADDRESS`, `SAAS_DEFAULT_LOCALE`,
   `SAAS_BUSINESS_TIMEZONE`, `SAAS_CURRENCY`, `SAAS_COLOR_PRIMARY`, `SAAS_COLOR_ACCENT`,
   `SAAS_ADMIN_TWO_FACTOR`. Every translation names the product with `:brand`.
2. **In the admin area:**
   - *Branding*: name per language, logos, favicon, cookie notice.
   - *Branding > Styling*: colours and fonts, light and dark.
   - *Homepage*: sections, texts, hero scenes and pictures.
   - *Branding > Footer*: social links and footer text.
   - *Pages*: legal pages and the site menu.
   - *Plans*: plans, prices and allowances.
   - *Settings*: contact details and search wording.
   - *Integrations*: email, AI, payment, bot and backup keys.
3. **Pictures** in `public/`: `images/logo-mark.svg`, `images/logo-loader.svg`, `icons/*`,
   `favicon.ico`, `images/share/share.png` (link previews), `images/headings/*.svg`,
   `images/features/*.svg`, `hero/web/*` (or upload new ones in *Homepage > Hero*) and
   `site.webmanifest`.
4. **Copy:** the placeholder marketing text in `lang/en/public.php` and `lang/ar/public.php`, the
   placeholder legal pages in `lang/*/legal.php`, and the starter FAQs, categories and plans in
   `database/seeders/ProductionSeeder.php`. Run `php artisan catalog:export` after editing
   `lang/*/app.php`, `errors.php`, `notifications.php` or `extension.php`.
5. **Chrome extension:** its name in `extension/public/_locales/*/messages.json`, its icons in
   `extension/public/icons/`, and the version in `extension/vite.config.ts`.

**Market-specific defaults** you may want to change: the currency (SAR), Tuwaiq Pay as the card
provider, the generic bank and e-wallet payout methods (`App\Models\Partner`), and the optional
business verification seal in the footer (off by default).

---

## Architecture

```mermaid
flowchart LR
    subgraph Clients
        W["Public website<br/>Blade + Alpine"]
        A["Admin<br/>Blade + Alpine"]
        V["Member app<br/>Vue 3 SPA"]
        X["Chrome extension<br/>Manifest V3"]
        T["Telegram and<br/>WhatsApp bots"]
    end

    subgraph Laravel
        R["Web routes<br/>session auth"]
        API["/api/v1<br/>Sanctum"]
        WH["Webhooks"]
        S["Services<br/>Billing, Knowledge,<br/>Community, AI"]
        Q["Queue and<br/>scheduler"]
    end

    DB[("MariaDB")]
    EXT[("Gemini, Tuwaiq Pay or Paymob,<br/>Resend, S3 or R2")]

    W --> R
    A --> R
    V --> API
    X --> API
    T --> WH
    R --> S
    API --> S
    WH --> S
    Q --> S
    S --> DB
    S --> EXT
```

**Conventions that hold everywhere:**

- **API** under `/api/v1` with Form Requests, explicit API Resources, and policies on every
  member-owned record. Failures use stable error codes with parameters
  (`App\Exceptions\ApiException`), translated on the client.
- **Plans and usage** go through `App\Billing\FeatureCatalog`, `Entitlements` and `FeatureUsage`.
  Routes guard a feature with the `feature:{code}` middleware.
- **Every visible string** uses a stable key (`area.item.detail`). Layouts use logical Tailwind
  utilities (`ms-`, `pe-`, `start-`, `text-start`), so right to left works without extra CSS.
- **Integration keys** are entered in admin and encrypted (`App\Settings\SecretStore`);
  infrastructure secrets stay in `.env`.
- **The cache holds plain arrays only**, never models or collections.

Read more in [docs/architecture.md](docs/architecture.md) and the decision records in
[docs/decisions.md](docs/decisions.md).

### Project structure

```text
app/
  Billing/            plans, metering, payments, invoices, refunds
  Branding/           brand name, homepage, hero, styling, footer
  Http/               controllers (web, admin, API v1), requests, middleware
  Models/             Eloquent models
  Services/           AI, knowledge base, community, chats, Telegram, WhatsApp, analytics
  Settings/           settings registry and the encrypted secret store
database/
  migrations/         squashed, grouped by area
  seeders/            ProductionSeeder (always) and DemoSeeder (local and staging)
extension/            Chrome extension (Manifest V3, TypeScript)
lang/en, lang/ar      every visible string, in both languages
resources/
  app/                Vue 3 member app (src) and its tests
  views/              Blade views for the public site, admin and emails
  css/, js/           Tailwind entry and page scripts
routes/               web, api, console (schedule)
screenshots/          the images in this README
tests/                PHPUnit feature and unit tests
docs/                 architecture, decisions, development, deployment, operations
```

---

## Localization

- **English** is the source language; **Arabic** is complete and right to left. Any language can be
  switched off in *Admin > Languages & Translations*, English included, as long as one stays on:
  a site can run in Arabic only.
- Strings live in `lang/en/*.php` and `lang/ar/*.php`. The Vue app and the extension use catalogs
  exported from them (`php artisan catalog:export`).
- Staff can edit translations in *Admin > Languages & Translations*, save drafts and publish them;
  published edits layer over the files without changing them.
- `php artisan translations:check` fails when a key is missing in either language.
- Adding a language: see [docs/localization.md](docs/localization.md).

---

## Building on the starter

Follow the **Tasks** example: model, policy, Form Request, controller, resource, plan limit, Vue page,
translations and tests.

| Part | Tasks example |
|---|---|
| Model and factory | `app/Models/Task.php`, `database/factories/TaskFactory.php` |
| Policy | `app/Policies/TaskPolicy.php` |
| API | `app/Http/Controllers/Api/V1/TaskController.php`, `app/Http/Resources/TaskResource.php` |
| Plan limit | `app/Billing/FeatureCatalog.php` and the seeded allowances |
| Vue page | `resources/app/src/pages/TasksPage.vue` |
| Tests | `tests/Feature/Api/TaskApiTest.php` |

The full walkthrough is in [docs/adding-a-feature.md](docs/adding-a-feature.md).

---

## Testing

```bash
php artisan test                         # PHPUnit (SQLite in memory)
npm run typecheck && npm test            # Vue: vue-tsc and Vitest
npm run extension:typecheck && npm run extension:test
vendor/bin/pint --test                   # code style
php artisan translations:check           # both languages complete
php artisan catalog:export --check       # Vue and extension catalogs up to date
```

Current state: **739 PHPUnit tests**, **85 Vitest tests** for the member app and **10** for the
extension, all passing. CI runs the PHP suite on SQLite and on MariaDB.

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
6. Enter your keys in *Admin > Integrations* and your brand in *Admin > Branding*.

The full guide is in [docs/deployment.md](docs/deployment.md), and day-to-day running in
[docs/operations.md](docs/operations.md).

<details>
<summary><b>Useful Artisan commands</b></summary>

| Command | What it does |
|---|---|
| `saas:grant-role {email} {role}` | Give an existing account an administrative role (audited) |
| `saas:reset-two-factor {email}` | Remove two-factor from an account that lost its authenticator |
| `saas:remove-sample-data` | Remove the labelled demo data |
| `saas:knowledge-sync` | Bring the assistants' knowledge base up to date |
| `saas:chat-questions` | Move chat questions to the forums (scheduled) |
| `saas:ops-check` | Run the health checks and email new failures |
| `saas:backup-verify` | Restore the newest backup into a scratch database and compare |
| `saas:staff-daily-report` | Yesterday in numbers, for staff who receive it |
| `saas:indexnow-sitemap` | Tell search engines about every address in the sitemap |
| `saas:transfer-media` | Copy uploads to Cloudflare R2, or back to the server |

Run `php artisan list saas` for every command.

</details>

---

## Documentation

| Guide | Covers |
|---|---|
| [docs/store.md](docs/store.md) | The store: setting it up, products, delivery, checkout, orders, roles |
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
<summary><b>Emails and notifications are not sent</b></summary>

A queue worker must be running (`php artisan queue:work`), and the mail keys must be set in
*Admin > Integrations*. *Admin > Site health* shows what is missing.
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
