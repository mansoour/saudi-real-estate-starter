<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\Plan;
use App\Models\Subscription;
use Illuminate\Contracts\View\View;
use Illuminate\Http\Request;

/**
 * All plan subscriptions, staff-assigned or bought online, with filters: in effect now,
 * ending soon, ended or cancelled; by plan and by how they started.
 */
class SubscriptionController extends Controller
{
    public const STATES = ['current', 'ending', 'upcoming', 'ended', 'cancelled'];

    public function index(Request $request): View
    {
        $state = (string) $request->query('state', 'current');
        $planCode = (string) $request->query('plan', '');
        $source = (string) $request->query('source', '');
        $search = trim((string) $request->query('search', ''));
        $like = '%'.addcslashes($search, '%_\\').'%';

        $subscriptions = Subscription::query()
            ->with(['plan', 'user:id,name,email', 'payment:id,amount,currency,status'])
            ->when($state === 'current', fn ($q) => $q->current())
            ->when($state === 'ending', fn ($q) => $q->current()->whereNotNull('ends_at')->where('ends_at', '<=', now()->addDays(14)))
            ->when($state === 'upcoming', fn ($q) => $q->where('status', Subscription::ACTIVE)->where('starts_at', '>', now()))
            ->when($state === 'ended', fn ($q) => $q->where('status', Subscription::ACTIVE)->whereNotNull('ends_at')->where('ends_at', '<=', now()))
            ->when($state === 'cancelled', fn ($q) => $q->where('status', Subscription::CANCELLED))
            ->when($planCode !== '', fn ($q) => $q->whereHas('plan', fn ($p) => $p->where('code', $planCode)))
            ->when(in_array($source, ['manual', 'paymob', 'tuwaiqpay', 'transfer'], true), fn ($q) => $q->where('source', $source))
            ->when($search !== '', fn ($q) => $q->whereHas('user', fn ($u) => $u->where('name', 'like', $like)->orWhere('email', 'like', $like)))
            ->orderByRaw('ends_at IS NULL')
            ->orderBy($state === 'ended' || $state === 'cancelled' ? 'updated_at' : 'ends_at', $state === 'ended' || $state === 'cancelled' ? 'desc' : 'asc')
            ->paginate(50)
            ->withQueryString();

        return view('admin.subscriptions.index', [
            'subscriptions' => $subscriptions,
            'plans' => Plan::query()->orderBy('sort_order')->get(),
            'filters' => ['state' => in_array($state, self::STATES, true) ? $state : 'all', 'plan' => $planCode, 'source' => $source, 'search' => $search],
            'counts' => [
                'current' => Subscription::query()->current()->count(),
                'ending' => Subscription::query()->current()->whereNotNull('ends_at')->where('ends_at', '<=', now()->addDays(14))->count(),
                'auto_renew' => Subscription::query()->current()->where('auto_renew', true)->count(),
            ],
        ]);
    }
}
