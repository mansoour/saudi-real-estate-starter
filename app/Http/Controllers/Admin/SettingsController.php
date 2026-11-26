<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Http\Requests\Admin\UpdateSettingsRequest;
use App\Settings\SettingsRegistry;
use App\Settings\SettingsService;
use Illuminate\Contracts\View\View;
use Illuminate\Http\RedirectResponse;

class SettingsController extends Controller
{
    private const ICONS = ['general' => 'sliders-horizontal', 'search' => 'search', 'contact' => 'contact', 'security' => 'shield', 'trials' => 'gift', 'follow_ups' => 'mail-check', 'community' => 'messages-square', 'blog' => 'newspaper', 'storage' => 'hard-drive', 'engagement' => 'radio', 'maintenance' => 'construction', 'appearance' => 'sun-moon', 'extension' => 'puzzle', 'live_cards' => 'sparkles', 'partners' => 'handshake', 'checkouts' => 'shopping-cart', 'telegram_posts' => 'timer', 'store' => 'store', 'tracking' => 'chart-line'];

    public function __construct(
        private readonly SettingsRegistry $registry,
        private readonly SettingsService $settings,
    ) {}

    public function edit(): View
    {
        // The extension's settings live with the extension's other pages.
        return view('admin.settings.edit', [
            // Groups with a page of their own are set there (storage beside its keys in Integrations).
            'groups' => array_diff_key($this->registry->grouped(), ['extension' => true, 'live_cards' => true, 'partners' => true, 'checkouts' => true, 'staff_alerts' => true, 'telegram_posts' => true, 'storage' => true, 'store' => true]),
            'icons' => self::ICONS,
            'values' => $this->settings->values(),
        ]);
    }

    /** The live activity cards: what they show, where, to whom and how often. */
    public function liveCards(): View
    {
        return view('admin.live-cards.edit', [
            'definitions' => $this->registry->grouped()['live_cards'],
            'icons' => self::ICONS,
            'values' => $this->settings->values(),
        ]);
    }

    /** The Chrome extension's settings, on a tab of the extension's pages. */
    public function extension(): View
    {
        return view('admin.extension.settings', [
            'definitions' => $this->registry->grouped()['extension'],
            'icons' => self::ICONS,
            'values' => $this->settings->values(),
        ]);
    }

    public function update(UpdateSettingsRequest $request): RedirectResponse
    {
        $changed = $this->settings->update($request->settingValues(), $request->user());

        // File storage is set on Integrations → Storage, and comes back to that tab.
        if ($request->input('back') === 'integrations') {
            return redirect()->to(route('admin.integrations.index').'#integrations-storage')->with('status', 'storage-settings-saved');
        }

        return redirect()->route(['extension' => 'admin.extension.settings', 'live-cards' => 'admin.live-cards', 'partners' => 'admin.partners.index', 'checkouts' => 'admin.checkouts.index', 'telegram-posts' => 'admin.telegram.posts', 'store' => 'admin.store.settings'][$request->input('back')] ?? 'admin.settings.edit')
            ->with('status', $changed === [] ? 'settings-unchanged' : 'settings-saved');
    }
}
