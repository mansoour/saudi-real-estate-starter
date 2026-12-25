# Operations

How the app runs in production: background work, email, backups, restore checks, alerts and data
retention. Health at a glance: **/admin/health** (`settings.manage`).

## Processes the server must run

| What | How |
|---|---|
| Scheduler | cron: `* * * * * cd /path/to/app && php artisan schedule:run >> /dev/null 2>&1` |
| Queue worker | one supervised process (systemd or Supervisor): `php artisan queue:work --tries=3 --max-time=3600`; restart on deploy with `php artisan queue:restart`. Some jobs call the AI provider twice, so the queue's `retry_after` defaults to 420 seconds; keep it above the longest job. |
| Uptime monitor | an external check of `GET /up` (fails when PHP or the database is down) |

The scheduler writes a heartbeat every minute; `/admin/health` and the alert email report it as
failing after 5 minutes without one.

## Deploying updates

See [deployment.md](deployment.md) for a first deploy. For each update:

1. Build the front end (`npm ci && npm run build`) in a separate checkout or in CI, so the site
   stays up while it builds.
2. When the change has a migration, back up the database first: `php artisan backup:run --only-db`.
3. `php artisan down --retry=60`, update the code, swap in the new `public/build`,
   `php artisan migrate --force`, `php artisan optimize:clear && php artisan optimize`,
   `php artisan queue:restart`, `php artisan up`.

Never copy a local database over the live one. Pages, settings, blog posts and keys are
edited in the live administration; blog posts written locally can be moved with Admin > Blog >
Transfer.

## Rolling back

Prefer a fix forward. To go back to an earlier version: when no migration ran since, deploy that
commit's code; otherwise first undo the migrations with `php artisan migrate:rollback --step=N`
(read each `down()`), or restore the database backup taken before the deploy, then deploy the
older code.

## Email (Resend)

Production `.env`: `MAIL_MAILER=resend` and `MAIL_FROM_ADDRESS` on the verified sending domain, an
address people can answer (not `no-reply@`); the API key is entered at `/admin/integrations`.
Verification and password-reset emails go through the queue, so a worker must be running. Test from
Admin > Integrations > *Send test email*.

Every sent email is logged at `/admin/emails` (kept 180 days,
`saas.operations.email_log_retention_days`). For delivery events add a webhook in Resend pointing to
`https://<host>/webhooks/resend` with all `email.*` events and enter its signing secret in
Integrations. Replies to the support address can land in the support inbox (Admin > Integrations >
Email receiving).

## Payments (requests and owner listings)

Request forms that cost something (Admin > Request forms: a deposit or the full price) are paid by
bank or e-wallet transfer into the accounts in Admin > Payments > Payment accounts. The visitor
uploads the receipt on the request's payment page; staff who handle requests confirm it, refund it or
ask for another on the request, and Admin > Payments lists every payment with receipts to check
first. Members see theirs under Payments in /app. There is no online card payment (ADR-020).

Tabby and Tamara are offered on the same page once set up in Admin > Integrations (ADR-021): save the
keys, the merchant code (Tabby) or environment (Tamara) and the public key, switch it on, then press
*Register the webhook*. With test keys on the live site, use the testing link shown there, and delete
the test requests afterwards: they count in the payment totals. Going live: save the live keys and
public key, choose Live for Tamara, register the webhook again and pay one real request. The
scheduler checks open payments every five minutes in case a webhook is missed.

## Search engines (IndexNow)

New blog posts are sent to IndexNow (`App\Services\Seo\IndexNow`) from the live site only; the key
is served at `/indexnow-key.txt`. After a large change send the whole sitemap once with
`php artisan saas:indexnow-sitemap`. Submit `/sitemap.xml` in Bing Webmaster Tools and Google Search
Console.

## Backups (`spatie/laravel-backup`)

Daily at 01:00 UTC: a database dump plus `storage/app/private`, zipped and AES-256 encrypted with
the backup archive password (Integrations), copied to every disk in `BACKUP_DISKS`. Application code
is not backed up (it is in Git).

| Setting | Production |
|---|---|
| Backup archive password (Integrations) | required; keep a copy outside the server. Without it no backup can be opened. |
| `BACKUP_DISKS` | `backups` plus a remote disk (S3-compatible storage in another location) |
| `BACKUP_NAME` | the archive folder name |
| `OPS_ALERT_EMAIL` | where failures are emailed |

Retention (`backup:clean`, 00:30): all backups for 7 days, then one a day for 16 days, one a week
for 10 weeks and one a month for 1 month, so nothing is older than about four months.
`backup:monitor` (03:00) emails if the newest backup is older than a day.

## Restore check (weekly)

`php artisan saas:backup-verify` (Sundays 03:30) downloads the newest backup, decrypts it, imports
the dump into the empty scratch database `DB_RESTORE_DATABASE`, compares the table count with the
live database, then drops every table again so no second copy of member data stays around. The
result is shown on `/admin/health` and audited. It refuses to run against the live database.

### Restoring for real

1. `php artisan down`.
2. Copy the chosen archive from the backup disk and open it with the archive password
   (`7z x archive.zip` or any AES-capable unzip tool).
3. Import: `mariadb -u <user> -p <database> < db-dumps/mariadb-<database>.sql`.
4. Restore files from the archive's `private/` folder into `storage/app/private`.
5. `php artisan migrate --force` (if the code is newer than the backup), `php artisan optimize:clear`,
   `php artisan queue:restart`, `php artisan up`.

## Alerts

`saas:ops-check` runs every 10 minutes and emails `OPS_ALERT_EMAIL` when a check fails: scheduler
stopped, queue stuck for 15 minutes, newest backup older than 26 hours or missing, backups
unencrypted or on one disk (production), last restore check failed, mail not deliverable
(production), debug mode or a non-https URL in production. Each problem is emailed once per 6 hours,
sent directly (not queued). Staff can also receive these as staff alerts (Admin > Staff alerts).

## Data retention (daily, 02:00-02:40)

| What | Kept |
|---|---|
| Resolved contact messages | 180 days after resolving (`model:prune`) |
| Expired API tokens | 24 hours (`sanctum:prune-expired`) |
| Password reset tokens | until expired (`auth:clear-resets`) |
| Failed jobs | 30 days (`queue:prune-failed`) |
| Detailed visits | 12 months |
| Member data | until the account is deleted; then gone from backups within about four months |

## Security headers

Every response sends `X-Content-Type-Options: nosniff`, `X-Frame-Options: SAMEORIGIN`,
`Referrer-Policy: strict-origin-when-cross-origin`, a restrictive `Permissions-Policy`, and
`Strict-Transport-Security` on HTTPS. A Content Security Policy is left to each product.
