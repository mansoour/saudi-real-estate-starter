<?php

namespace App\Http\Controllers\Admin\Store;

use App\Billing\Payments\Checkout;
use App\Http\Controllers\Controller;
use App\Settings\SettingsRegistry;
use App\Settings\SettingsService;
use Illuminate\Contracts\View\View;

/** The store's settings on a tab of the store: saved through Settings and back here. */
class StoreSettingsController extends Controller
{
    public function edit(SettingsRegistry $registry, SettingsService $settings, Checkout $checkout): View
    {
        return view('admin.store.settings', [
            'definitions' => $registry->grouped()['store'],
            'values' => $settings->values(),
            'onlineReady' => $checkout->available(),
            'transferReady' => $checkout->transferAvailable(),
        ]);
    }
}
