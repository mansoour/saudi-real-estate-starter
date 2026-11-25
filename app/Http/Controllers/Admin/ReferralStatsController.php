<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\User;
use App\Settings\SettingsService;
use Illuminate\Contracts\View\View;
use Illuminate\Http\Request;

/**
 * How members heard about the site: the answers to the optional sign-up question, as counts
 * and shares for a period, and the latest members who answered.
 */
class ReferralStatsController extends Controller
{
    public const PERIODS = ['30' => 30, '90' => 90, 'all' => null];

    public function index(Request $request, SettingsService $settings): View
    {
        $period = in_array($request->query('period'), array_keys(self::PERIODS), true) ? (string) $request->query('period') : 'all';
        $days = self::PERIODS[$period];
        $members = User::query()->when($days, fn ($q, int $d) => $q->where('created_at', '>=', now()->subDays($d)));

        $counts = (clone $members)->whereNotNull('referral_source')->selectRaw('referral_source, COUNT(*) as total')
            ->groupBy('referral_source')->orderByDesc('total')->pluck('total', 'referral_source')->map(fn ($n) => (int) $n)->all();
        $answered = array_sum($counts);

        return view('admin.referrals.index', [
            'period' => $period,
            'counts' => $counts,
            'answered' => $answered,
            'signups' => (clone $members)->count(),
            'asking' => (bool) $settings->get('security.referral_question'),
            'latest' => User::query()->whereNotNull('referral_source')->latest()->limit(20)->get(['id', 'name', 'email', 'referral_source', 'created_at']),
        ]);
    }
}
