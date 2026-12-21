<?php

use App\Operations\HealthReport;
use App\Services\Blog\CoverStudio;
use App\Services\Studio\IdeaFinder;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Schedule;

/*
| Production runs `php artisan schedule:run` every minute from cron and a queue worker
| (docs/operations.md). Locally: `php artisan schedule:work` and `php artisan queue:work`.
| Times are UTC unless a timezone is given; staff-facing times use SAAS_BUSINESS_TIMEZONE.
*/

// Proof the scheduler is alive (checked by saas:ops-check and /admin/health).
Schedule::call(fn () => Cache::forever(HealthReport::HEARTBEAT_KEY, now()->timestamp))
    ->name('ops-heartbeat')
    ->everyMinute();

Schedule::command('saas:ops-check')->everyTenMinutes()->withoutOverlapping();

// Backups: clean old archives, back up, then check the result.
Schedule::command('backup:clean')->dailyAt('00:30')->onOneServer();
Schedule::command('backup:run')->dailyAt('01:00')->onOneServer()->withoutOverlapping();
Schedule::command('backup:monitor')->dailyAt('03:00');
Schedule::command('saas:backup-verify')->weeklyOn(0, '03:30')->onOneServer()->withoutOverlapping();

// Data retention and housekeeping.
Schedule::command('model:prune')->dailyAt('02:00');
// Advertising licences that ended or end soon (staff alert "Advertising licences").
Schedule::command('properties:check-ad-licences')->dailyAt('08:00')->timezone(config('saas.business_timezone'))->onOneServer();
Schedule::command('sanctum:prune-expired --hours=24')->dailyAt('02:10');
Schedule::command('auth:clear-resets')->dailyAt('02:20');
Schedule::command('queue:prune-failed --hours=720')->dailyAt('02:30');
// Cover studio uploads and covers are temporary.
Schedule::call(fn () => app(CoverStudio::class)->prune())->hourly()->name('cover-studio-prune')->withoutOverlapping();

// Telegram news that comes with time: blog posts going live, scheduled messages and posts (ADR-015).
Schedule::command('saas:telegram-tick')->everyFiveMinutes()->onOneServer()->withoutOverlapping();

// Reminders about checkouts left before paying, when switched on (Billing → Abandoned checkouts).
// Follow-up emails, as set in Admin → Settings → Follow-ups.
Schedule::command('saas:follow-ups')->hourlyAt(20)->onOneServer()->withoutOverlapping();
Schedule::command('saas:checkout-reminders')->everyFifteenMinutes()->onOneServer()->withoutOverlapping();
// Online payments (Tuwaiq Pay): re-check bills still waiting, in case a webhook was missed.
// The store: unpaid orders lapse (stock back), delivered ones complete, members hear of carts left behind.
Schedule::command('store:tick')->everyTenMinutes()->onOneServer()->withoutOverlapping();
Schedule::command('saas:check-payments')->everyFiveMinutes()->onOneServer()->withoutOverlapping();
// Plans ending soon: renewal reminders (or renewal bills with auto-renew).
Schedule::command('saas:send-renewal-reminders')->dailyAt('09:30')->timezone(config('saas.business_timezone'))->onOneServer()->withoutOverlapping();

// Yesterday in numbers, for staff who receive the daily report (Admin → Staff alerts).
Schedule::command('saas:staff-daily-report')->dailyAt('07:00')->timezone(config('saas.business_timezone'))->onOneServer()->withoutOverlapping();
// Failing system checks, to the staff chosen in Admin → Staff alerts.
Schedule::command('saas:send-health-alerts')->dailyAt('09:00')->timezone(config('saas.business_timezone'))->onOneServer()->withoutOverlapping();

// AI-drafted articles a few a day, at their own times, when switched on (Admin → Settings → Blog).
Schedule::command('saas:schedule-blog-posts')->hourlyAt(5)->onOneServer()->withoutOverlapping();
// Topics for blog articles from the site's activity (Admin → Blog → Article ideas).
Schedule::command('saas:blog-ideas')->dailyAt('04:40')->onOneServer()->withoutOverlapping();
// The chat assistants' knowledge base: anything a save did not re-index, and embeddings that failed (ADR-016).
Schedule::command('saas:knowledge-sync')->dailyAt('03:15')->onOneServer()->withoutOverlapping();

// Admin → Studio: new ideas for social media posts from the site's content.
Schedule::call(fn () => app(IdeaFinder::class)->find())->hourly()->name('studio-ideas')->withoutOverlapping()->onOneServer();
Schedule::command('saas:studio-publish')->everyMinute()->withoutOverlapping()->onOneServer();
