<?php

namespace App\Http\Controllers;

use App\Billing\Entitlements;
use App\Billing\FeatureUsage;
use App\Billing\UsageReport;
use App\Models\Subscription;
use Illuminate\Contracts\View\View;
use Illuminate\Http\Request;

/**
 * What the member has used of their plan: each limited feature with what is used, the limit,
 * and when it starts again; features not on the plan are listed as such. Each limit links to
 * the Extra uses page, and a new period can be started now (renew or upgrade).
 */
class UsageController extends Controller
{
    public function index(Request $request, Entitlements $entitlements, FeatureUsage $usage, UsageReport $report): View
    {
        $member = $request->user();

        return view('usage.index', [
            'plan' => $entitlements->planFor($member),
            'subscription' => Subscription::query()->current()->where('user_id', $member->id)->with('plan')->latest('starts_at')->first(),
            'rows' => $report->rows($member),
            'cycle' => $usage->cycle($member),
            'trial' => $usage->trial($member),
            'buysExtra' => $usage->buysExtra($member),
            'unlimited' => $usage->unlimited($member),
        ]);
    }
}
