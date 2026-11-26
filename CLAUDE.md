# Store Laravel Starter — project instructions

What is included and how to rebrand: [README.md](README.md). Architecture:
[docs/architecture.md](docs/architecture.md). Settled decisions:
[docs/decisions.md](docs/decisions.md). Local commands: [docs/development.md](docs/development.md).
Building on it: [docs/adding-a-feature.md](docs/adding-a-feature.md). The store:
[docs/store.md](docs/store.md).

## Toolchain on this machine (adjust for yours)

- `php` on PATH is XAMPP PHP 8.0 — always use `C:\php\php.exe` (8.3) for Artisan,
  Composer (`C:\php\php.exe C:\ProgramData\ComposerSetup\bin\composer.phar`), and tests.
- Node 22 is not the global Node — prefix `C:\Users\manso\AppData\Roaming\nvm\v22.23.3`
  to PATH for npm/Vite/Vitest.
- XAMPP is used for MariaDB only. Serve with `php artisan serve --port=8010`.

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

@AGENTS.md
