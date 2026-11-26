@php
    // The store's settings in tabs: each tab lists its keys (Store → Settings; saved through Settings).
    $parts = [
        'shop' => ['store', ['store.enabled', 'store.catalog_only', 'store.show_stock', 'store.low_stock', 'store.wishlist', 'store.reviews']],
        'checkout' => ['shopping-cart', ['store.guest_checkout', 'store.phone_required', 'store.default_country', 'store.min_order', 'store.hold_hours', 'store.checkout_note', 'store.cart_reminder_hours']],
        'payments' => ['credit-card', ['store.pay_online', 'store.pay_tabby', 'store.pay_tamara', 'store.pay_transfer', 'store.pay_cod', 'store.cod_max']],
        'tax' => ['receipt', ['store.tax_percent', 'store.prices_include_tax', 'store.tax_shipping', 'store.tax_number', 'store.seller_name']],
        'whatsapp' => ['message-circle', ['store.whatsapp_updates', 'store.whatsapp_types', 'store.cod_confirm', 'store.cod_confirm_template']],
        'orders' => ['package-check',['store.complete_after_days', 'store.cancel_requests', 'store.return_days', 'store.download_limit', 'store.download_days']],
    ];
    $tabs = collect($parts)->map(fn ($part, $key) => ['label' => __('store.admin.settings.tabs.'.$key), 'icon' => $part[0]])->all();
@endphp
<x-layouts.admin :title="__('store.admin.nav.settings')">
    <x-admin.section-tabs section="store_setup" />

    @if (session('status') === 'settings-saved')
        <p role="status" class="mb-4 rounded-md bg-green-50 px-3 py-2 text-sm text-green-800">{{ __('admin.settings.saved') }}</p>
    @elseif (session('status') === 'settings-unchanged')
        <p role="status" class="mb-4 rounded-md bg-gray-100 px-3 py-2 text-sm text-gray-700">{{ __('admin.settings.unchanged') }}</p>
    @endif

    <p class="max-w-3xl text-sm text-gray-600">{{ __('admin.settings.groups.store.intro') }}</p>
    @if (! $onlineReady || ! $transferReady)
        <p class="mt-3 max-w-3xl rounded-md bg-amber-50 px-3 py-2 text-sm text-amber-900" data-test="payments-not-ready">
            {{ ! $onlineReady ? __('store.admin.settings.online_not_ready') : '' }} {{ ! $transferReady ? __('store.admin.settings.transfer_not_ready') : '' }}
            @can(\App\Enums\Permission::IntegrationsManage->value)<a href="{{ route('admin.integrations.index') }}" class="font-medium underline">{{ __('admin.nav.integrations') }}</a>@endcan
            @can(\App\Enums\Permission::BillingManage->value) · <a href="{{ route('admin.payment-accounts.index') }}" class="font-medium underline">{{ __('admin.sections.payment_accounts') }}</a>@endcan
        </p>
    @endif

    <form method="POST" action="{{ route('admin.settings.update') }}" class="mt-4 max-w-3xl" data-test="store-settings">
        @csrf
        @method('PUT')
        <input type="hidden" name="back" value="store">
        <x-admin.tabs id="store-settings" :label="__('store.admin.nav.settings')" :tabs="$tabs">
            @foreach ($parts as $key => [$icon, $keys])
                <x-admin.tab-panel :name="$key">
                    <div class="space-y-5 rounded-xl border border-gray-200 bg-white p-5">
                        @include('admin.settings._group', ['group' => 'store', 'heading' => false, 'icons' => ['store' => 'store'], 'definitions' => collect($definitions)->only($keys)->all()])
                    </div>
                </x-admin.tab-panel>
            @endforeach
        </x-admin.tabs>
        <x-primary-button class="mt-4">{{ __('ui.actions.save') }}</x-primary-button>
    </form>
</x-layouts.admin>
