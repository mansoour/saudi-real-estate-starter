<?php

namespace App\Http\Controllers\Admin;

use App\Billing\Entitlements;
use App\Billing\FeatureCatalog;
use App\Billing\FeatureUsage;
use App\Billing\UsageReport;
use App\Enums\Permission;
use App\Http\Controllers\Controller;
use App\Models\Feature;
use App\Models\Plan;
use App\Models\Subscription;
use App\Models\UsageCredit;
use App\Models\User;
use App\Notifications\MemberNotification;
use App\Notifications\StaffAlerts;
use App\Services\Audit\AuditLogger;
use Carbon\CarbonImmutable;
use Illuminate\Contracts\View\View;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;
use Spatie\Permission\Models\Role;

/**
 * Every account: plan, roles, sign-up date, and what they used of their plan (each limited
 * feature: used, limit, left, and every use by date). Staff with billing rights put members on
 * a plan and give them extra uses; staff who manage members send them a message; staff with
 * role rights give roles.
 */
class MemberController extends Controller
{
    /** How an account was made: the sign-up form, Google or Apple. */
    private const SIGNUP_METHODS = ['email', 'google', 'apple'];

    public function __construct(private readonly AuditLogger $audit) {}

    public function index(Request $request): View
    {
        $search = trim((string) $request->query('search', ''));
        $planCode = (string) $request->query('plan', '');
        $role = (string) $request->query('role', '');
        $newsletter = (string) $request->query('newsletter', '');
        $method = (string) $request->query('method', '');
        $default = Plan::default();

        $members = User::query()
            ->with(['roles:id,name', 'subscriptions' => fn ($q) => $q->current()->with('plan')])
            ->when($search !== '', fn ($q) => $q->where(fn ($w) => $w->where('name', 'like', '%'.addcslashes($search, '%_\\').'%')->orWhere('email', 'like', '%'.addcslashes($search, '%_\\').'%')))
            ->when($planCode !== '', function ($q) use ($planCode, $default) {
                // The default plan also covers everyone without a current subscription.
                $q->where(fn ($w) => $w->whereHas('subscriptions', fn ($s) => $s->current()->whereHas('plan', fn ($p) => $p->where('code', $planCode)))
                    ->when($default?->code === $planCode, fn ($none) => $none->orWhereDoesntHave('subscriptions', fn ($s) => $s->current())));
            })
            ->when($role === 'staff', fn ($q) => $q->whereHas('roles'))
            // Regular site members: no administrative role.
            ->when($role === 'members', fn ($q) => $q->whereDoesntHave('roles'))
            ->when(! in_array($role, ['', 'staff', 'members'], true), fn ($q) => $q->whereHas('roles', fn ($r) => $r->where('name', $role)))
            ->when($newsletter === 'yes', fn ($q) => $q->where('marketing_opt_in', true))
            ->when($newsletter === 'no', fn ($q) => $q->where('marketing_opt_in', false))
            ->when(in_array($method, self::SIGNUP_METHODS, true), fn ($q) => $q->where('signup_method', $method))
            ->orderByDesc('id')
            ->paginate(50)
            ->withQueryString();

        return view('admin.members.index', [
            'members' => $members,
            'plans' => Plan::query()->ordered()->get(),
            'roles' => Role::query()->orderBy('name')->pluck('name'),
            'defaultPlan' => $default,
            'filters' => ['search' => $search, 'plan' => $planCode, 'role' => $role, 'newsletter' => $newsletter, 'method' => $method],
            'methods' => self::SIGNUP_METHODS,
            // Accounts made with each way of signing up, e.g. ['email' => 12, 'google' => 4, 'apple' => 0].
            'methodCounts' => array_replace(array_fill_keys(self::SIGNUP_METHODS, 0), User::query()->toBase()->groupBy('signup_method')->selectRaw('signup_method, count(*) as total')->pluck('total', 'signup_method')->map(fn ($total) => (int) $total)->all()),
            'counts' => ['all' => User::query()->count(), 'staff' => User::query()->whereHas('roles')->count(), 'newsletter' => User::query()->where('marketing_opt_in', true)->count(), 'week' => User::query()->where('created_at', '>=', now()->subWeek())->count()],
        ]);
    }

