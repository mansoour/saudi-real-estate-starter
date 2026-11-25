<?php

namespace App\Http\Controllers\Admin;

use App\Extension\ExtensionPairingService;
use App\Http\Controllers\Controller;
use App\Models\ExtensionPairing;
use App\Models\User;
use App\Services\Audit\AuditLogger;
use App\Settings\SettingsService;
use App\Support\AdminBadges;
use Illuminate\Contracts\View\View;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Laravel\Sanctum\PersonalAccessToken;

/**
 * The Chrome extension at a glance: how many members use it, which versions, the way to its
 * settings and alerts, and every linked browser (staff may disconnect one). Opening it marks
 * the members who linked it since the last visit as seen.
 */
class ExtensionAdminController extends Controller
{
    public function index(Request $request, SettingsService $settings): View
    {
        AdminBadges::seen($request->user(), 'admin.extension.index');
        $search = trim((string) $request->query('search', ''));
        $like = '%'.addcslashes($search, '%_\\').'%';
        $tokens = fn () => PersonalAccessToken::query()->where('name', ExtensionPairingService::TOKEN_NAME)->where('tokenable_type', (new User)->getMorphClass());
        $active = fn () => $tokens()->where(fn ($q) => $q->whereNull('expires_at')->orWhere('expires_at', '>', now()));
        $month = now()->format('Y-m');

        $versions = ExtensionPairing::query()->whereIn('token_id', $active()->select('id'))
            ->select('extension_version', DB::raw('count(*) as total'))->groupBy('extension_version')->orderByDesc('total')->get()
            ->map(fn ($row) => ['version' => $row->extension_version, 'total' => (int) $row->total])->all();

        $linked = $tokens()->when($search !== '', fn ($q) => $q->whereIn('tokenable_id', User::query()->where('name', 'like', $like)->orWhere('email', 'like', $like)->select('id')))
            ->latest('id')->paginate(40)->withQueryString()->fragment('extension-linked');

        return view('admin.extension.index', [
            'linked' => $linked,
            'users' => User::query()->whereIn('id', $linked->getCollection()->pluck('tokenable_id'))->get()->keyBy('id'),
            'pairings' => ExtensionPairing::query()->whereIn('token_id', $linked->getCollection()->modelKeys())->get()->keyBy('token_id'),
            'search' => $search,
            'counts' => [
                'connected' => $active()->count(),
                'members' => $active()->distinct()->count('tokenable_id'),
                'active_week' => $tokens()->where('last_used_at', '>=', now()->subWeek())->count(),
            ],
            'versions' => $versions,
            'latest' => $settings->get('extension.latest_version'),
            'minimum' => $settings->get('extension.minimum_version'),
            'storeUrl' => $settings->get('extension.store_url'),
            'alerts' => (bool) $settings->get('extension.alerts'),
            'month' => $month,
        ]);
    }

    /** Disconnects a member's extension (for example a lost device or misuse). */
    public function disconnect(int $token, ExtensionPairingService $pairings, AuditLogger $audit): RedirectResponse
    {
        $record = PersonalAccessToken::query()->where('name', ExtensionPairingService::TOKEN_NAME)->findOrFail($token);
        $owner = $record->tokenable;
        $pairings->revoke($owner, $record);
        $audit->record('members.extension_disconnected', $owner, ['token' => $token]);

        return redirect()->to(route('admin.extension.index').'#extension-linked')->with('status', 'disconnected');
    }
}
