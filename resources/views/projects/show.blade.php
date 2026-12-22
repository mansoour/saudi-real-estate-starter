{{--
    A project's page: its type, name and place; how many plots are available, reserved and sold and the smallest one
    still available; call, WhatsApp and the plan PDF; the interactive plan (the plan picture with the plots drawn on it,
    else the plan drawn from its template grid: streets, plots and amenities), where tapping a plot shows its number, area, status and price; the pictures,
    features, about, the map and every plot in a list.
--}}
@php
    // Western digits, like the plot numbers.
    $number = fn ($value) => \Illuminate\Support\Number::format((float) $value, maxPrecision: 2, locale: 'en');
    $title = (string) $project->localized('title');
    $settings = app(\App\Settings\SettingsService::class);
    $phone = (string) $settings->get('contact.phone');
    $whatsapp = preg_replace('/\D/', '', (string) $settings->get('contact.whatsapp'));
    $counts = $project->counts();
    $smallest = $project->smallestAvailableArea();
    $currency = (string) config('saas.currency', 'SAR');
    $drawn = $project->plotsAreDrawn();
    $plan = $drawn ? null : $project->planDrawing();
    // A label's font size so it fits its tile: shorter for long words or small tiles.
    $fit = fn (string $label, float $span, float $base) => round(min($base, max(9, ($span - 12) / max(3, mb_strlen($label) * 0.58))), 1);
    // The project's word for what it sells: plot (land) or unit (homes, shops).
    $noun = __('projects.nouns.'.$project->kind);
    $nounTitle = __('projects.noun_titles.'.$project->kind);
    $brochureSize = $project->brochure_size ? ($project->brochure_size >= 1048576
        ? __('projects.mb', ['size' => $number(round($project->brochure_size / 1048576, 1))])
        : __('projects.kb', ['size' => $number((int) ceil($project->brochure_size / 1024))])) : null;
    $plots = $project->plots->map(fn ($plot) => [
        'id' => $plot->id,
        'number' => $plot->number,
        'area' => $plot->area !== null ? __('projects.area', ['area' => $number($plot->area)]) : null,
        'status' => $plot->status,
        'status_label' => __('projects.statuses.'.$plot->status),
        'price' => $plot->price !== null ? $number($plot->price)."\u{00A0}".\App\Billing\Money::symbol($currency) : null,
        'ask' => $whatsapp ? 'https://wa.me/'.$whatsapp.'?text='.rawurlencode(__('projects.ask_message', ['noun' => __('projects.nouns.'.$project->kind), 'number' => $plot->number, 'project' => $title])) : null,
    ])->values();
    $tone = ['available' => 'is-available', 'reserved' => 'is-reserved', 'sold' => 'is-sold'];
    app(\App\Support\PageMeta::class)->describe(\Illuminate\Support\Str::limit(strip_tags((string) $project->localized('description')), 160) ?: $project->locationLabel());
    // The first photo, for link previews (og:image).
    $shareFrom = $project->images->first();
