{{-- The signed-in member's menu (avatar and name): their app pages, account and sign out. --}}
@auth
    @php
        $user = auth()->user();
        $theme ??= [];
        $items = [
            [route('dashboard'), 'layout-dashboard', 'ui.user_menu.dashboard'],
            [route('notifications.index'), 'bell', 'ui.user_menu.notifications'],
            [route('community.index'), 'messages-square', 'ui.nav.community'],
        ];
        $communityShown = app(\App\Support\SitePages::class)->url('community') !== null;
        if (! $communityShown) {
            array_pop($items);
        }
        if ($communityShown && $user->memberProfile?->username) {
            array_splice($items, 2, 0, [[route('community.members.show', $user->memberProfile->username), 'id-card', 'ui.user_menu.community_profile']]);
        }
    @endphp
    <div x-data="{ open: false }" class="relative" @keydown.escape.window="open = false" @click.outside="open = false" data-test="user-menu">
        @php($planName = app(\App\Billing\Entitlements::class)->planFor($user)?->localized('name'))
        <button type="button" @click="open = ! open" :aria-expanded="open.toString()" aria-haspopup="true"
                class="user-menu-trigger group flex items-center gap-2.5 rounded-full bg-white py-1 pe-1 ps-1 text-start shadow-sm ring-1 ring-gray-200 transition hover:-translate-y-px hover:shadow-md hover:ring-brand-300"
                :class="open && 'ring-brand-400 shadow-md'" data-test="user-menu-button">
            <span class="relative shrink-0">
                @if ($photo = $user->avatarUrl())
                    <img src="{{ $photo }}" alt="" class="user-menu-avatar h-8 w-8 rounded-full object-cover ring-2 ring-accent ring-offset-1" data-test="user-menu-photo">
                @else
                    <span class="user-menu-avatar flex h-8 w-8 items-center justify-center rounded-full bg-brand-800 text-xs font-bold uppercase text-accent ring-2 ring-accent ring-offset-1" aria-hidden="true">{{ mb_substr($user->name, 0, 1) }}</span>
                @endif
                <span class="absolute -bottom-0.5 -end-0.5 h-2.5 w-2.5 rounded-full bg-brand-500 ring-2 ring-white" aria-hidden="true"></span>
            </span>
            <span class="hidden min-w-0 leading-tight sm:block">
                <span class="block max-w-[8rem] truncate text-sm font-semibold text-gray-900">{{ strtok($user->name, ' ') }}</span>
                @if ($planName)
                    <span class="mt-0.5 inline-flex items-center gap-1 text-[11px] font-medium text-brand-700">@svg('lucide-crown', 'h-3 w-3', ['aria-hidden' => 'true']){{ $planName }}</span>
                @endif
            </span>
            <span class="flex h-7 w-7 shrink-0 items-center justify-center rounded-full bg-gray-50 text-gray-500 transition group-hover:bg-brand-50 group-hover:text-brand-700">
                @svg('lucide-chevron-down', ['class' => 'h-4 w-4 transition-transform duration-200', ':class' => "open && 'rotate-180'", 'aria-hidden' => 'true'])
            </span>
        </button>
        <div x-show="open" x-cloak x-transition:leave="transition ease-in duration-100" x-transition:leave-end="opacity-0 -translate-y-1"
             class="user-menu-panel absolute end-0 z-40 mt-2 w-72 space-y-2 rounded-3xl border border-gray-200 bg-white p-2 shadow-xl" role="menu">
            <div class="flex items-center gap-3 px-2 pb-1 pt-2">
                @if ($photo = $user->avatarUrl())
                    <img src="{{ $photo }}" alt="" class="user-menu-avatar h-10 w-10 shrink-0 rounded-full object-cover ring-2 ring-accent ring-offset-2">
                @else
                    <span class="user-menu-avatar flex h-10 w-10 shrink-0 items-center justify-center rounded-full bg-brand-800 text-sm font-bold uppercase text-accent ring-2 ring-accent ring-offset-2" aria-hidden="true">{{ mb_substr($user->name, 0, 1) }}</span>
                @endif
                <div class="min-w-0">
                    <p class="truncate text-sm font-semibold text-gray-900">{{ $user->name }}</p>
                    <p class="truncate text-start text-xs text-gray-500"><bdi dir="ltr">{{ $user->email }}</bdi></p>
                </div>
            </div>
            <a href="{{ route('billing.index') }}" role="menuitem" class="flex items-center gap-3 rounded-2xl bg-gradient-to-r from-brand-800 via-brand-700 to-brand-500 px-4 py-3 text-sm font-semibold text-white shadow-sm transition hover:brightness-110" data-test="user-menu-plan">
                @svg('lucide-crown', 'h-5 w-5 text-accent', ['aria-hidden' => 'true'])
                <span class="flex-1">{{ __('ui.user_menu.billing') }}</span>
                @if ($planName)
                    <span class="rounded-full bg-white px-2.5 py-0.5 text-xs font-bold text-brand-900">{{ $planName }}</span>
                @endif
            </a>
            <div class="user-menu-group">
                @foreach ($items as [$url, $icon, $label])
                    <a href="{{ $url }}" role="menuitem" class="user-menu-item">@svg('lucide-'.$icon, ['aria-hidden' => 'true']) {{ __($label) }}</a>
                @endforeach
            </div>
            <div class="user-menu-group">
                <a href="{{ route('profile.edit') }}" role="menuitem" class="user-menu-item">@svg('lucide-settings', ['aria-hidden' => 'true']) {{ __('ui.user_menu.account') }}</a>
                <a href="{{ route('usage.index') }}" role="menuitem" class="user-menu-item">@svg('lucide-gauge', ['aria-hidden' => 'true']) {{ __('ui.user_menu.usage') }}</a>
                @if (\App\Models\Partner::query()->where('user_id', auth()->id())->exists())
                    <a href="{{ route('partners.dashboard') }}" role="menuitem" class="user-menu-item" data-test="user-menu-partners">@svg('lucide-handshake', ['aria-hidden' => 'true']) {{ __('ui.user_menu.partners') }}</a>
                @endif
                @can(\App\Enums\Permission::AdminAccess->value)
                    <a href="{{ route('admin.dashboard') }}" role="menuitem" class="user-menu-item">@svg('lucide-shield', ['aria-hidden' => 'true']) {{ __('ui.nav.admin') }}</a>
                @endcan
            </div>
            @php($otherLocales = collect(app(\App\Localization\LocaleRegistry::class)->active())->except(app()->getLocale()))
            @if ($otherLocales->isNotEmpty())
                <form method="POST" action="{{ route('locale.update') }}" class="user-menu-group sm:hidden" data-test="user-menu-locale">
                    @csrf
                    @foreach ($otherLocales as $code => $locale)
                        <button type="submit" name="locale" value="{{ $code }}" class="user-menu-item" lang="{{ $code }}">
                            @svg('lucide-languages', ['aria-hidden' => 'true'])<span class="flex-1">{{ $locale['native_name'] }}</span>
                        </button>
                    @endforeach
                </form>
            @endif
            @if ($theme['switchable'] ?? false)
                <div class="user-menu-group">
                    <button type="button" role="menuitemcheckbox" aria-checked="false" data-theme-dark-switch class="user-menu-item group" data-test="user-menu-dark-mode">
                        @svg('lucide-moon', ['aria-hidden' => 'true'])
                        <span class="flex-1">{{ __('ui.theme.dark_mode') }}</span>
                        <span class="relative h-5 w-9 rounded-full bg-gray-300 transition group-aria-checked:bg-brand-700" aria-hidden="true"><span class="absolute start-0.5 top-0.5 h-4 w-4 rounded-full bg-white shadow transition-all group-aria-checked:start-[1.125rem]"></span></span>
                    </button>
                </div>
            @endif
            <form method="POST" action="{{ route('logout') }}">
                @csrf
                <button type="submit" role="menuitem" class="user-menu-sign-out flex w-full items-center gap-2.5 rounded-2xl bg-red-50 px-3.5 py-2.5 text-start text-sm font-medium text-red-600 transition hover:bg-red-100">
                    @svg('lucide-log-out', 'h-[1.125rem] w-[1.125rem] rtl:rotate-180', ['aria-hidden' => 'true']) {{ __('auth.logout') }}
                </button>
            </form>
        </div>
    </div>
@endauth
