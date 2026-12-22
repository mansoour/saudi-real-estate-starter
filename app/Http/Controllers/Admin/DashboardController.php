<?php

namespace App\Http\Controllers\Admin;

use App\Billing\Money;
use App\Enums\Permission;
use App\Http\Controllers\Controller;
use App\Localization\LocaleRegistry;
use App\Models\AuditLog;
use App\Models\EmailLog;
use App\Models\Post;
use App\Models\Property;
use App\Models\PropertyRequest;
use App\Models\SitePresence;
use App\Models\SupportConversation;
use App\Models\User;
use App\Operations\HealthReport;
use App\Services\Live\VisitCounter;
use Illuminate\Contracts\View\View;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;

/**
 * The administration overview: key figures, sign-ups over two weeks, what needs
 * attention, the latest members and payments, system health and recent audit
 * events. Each panel appears only for staff allowed to open the page behind it.
 */
class DashboardController extends Controller
{
    /** Days in the sign-up chart. */
    private const CHART_DAYS = 14;

    public function __invoke(Request $request, LocaleRegistry $locales, HealthReport $health, VisitCounter $visitCounter): View
    {
        $user = $request->user();
        $can = fn (Permission $permission) => $user->can($permission->value);
        $weekAgo = now()->subWeek();

        $members = User::query()->whereDoesntHave('roles');
        $visits = $visitCounter->summary();
        $figures = [
            'visits' => ['value' => $visits['total'], 'delta' => $visits['week'], 'icon' => 'globe'],
            'visits_today' => ['value' => $visits['today'], 'icon' => 'calendar-check'],
            'page_views' => ['value' => $visits['page_views'], 'icon' => 'mouse-pointer-click'],
            'members' => ['value' => (clone $members)->count(), 'delta' => (clone $members)->where('created_at', '>=', $weekAgo)->count(), 'icon' => 'users'],
            'verified' => ['value' => (clone $members)->whereNotNull('email_verified_at')->count(), 'icon' => 'mail-check'],
            'online' => ['value' => SitePresence::query()->online()->count(), 'icon' => 'radio'],
            'properties' => ['value' => Property::query()->listed()->count(), 'delta' => Property::query()->listed()->where('published_at', '>=', $weekAgo)->count(), 'icon' => 'building-2'],
            'requests' => ['value' => PropertyRequest::query()->open()->count(), 'delta' => PropertyRequest::query()->where('created_at', '>=', $weekAgo)->count(), 'icon' => 'inbox'],
            'blog_posts' => ['value' => Post::query()->published()->count(), 'icon' => 'newspaper'],
            'blog_views' => ['value' => (int) Post::query()->sum('views'), 'icon' => 'book-open-check'],
        ];

        $signups = User::query()->where('created_at', '>=', now()->subDays(self::CHART_DAYS - 1)->startOfDay())
            ->selectRaw('DATE(created_at) as day, count(*) as total')->groupBy('day')->pluck('total', 'day');
        $chart = collect(range(self::CHART_DAYS - 1, 0))->map(fn (int $daysAgo) => [
            'day' => $date = now()->subDays($daysAgo),
            'total' => (int) ($signups[$date->toDateString()] ?? 0),
        ])->all();

        // The office's day first: requests today, payments confirmed today and this month, and owners' listings waiting.
        $tz = config('saas.business_timezone');
        $currency = (string) config('saas.currency', 'SAR');
        $today = now($tz)->startOfDay()->utc();
        $month = now($tz)->startOfMonth()->utc();
        $paid = fn ($from) => (float) PropertyRequest::query()->whereNotNull('paid_at')->where('paid_at', '>=', $from)->sum('paid_amount');
        $waiting = fn () => PropertyRequest::query()->where('kind', 'listing')->whereHas('listedProperty', fn ($query) => $query->where('status', 'draft'))->count();
        $officeFigures = $can(Permission::RequestsManage) ? [
            'requests_today' => ['value' => PropertyRequest::query()->where('created_at', '>=', $today)->count(), 'icon' => 'inbox'],
            'payments_today' => ['value' => Money::amount($paid($today), $currency), 'icon' => 'trending-up'],
            'payments_month' => ['value' => Money::amount($paid($month), $currency), 'icon' => 'calendar-range'],
            'listings_waiting' => ['value' => $waiting(), 'icon' => 'house-plus'],
        ] : [];

        $attention = array_filter([
            'receipts' => $can(Permission::RequestsManage) ? ['count' => PropertyRequest::query()->where('payment_status', 'review')->count(), 'route' => route('admin.payments.index', ['status' => 'review']), 'icon' => 'file-search'] : null,
            'listings' => $can(Permission::PropertiesManage) ? ['count' => $waiting(), 'route' => route('admin.requests.index', ['kind' => 'listing']), 'icon' => 'house-plus'] : null,
            'support' => $can(Permission::SupportAccess) ? ['count' => SupportConversation::query()->where('status', 'open')->where('is_spam', false)->count(), 'route' => route('admin.support.index'), 'icon' => 'life-buoy'] : null,
            'emails' => $can(Permission::EmailsView) ? ['count' => EmailLog::query()->whereIn('status', EmailLog::PROBLEMS)->where('sent_at', '>=', now()->subDays(30))->count(), 'route' => route('admin.emails.index', ['status' => 'problems']), 'icon' => 'mail-warning'] : null,
            'translations' => $can(Permission::TranslationsEdit) ? ['count' => DB::table('missing_translations')->count(), 'route' => route('admin.translations.index'), 'icon' => 'languages'] : null,
            'health' => $can(Permission::HealthView) ? ['count' => count($health->failing()), 'route' => route('admin.health.index'), 'icon' => 'activity'] : null,
        ]);

        return view('admin.dashboard', [
            'officeFigures' => $officeFigures,
            'latestRequests' => $can(Permission::RequestsManage) ? PropertyRequest::query()->latest('id')->limit(6)->get() : collect(),
            'figures' => $can(Permission::UsersView) ? $figures : [],
            'chart' => $can(Permission::UsersView) ? $chart : [],
            'attention' => $attention,
            'latestMembers' => $can(Permission::UsersView) ? User::query()->with('memberProfile')->latest()->limit(6)->get() : collect(),
            'latestPayments' => $can(Permission::RequestsManage) ? PropertyRequest::query()->whereIn('payment_status', ['review', 'paid', 'refunded', 'partly_refunded'])->latest('updated_at')->limit(6)->get() : collect(),
            'audit' => $can(Permission::AuditView) ? AuditLog::query()->with('actor')->latest('id')->limit(8)->get() : collect(),
            'localeCount' => count($locales->active()),
        ]);
    }
}
