# Teezaar (تيزار)

A bilingual (English and Arabic) real estate website for Saudi Arabia, built on Laravel 13 from
the Store Laravel Starter.

What the site will do, page by page, and every decision made so far are in
[docs/real-estate.md](docs/real-estate.md). That brief is the single source of truth for the
product.

## What is here today

The starter's foundation, with the parts a real estate site does not need taken out
(subscription plans, the community forum and the Chrome extension, see ADR-019 in
[docs/decisions.md](docs/decisions.md)):

- **Two languages:** English and Arabic, right to left, every visible string behind a translation key.
- **Accounts:** sign-up and sign-in (email, Google, Apple), profiles, two-factor sign-in for staff.
- **Administration:** members and roles, an audit log, settings, integrations, features, translations.
- **Content:** a blog, reviews, FAQs and help, custom pages, legal pages, SEO and a sitemap.
- **Messages:** a support inbox, email, notifications, Telegram and WhatsApp bots and a knowledge-base assistant.
- **Marketing:** a partner program (to become the marketer program), campaign links, a newsletter, tracking tags.
- **Payments and shop:** cards, mada and Apple Pay (Paymob or Tuwaiq Pay), Tabby and Tamara, bank
  transfer and cash on delivery, with the shop, cart and checkout kept for now.

## Tech stack

PHP 8.3, Laravel 13, MariaDB, Blade with Alpine.js and Tailwind CSS 3 for the website and the
administration, Vue 3 with TypeScript for the member app (`/app`), PHPUnit and Vitest.

## Getting started

Requirements: PHP 8.3, Composer 2, Node 22 and MariaDB 10.6+ (or MySQL 8).

```bash
git clone https://github.com/mansoour/real-estate.git
cd real-estate

composer install
cp .env.example .env              # set DB_PASSWORD
php artisan key:generate
php artisan migrate --seed        # base data, plus demo data outside production

npm ci
npm run build
php artisan serve --port=8040     # http://localhost:8040
```

Demo sign-in (local only): `admin@demo.example.test` / `password`.

More detail, including the commands to run before every commit, is in
[docs/development.md](docs/development.md).

## Documentation

| Document | What it covers |
|---|---|
| [docs/real-estate.md](docs/real-estate.md) | The product brief: pages, decisions, build plan |
| [docs/architecture.md](docs/architecture.md) | How the code is organised |
| [docs/decisions.md](docs/decisions.md) | Why things are the way they are (ADRs) |
| [docs/development.md](docs/development.md) | Local setup, tests and checks |
| [docs/adding-a-feature.md](docs/adding-a-feature.md) | Building a new feature the project's way |
| [docs/ai-and-features.md](docs/ai-and-features.md) | AI features, the knowledge base and allowances |
| [docs/localization.md](docs/localization.md) | Languages and translations |
| [docs/store.md](docs/store.md) | The shop |
| [docs/paymob.md](docs/paymob.md) | Paymob payments |
| [docs/deployment.md](docs/deployment.md) | Going live |
| [docs/operations.md](docs/operations.md) | Running the site |

## License

MIT.