    public function show(Request $request, User $member, Entitlements $entitlements, UsageReport $report): View
    {
        $names = Feature::query()->get()->mapWithKeys(fn (Feature $feature) => [$feature->code => $feature->localized('name')])->all();
        $feature = in_array($request->query('feature'), array_keys(FeatureCatalog::FEATURES), true) ? (string) $request->query('feature') : null;

        return view('admin.members.show', [
            'member' => $member->load(['roles:id,name', 'subscriptions.plan']),
            'plan' => $entitlements->planFor($member),
            'plans' => Plan::query()->ordered()->get(),
            'roles' => Role::query()->orderBy('name')->get(),
            // This period, feature by feature: used, limit (with extra uses) and when it starts again.
            'usage' => $report->rows($member),
            'featureNames' => $names,
            'usageFilter' => $feature,
            // Every use, newest first (kept as long as the feature counts it).
            'uses' => DB::table('feature_usages')->where('user_id', $member->id)->when($feature, fn ($q) => $q->where('feature_code', $feature))
                ->orderByDesc('id')->paginate(25, ['id', 'feature_code', 'subject_type', 'subject_id', 'created_at'], 'uses')->withQueryString(),
            'credits' => UsageCredit::query()->where('user_id', $member->id)->with('giver:id,name')->latest('granted_at')->limit(20)->get(),
        ]);
    }

    /**
     * Extra uses of a limited feature, given by staff: they count like a bought pack, until the
     * chosen day or, by default, as long as the member's paid plan (a month without one).
     */
    public function giveUses(Request $request, User $member, Entitlements $entitlements, FeatureUsage $usage): RedirectResponse
    {
        $limited = collect(app(UsageReport::class)->rows($member))->pluck('code')->all();
        $data = $request->validate([
            'feature_code' => ['required', Rule::in($limited)],
            'amount' => ['required', 'integer', 'min:1', 'max:1000'],
            'until' => ['nullable', 'date', 'after:today'],
            'note' => ['nullable', 'string', 'max:500'],
        ]);
        if (! $entitlements->allows($member, $data['feature_code'])) {
            throw ValidationException::withMessages(['feature_code' => __('admin.members.gift.not_in_plan')]);
        }

        $planEnd = UsageCredit::planEnd($member->id);
        $until = isset($data['until'])
            ? CarbonImmutable::parse($data['until'], config('saas.business_timezone'))->endOfDay()->utc()
            : ($planEnd === false ? now()->addMonthNoOverflow() : $planEnd);
        $credit = UsageCredit::query()->create([
            'user_id' => $member->id, 'feature_code' => $data['feature_code'], 'amount' => $data['amount'],
            'granted_by' => $request->user()->id, 'note' => $data['note'] ?? null, 'granted_at' => now(), 'expires_at' => $until,
        ]);
        $usage->forget($member);

        $locale = $member->preferredLocale();
        $member->notify(new MemberNotification('uses_gifted', [
            'amount' => $credit->amount,
            'feature' => (string) (Feature::query()->where('code', $credit->feature_code)->first()?->localized('name', $locale) ?? $credit->feature_code),
            'note' => $credit->note ?? '',
        ], route('usage.index')));
        $this->audit->record('members.uses_given', $member, ['feature' => $credit->feature_code, 'amount' => $credit->amount, 'until' => $until?->toIso8601String()]);

        return redirect()->route('admin.members.show', $member)->with('status', 'uses-given');
    }

    /**
     * A message from the team to this member: on the site and wherever they get notifications
     * (Telegram, WhatsApp), and by email when staff choose.
     */
    public function message(Request $request, User $member): RedirectResponse
    {
        $data = $request->validate([
            'subject' => ['required', 'string', 'max:150'],
            'message' => ['required', 'string', 'max:3000'],
            'send_email' => ['boolean'],
        ]);

        $member->notify(new MemberNotification('team_message', ['subject' => $data['subject'], 'message' => $data['message']], route('notifications.index'), allowEmail: $request->boolean('send_email')));
        $this->audit->record('members.messaged', $member, ['subject' => $data['subject'], 'email' => $request->boolean('send_email')]);

        return redirect()->route('admin.members.show', $member)->with('status', 'message-sent');
    }

