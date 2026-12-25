# Decisions

Architecture decision records: the *why* behind non-obvious choices. Newest first. Numbers
are stable because code comments refer to them (for example `ADR-013`).

## ADR-021: Tabby and Tamara for requests and owner listings, beside the transfer

Amends ADR-020: there is still no shop and no card gateway.

**Decision:** a request that waits for its payment can also be paid with Tabby or Tamara, once each is
set up and switched on in Admin > Integrations (`App\Billing\Instalments`). The provider's API is the
only source trusted: the return page, the webhook and `requests:check-instalments` all just ask for the
payment to be read back, and it counts as paid once captured. It then follows the same steps as a
transfer staff confirm (invoice, auto-publishing a listing), and a refund on the request goes back
through the provider.

- Each try is a new session and a row in `instalment_payments` (sessions live about 20 minutes). The
  payment that settled the request is copied onto `property_requests`, as for a transfer.
- One request is worked on at a time (a lock). A second payment, or one for a request that was paid,
  waived or deleted meanwhile, is released at the provider instead of captured.
- Test keys approve payments that move no money, so on the live site they are offered only in a
  browser that opened the testing link in Integrations. Such a payment gets a staff note, no invoice,
  and publishes nothing.

**Why:** the owner asked for both as ways to pay (2026-12-24). The clients come from the removed
shop's integration, in git history before `a89f019`.

## ADR-020: no shop; payments only for requests and owner listings, by transfer

**Decision:** the shop (catalog, cart, checkout, orders, shipping, coupons, digital downloads,
saved addresses and product favourites) and the online payment providers it used (Paymob,
Tuwaiq Pay, Tabby, Tamara, their webhooks and scheduled checks) are removed, with their tables
(`2026_12_22_210000_remove_the_shop`). A request form or an owner's listing can cost a deposit or
the full price (Admin > Request forms); it is paid by bank or e-wallet transfer into the accounts
in Admin > Payments > Payment accounts, with a receipt kept privately that staff confirm, refund
or send back on the request. The payment lives on the request itself (`property_requests`), not in
a separate payments table. ADR-018 describes the removed shop and is kept for history.

When staff confirm a payment, it gets an invoice (`App\Billing\RequestInvoices`): a number per year
(INV-2026-0001) on the request, a PDF in Arabic or English drawn with mPDF (back as a dependency for
this) at a signed address, and an email with its links to the member and to the office's contact
address. It is not a tax invoice: no VAT is charged on these fees.

**Why:** the office sells no products; it takes deposits and fees for its services. A transfer and a
receipt are how Saudi clients pay offices today, need no gateway contract, and keep every payment
next to the request it is for (decided with the owner on 2026-12-22).

## ADR-019: the real estate site drops plans, the community and the Chrome extension

**Decision:** subscription plans (pricing, checkout, subscriptions, trials, extra-use packs,
promo codes, renewals and refund requests), the community forum and the Chrome extension are
removed. Payments now cover shop orders only. Features stay switchable, each with one allowance
for every member, set in Admin > Features. Partners keep a share-link code instead of promo
codes; their commissions are recorded by staff. ADR-010, ADR-011 and ADR-014 describe removed
parts and are kept for history.

**Why:** a real estate website sells no memberships and has no forum or browser extension;
keeping that code would cost maintenance and confuse the administration (decided with the
owner on 2026-12-21, see [real-estate.md](real-estate.md)).

## ADR-018: shop orders reuse the starter's payments; an order keeps a copy of what was bought

Superseded by ADR-020 (the shop is removed); kept for history.

**Decision:** an order's payment is an ordinary `Payment` with `order_id`, through the same
providers, webhook, scheduled check and transfer review as plans had; `PaymentSync::activate()`
hands it to the store instead of starting a plan. Orders and their items copy names (in every
language), prices, discounts, tax and the shipping method when placed, so later catalog edits
never change an order or its invoice. Stock is taken when the order is placed (not when paid),
inside the same transaction and under row locks, and given back when an unpaid order lapses.

**Why:** one payment pipeline means one place to trust a provider's answer, and receipts,
refunds through Paymob and invoices numbering work for orders without a second integration.
Taking stock at placement is what stops two customers buying the last item; lapsing unpaid
orders after a few hours keeps that stock from being held forever. Guests may order (most shop
customers never make an account); their order link carries a random key, and their orders join
an account once its email is verified.

## ADR-017: each address shows one language; the browser's language is only offered

**Decision:** the address decides. A page's plain address shows the site's main language
(`SAAS_DEFAULT_LOCALE`, or Settings > Appearance) and `?lang=en` / `?lang=ar` shows the other,
for visitors and search engines alike. A visitor's choice (the language button) and a member's
saved language are remembered. A browser that prefers another language only sees a banner
offering it.

**Consequence:** what search engines list is what people see.

## ADR-016: one knowledge base answers every chat channel; general questions are free

**Decision:**
- **Knowledge base:** the site's own content (help questions, blog posts, staff notes, verified
  answers) is split into chunks with Gemini embeddings. Vectors are stored in the table and
  compared in PHP, so no vector database is needed for a few thousand chunks. Saving a source
  re-indexes it in the background; a nightly run catches the rest.
- **Live facts are never stored:** plans, prices and the member's own data are read for each
  question.
