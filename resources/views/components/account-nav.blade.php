{{-- Sub-menu across the member's account pages, with the page open marked. --}}
@php
    $items = [
        // Your orders first, then you, keeping the account safe and in touch, the plan, then your data.
        ['orders.index', 'orders.*', 'shopping-bag', 'ui.account_nav.orders'],
        ['downloads.index', 'downloads.index', 'download', 'ui.account_nav.downloads'],
        ['addresses.index', 'addresses.*', 'map-pin', 'ui.account_nav.addresses'],
        ['wishlist.index', 'wishlist.index', 'heart', 'ui.account_nav.wishlist'],
        ['profile.edit', 'profile.edit', 'settings', 'ui.account_nav.account'],
        ['member-profile.edit', 'member-profile.edit', 'id-card', 'ui.account_nav.community_profile'],
        ['account.security', 'account.security', 'shield-check', 'ui.account_nav.security'],
        ['notifications.settings', 'notifications.settings', 'bell-ring', 'ui.account_nav.notification_settings'],
        ['billing.index', 'billing.*', 'credit-card', 'ui.account_nav.billing'],
        ['usage.index', 'usage.*', 'gauge', 'ui.account_nav.usage'],
        ['account.privacy', 'account.privacy', 'database', 'ui.account_nav.privacy'],
    ];
    if (! app(\App\Settings\SettingsService::class)->get('store.wishlist')) {
        $items = array_values(array_filter($items, fn (array $item) => $item[0] !== 'wishlist.index'));
    }
    // Members in the partner program, whatever the state of their application.
    if (auth()->check() && \App\Models\Partner::query()->where('user_id', auth()->id())->exists()) {
        array_splice($items, (int) array_search('account.privacy', array_column($items, 0), true), 0, [['partners.dashboard', 'partners.dashboard', 'handshake', 'ui.account_nav.partners']]);
    }
@endphp
<nav aria-label="{{ __('ui.account_nav.label') }}" class="scroll-row border-b border-gray-200 bg-white/90 backdrop-blur" data-scroll-row data-test="account-nav">
    {{-- Arrows show only on a side that still has items (phones), with a faded edge. --}}
    <button type="button" class="scroll-row-arrow scroll-row-arrow--start" data-scroll-to="start" aria-label="{{ __('ui.scroll_row.previous') }}" tabindex="-1">@svg('lucide-chevron-left', 'h-4 w-4 rtl:rotate-180', ['aria-hidden' => 'true'])</button>
    <div class="no-scrollbar mx-auto flex max-w-7xl gap-1 overflow-x-auto scroll-smooth px-2 sm:px-4 lg:px-6" data-scroll-track>
        @foreach ($items as [$route, $pattern, $icon, $label])
            @php($active = request()->routeIs($pattern))
            <a href="{{ route($route) }}" @class([
                '-mb-px inline-flex shrink-0 items-center gap-1.5 border-b-2 px-3 py-3 text-sm font-medium transition',
                'border-brand-600 font-semibold text-brand-800' => $active,
                'border-transparent text-gray-600 hover:border-gray-300 hover:text-gray-900' => ! $active,
            ]) @if ($active) aria-current="page" @endif>
                @svg('lucide-'.$icon, 'h-4 w-4', ['aria-hidden' => 'true']) {{ __($label) }}
            </a>
        @endforeach
    </div>
    <button type="button" class="scroll-row-arrow scroll-row-arrow--end" data-scroll-to="end" aria-label="{{ __('ui.scroll_row.next') }}" tabindex="-1">@svg('lucide-chevron-right', 'h-4 w-4 rtl:rotate-180', ['aria-hidden' => 'true'])</button>
</nav>
