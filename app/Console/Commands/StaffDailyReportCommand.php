<?php

namespace App\Console\Commands;

use App\Models\AiCall;
use App\Models\AnalyticsSession;
use App\Models\CheckoutAttempt;
use App\Models\Payment;
use App\Models\User;
use App\Notifications\StaffAlerts;
use Illuminate\Console\Attributes\Description;
use Illuminate\Console\Attributes\Signature;
use Illuminate\Console\Command;

#[Signature('saas:staff-daily-report')]
#[Description('Yesterday in numbers (visits, members, checkouts, payments, AI cost) for staff who receive the daily report')]
class StaffDailyReportCommand extends Command
{
    /** Yesterday, Riyadh time: a handful of counts, each one query, sent as one staff alert. */
    public function handle(): int
    {
        $tz = config('saas.business_timezone');
        $day = now($tz)->subDay();
        $from = $day->copy()->startOfDay()->utc();
        $to = $day->copy()->endOfDay()->utc();

        $visits = AnalyticsSession::query()->where('day', $day->toDateString());
        $paid = Payment::query()->where('status', Payment::PAID)->whereBetween('paid_at', [$from, $to]);

        StaffAlerts::send('staff_daily_report', [
            'date' => $day->toDateString(),
            'visits' => (clone $visits)->count(),
            'visitors' => (clone $visits)->distinct()->count('visitor_id'),
            'views' => (int) (clone $visits)->sum('page_views'),
            'members' => User::query()->whereBetween('created_at', [$from, $to])->count(),
            'checkouts' => CheckoutAttempt::query()->whereBetween('started_at', [$from, $to])->count(),
            'paid' => CheckoutAttempt::query()->whereBetween('completed_at', [$from, $to])->count(),
            'payments' => (clone $paid)->count(),
            'amount' => number_format((float) (clone $paid)->sum('amount'), 2).' SAR',
            'ai_calls' => AiCall::query()->whereBetween('created_at', [$from, $to])->count(),
            'ai_cost' => number_format((float) AiCall::query()->whereBetween('created_at', [$from, $to])->sum('cost_usd'), 2),
        ], route('admin.dashboard'));

        return self::SUCCESS;
    }
}
