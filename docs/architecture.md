# Architecture

Decisions behind the choices below: [decisions.md](decisions.md). Local commands:
[development.md](development.md).

## Surfaces

| Surface | Stack | Path | Auth |
|---|---|---|---|
| Public site | Blade + Alpine + Tailwind 3 | `/` | none |
| Sign-in and account | Breeze Blade | `/login`, `/register`, `/account` | session |
| Member app | Vue 3 + TypeScript + vue-i18n + Pinia | `/app/*` | session cookie via Sanctum |
| Community | Blade | `/community` | optional session |
| Blog | Blade | `/blog` | none |
| Administration | Blade + Alpine | `/admin` | session + `admin.access` + two-factor |
| API | Laravel, versioned | `/api/v1` | Sanctum: cookie (browser) or token (extension) |
| Chrome extension | Manifest V3, TypeScript, no framework | `extension/` | paired extension token |
| Telegram and WhatsApp bots | webhooks | `/webhooks/*` | signed webhooks, linked accounts |

Alpine and Vue never share a page: the Vue shell (`resources/views/app-shell.blade.php`) loads only
`resources/app/src/main.ts`.

## Backend layout

```
app/
  Billing/              plans, entitlements, FeatureCatalog, FeatureUsage, payments (Tuwaiq Pay, transfers), invoices
  Branding/             name, logo, colours (Styling), homepage, hero, footer, site menu
  Console/Commands/     saas:* commands (grant-role, remove-sample-data, seed-community-guides, ...)
  Enums/Permission.php  stable permission names (authorize by permission, never by role name)
  Exceptions/ApiException.php   expected API failures with stable codes
  Extension/            Chrome extension pairing
  Http/
    ApiErrorRenderer.php        JSON error envelope for /api/*
    Controllers/{Api/V1,Admin,Auth,Community}/
    Middleware/                 locale, feature switches, extension tokens, security headers
    Requests/                   Form Requests
    Resources/                  explicit API field selection
  Localization/         locale registry, translator (:brand), catalog export and checks
  Models/               Eloquent models (Task is the example feature)
  Notifications/        NotificationCatalog (every type and its channels), staff alerts
  Onboarding/           OnboardingSteps, OnboardingService, GettingStarted
  Operations/           health report, backups, cache clearing
  Policies/             ownership rules (TaskPolicy, ...)
  Services/             Ai, Analytics, Audit, Blog, Chats, Community, Knowledge, Studio, Telegram, WhatsApp, ...
  Settings/             SettingsRegistry (every non-secret setting), SecretStore (encrypted keys)
resources/app/src/      Vue member app (api/, components/, pages/, stores/, router/, i18n/)
extension/              Chrome extension (popup, background service worker, tests)
```

Controllers authorize, validate (Form Request), call a service and return a resource or view.
Services own the logic; policies own record access.

## API conventions

- Prefix `/api/v1`; breaking changes get a new version.
- Success: `{"data": ...}` from an API Resource that lists its fields explicitly.
- Failure (every `/api/*` error, via `ApiErrorRenderer`):

  ```json
  {"error": {"code": "plan_limit_reached", "message": "<request language>", "params": {"limit": 20},
             "fields": {"title": [{"code": "max", "params": ["200"], "message": "..."}]}}}
  ```

  Clients branch on `code` and show their own `errors.{code}` text; `message` is a localized
  convenience. Throw `App\Exceptions\ApiException('code', status, params)` for expected failures.
- Records others can edit concurrently carry a `revision`; writes send the revision they started
  from and get `409 stale_revision` if it moved on.
- Another account's record answers **404**, not 403 (`Response::denyAsNotFound()`), so IDs do not
  reveal what exists.
- Rate limit: the `api` limiter, 120 a minute per user or IP.

## Authentication

- **Browser:** Breeze Blade pages create the session; Sanctum's stateful API accepts that cookie
  for `/api/v1` from the first-party origin (`SANCTUM_STATEFUL_DOMAINS`). No tokens in browser
  storage. Optional Google and Apple sign-in (keys in Admin > Integrations).
- **Chrome extension:** device-code pairing (ADR-011). Its token works only on
  `/api/v1/extension/*`; every other route refuses it (`403 token_scope`), and browser sessions
  cannot use extension endpoints. Revocation: Connected devices, extension sign-out, or account
  deletion.
