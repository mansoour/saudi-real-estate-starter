# Deployment

How to put the app on a server for the first time and every setting production needs. Day-to-day
running (scheduler, queue, backups, alerts, updates) is in [operations.md](operations.md).

## Server requirements

| What | Version / notes |
|---|---|
| PHP | 8.3 with `pdo_mysql`, `mbstring`, `intl`, `curl`, `openssl`, `fileinfo`, `gd`, `zip`, `bcmath`, `sodium` |
| Database | MariaDB 10.6+ (CI runs 11.4) or MySQL 8; `utf8mb4` / `utf8mb4_unicode_ci` |
| Web server | Nginx or Apache (or LiteSpeed) with the document root at `public/`, HTTPS only |
| Node | 22, only to build the front end (`npm run build`); not needed at run time |
| Processes | cron for the scheduler and one queue worker ([operations.md](operations.md)) |
| Outbound HTTPS | Resend, Gemini, Telegram, YCloud and your storage provider, for the integrations you use |

One application server is enough to start. To run several, put sessions, cache and queue on Redis
and switch the `media` disk to object storage.

## Production `.env`

Start from `.env.example`. Settings that must differ from the local defaults:

| Setting | Production value |
|---|---|
| `APP_ENV` / `APP_DEBUG` | `production` / `false` |
| `APP_URL` | the public `https://` address |
| `APP_KEY` | `php artisan key:generate` once and keep it (sessions and encrypted values depend on it) |
| `SAAS_*` | your product's name, domain, support email, main language, timezone and currency |
| `LEGAL_DRAFT` | `false` (the default); `true` shows a draft notice on the legal pages while they are reviewed |
| `DB_*` | the production database and a user limited to it |
| `DB_RESTORE_DATABASE` | an empty scratch database for the weekly restore check, same user |
| `LOG_LEVEL` | `warning` |
| `SESSION_SECURE_COOKIE` | `true` |
| `SANCTUM_STATEFUL_DOMAINS` | the site's host(s), e.g. `example.com,www.example.com`; with the local value, `/app` treats every member as a visitor |
| `MAIL_MAILER` / `MAIL_FROM_ADDRESS` | `resend` and an address on your verified domain |
| `OPS_ALERT_EMAIL` | where health alerts go |
| `BACKUP_NAME` / `BACKUP_DISKS` | the archive name and `backups` plus a remote disk |
| `MEDIA_DISK_DRIVER` | `local` on one server; `s3` with `AWS_*` (and `AWS_ENDPOINT` for non-AWS storage such as R2) |
| `CACHE_STORE` / `QUEUE_CONNECTION` / `SESSION_DRIVER` | `database` on one server; `redis` with several |

Integration keys (email, AI, payments, Telegram, WhatsApp, X, social sign-in, storage keys, the
backup archive password) are entered in Admin > Integrations after the first deploy and stored
encrypted with `APP_KEY` (ADR-013). Keep `APP_KEY` away from where database backups are stored.

## First deployment

1. **Code and assets**

   ```sh
   git clone <your repository> app && cd app
   composer install --no-dev --optimize-autoloader
   npm ci && npm run build
   cp .env.example .env   # fill in as above
   php artisan key:generate
   ```

2. **Database**

   ```sh
   php artisan migrate --force
   php artisan db:seed --class=ProductionSeeder --force
   ```

   `ProductionSeeder` adds the languages, roles and permissions, features, settings and
   starter content, and is safe to run again. Never run the demo seeder in production (it refuses).

3. **Storage and caches**

   ```sh
   php artisan storage:link
   php artisan optimize
   ```

   The web server user must be able to write `storage/` and `bootstrap/cache/`.

4. **First administrator**: register on the site, confirm the email, then
   `php artisan saas:grant-role you@example.com owner`. Set `SAAS_ADMIN_TWO_FACTOR=true` (or turn
   on Admin > Settings > Security > two-factor for administration) so staff must use an
   authenticator app; opening `/admin` then asks you to set it up.

5. **Integrations and branding**: in Admin > Integrations enter the email, AI and payment keys
   and the backup archive password; in Admin > Branding set the name, logos and colours; in
   Admin > Pages can replace any of the legal pages.

6. **Processes**: add the scheduler cron line and the queue worker ([operations.md](operations.md)).


## The office's payment accounts

Requests that cost something (a valuation's deposit, for example) are paid by bank or wallet
transfer into the office's accounts. Add Teezaar's Al Rajhi account and its e-wallets once:

```sh
php artisan db:seed --class=OfficeSeeder --force
```

It adds nothing while any payment account exists; change them later in Admin > Billing >
Payment accounts.

## Client preview with the showcase listings

For a preview the client looks at before launch, deploy as above with `APP_ENV=staging` (keep
`APP_DEBUG=false`), then add the showcase: fourteen fictional listings with photos in Riyadh,
Jeddah, Khobar and Dammam, three blog posts and three demo accounts.

```sh
php artisan db:seed --class=DemoSeeder --force
```

It refuses `APP_ENV=production`. Before going live, remove it (only what it added) and switch to
production:

```sh
php artisan saas:remove-sample-data --force
```

Also before going live:

- Admin > Settings > Contact: the real FAL licence number (the footer, About and every listing show it).
- Admin > Live cards: switch sample cards off, so only real activity shows.
- Admin > Home page > Opening: replace the three opening pictures with the office's own if wanted.
- Publish real reviews (Admin > Reviews); they replace the illustrative cards on the home page.

## The first blog articles

Eleven Arabic articles for readers in Saudi Arabia, each with a cover photo, ready to publish once:

```sh
php artisan db:seed --class=BlogPostsSeeder --force
```

An article whose address already exists is skipped, so running it again never duplicates or
overwrites an edited post. Edit or unpublish them later in Admin > Blog.