    /**
     * Puts the member on a plan from a date (the current subscription ends then).
     */
    public function subscribe(Request $request, User $member): RedirectResponse
    {
        $data = $request->validate([
            'plan_id' => ['required', 'integer', Rule::exists('plans', 'id')],
            'starts_at' => ['nullable', 'date'],
            'ends_at' => ['nullable', 'date', 'after:starts_at'],
            'notes' => ['nullable', 'string', 'max:1000'],
        ]);
        // The form's dates are days in Riyadh: today means from now; "until" runs to the end of that day.
        $zone = config('saas.business_timezone');
        $startDay = isset($data['starts_at']) ? CarbonImmutable::parse($data['starts_at'], $zone)->startOfDay() : null;
        $starts = $startDay === null || $startDay->lte(now($zone)) ? now() : $startDay->utc();
        $ends = isset($data['ends_at']) ? CarbonImmutable::parse($data['ends_at'], $zone)->endOfDay()->utc() : null;

        Subscription::query()->current()->where('user_id', $member->id)->update(['ends_at' => $starts]);
        $subscription = Subscription::query()->create([
            'user_id' => $member->id, 'plan_id' => $data['plan_id'], 'status' => Subscription::ACTIVE, 'source' => 'manual',
            'starts_at' => $starts, 'ends_at' => $ends, 'notes' => $data['notes'] ?? null, 'created_by' => $request->user()->id,
        ]);
        $member->notify(new MemberNotification('plan_changed', ['plan' => $subscription->plan->localized('name', $member->preferredLocale())], route('pricing')));
        StaffAlerts::send('staff_new_subscription', ['name' => $member->name, 'plan' => (string) $subscription->plan->localized('name')], route('admin.members.show', $member), except: $request->user());
        $this->audit->record('members.subscribed', $member, ['plan' => $subscription->plan->code, 'starts_at' => $starts->toIso8601String(), 'ends_at' => $ends?->toIso8601String()]);

        return redirect()->route('admin.members.show', $member)->with('status', 'subscribed');
    }

    public function cancel(Request $request, User $member, Subscription $subscription): RedirectResponse
    {
        abort_unless($subscription->user_id === $member->id, 404);
        $subscription->update(['status' => Subscription::CANCELLED, 'ends_at' => $subscription->ends_at && $subscription->ends_at->isPast() ? $subscription->ends_at : now()]);
        $this->audit->record('members.subscription_cancelled', $member, ['plan' => $subscription->plan->code]);

        return redirect()->route('admin.members.show', $member)->with('status', 'cancelled');
    }

    /**
     * Ends a lockout from repeated wrong passwords before it runs out.
     */
    public function unlock(User $member): RedirectResponse
    {
        $member->forceFill(['failed_login_attempts' => 0, 'locked_until' => null])->save();
        $this->audit->record('members.unlocked', $member);

        return redirect()->route('admin.members.show', $member)->with('status', 'unlocked');
    }

    /**
     * Gives the member exactly the chosen roles. Nobody removes the owner role from
     * themselves (the last way back into administration).
     */
    public function roles(Request $request, User $member): RedirectResponse
    {
        abort_unless($request->user()->can(Permission::RolesManage->value), 403);
        $data = $request->validate(['roles' => ['array'], 'roles.*' => ['string', Rule::exists('roles', 'name')]]);
        $roles = array_values(array_unique($data['roles'] ?? []));

        if ($member->is($request->user()) && $member->hasRole('owner') && ! in_array('owner', $roles, true)) {
            return back()->with('status', 'own-owner');
        }

        // Only an owner can make someone an owner, or take the owner role away.
        $actorIsOwner = $request->user()->hasRole('owner');
        if (! $actorIsOwner && in_array('owner', $roles, true) !== $member->hasRole('owner')) {
            abort(403);
        }
        // Anyone else gives only roles whose permissions they hold themselves.
        if (! $actorIsOwner) {
            RoleController::assertGrantable($request->user(), Role::query()->whereIn('name', $roles)->with('permissions:id,name')->get()
                ->flatMap(fn (Role $role) => $role->permissions->pluck('name'))->unique()->values()->all());
        }

        $before = $member->getRoleNames()->all();
        $member->syncRoles($roles);
        $this->audit->record('members.roles_changed', $member, ['from' => $before, 'to' => $roles]);

        return redirect()->route('admin.members.show', $member)->with('status', 'roles-saved');
    }
}
