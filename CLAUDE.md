# Real Estate website — project instructions

A bilingual (English and Arabic) real estate website built on the Store Laravel Starter.
The product brief and feature list live in [docs/real-estate.md](docs/real-estate.md).

- Repository: `origin` = github.com/mansoour/saudi-real-estate-starter (push every update here).
  `upstream` = github.com/mansoour/store-laravel-starter (pull starter fixes from it;
  never push to it).
- Local database: `real_estate` (tests on MariaDB: `real_estate_testing`), user
  `real_estate`; the password is in the local `.env` only.

What is included and how to rebrand: [README.md](README.md). Architecture:
[docs/architecture.md](docs/architecture.md). Settled decisions:
[docs/decisions.md](docs/decisions.md). Local commands: [docs/development.md](docs/development.md).
Building on it: [docs/adding-a-feature.md](docs/adding-a-feature.md). There is no shop:
payments are only for requests and owner listings, by bank or e-wallet transfer (ADR-020)
or with Tabby or Tamara (ADR-021).

## Toolchain on this machine (adjust for yours)

- `php` on PATH is XAMPP PHP 8.0 — always use `C:\php\php.exe` (8.3) for Artisan,
  Composer (`C:\php\php.exe C:\ProgramData\ComposerSetup\bin\composer.phar`), and tests.
- Node 22 is not the global Node — prefix `C:\Users\manso\AppData\Roaming\nvm\v22.23.3`
  to PATH for npm/Vite/Vitest.
- XAMPP is used for MariaDB only. Serve with `php artisan serve --port=8040` (8010 is taken by ta7deeth); set
  `TMP`/`TEMP` to a writable folder if Symfony Process reports a temp-file error.

## Standing rules

- English is the source/default language; Arabic ships at launch. Every visible string
  uses a stable translation key (`area.item.detail`) — no literal display text in Blade,
  Vue, API responses, emails, or enums. Use logical Tailwind utilities (`ms-`, `me-`,
  `ps-`, `pe-`, `start-`, `end-`, `text-start`), never left/right.
- API: `/api/v1`, stable error codes + params (`App\Exceptions\ApiException`, rendered by
  `app/Http/ApiErrorRenderer.php`; see docs/architecture.md),
  explicit API resources, Form Requests, policies on every member-owned record.
- Name the product with `:brand` in translations, never a literal name; brand defaults live in
  `config/saas.php`. Fixtures and demo data are fictional and labelled as such.
- No emoji or decorative symbols in the website, app, admin, emails or translations (the
  Telegram and WhatsApp bots may keep theirs).
- Integration keys are entered in admin → Integrations, encrypted in the database
  (ADR-013, `App\Settings\SecretStore`); infrastructure secrets (`APP_KEY`, `DB_*`,
  `AWS_*`) stay in `.env`. Admin screens show keys masked only.
- Commit subjects start with `feat:`, `fix:`, or `chore:`. Stage explicit paths. Never
  commit `.claude/`, `.env`, build output, or dumps. No co-author trailers.
- Cache plain arrays only, never models/collections (Laravel 13 cache hardening).
- Cards with an icon, a title, a description and a button (website, app and admin): the icon sits
  beside the title on one row, never above it; the description and the button follow underneath.
  Example: the service cards in the home page's services section.

@AGENTS.md
