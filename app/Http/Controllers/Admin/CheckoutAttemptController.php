<?php

namespace App\Http\Controllers\Admin;

use App\Billing\Payments\Checkout;
use App\Http\Controllers\Controller;
use App\Models\AnalyticsPageView;
use App\Models\CheckoutAttempt;
use App\Models\Payment;
use App\Models\PaymentAccount;
use App\Settings\SettingsRegistry;
use App\Settings\SettingsService;
use Illuminate\Contracts\View\View;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;

/**
 * Admin → Billing → Abandoned checkouts: who reached checkout and left before paying (members and
 * visitors), how far each got and every change they made there, how the checkouts of the period
 * went from opening to paying, and the reminder emails' settings.
 */
class CheckoutAttemptController extends Controller
{
    /** Days the page can look back. */
    public const DAYS = [7, 30, 90];

    /** What the list can show: by how far they got, or how their payment ended. */
    public const OUTCOMES = ['checkout', 'signup', 'payment', 'payment_failed'];

    public function index(Request $request, Checkout $checkout, SettingsRegistry $registry, SettingsService $settings): View
    {
        $filters = $request->validate([
            'days' => ['nullable', 'integer', Rule::in(self::DAYS)],
            'who' => ['nullable', Rule::in(['members', 'visitors'])],
            'outcome' => ['nullable', Rule::in(self::OUTCOMES)],
            'search' => ['nullable', 'string', 'max:100'],
        ]);
        $days = (int) ($filters['days'] ?? 30);
        $since = now()->subDays($days);
        $period = CheckoutAttempt::query()->where('started_at', '>=', $since);
        $search = trim((string) ($filters['search'] ?? ''));

        $attempts = (clone $period)->abandoned()
            ->with(['user:id,name,email', 'plan', 'payment', 'visit', 'paymentAccount'])
            ->when(($filters['who'] ?? null) === 'members', fn (Builder $q) => $q->whereNotNull('user_id'))
            ->when(($filters['who'] ?? null) === 'visitors', fn (Builder $q) => $q->whereNull('user_id'))
            ->when($filters['outcome'] ?? null, fn (Builder $q, string $outcome) => $outcome === 'payment_failed'
                ? $q->whereHas('payment', fn (Builder $p) => $p->whereIn('status', [Payment::FAILED, Payment::EXPIRED, Payment::CANCELLED]))
                : $q->where('stage', $outcome)->when($outcome === 'payment', fn (Builder $p) => $p->whereDoesntHave('payment', fn (Builder $q) => $q->whereIn('status', [Payment::FAILED, Payment::EXPIRED, Payment::CANCELLED]))))
            ->when($search !== '', fn (Builder $q) => $q->whereHas('user', fn (Builder $u) => $u->where('name', 'like', '%'.addcslashes($search, '%_\\').'%')->orWhere('email', 'like', '%'.addcslashes($search, '%_\\').'%')))
            ->latest('last_seen_at')
            ->paginate(25)
            ->withQueryString();

        return view('admin.checkouts.index', [
            'attempts' => $attempts,
            'amounts' => $attempts->getCollection()->mapWithKeys(fn (CheckoutAttempt $attempt) => [$attempt->id => $attempt->plan && $attempt->period ? $checkout->amount($attempt->plan, $attempt->period) : null])->all(),
            'accounts' => PaymentAccount::query()->get()->keyBy('id'),
            'funnel' => $this->funnel($period, $since),
            'filters' => ['days' => $days, 'who' => $filters['who'] ?? null, 'outcome' => $filters['outcome'] ?? null, 'search' => $search],
            'definitions' => $registry->grouped()['checkouts'],
            'icons' => ['checkouts' => 'shopping-cart'],
            'values' => $settings->values(),
        ]);
    }

    /**
     * From opening checkout to paying, in the period: how many opened it, went on (signed up or in,
     * or a member), started a payment and paid; and the members who looked at the plans page but
     * never opened checkout (from Visits).
     *
     * @param  Builder<CheckoutAttempt>  $period
     * @return array<string, int>
     */
    private function funnel(Builder $period, \DateTimeInterface $since): array
    {
        $opened = (clone $period)->count();

        return [
            'pricing_only' => AnalyticsPageView::query()->join('analytics_sessions', 'analytics_sessions.id', '=', 'analytics_page_views.session_id')
                ->where('analytics_page_views.path', '/pricing')->where('analytics_page_views.viewed_at', '>=', $since)->whereNotNull('analytics_sessions.user_id')
                ->whereNotExists(fn ($q) => $q->from('checkout_attempts')->whereColumn('checkout_attempts.user_id', 'analytics_sessions.user_id')->where('checkout_attempts.started_at', '>=', $since))
                ->distinct()->count('analytics_sessions.user_id'),
            'opened' => $opened,
            'visitors' => (clone $period)->whereNull('user_id')->count(),
            'went_on' => (clone $period)->where(fn (Builder $q) => $q->whereNotNull('user_id')->orWhere('stage', '!=', 'checkout'))->count(),
            'payment' => (clone $period)->whereIn('stage', ['payment', 'paid'])->count(),
            'paid' => (clone $period)->whereNotNull('completed_at')->count(),
            'reminded' => (clone $period)->where('reminders_sent', '>', 0)->count(),
            'recovered' => (clone $period)->where('reminders_sent', '>', 0)->whereNotNull('completed_at')->count(),
        ];
    }
}
