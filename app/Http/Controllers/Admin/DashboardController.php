<?php

namespace App\Http\Controllers\Admin;

use App\Enums\Permission;
use App\Http\Controllers\Controller;
use App\Localization\LocaleRegistry;
use App\Models\AuditLog;
use App\Models\EmailLog;
use App\Models\ForumPost;
use App\Models\ForumReport;
use App\Models\ForumThread;
use App\Models\Payment;
use App\Models\Post;
use App\Models\SitePresence;
use App\Models\Subscription;
use App\Models\SupportConversation;
use App\Models\Task;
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
            'subscribers' => ['value' => Subscription::query()->current()->paid()->whereHas('plan', fn ($q) => $q->where('is_free', false))->count(), 'icon' => 'badge-dollar-sign'],
            'members' => ['value' => (clone $members)->count(), 'delta' => (clone $members)->where('created_at', '>=', $weekAgo)->count(), 'icon' => 'users'],
            'verified' => ['value' => (clone $members)->whereNotNull('email_verified_at')->count(), 'icon' => 'mail-check'],
            'online' => ['value' => SitePresence::query()->online()->count(), 'icon' => 'radio'],
            'tasks' => ['value' => Task::query()->count(), 'delta' => Task::query()->where('created_at', '>=', $weekAgo)->count(), 'icon' => 'list-checks'],
            'tasks_done' => ['value' => Task::query()->whereNotNull('completed_at')->count(), 'icon' => 'circle-check'],
            'threads' => ['value' => ForumThread::query()->count(), 'delta' => ForumThread::query()->where('created_at', '>=', $weekAgo)->count(), 'icon' => 'messages-square'],
            'posts' => ['value' => ForumPost::query()->count(), 'delta' => ForumPost::query()->where('created_at', '>=', $weekAgo)->count(), 'icon' => 'message-circle'],
            'thread_views' => ['value' => (int) ForumThread::query()->sum('views_count'), 'icon' => 'eye'],
            'blog_posts' => ['value' => Post::query()->published()->count(), 'icon' => 'newspaper'],
            'blog_views' => ['value' => (int) Post::query()->sum('views'), 'icon' => 'book-open-check'],
        ];

        $signups = User::query()->where('created_at', '>=', now()->subDays(self::CHART_DAYS - 1)->startOfDay())
            ->selectRaw('DATE(created_at) as day, count(*) as total')->groupBy('day')->pluck('total', 'day');
        $chart = collect(range(self::CHART_DAYS - 1, 0))->map(fn (int $daysAgo) => [
            'day' => $date = now()->subDays($daysAgo),
            'total' => (int) ($signups[$date->toDateString()] ?? 0),
        ])->all();

        $attention = array_filter([
            'support' => $can(Permission::SupportAccess) ? ['count' => SupportConversation::query()->where('status', 'open')->where('is_spam', false)->count(), 'route' => route('admin.support.index'), 'icon' => 'life-buoy'] : null,
            'reports' => $can(Permission::ForumsModerate) ? ['count' => ForumReport::query()->whereNull('resolved_at')->distinct()->count('post_id'), 'route' => route('admin.forums.reports'), 'icon' => 'flag'] : null,
            'emails' => $can(Permission::EmailsView) ? ['count' => EmailLog::query()->whereIn('status', EmailLog::PROBLEMS)->where('sent_at', '>=', now()->subDays(30))->count(), 'route' => route('admin.emails.index', ['status' => 'problems']), 'icon' => 'mail-warning'] : null,
            'translations' => $can(Permission::TranslationsEdit) ? ['count' => DB::table('missing_translations')->count(), 'route' => route('admin.translations.index'), 'icon' => 'languages'] : null,
            'health' => $can(Permission::HealthView) ? ['count' => count($health->failing()), 'route' => route('admin.health.index'), 'icon' => 'activity'] : null,
        ]);

        return view('admin.dashboard', [
            'figures' => $can(Permission::UsersView) ? $figures : [],
            'chart' => $can(Permission::UsersView) ? $chart : [],
            'attention' => $attention,
            'latestMembers' => $can(Permission::UsersView) ? User::query()->with('memberProfile')->latest()->limit(6)->get() : collect(),
            'latestPayments' => $can(Permission::BillingView) ? Payment::query()->with(['user', 'plan'])->latest('id')->limit(6)->get() : collect(),
            'audit' => $can(Permission::AuditView) ? AuditLog::query()->with('actor')->latest('id')->limit(8)->get() : collect(),
            'localeCount' => count($locales->active()),
        ]);
    }
}
