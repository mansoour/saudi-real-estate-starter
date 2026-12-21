{{-- Administration navigation, grouped by purpose: insights, people and money, marketing, the website, messages and the system. Each item: [route, active pattern, label key, permission, Lucide icon], or the name of a section of pages shown as tabs (App\Support\AdminSections); a group shows only when one of its items is allowed. Items waiting on staff show a count (App\Support\AdminBadges). --}}
@php
    $P = \App\Enums\Permission::class;
    $groups = [
        null => [
            ['admin.dashboard', 'admin.dashboard', 'admin.nav.overview', null, 'layout-dashboard'],
            'insights',
        ],
        'properties' => [
            ['admin.properties.index', 'admin.properties.*', 'admin.nav.properties', $P::PropertiesManage, 'building-2'],
            ['admin.requests.index', 'admin.requests.*', 'admin.nav.requests', $P::RequestsManage, 'inbox'],
            ['admin.request-forms.index', 'admin.request-forms.*', 'admin.nav.request_forms', $P::RequestsManage, 'clipboard-list'],
            ['admin.property-types.index', 'admin.property-types.*', 'admin.nav.property_types', $P::PropertiesManage, 'shapes'],
            ['admin.cities.index', ['admin.cities.*', 'admin.districts.*'], 'admin.nav.cities', $P::PropertiesManage, 'map-pinned'],
        ],
        'store' => [
            'orders',
            'catalog',
            'store_setup',
        ],
        'members' => [
            'members',
            'billing',
        ],
        'marketing' => [
            'marketing',
            ['admin.studio.index', 'admin.studio.*', 'studio.title', $P::BlogManage, 'clapperboard'],
        ],
        'website' => [
            ['admin.homepage.edit', 'admin.homepage.*', 'admin.homepage.title', $P::BrandingManage, 'house'],
            ['admin.pages.index', 'admin.pages.*', 'admin.nav.pages', $P::PagesManage, 'file-text'],
            ['admin.blog.index', 'admin.blog.*', 'admin.nav.blog', $P::BlogManage, 'newspaper'],
            ['admin.testimonials.index', 'admin.testimonials.*', 'admin.nav.testimonials', $P::TestimonialsManage, 'quote'],
            ['admin.faqs.index', 'admin.faqs.*', 'admin.nav.faqs', $P::FaqsManage, 'circle-help'],
            ['admin.site-notices.index', 'admin.site-notices.*', 'admin.nav.site_notices', $P::NoticesManage, 'panel-top'],
            ['admin.live-cards', 'admin.live-cards', 'admin.nav.live_cards', $P::SettingsManage, 'sparkles'],
            ['admin.branding.edit', ['admin.branding.*', 'admin.styling.*'], 'admin.nav.branding', $P::BrandingManage, 'palette'],
            ['admin.translations.index', 'admin.translations.*', 'admin.nav.translations', $P::TranslationsEdit, 'languages'],
        ],
        'communication' => [
            ['admin.support.index', 'admin.support.*', 'admin.nav.support', $P::SupportAccess, 'life-buoy'],
            'chats',
            'telegram',
            'knowledge',
            ['admin.announcements.index', 'admin.announcements.*', 'admin.nav.announcements', $P::AnnouncementsSend, 'megaphone'],
            ['admin.email-templates.index', 'admin.email-templates.*', 'admin.nav.email_templates', $P::EmailTemplatesManage, 'mail-pen'],
            ['admin.emails.index', 'admin.emails.*', 'admin.nav.emails', $P::EmailsView, 'mail'],
        ],
        'system' => [
            ['admin.settings.edit', 'admin.settings.*', 'admin.nav.settings', $P::SettingsManage, 'settings'],
            ['admin.features.index', 'admin.features.*', 'admin.nav.features', $P::FeaturesManage, 'toggle-right'],
            ['admin.integrations.index', 'admin.integrations.*', 'admin.nav.integrations', $P::IntegrationsManage, 'plug'],
            ['admin.health.index', 'admin.health.*', 'admin.nav.health', $P::HealthView, 'activity'],
            ['admin.audit.index', 'admin.audit.*', 'admin.nav.audit', $P::AuditView, 'scroll-text'],
        ],
    ];
    $user = auth()->user();
    $badges = \App\Support\AdminBadges::for($user);
    $sections = \App\Support\AdminSections::all();
    // A section becomes one item leading to its first page this member may open.
    foreach ($groups as $group => $items) {
        $groups[$group] = array_values(array_filter(array_map(function ($item) use ($sections, $user, $badges) {
            if (! is_string($item)) {
                return $item;
            }
            $url = \App\Support\AdminSections::firstUrl($item, $user);

            return $url ? ['url' => $url, 'active' => \App\Support\AdminSections::isCurrent($item), 'label' => $sections[$item]['label'], 'icon' => $sections[$item]['icon'], 'badge' => $badges[$item] ?? 0] : null;
        }, $items)));
    }