- Email must be verified for member data (`verified.api` gives `email_unverified`).

## Plans, features and usage limits

- `App\Billing\FeatureCatalog::FEATURES` lists every feature the code checks, with its group and
  meter: `count` (what the member keeps now, e.g. tasks), `monthly` (per plan month), `daily`, or
  none (on/off). `COUNTED` maps count meters to their model.
- Plans (Admin > Plans) give each feature an allowance (`null` is unlimited; a feature left out is
  not in the plan). `Entitlements` says what a member's plan allows; `FeatureUsage` counts, limits
  and records uses, and sells extra-use packs for metered features.
- Routes use the `feature:{code}` middleware; services call `FeatureUsage::canUse()` /
  `record()`, which throw `plan_limit_reached` or `feature_unavailable` with stable params.
- See [ai-and-plan-usage.md](ai-and-plan-usage.md) and [adding-a-feature.md](adding-a-feature.md).

## Roles and permissions

`spatie/laravel-permission`, seeded by `Database\Seeders\ProductionSeeder`. Roles: `owner`
(everything), `content_editor`, `support`, `billing`, `translator`. Code checks permissions
(`can:admin.access`, `App\Enums\Permission`), never role names. Staff can create more roles in
Admin > Roles. Grant a role from the command line with `php artisan saas:grant-role {email} {role}`
(audited).

## Audit log

`App\Services\Audit\AuditLogger::record($action, $target, $metadata)` writes `audit_logs` (actor,
action, target, result, IP). Metadata keys that look like secrets are dropped.

## Administration

Every `/admin` page requires sign-in, a verified email, the `admin.access` permission and, when
`SAAS_ADMIN_TWO_FACTOR` or Settings > Security asks for it, two-factor sign-in (ADR-012). Locked out? `php artisan saas:reset-two-factor {email}`.

Main areas: overview, members and roles, plans and features, payments and subscriptions, promo
codes and partners, blog (posts, ideas, covers), Studio (social posts), community moderation,
FAQs, pages and the site menu, homepage and hero, branding and styling, translations, support
inbox, chats (Telegram, WhatsApp, knowledge base), visits and live visitors, notifications and
staff alerts, settings, integrations, site health and the audit log.

**Settings** (`App\Settings`): non-secret values declared in `SettingsRegistry` (type, default,
validation); stored only when different from the default; cached as arrays; every change audited.
Read with `app(SettingsService::class)->get('key')`.

**Integrations:** keys entered in the admin, stored encrypted and copied into configuration at
start-up by `SecretStore`; shown masked only (ADR-013).

## Branding and styling

- `config/saas.php` holds the defaults: name in each language, domain, support email, currency,
  colours, timezone and main language. Admin > Branding overrides the name, logos, favicon and the
  cookie notice; Admin > Branding > Styling the colours and fonts.
- `App\Branding\Styling` stores light, dark and font choices as plain JSON. The shared
  `resources/views/partials/head.blade.php` emits CSS variables; `tailwind.config.js` maps the
  brand, surface, primary and accent utilities to them. Use `text-on-primary` / `text-on-accent`
  on filled buttons.
- Local fonts in `public/fonts/` (Inter, Inter Tight, IBM Plex Sans Arabic, OFL licences
  included). Staff may choose Google Fonts families listed in `Styling::GOOGLE_FONTS`.
- Any translation can name the product with `:brand`; the translator fills it in on the server and
  `catalog:export` writes it into the Vue and extension catalogs.

## Homepage

`App\Branding\Homepage` stores section visibility and localized text overrides under `homepage` in
the settings table: hero, stats, features, tools, pricing, banner, testimonials, community, FAQ and
the final call to action. The animated hero (`App\Branding\Hero`) has its own editor with three
scenes of neutral artwork in `public/hero/web/`.

## Notifications

`App\Notifications\NotificationCatalog::TYPES` lists every notification type with its icon, default
channels, group and, for staff alerts, the permission that sees them. Members choose channels per
type (in-app, email, Telegram, WhatsApp, the Chrome extension); security email always stays on.
Texts live in `lang/*/notifications.php`; email templates can be edited in Admin > Email templates.

## Localization

English is the source language; Arabic ships complete. Any language can be switched off, English
included, while one stays on; the main language then moves to one still on. See
[localization.md](localization.md).