@endphp
@if ($shareFrom && $project->isPublic())
    @push('head')
        {{-- Link previews show this project's own first photo, cut to a wide JPEG. --}}
        <meta property="og:image" content="{{ route('share.project', $project).'?v='.\App\Support\SharePicture::version($shareFrom->path) }}">
        <meta property="og:image:width" content="{{ \App\Support\SharePicture::WIDTH }}">
        <meta property="og:image:height" content="{{ \App\Support\SharePicture::HEIGHT }}">
        <meta property="og:image:alt" content="{{ $project->localized('title') }}">
    @endpush
@endif
<x-layouts.public :title="$title">
    <div class="public-canvas" x-data="{ plots: @js($plots), selected: null, pick(id) { this.selected = this.plots.find((plot) => plot.id === id) || null }, get plot() { return this.selected } }">
        <div class="mx-auto max-w-7xl space-y-10 px-4 py-10 sm:px-6 sm:py-14 lg:px-8">
            {{-- The project at a glance. --}}
            <header data-reveal class="project-hero" data-test="project-hero">
                <div class="flex flex-wrap items-start justify-between gap-6">
                    <div class="min-w-0">
                        <p class="home-pill">{{ __('projects.kinds.'.$project->kind) }}</p>
                        <h1 class="mt-4 font-display text-4xl font-black leading-tight text-gray-900 sm:text-5xl">{{ $title }}</h1>
                        @if ($location = $project->locationLabel())
                            <p class="mt-3 flex items-center gap-2 text-gray-600">@svg('lucide-map-pin', 'h-5 w-5 text-brand-600', ['aria-hidden' => 'true']){{ $location }}</p>
                        @endif
                    </div>
                    <div class="grid w-full grid-cols-2 gap-2 sm:flex sm:w-auto sm:flex-wrap" data-test="project-actions">
                        @if ($phone)
                            <a href="tel:{{ \App\Support\MobileNumber::normalize($phone) ?? $phone }}" class="home-btn justify-center whitespace-nowrap !gap-1.5 !px-2 text-[12.5px] sm:!gap-[.6rem] sm:!px-[1.6rem] sm:text-sm" data-test="project-call">@svg('lucide-phone', 'h-4 w-4 shrink-0', ['aria-hidden' => 'true']) <span class="sm:hidden">{{ __('projects.call_short') }}</span><span class="hidden sm:inline">{{ __('projects.call', ['phone' => \App\Support\MobileNumber::local($phone)]) }}</span></a>
                        @endif
                        @if ($whatsapp)
                            <a href="https://wa.me/{{ $whatsapp }}?text={{ rawurlencode(__('projects.ask_project', ['project' => $title])) }}" target="_blank" rel="noopener" class="about-btn-outline justify-center whitespace-nowrap !gap-1.5 !px-2 text-[12.5px] sm:!gap-[.6rem] sm:!px-[1.6rem] sm:text-sm" data-test="project-whatsapp">@svg('lucide-message-circle', 'h-4 w-4', ['aria-hidden' => 'true']) {{ __('projects.whatsapp') }}</a>
                        @endif
                        @if ($brochure = $project->brochureUrl())
                            <a href="{{ $brochure }}" class="about-btn-outline col-span-2 justify-center" data-test="project-brochure">@svg('lucide-file-down', 'h-4 w-4', ['aria-hidden' => 'true']) {{ __('projects.brochure') }}</a>
                        @endif
                    </div>
                </div>
                <dl class="mt-8 grid grid-cols-2 gap-3 sm:grid-cols-4" data-test="project-counts">
                    @foreach (['available', 'reserved', 'sold'] as $status)
                        <div class="project-stat {{ $tone[$status] }}">
                            <dd class="text-3xl font-black tabular-nums">{{ $number($counts[$status]) }}</dd>
                            <dt class="mt-1 text-sm font-medium">{{ __('projects.count_label', ['noun' => __('projects.nouns_many.'.$project->kind), 'status' => __('projects.counts.'.$status)]) }}</dt>
                        </div>
                    @endforeach
                    <div class="project-stat">
                        <dd class="text-3xl font-black tabular-nums">{{ $smallest !== null ? __('projects.area', ['area' => $number($smallest)]) : '—' }}</dd>
                        <dt class="mt-1 text-sm font-medium">{{ __('projects.smallest') }}</dt>
                    </div>
                </dl>
            </header>

            {{-- The story first, then what the project offers. --}}
            <section class="grid gap-6 lg:grid-cols-2">
                @if ($description = $project->localized('description'))
                    <div data-reveal class="rounded-3xl border border-gray-200 bg-white p-6 sm:p-8" data-test="project-about">
                        <h2 class="font-display text-2xl font-bold text-gray-900">{{ __('projects.about') }}</h2>
                        <p class="mt-5 whitespace-pre-line leading-loose text-gray-700">{{ $description }}</p>
                        @if ($project->plots->isNotEmpty())<p class="mt-4 text-sm text-gray-500">{{ __('projects.about_hint', ['noun' => $noun]) }}</p>@endif
                    </div>
                @endif
                @if ($features = $project->featureList())
                    <div data-reveal style="--reveal-delay: 120ms" class="rounded-3xl border border-gray-200 bg-white p-6 sm:p-8" data-test="project-features">
                        <h2 class="font-display text-2xl font-bold text-gray-900">{{ __('projects.features') }}</h2>
                        <ul class="mt-5 space-y-3">
                            @foreach ($features as $feature)
                                <li class="flex items-start gap-3 text-gray-700"><span class="mt-0.5 flex h-6 w-6 shrink-0 items-center justify-center rounded-full bg-gradient-to-br from-brand-800 to-brand-600 text-accent" aria-hidden="true">@svg('lucide-check', 'h-3.5 w-3.5')</span>{{ $feature }}</li>
                            @endforeach
                        </ul>
                    </div>
                @endif
            </section>

            {{-- The interactive plan, with the chosen plot beside it. --}}
            @if ($project->plots->isNotEmpty())
                <section id="plan" aria-labelledby="plan-title" class="grid grid-cols-1 items-start gap-6 lg:grid-cols-[minmax(0,1fr)_20rem]" data-test="project-plan">
                    <div data-reveal class="min-w-0 rounded-3xl border border-gray-200 bg-white p-4 sm:p-6">
                        <div class="mb-4 flex flex-wrap items-center justify-between gap-3">
                            <h2 id="plan-title" class="font-display text-2xl font-bold text-gray-900">{{ __('projects.plan_title') }}</h2>
                            <p class="text-sm text-gray-500">{{ __('projects.plan_hint', ['noun' => $noun]) }}</p>
                        </div>
                        @if ($drawn)
                            <div class="relative overflow-hidden rounded-2xl">
                                <img src="{{ $project->planUrl() }}" alt="{{ __('projects.plan_title') }}" class="block w-full" decoding="async">
                                <svg viewBox="0 0 100 100" preserveAspectRatio="none" class="project-plan absolute inset-0 h-full w-full" role="group" aria-label="{{ __('projects.plots') }}">
                                    @foreach ($project->plots as $plot)
                                        <polygon points="{{ collect($plot->shape)->map(fn ($point) => $point[0].','.$point[1])->implode(' ') }}" class="project-plot {{ $tone[$plot->status] }}" :class="selected && selected.id === {{ $plot->id }} && 'is-selected'"
                                                 tabindex="0" role="button" aria-label="{{ $nounTitle }} {{ $plot->number }} · {{ __('projects.statuses.'.$plot->status) }}" @click="pick({{ $plot->id }})" @keydown.enter.prevent="pick({{ $plot->id }})" @keydown.space.prevent="pick({{ $plot->id }})" data-plot="{{ $plot->number }}"></polygon>
                                    @endforeach
                                </svg>
                            </div>
                        @else
                            {{-- The plan drawn from its template, like a printed Saudi plan: plots between labelled streets, with its park, mosque… --}}
                            <div class="-mx-1 overflow-x-auto px-1 pb-2" dir="ltr">
                                <svg viewBox="0 0 {{ $plan['width'] }} {{ $plan['height'] }}" class="project-plan block h-auto w-full min-w-[640px] rounded-2xl lg:min-w-0" role="group" aria-label="{{ __('projects.plots_titles.'.$project->kind) }}" data-test="plan-drawing">
                                    <rect x="0" y="0" width="{{ $plan['width'] }}" height="{{ $plan['height'] }}" rx="22" class="project-plan-ground"></rect>
                                    @foreach ($plan['tiles'] as $tile)
                                        @php(['x' => $x, 'y' => $y, 'w' => $w, 'h' => $h] = $tile)
                                        @php($cx = $x + $w / 2)
                                        @php($cy = $y + $h / 2)
                                        @if ($tile['kind'] === 'street')
                                            <rect x="{{ $x }}" y="{{ $y }}" width="{{ $w }}" height="{{ $h }}" class="project-street {{ $tile['road'] ? 'is-road' : '' }}"></rect>
                                            <text x="{{ $cx }}" y="{{ $cy }}" text-anchor="middle" dominant-baseline="middle" class="project-street-label" style="font-size: {{ $fit($tile['label'], $tile['vertical'] ? $h : $w, min(15, ($tile['vertical'] ? $w : $h) * 0.42)) }}px" @if ($tile['vertical']) transform="rotate(-90 {{ $cx }} {{ $cy }})" @endif>{{ $tile['label'] }}</text>
                                        @elseif ($tile['kind'] === 'amenity')
                                            <rect x="{{ $x }}" y="{{ $y }}" width="{{ $w }}" height="{{ $h }}" class="project-amenity is-{{ $tile['amenity'] }}"></rect>
                                            @if ($tile['label'] !== '')<text x="{{ $cx }}" y="{{ $cy }}" text-anchor="middle" dominant-baseline="middle" class="project-amenity-label is-{{ $tile['amenity'] }}" style="font-size: {{ $fit($tile['label'], $w, 22) }}px">{{ $tile['label'] }}</text>@endif
                                        @elseif ($plot = $tile['plot'])
                                            <g class="project-plot {{ $tone[$plot->status] }}" :class="selected && selected.id === {{ $plot->id }} && 'is-selected'" tabindex="0" role="button"
                                               aria-label="{{ $nounTitle }} {{ $plot->number }} · {{ __('projects.statuses.'.$plot->status) }}" @click="pick({{ $plot->id }})" @keydown.enter.prevent="pick({{ $plot->id }})" @keydown.space.prevent="pick({{ $plot->id }})" data-plot="{{ $plot->number }}">
                                                <rect x="{{ $x }}" y="{{ $y }}" width="{{ $w }}" height="{{ $h }}"></rect>
                                                <text x="{{ $cx }}" y="{{ $cy - 8 }}" text-anchor="middle" dominant-baseline="middle" class="project-plot-number" style="font-size: {{ $fit((string) $plot->number, $w, 26) }}px">{{ $plot->number }}</text>
                                                @if ($plot->area !== null)<text x="{{ $cx }}" y="{{ $cy + 20 }}" text-anchor="middle" dominant-baseline="middle" class="project-plot-area">{{ $number($plot->area) }}</text>@endif
                                            </g>
                                        @else
                                            <rect x="{{ $x }}" y="{{ $y }}" width="{{ $w }}" height="{{ $h }}" class="project-plot-empty"></rect>
                                        @endif
                                    @endforeach
                                </svg>
                            </div>
                            <ul class="mt-3 flex flex-wrap gap-x-5 gap-y-2 text-xs text-gray-600" aria-label="{{ __('projects.plan.legend') }}">
                                @foreach (['available', 'reserved', 'sold'] as $status)
                                    <li class="flex items-center gap-2"><span class="project-swatch {{ $tone[$status] }}" aria-hidden="true"></span>{{ __('projects.statuses.'.$status) }}</li>
                                @endforeach
                            </ul>
                        @endif
                    </div>

                    <aside data-reveal="end" style="--reveal-delay: 150ms" class="min-w-0 space-y-4 lg:sticky lg:top-24">
                        <div class="rounded-3xl border border-gray-200 bg-white p-5" aria-live="polite" data-test="plot-panel">
                            <template x-if="!plot"><p class="text-sm text-gray-500">{{ __('projects.plan_pick', ['noun' => $noun]) }}</p></template>
                            <template x-if="plot">
                                <div>
                                    <p class="text-xs font-semibold text-gray-500">{{ __('projects.plot_number', ['noun' => $noun]) }}</p>
                                    <div class="mt-1 flex items-center justify-between gap-3">
                                        <p class="font-display text-4xl font-black text-gray-900 tabular-nums" x-text="plot.number"></p>
                                        <span class="project-badge" :class="'is-' + plot.status" x-text="plot.status_label"></span>
                                    </div>
                                    <dl class="mt-4 space-y-2 text-sm">
                                        <div x-show="plot.area" class="flex justify-between gap-3"><dt class="text-gray-500">{{ __('projects.admin.fields.area') }}</dt><dd class="font-semibold text-gray-900" x-text="plot.area"></dd></div>
                                        <div x-show="plot.price" class="flex justify-between gap-3"><dt class="text-gray-500">{{ __('projects.price') }}</dt><dd class="font-semibold text-gray-900" x-text="plot.price"></dd></div>
                                    </dl>
                                    <a x-show="plot.ask && plot.status !== 'sold'" :href="plot.ask" target="_blank" rel="noopener" class="home-btn mt-5 w-full justify-center">@svg('lucide-message-circle', 'h-4 w-4', ['aria-hidden' => 'true']) {{ __('projects.ask_plot') }}</a>
                                </div>
                            </template>
                        </div>
                        <ul class="grid grid-cols-3 gap-2" data-test="plan-legend">
                            @foreach (['available', 'reserved', 'sold'] as $status)
                                <li class="project-stat {{ $tone[$status] }} !p-3 text-center">
                                    <span class="block text-xs font-medium">{{ __('projects.statuses.'.$status) }}</span>
                                    <span class="block text-xl font-black tabular-nums">{{ $number($counts[$status]) }}</span>
                                </li>
                            @endforeach
                        </ul>
                        @if ($project->hasLocation())
                            <div class="rounded-3xl border border-gray-200 bg-white p-5" data-test="project-location">
                                <h2 class="font-display text-lg font-bold text-gray-900">{{ __('projects.location') }}</h2>
                                @if ($location = $project->locationLabel())<p class="mt-1 text-sm text-gray-600">{{ $location }}</p>@endif
                                @if ($mapsKey)
                                    <div class="mt-3" x-data="propertyLocation(@js(['key' => $mapsKey, 'lat' => (float) $project->latitude, 'lng' => (float) $project->longitude]))">
                                        <div x-ref="canvas" class="h-56 w-full overflow-hidden rounded-2xl border border-gray-200 bg-gray-100" role="region" aria-label="{{ __('projects.location') }}"></div>
                                    </div>
                                @endif
                                <a href="{{ $project->mapLink() }}" target="_blank" rel="noopener" class="mt-3 inline-flex items-center gap-1.5 text-sm font-medium text-brand-700 underline">@svg('lucide-map', 'h-4 w-4', ['aria-hidden' => 'true']) {{ __('projects.open_map') }}</a>
                            </div>
                        @endif
                    </aside>
                </section>
            @endif

            {{-- Pictures, and the brochure. --}}
            @if ($project->images->isNotEmpty() || $project->brochureUrl())
                <section aria-labelledby="pictures-title" data-test="project-pictures">
                    <div class="flex flex-wrap items-end justify-between gap-3">
                        <h2 id="pictures-title" class="font-display text-2xl font-bold text-gray-900">{{ __('projects.pictures') }}</h2>
                        @if ($brochure = $project->brochureUrl())
                            <a href="{{ $brochure }}" class="inline-flex items-center gap-2 text-sm font-semibold text-brand-700 hover:underline">@svg('lucide-file-down', 'h-4 w-4', ['aria-hidden' => 'true']) {{ $brochureSize ? __('projects.brochure_size', ['size' => $brochureSize]) : __('projects.brochure') }}</a>
                        @endif
                    </div>
                    @if ($project->images->isNotEmpty())
                        <ul class="mt-5 grid grid-cols-2 gap-3 md:grid-cols-4">
                            @foreach ($project->images as $image)
                                <li data-reveal="zoom" style="--reveal-delay: {{ ($loop->index % 4) * 90 }}ms" @class(['overflow-hidden rounded-2xl', 'col-span-2 row-span-2' => $loop->first])>
                                    <a href="{{ $image->url() }}" target="_blank" rel="noopener" class="block h-full"><img src="{{ $image->url(800) }}" alt="" loading="lazy" decoding="async" class="h-full min-h-[10rem] w-full object-cover transition duration-500 hover:scale-105"></a>
                                </li>
                            @endforeach
                        </ul>
                    @endif
                </section>
            @endif

            {{-- Every plot; choosing one shows it on the plan. --}}
            @if ($project->plots->isNotEmpty())
                <section aria-labelledby="plots-title" data-test="project-plots">
                    <h2 id="plots-title" class="font-display text-2xl font-bold text-gray-900">{{ __('projects.plots_titles.'.$project->kind) }}</h2>
                    <ul class="mt-5 grid grid-cols-2 gap-3 sm:grid-cols-4 lg:grid-cols-6">
                        @foreach ($project->plots as $plot)
                            <li>
                                <button type="button" class="project-plot-card {{ $tone[$plot->status] }}" :class="selected && selected.id === {{ $plot->id }} && 'is-selected'"
                                        @click="pick({{ $plot->id }}); document.getElementById('plan').scrollIntoView({ behavior: 'smooth', block: 'start' })">
                                    <span class="block text-xs text-gray-500">{{ $nounTitle }}</span>
                                    <span class="block text-2xl font-black tabular-nums text-gray-900">{{ $plot->number }}</span>
                                    <span class="mt-1 block text-xs text-gray-600">{{ __('projects.plot_line', ['area' => $plot->area !== null ? __('projects.area', ['area' => $number($plot->area)]) : '—', 'status' => __('projects.statuses.'.$plot->status)]) }}</span>
                                </button>
                            </li>
                        @endforeach
                    </ul>
                </section>
            @endif
        </div>
    </div>
</x-layouts.public>
