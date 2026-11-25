<?php

namespace App\Http\Controllers\Api\V1;

use App\Billing\Entitlements;
use App\Billing\FeatureUsage;
use App\Billing\UsageReport;
use App\Extension\ExtensionPairingService;
use App\Http\Controllers\Controller;
use App\Models\ExtensionPairing;
use App\Models\Subscription;
use App\Notifications\NotificationPresenter;
use App\Onboarding\GettingStarted;
use App\Settings\SettingsService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Response;

/**
 * Endpoints for a paired extension (extension-scoped token only).
 */
class ExtensionController extends Controller
{
    public function session(Request $request): JsonResponse
    {
        $user = $request->user();
        $token = $user->currentAccessToken();

        return response()->json(['data' => [
            'user' => ['name' => $user->name, 'locale' => $user->locale, 'email_verified' => $user->hasVerifiedEmail()],
            'expires_at' => $token->expires_at?->toIso8601String(),
        ]]);
    }

    /**
     * The extension's first tab: the getting-started checklist (each item done or not, with
     * where to do it on the site), the unread count, and whether a newer extension is out.
     */
    public function home(Request $request, GettingStarted $gettingStarted, SettingsService $settings): JsonResponse
    {
        $user = $request->user();
        $base = rtrim((string) config('app.url'), '/');
        $urls = [
            'verify_email' => "{$base}/app", 'onboarding' => "{$base}/app/start", 'first_task' => "{$base}/app/tasks",
            'two_factor' => "{$base}/account/security", 'extension' => "{$base}/app/devices",
        ];
        $steps = array_map(fn (array $item) => [
            'key' => $item['key'],
            'title' => __('app.home.getting_started.items.'.$item['key']),
            'done' => $item['done'],
            'url' => $urls[$item['key']] ?? "{$base}/app",
        ], $gettingStarted->for($user));
        $current = collect($steps)->search(fn (array $step) => ! $step['done']);
        $pairing = ExtensionPairing::query()->where('token_id', $user->currentAccessToken()->getKey())->first();

        return response()->json(['data' => [
            'steps' => $steps,
            'current' => $current === false ? null : $current,
            'unread' => $user->unreadNotifications()->count(),
            'alerts' => (bool) $settings->get('extension.alerts'),
            'version' => [
                'latest' => $settings->get('extension.latest_version'),
                'store_url' => $settings->get('extension.store_url'),
                'linked_at' => $pairing?->approved_at?->toIso8601String() ?? $pairing?->created_at?->toIso8601String(),
            ],
            'video_url' => $settings->get('extension.video_url'),
        ]]);
    }

    /**
     * The member's plan and what they have used of its limits, for the extension's usage tab.
     */
    public function usage(Request $request, Entitlements $entitlements, FeatureUsage $usage, UsageReport $report): JsonResponse
    {
        $user = $request->user();
        $cycle = $usage->cycle($user);

        $period = Subscription::query()->current()->where('user_id', $user->id)->latest('starts_at')->value('billing_period');

        return response()->json(['data' => [
            'plan' => $entitlements->planFor($user)?->localized('name'),
            'plan_code' => $entitlements->planFor($user)?->code,
            // Monthly or yearly; none for the free plan or a plan given by staff.
            'period' => $period ? __('billing.periods.'.$period) : null,
            'cycle' => ['start' => $cycle['start']->toDateString(), 'end' => $cycle['end']->toDateString()],
            'rows' => $report->rows($user),
            // Extra uses can be bought on this plan (the website's Buy more).
            'buys_extra' => $usage->buysExtra($user),
        ]]);
    }

    /**
     * The member's latest notifications, for the extension's alerts (checked every 15 minutes).
     */
    public function notifications(Request $request, NotificationPresenter $presenter, SettingsService $settings): JsonResponse
    {
        $user = $request->user();

        return response()->json(['data' => [
            'alerts' => (bool) $settings->get('extension.alerts'),
            'unread' => $user->unreadNotifications()->count(),
            // Older versions ask Chrome to update now (every 15 minutes, with this check).
            'latest_version' => $settings->get('extension.latest_version'),
            'items' => $presenter->presentAll($user->notifications()->latest()->limit(10)->get()),
        ]]);
    }

    public function readNotifications(Request $request): Response
    {
        $request->user()->unreadNotifications()->update(['read_at' => now()]);

        return response()->noContent();
    }

    /**
     * Sign-out from the extension revokes its own token.
     */
    public function destroy(Request $request, ExtensionPairingService $pairings): Response
    {
        $pairings->revoke($request->user(), $request->user()->currentAccessToken());

        return response()->noContent();
    }
}
