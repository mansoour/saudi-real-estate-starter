{{-- The site header on public and account pages: brand, the site menu (Admin → Pages → Site menu), notifications, theme, language, and sign-in or the account menu. --}}
@php
    $locale = app()->getLocale();
    $menuItems = array_map(fn (array $item) => [...$item, 'label' => $item['labels'][$locale], 'active' => $item['routes'] !== [] && request()->routeIs(...$item['routes'])],
        app(\App\Branding\SiteMenu::class)->items([$locale]));
@endphp
<header class="sticky top-0 z-30 border-b border-gray-100 bg-white/90 backdrop-blur supports-[backdrop-filter]:bg-white/75" x-data="{ menu: false }" @keydown.escape.window="menu = false">
    <nav aria-label="{{ __('ui.nav.label') }}" class="mx-auto flex h-16 max-w-7xl items-center justify-between gap-4 px-4 sm:px-6 lg:px-8">
        <a href="{{ route('home') }}" class="shrink-0 font-display text-xl font-bold text-brand-700"><x-brand-mark /></a>

        <div class="hidden items-center gap-1 xl:flex" data-test="site-menu">
            @foreach ($menuItems as $item)
                @if ($item['kind'] === 'app')
                    <a href="{{ $item['url'] }}" class="ms-1 inline-flex items-center gap-1.5 whitespace-nowrap rounded-md px-3 py-2 text-sm font-medium text-gray-600 hover:bg-gray-50 hover:text-gray-900">
                        @svg('lucide-layout-dashboard', 'h-4 w-4', ['aria-hidden' => 'true']) {{ $item['label'] }}
                    </a>
                @else
                    <a href="{{ $item['url'] }}" @if ($item['external']) target="_blank" rel="noopener noreferrer" @endif @class([
                        'relative whitespace-nowrap rounded-md px-2 py-2 text-sm font-medium transition',
                        'text-brand-700' => $item['active'],
                        'text-gray-600 hover:bg-gray-50 hover:text-gray-900' => ! $item['active'],
                    ]) @if ($item['active']) aria-current="page" @endif>
                        {{ $item['label'] }}
                        @if ($item['active'])<span class="absolute inset-x-3 -bottom-[17px] h-0.5 rounded-full bg-brand-600" aria-hidden="true"></span>@endif
                    </a>
                @endif
            @endforeach
        </div>

        <div class="flex items-center gap-1.5 sm:gap-2">
            @php($store = app(\App\Store\Store::class))
            @if ($store->enabled() && ! $store->catalogOnly())
                @php($cartCount = app(\App\Store\Cart\CartService::class)->count(app(\App\Store\Cart\CartService::class)->current(request())))
                <a href="{{ route('cart.show') }}" class="relative inline-flex h-9 w-9 items-center justify-center rounded-md text-gray-700 hover:bg-gray-100" data-test="header-cart">
                    @svg('lucide-shopping-cart', 'h-5 w-5 rtl:-scale-x-100', ['aria-hidden' => 'true'])
                    <span class="sr-only">{{ trans_choice('store.cart.header', $cartCount, ['count' => $cartCount]) }}</span>
                    @if ($cartCount > 0)
                        <span class="absolute -end-0.5 -top-0.5 min-w-[1.1rem] rounded-full bg-brand-600 px-1 text-center text-[10px] font-bold leading-[1.1rem] text-on-primary tabular-nums" aria-hidden="true">{{ $cartCount > 99 ? '99+' : $cartCount }}</span>
                    @endif
                </a>
            @endif
            <x-notification-bell />
            @guest
                <x-theme-switcher />
            @endguest
            {{-- On phones: visitors switch here, members in their account menu. --}}
            <x-locale-switcher @class(['flex', 'max-sm:hidden' => auth()->check()]) />

            @auth
                <x-user-menu />
            @else
                <a href="{{ route('login') }}" class="hidden rounded-md px-3 py-2 text-sm font-medium text-gray-700 hover:bg-gray-50 sm:inline-block">{{ __('ui.nav.log_in') }}</a>
                @if ($registrationOpen ?? true)
                    <a href="{{ route('register') }}" class="rounded-md bg-brand-600 px-3 py-2 text-sm font-medium text-on-primary shadow-sm transition hover:bg-brand-700">{{ __('ui.nav.register') }}</a>
                @endif
            @endauth

            {{-- Small screens: animated menu button. --}}
            <button type="button" class="hamburger relative inline-flex h-9 w-9 items-center justify-center rounded-md text-gray-700 hover:bg-gray-100 xl:hidden"
                    @click="menu = ! menu" :aria-expanded="menu.toString()" aria-controls="mobile-menu" :class="menu && 'is-open'" data-test="mobile-menu-toggle">
                <span class="sr-only">{{ __('ui.nav.open_menu') }}</span>
                <span class="hamburger-lines" aria-hidden="true"><span></span><span></span><span></span></span>
            </button>
        </div>
    </nav>

    <div id="mobile-menu" x-show="menu" x-cloak data-test="mobile-menu"
         x-transition:enter="transition ease-out duration-200" x-transition:enter-start="opacity-0 -translate-y-2" x-transition:enter-end="opacity-100 translate-y-0"
         x-transition:leave="transition ease-in duration-150" x-transition:leave-start="opacity-100" x-transition:leave-end="opacity-0 -translate-y-2"
         class="border-t border-gray-100 bg-white xl:hidden">
        <div class="mx-auto grid max-w-7xl gap-1 px-4 py-3 sm:px-6">
            @foreach ($menuItems as $item)
                <a href="{{ $item['url'] }}" @if ($item['external']) target="_blank" rel="noopener noreferrer" @endif @class(['rounded-lg px-3 py-2.5 text-base font-medium', 'bg-brand-50 text-brand-700' => $item['active'], 'text-gray-700 hover:bg-gray-50' => ! $item['active']]) @if ($item['active']) aria-current="page" @endif>{{ $item['label'] }}</a>
            @endforeach
            <div class="mt-2 flex items-center justify-between border-t border-gray-100 pt-3">
                <x-locale-switcher />
                @guest
                    <a href="{{ route('login') }}" class="rounded-md px-3 py-2 text-sm font-medium text-gray-700 ring-1 ring-gray-200">{{ __('ui.nav.log_in') }}</a>
                @endguest
            </div>
        </div>
    </div>
</header>