- **Two kinds of answer:** *general* (the product, its plans and how to use it) is free for
  everyone, with an hourly anti-spam cap; *personal* (anything using the member's own data)
  needs a linked account and the plan feature `chat_assistant`, counted per day across
  channels. Staff tune both in Admin > Knowledge.
- **Verified answers are reused** without an AI call; unanswered or poorly rated questions wait
  in a review queue.

**Chat channels:** Telegram and WhatsApp share `chat_contacts` and `chat_messages`, so one inbox,
one review queue and one log serve both. Each channel and each of its parts is switched on or off
in Admin > Chats > Channels. A staff reply pauses automatic answers in that chat for a while.

**WhatsApp:** through YCloud (key and webhook secret in Admin > Integrations; signed webhooks).
Only free replies are sent by default; template notifications stay behind a switch and an
approved template name. A number is linked by sending a one-time code from it.

**In the app:** "Ask" in the assistant calls `POST /api/v1/ai/ask`, the same answerer with the
member's account.

**Consequence:** answering depends on Gemini; without its key only staff auto-replies and commands
answer.

## ADR-015: Telegram bots are a channel of the app, managed in administration

**Decision:**
- Any number of bots, added in Admin > Telegram with their @BotFather token, encrypted like the
  other integration keys (ADR-013). Each bot has its own webhook with a secret address and
  Telegram's secret header. The Bot API is called with Laravel's HTTP client, no package.
- A channel or group appears when the bot is added to it and receives nothing until staff approve
  it. Each chat chooses its events (announcements, blog posts, promotions, Studio posts).
- Members link their account from the website through a one-time deep link; nothing secret is
  typed into Telegram. In the bot they see their account, plan, usage and tasks and change only
  safe settings; password, email, payments and deletion stay on the website.

**Consequence:** Telegram needs the queue worker and the scheduler running in production.

## ADR-014: community forums are server-rendered Blade pages

**Decision:** the forums are Blade pages under `/community` with the logic in
`App\Services\Community`, so they are readable without the app and found by search engines.
Forum notifications reach the app through the notifications API.

## ADR-013: integration keys are entered in administration, encrypted

Supersedes ADR-009.

**Decision:** integration keys (Resend, Gemini, YCloud, X, social sign-in, Google Maps, Tawked, storage
keys, the backup archive password) are saved under Admin > Integrations in `integration_secrets`,
encrypted with `APP_KEY`. `App\Settings\SecretStore` copies them into configuration at start-up,
so code keeps reading `config('services.resend.key')` and the like. Saved values are shown masked
only; changes ask for the password again and are audited without the value.

Infrastructure secrets the app needs before it can read the database stay in `.env`: `APP_KEY`,
`DB_*`, `AWS_*`.

**Trade-offs:** a database dump holds the keys, encrypted; never store the dump and `APP_KEY`
together. Rotating `APP_KEY` needs `APP_PREVIOUS_KEYS` or re-entering the keys.

## ADR-012: two-factor sign-in for administration is a setting

**Decision:** Settings > Security > *Require two-factor sign-in for administration*. Its default
comes from `SAAS_ADMIN_TWO_FACTOR` in `.env`: off in the starter so a fresh install opens without
an authenticator; set it to `true` (or switch the setting on) before going live.
Any account with two-factor on enters the code at sign-in, before a session exists. Members may
turn it on from their account settings.

## ADR-011: Chrome extension pairing uses a device code, not a login in the extension

**Decision:** a device-authorization flow. The extension starts a pairing and receives an id, an
8-character code (10 minutes) and a secret only it holds. The member types the code on the website
while signed in and confirms it is theirs. The extension polls with its secret and receives a
Sanctum token once (ability `extension`, 90-day expiry). Passwords are never typed into the
extension; nothing sensitive appears in a URL. The scoped token is refused everywhere except
`/api/v1/extension/*`.

## ADR-010: one repository for website, Chrome extension and mobile

**Decision:** one repository. The Laravel app is at the root; the Vue member app lives in
`resources/app/`, the extension in `extension/` (its own Vite configs and build output).

**Consequence:** API contracts, translation keys and schemas change in one commit across clients.
Store releases stay separate from web deploys.

## ADR-009: integration secrets live in `.env`

*Superseded by ADR-013.*

## ADR-008: Google Gemini as the first AI provider

**Decision:** Gemini is the initial provider, called through `App\Services\Ai\GeminiClient` and
metered by `MeteredAssistant`, with a fake for tests. The model is a non-secret admin setting.

## ADR-007: Resend for email

**Decision:** transactional email goes through Resend, queued. `MAIL_MAILER=log` locally.

## ADR-006: guest onboarding keeps only non-sensitive answers client-side

**Decision:** onboarding under `/app/start` works without an account. Before sign-in only the
answers (goal, role, team size, preferences) are held in session storage; they are imported into
the account after sign-up. Nothing identifying is written to browser storage before login.

## ADR-005: Breeze Blade pages handle web sign-in

**Decision:** login, registration, password reset and email verification are server-rendered
Blade pages. The session cookie authenticates the Vue app at `/app` through Sanctum's stateful API.
The Chrome extension uses its own pairing flow (ADR-011).

## ADR-004: one origin for public site, app, admin and API

**Decision:** `/` public pages, `/app` Vue member app, `/admin` administration, `/api/v1` JSON API,
all on one domain. Sanctum cookie authentication stays first-party and the browser app needs no
CORS.

## ADR-003: Tailwind CSS 3.4 with logical utilities

**Decision:** Tailwind 3.4 with the forms and typography plugins. Use logical utilities (`ms-*`,
`me-*`, `ps-*`, `pe-*`, `start-*`, `end-*`, `text-start`) so layouts flip for right-to-left.

## ADR-002: local toolchain

**Decision:** PHP 8.3 and Node 22 are required. On machines where an older PHP or Node is on
PATH, call the right binaries explicitly (see [development.md](development.md)). XAMPP or any
MariaDB 10.4+ works locally; production uses a maintained MariaDB LTS, and CI runs the suite
against MariaDB 11.4 so differences surface before deploy.

## ADR-001: PHPUnit 12

**Decision:** PHPUnit 13 requires PHP 8.4; the project targets PHP 8.3, so PHPUnit 12 is pinned.
