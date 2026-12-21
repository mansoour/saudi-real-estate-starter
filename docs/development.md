# Local development

Requirements: PHP 8.3 (with `intl`, `gd`, `zip`, `bcmath`, `sodium`, `pdo_mysql`, `pdo_sqlite`),
Composer 2, Node 22 (see `.nvmrc`) and MariaDB 10.4+ (or MySQL 8). Tests use SQLite in memory.

## First-time setup

```bash
# 1. Database (choose your own local password)
mysql -u root -e "
  CREATE DATABASE IF NOT EXISTS real_estate CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci;
  CREATE DATABASE IF NOT EXISTS real_estate_testing CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci;
  CREATE USER IF NOT EXISTS 'real_estate'@'localhost' IDENTIFIED BY 'change-me';
  GRANT ALL PRIVILEGES ON real_estate.* TO 'real_estate'@'localhost';
  GRANT ALL PRIVILEGES ON real_estate_testing.* TO 'real_estate'@'localhost';
  FLUSH PRIVILEGES;"

# 2. Dependencies and environment
composer install
cp .env.example .env          # then set DB_PASSWORD and the SAAS_* values
php artisan key:generate
php artisan migrate --seed    # roles, features, settings, FAQs, categories + demo data (not in production)
npm ci

# 3. Run
PHP_CLI_SERVER_WORKERS=4 php artisan serve --port=8040   # http://localhost:8040
npm run dev                     # second terminal: Vite dev server
php artisan queue:work          # third terminal: queued mail, AI indexing, Telegram
```

Several server workers matter: the Vue app loads page chunks in parallel, and a single-worker dev
server can stall them.

### Seed data

`php artisan migrate --seed` runs `DatabaseSeeder`:

- `ProductionSeeder` (always, and safe to run again): languages, roles and permissions, features,
  the features and their allowances, blog categories, starter FAQs and staff alert defaults.
- `DemoSeeder` (local and staging only, never in production): fictional accounts on
  `demo.example.test` with the password `password`:
  - `admin@demo.example.test`: owner
  - `member@demo.example.test`: a member, with tasks
  - `customer@demo.example.test`: another member
  plus sample blog posts, testimonials, a small shop and an announcement, all labelled as
  sample data. Remove them with `php artisan saas:remove-sample-data`.

For a production database run `php artisan db:seed --class=ProductionSeeder` only, then give
yourself the owner role after registering: `php artisan saas:grant-role you@example.com owner`.

Two-factor sign-in for administration is off locally (`SAAS_ADMIN_TWO_FACTOR=false`). With it on,
opening `/admin` asks you to set up an authenticator app. If you lose the device and recovery codes: `php artisan saas:reset-two-factor you@example.com`.

Mail uses `MAIL_MAILER=log` locally (see `storage/logs/laravel.log`). Verification and
password-reset emails are queued: keep `queue:work` running or set `QUEUE_CONNECTION=sync` in your
local `.env`. `php artisan schedule:work` runs the scheduled tasks (heartbeat, health check,
backups, publishing).

## Before every commit

```bash
vendor/bin/pint --dirty
php artisan test                               # SQLite in memory
DB_CONNECTION=mariadb DB_DATABASE=real_estate_testing php artisan test   # MariaDB behaviour
php artisan translations:check                 # Arabic complete, placeholders and plurals match
php artisan catalog:export --check             # bundled client catalogs match lang/ files
npm run typecheck && npm test && npm run build
```

After changing any `lang/*/app.php`, `errors.php`, `validation.php` or `notifications.php`, run
`php artisan catalog:export` and commit the regenerated
`resources/app/src/i18n/catalogs/*.json`.

## URLs

| Path | What |
|---|---|
| `/` | Public site |
| `/login`, `/register`, ... | Sign-in pages |
| `/app/*` | Vue member app (`/app/start` works without an account) |
| `/account` | Account settings |
| `/blog` | Blog |
| `/admin` | Administration (needs `admin.access`) |
| `/api/v1/*` | JSON API |

## Windows notes

On machines where an older PHP or Node is first on PATH (for example XAMPP's PHP), call the right
binaries explicitly, or put them first for the terminal session:

```bash
export PATH="/c/php:/c/path/to/nvm/v22:$PATH"
alias composer='php /c/ProgramData/ComposerSetup/bin/composer.phar'
php -v && node -v   # expect 8.3.x and v22.x
```

XAMPP's MariaDB has `mysqldump` but not `mariadb-dump`: for local backups create a one-line
`mariadb-dump.cmd` containing `@"C:\xampp\mysql\bin\mysqldump.exe" %*` outside the repository and
set `DB_DUMP_BINARY_PATH` to its folder. If `artisan serve` or Composer fails with *"A temporary
file could not be opened"*, point `TMP` / `TEMP` at a writable folder.