@endphp
<aside x-data="{ menu: false }" class="border-b border-gray-200 bg-white md:sticky md:top-0 md:flex md:h-screen md:w-64 md:shrink-0 md:flex-col md:border-b-0 md:border-e">
    <div class="flex items-center justify-between gap-2 px-4 py-4">
        <a href="{{ route('admin.dashboard') }}" class="flex min-w-0 items-center gap-2 font-display text-lg font-bold text-brand-700">
            <x-brand-mark size="h-8" />
            <span class="truncate text-sm font-semibold text-gray-500">{{ __('admin.title') }}</span>
        </a>
        <button type="button" class="inline-flex items-center gap-2 rounded-md border border-gray-200 px-3 py-2 text-sm font-medium text-gray-700 md:hidden"
                @click="menu = ! menu" :aria-expanded="menu.toString()" aria-controls="admin-nav" data-test="admin-menu-toggle">
            @svg('lucide-menu', 'h-4 w-4', ['aria-hidden' => 'true']) <span class="sr-only">{{ __('admin.nav.label') }}</span>
        </button>
    </div>

    <nav id="admin-nav" aria-label="{{ __('admin.nav.label') }}" class="admin-scrollbar px-2 pb-4 max-md:hidden md:flex-1 md:overflow-y-auto" :class="{ 'max-md:!block': menu }"
         x-init="$nextTick(() => { const item = $el.querySelector('[aria-current=page]'); if (item && $el.scrollHeight > $el.clientHeight) { $el.scrollTop += item.getBoundingClientRect().top - $el.getBoundingClientRect().top - ($el.clientHeight - item.offsetHeight) / 2; } })">
        @foreach ($groups as $group => $items)
            @php
                $allowed = array_map(fn ($item) => isset($item['url']) ? $item : ['url' => route($item[0]), 'active' => request()->routeIs($item[1]), 'label' => $item[2], 'icon' => $item[4], 'permission' => $item[3], 'badge' => $badges[$item[0]] ?? 0], $items);
                $allowed = array_filter($allowed, fn ($item) => empty($item['permission']) || $user->can($item['permission']->value));
            @endphp
            @continue($allowed === [])
            <div class="mt-3 first:mt-0" @if ($group) role="group" aria-labelledby="admin-nav-{{ $group }}" @endif>
                @if ($group)
                    <p id="admin-nav-{{ $group }}" class="px-3 pb-1 pt-2 text-[11px] font-semibold uppercase tracking-wider text-gray-400">{{ __("admin.nav.groups.{$group}") }}</p>
                @endif
                <ul class="space-y-0.5">
                    @foreach ($allowed as ['url' => $url, 'active' => $active, 'label' => $labelKey, 'icon' => $icon, 'badge' => $badge])
                        <li>
                            <a href="{{ $url }}" @class([
                                'flex items-center gap-2.5 rounded-md px-3 py-2 text-sm font-medium transition',
                                'bg-brand-800 text-white shadow-sm' => $active,
                                'text-gray-700 hover:bg-gray-100' => ! $active,
                            ]) @if ($active) aria-current="page" @endif>
                                @svg('lucide-'.$icon, ['class' => 'h-4 w-4 shrink-0 '.($active ? 'text-accent' : 'text-gray-400'), 'aria-hidden' => 'true'])
                                {{ __($labelKey) }}
                                @if ($badge > 0)
                                    <span @class(['ms-auto inline-flex min-w-5 items-center justify-center rounded-full px-1.5 text-[11px] font-semibold tabular-nums', 'bg-white text-brand-800' => $active, 'bg-red-600 text-white' => ! $active])
                                          data-test="admin-badge"><span aria-hidden="true">{{ $badge > 99 ? '99+' : $badge }}</span><span class="sr-only">{{ trans_choice('admin.nav.badge', $badge, ['count' => $badge]) }}</span></span>
                                @endif
                            </a>
                        </li>
                    @endforeach
                </ul>
            </div>
        @endforeach

        <a href="{{ route('home') }}" class="mt-4 flex items-center gap-2 rounded-md px-3 py-2 text-sm font-medium text-gray-500 hover:bg-gray-100">
            @svg('lucide-arrow-left', 'button-arrow button-arrow--left h-4 w-4 shrink-0 rtl:rotate-180', ['aria-hidden' => 'true'])
            {{ __('admin.nav.back_to_site') }}
        </a>
    </nav>
</aside>
