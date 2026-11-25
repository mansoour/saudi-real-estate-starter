<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\TelegramBot;
use App\Notifications\NotificationCatalog;
use App\Notifications\StaffAlertSettings;
use App\Services\Audit\AuditLogger;
use App\Services\Telegram\TelegramLinks;
use App\Settings\SettingsService;
use Illuminate\Contracts\View\View;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;
use Spatie\Permission\Models\Role;

/**
 * Staff alerts: for each event on the site, whether staff are told, which roles are told,
 * and the default channels. Each person can still choose their own channels.
 */
class StaffAlertController extends Controller
{
    public function __construct(private readonly AuditLogger $audit) {}

    public function index(Request $request, StaffAlertSettings $settings, SettingsService $values): View
    {
        $roles = Role::query()->where('guard_name', 'web')->with('permissions:id,name')->orderByRaw('name = ? desc', ['owner'])->orderBy('name')->get();

        return view('admin.staff-alerts.index', [
            'alerts' => collect(NotificationCatalog::TYPES)->keys()->filter(fn (string $type) => NotificationCatalog::isStaffAlert($type))->values(),
            'settings' => $settings->all(),
            'roles' => $roles,
            'bots' => TelegramBot::query()->where('is_active', true)->whereNotNull('username')->orderBy('id')->get(),
            'staffBot' => TelegramBot::forStaff(),
            'chosenBot' => $values->get('staff_alerts.telegram_bot'),
            'linked' => NotificationCatalog::onTelegram($request->user(), 'staff'),
        ]);
    }

    /** Opens the staff alerts bot with a one-time code that links the staff member's Telegram to it. */
    public function linkTelegram(Request $request, TelegramLinks $links): RedirectResponse
    {
        $bot = TelegramBot::forStaff();
        abort_unless($bot !== null, 404);

        return redirect()->away($links->startUrl($request->user(), $bot));
    }

    public function update(Request $request, StaffAlertSettings $settings, SettingsService $values): RedirectResponse
    {
        $types = collect(NotificationCatalog::TYPES)->keys()->filter(fn (string $type) => NotificationCatalog::isStaffAlert($type))->values()->all();
        $roleNames = Role::query()->where('guard_name', 'web')->pluck('name')->all();

        $data = $request->validate([
            'alerts' => ['required', 'array'],
            'alerts.*.roles' => ['nullable', 'array'],
            'alerts.*.roles.*' => ['string', 'in:'.implode(',', $roleNames)],
            'telegram_bot' => ['nullable', 'integer', Rule::exists('telegram_bots', 'id')->where('is_active', true)],
        ]);
        $values->update(['staff_alerts.telegram_bot' => isset($data['telegram_bot']) ? (int) $data['telegram_bot'] : null], $request->user());

        foreach ($types as $type) {
            $input = $data['alerts'][$type] ?? [];
            $settings->save($type, [
                'enabled' => $request->boolean("alerts.{$type}.enabled"),
                'roles' => array_values(array_unique($input['roles'] ?? [])),
                'in_app' => $request->boolean("alerts.{$type}.in_app"),
                'email' => $request->boolean("alerts.{$type}.email"),
                'telegram' => $request->boolean("alerts.{$type}.telegram"),
            ], $request->user());
        }

        $this->audit->record('staff_alerts.updated', metadata: ['alerts' => $settings->all()]);

        return redirect()->route('admin.staff-alerts.index')->with('status', 'saved');
    }
}
