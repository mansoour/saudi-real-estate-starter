<div align="center">

# Teezaar · تيزار

**The Saudi real estate starter: a complete bilingual website and back office for real estate offices, developers and land plans in Saudi Arabia.**

**منصة عقارية سعودية متكاملة: موقع ثنائي اللغة ولوحة إدارة للمكاتب العقارية والمطورين والمخططات.**

[![Live demo](https://img.shields.io/badge/Live_demo-teezaar.mror.top-094F33?style=for-the-badge)](https://teezaar.mror.top)
[![Showcase PDF (English)](https://img.shields.io/badge/Showcase-English_PDF-CDAA71?style=for-the-badge)](github/showcase/Teezaar-Showcase-EN.pdf)
[![Showcase PDF (Arabic)](https://img.shields.io/badge/Showcase-Arabic_PDF-CDAA71?style=for-the-badge)](github/showcase/Teezaar-Showcase-AR.pdf)

![Laravel 13](https://img.shields.io/badge/Laravel-13-FF2D20?logo=laravel&logoColor=white)
![PHP 8.3](https://img.shields.io/badge/PHP-8.3-777BB4?logo=php&logoColor=white)
![Vue 3](https://img.shields.io/badge/Vue-3-4FC08D?logo=vuedotjs&logoColor=white)
![Tailwind CSS](https://img.shields.io/badge/Tailwind_CSS-3-06B6D4?logo=tailwindcss&logoColor=white)
![Arabic and English](https://img.shields.io/badge/Languages-Arabic_and_English-094F33)
![License: MIT](https://img.shields.io/badge/License-MIT-blue)

![Teezaar homepage and mobile property details](github/teezaar.jpg)

</div>

## What it is

Teezaar is a ready-to-launch platform for real estate offices, property marketers and developers
in Saudi Arabia. Visitors browse properties and projects, book viewings, ask for valuations and
send their own properties. The office runs everything from one admin: listings, projects and land
plans, client requests, payments and invoices, content, marketing and the team.

It is Arabic first (right to left) with a full English version, and it is built around how the
Saudi market works: REGA advertising licences and the office FAL licence, the new riyal sign, bank
and e-wallet transfers, WhatsApp on every page, Saudi cities and districts, and policies written
for the Personal Data Protection Law (PDPL).

- **Live demo:** [teezaar.mror.top](https://teezaar.mror.top) (Arabic and English, demo content)
- **Product showcase:** [English PDF](github/showcase/Teezaar-Showcase-EN.pdf) · [Arabic PDF](github/showcase/Teezaar-Showcase-AR.pdf)
- **Gallery:** [desktop and mobile screenshots](github/README.md)

## Features

![Teezaar: properties for sale and rent, projects and land plans in Saudi Arabia](github/teezaar-share.jpg)

### The website

| | |
|---|---|
| **Home page** | Search with Buy, Rent and All tabs and price ranges worked out from the real listings; live figures (years, deals, properties, FAL licence); services; featured projects; featured properties; cities; reviews. Every section is switched on or off and reworded from the admin. |
| **Properties** | `/for-sale`, `/for-rent` and `/properties` as cards or a Google map, with filters for type, city, district, price, bedrooms, area and amenities. Featured properties first. |
| **Property page** | Gallery, full details (use, condition, area, rooms, age, facing, street width, services, amenities), reference, FAL and advertising licences, map, similar properties, call and WhatsApp, and "Book a viewing" or "Register interest". |
| **Projects and land plans** | Compounds and land plans with an interactive plan drawn like printed Saudi plans: streets with their widths, parks, mosques, schools and pools, and every plot coloured available, reserved or sold. Tap a plot for its number, area and price, then ask on WhatsApp. A designed PDF of the plan is made automatically. |
| **Cities and districts** | `/cities`, `/cities/{city}` and `/cities/{city}/{district}` with photos, descriptions and listings. |
| **Client requests** | Book a viewing, register interest, request a property, list your property (with photos and a map pin), valuation, and forms of your own, with spam protection. |
| **Payments** | A deposit or fee per form, paid by bank or e-wallet transfer with a receipt the client uploads, or with Tabby or Tamara, then a PDF invoice by email to the client and the office. |
| **Member area (`/app`)** | Favourites, requests and payments, account settings, and sign-in with a 6-digit code by SMS, WhatsApp or email. |
| **Content** | Blog (11 Saudi real estate articles included), reviews, FAQs and help, about, contact, newsletter, and privacy, terms, cookies and refund policies for a licensed Saudi office. |
| **Search engines** | Clean addresses, page descriptions, structured data, a sitemap and IndexNow. |

### The admin

| | |
|---|---|
| **Daily tasks** | Requests by type and status with call, WhatsApp and email buttons, assignees, team notes and a full history; payments and invoices with receipts, waivers and refunds; properties; projects; contact messages; chats. |
| **Property settings** | Request forms (shown or hidden, sign-in, payment, your own questions), property types, cities and districts. |
| **Plan editor** | Paint a project plan on a grid: plots, streets of any width, commercial roads, parks, mosques, schools, shops, parking, playgrounds, clubhouses, pools, sports courts, health centres, gates and utilities. Insert, fill or delete whole rows and columns. |
| **Clients and marketing** | Members and team, campaigns and partners, member announcements, a Telegram bot, a design studio for social posts, live activity cards. |
| **Site content** | Home page sections, pages, blog, reviews, FAQs, alerts bar. |
| **Settings** | Branding (name, logos, colours), contact and FAL licence, security and two-step sign-in, integrations (keys stored encrypted), roles and permissions, translations, audit log, visits and statistics. |
| **Alerts** | Each new request reaches the team in the admin, by email, Telegram or WhatsApp. Daily reminders for advertising licences about to end and payments to check. |

## Screenshots

| Desktop | Mobile |
|---|---|
| ![Home page](github/screenshots/en/hero.jpg) | ![Home page on mobile](github/screenshots/en/m-home.jpg) |
| ![Interactive project plan](github/screenshots/en/project-plan.jpg) | ![Project plan on mobile](github/screenshots/en/m-plan.jpg) |
| ![Admin dashboard](github/screenshots/en/admin-dashboard.jpg) | ![Property on mobile](github/screenshots/en/m-property.jpg) |

Arabic interface:

| | |
|---|---|
| ![Arabic home page](github/screenshots/ar/hero.jpg) | ![Arabic project plan](github/screenshots/ar/project-plan.jpg) |
| ![Arabic plan editor](github/screenshots/ar/admin-plan-editor.jpg) | ![Arabic requests desk](github/screenshots/ar/admin-requests.jpg) |

More in the [gallery](github/README.md), and every page in the showcase PDFs.

## Tech stack

PHP 8.3 and Laravel 13 · MariaDB 10.6+ or MySQL 8 · Blade with Alpine.js and Tailwind CSS 3 for the
website and admin · Vue 3 with TypeScript for the member app · mPDF for invoices and plan PDFs ·
Google Maps · Resend for email · Telegram and WhatsApp · local or Cloudflare R2 storage · PHPUnit
and Vitest (740 automated tests).

## Getting started

Requirements: PHP 8.3, Composer 2, Node 22 and MariaDB 10.6+ (or MySQL 8).

```bash
git clone https://github.com/mansoour/saudi-real-estate-starter.git teezaar
cd teezaar

composer install
cp .env.example .env              # set DB_DATABASE, DB_USERNAME and DB_PASSWORD
php artisan key:generate
php artisan migrate --seed        # base data, plus demo data outside production

npm ci
npm run build
php artisan serve --port=8040     # http://localhost:8040
```

Demo sign-in on your own machine: `admin@demo.example.test` / `password`. Demo accounts are
created only outside production.

Then, in the admin:

1. **Settings → Contact:** your phone, WhatsApp, email and FAL licence.
2. **Branding:** your name in Arabic and English, logos and colours.
3. **Integrations:** Google Maps, email (Resend), reCAPTCHA, SMS or WhatsApp codes, Telegram.
4. **Properties, Projects and Pages:** your own content. `php artisan saas:remove-sample-data --force` removes the demo data.

Local commands and the checks to run before each commit: [docs/development.md](docs/development.md).
Going live (server, cron, queue, client preview): [docs/deployment.md](docs/deployment.md).

## Documentation

| Document | What it covers |
|---|---|
| [docs/real-estate.md](docs/real-estate.md) | The product brief: pages, features and decisions |
| [docs/architecture.md](docs/architecture.md) | How the code is organised |
| [docs/decisions.md](docs/decisions.md) | Why things are the way they are (ADRs) |
| [docs/development.md](docs/development.md) | Local setup, tests and checks |
| [docs/adding-a-feature.md](docs/adding-a-feature.md) | Building a new feature the project's way |
| [docs/ai-and-features.md](docs/ai-and-features.md) | AI features, the knowledge base and allowances |
| [docs/localization.md](docs/localization.md) | Languages and translations |
| [docs/deployment.md](docs/deployment.md) | Going live |
| [docs/operations.md](docs/operations.md) | Running the site: backups, alerts, scheduled jobs |

<div dir="rtl">

## نبذة بالعربية

تيزار منصة عقارية جاهزة للإطلاق للمكاتب العقارية والمسوّقين والمطورين في المملكة العربية السعودية:

- موقع عربي أولًا مع نسخة إنجليزية كاملة، مصمم للجوال.
- عقارات للبيع والإيجار بالخرائط ورخص الإعلان ورخصة فال.
- مشاريع ومخططات أراضٍ بمخطط تفاعلي يرسمه المكتب من لوحة الإدارة، وملف PDF مصمم لكل مخطط.
- طلبات المعاينة والتقييم وعرض العقارات وطلب العقار، مع الدفع بالتحويل البنكي والفواتير.
- لوحة إدارة كاملة بالأدوار والتنبيهات والإحصاءات وسجل التدقيق.

[العرض المباشر](https://teezaar.mror.top) · [ملف العرض PDF](github/showcase/Teezaar-Showcase-AR.pdf)

</div>

## Credits

Developed by **[Mansoour](https://mansoour.com)** · [me@mansoour.com](mailto:me@mansoour.com)

Please keep the copyright notice (in [LICENSE](LICENSE) and at the top of the main code files)
and the "Developed by Mansoour" credit in the site footer. Do not remove them.

## License

[MIT](LICENSE), copyright (c) 2026 Mansoour. Demo listings, people and reviews are fictional; the photos are for demonstration.
