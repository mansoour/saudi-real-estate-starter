<x-layouts.admin :title="__('admin.homepage.title')">
    <p class="max-w-3xl text-sm text-gray-600">{{ __('admin.homepage.intro') }}</p>
    <x-input-error :messages="$errors->all()" class="mt-4" />

    @php
        $tabs = ['hero' => ['label' => __('admin.homepage.tab_names.hero_editor'), 'icon' => 'image']];
        foreach (\App\Branding\Homepage::SECTIONS as $section) {
            $tabs['section-'.$section] = ['label' => __('admin.homepage.tab_names.'.$section), 'dot' => (bool) $homepage->section($section)['enabled']];
        }
    @endphp
    <x-admin.tabs id="homepage" :label="__('admin.homepage.sections')" :tabs="$tabs">
    <x-admin.tab-panel name="hero">
    @include('admin.homepage._hero')
    </x-admin.tab-panel>

        @foreach (\App\Branding\Homepage::SECTIONS as $section)
            @php
                $settings = $homepage->section($section);
            @endphp
            <x-admin.tab-panel :name="'section-'.$section">
            <div class="rounded-xl border border-gray-200 bg-white">
                <div class="flex items-center justify-between gap-4 p-5 font-semibold">
                    <h2>{{ __('admin.homepage.names.'.$section) }}</h2>
                    <span class="text-xs font-normal text-gray-500">{{ __('admin.homepage.'.($settings['enabled'] ? 'active' : 'inactive')) }}</span>
                </div>
                @if (session('homepage_saved') === $section)
                    <p role="status" class="mx-5 mb-4 rounded-lg bg-green-50 p-3 text-sm text-green-800">{{ __('admin.homepage.saved') }}</p>
                @endif
                <form method="POST" action="{{ route('admin.homepage.sections.update', $section) }}" enctype="multipart/form-data" class="space-y-5 border-t border-gray-200 p-5" data-test="homepage-section-{{ $section }}">
                    @csrf
                    @method('PUT')
                    <label class="flex items-center gap-2 text-sm">
                        <input type="hidden" name="enabled" value="0">
                        <input type="checkbox" name="enabled" value="1" @checked($settings['enabled']) class="rounded border-gray-300 text-brand-600">
                        {{ __('admin.homepage.enabled') }}
                    </label>

                    @if ($section === 'hero')
                        <p class="text-sm text-gray-600">{{ __('admin.homepage.hero_hint') }}</p>
                    @endif
                    @if (in_array($section, \App\Branding\Homepage::IMAGE_SECTIONS, true))
                        @foreach ($homepage->slots($section) as $slot)
                            @php
                                $sectionImage = $homepage->image($section, $slot);
                                $field = $slot;
                            @endphp
                            <fieldset class="space-y-3 rounded-lg border border-gray-200 p-4" data-test="homepage-image-{{ $section }}{{ $slot === 'image' ? '' : '-'.$slot }}">
                                <legend class="px-1 text-sm font-semibold">{{ $section === 'hero' ? __('admin.homepage.image.hero_slide', ['number' => $loop->iteration]) : __('admin.homepage.image.'.$section) }}</legend>
                                @if ($loop->first)
                                    <p class="text-xs text-gray-500">{{ __('admin.homepage.image.hint_'.$section) }}</p>
                                @endif
                                @if ($sectionImage)
                                    <img src="{{ $sectionImage['url'] }}" alt="" class="h-32 rounded-lg object-cover">
                                    @if ($sectionImage['uploaded'])
                                        <label class="flex items-center gap-2 text-sm">
                                            <input type="checkbox" name="remove_{{ $field }}" value="1" class="rounded border-gray-300">
                                            {{ __('admin.homepage.image.remove') }}
                                        </label>
                                    @else
                                        <p class="text-xs text-gray-500">{{ __('admin.homepage.image.default') }}</p>
                                    @endif
                                @endif
                                <label class="block text-sm" for="image-{{ $section }}-{{ $field }}">{{ __('admin.homepage.image.upload') }}</label>
                                <input id="image-{{ $section }}-{{ $field }}" type="file" name="{{ $field }}" accept="image/png,image/jpeg,image/webp" class="block w-full text-sm">
                                <x-input-error :messages="$errors->get($field)" />
                            </fieldset>
                        @endforeach
                        @if ($section === 'hero')
                            <label class="flex items-center gap-2 text-sm">
                                <input type="hidden" name="mirror" value="0">
                                <input type="checkbox" name="mirror" value="1" @checked(old('mirror', $settings['mirror'])) class="rounded border-gray-300 text-brand-600">
                                {{ __('admin.homepage.image.mirror') }}
                            </label>
                        @endif
                        @if ($section === 'hero')
                            <div>
                                <x-input-label for="hero-video" :value="__('admin.homepage.video_url')" />
                                <input id="hero-video" type="url" name="video_url" maxlength="300" dir="ltr" value="{{ old('video_url', $settings['video_url']) }}" placeholder="https://youtu.be/..." class="mt-1 w-full rounded-md border-gray-300 text-sm">
                                <p class="mt-1 text-xs text-gray-500">{{ __('admin.homepage.video_hint') }}</p>
                                <x-input-error :messages="$errors->get('video_url')" class="mt-1" />
                            </div>
                        @endif
                    @endif
                    @if ($section === 'about')
                        {{-- Which of the two About layouts the home page shows. --}}
                        <fieldset class="space-y-2" data-test="about-layout">
                            <legend class="text-sm font-medium text-gray-700">{{ __('admin.homepage.about_layout.label') }}</legend>
                            <div class="grid gap-3 sm:grid-cols-2">
                                @foreach (\App\Branding\Homepage::ABOUT_LAYOUTS as $layout)
                                    <label class="flex cursor-pointer items-start gap-3 rounded-xl border border-gray-200 p-4 has-[:checked]:border-brand-600 has-[:checked]:bg-brand-50">
                                        <input type="radio" name="layout" value="{{ $layout }}" @checked(old('layout', $settings['layout'] ?? 'card') === $layout) class="mt-0.5 border-gray-300 text-brand-600">
                                        <span>
                                            <span class="block text-sm font-semibold text-gray-900">{{ __('admin.homepage.about_layout.'.$layout) }}</span>
                                            <span class="block text-xs text-gray-500">{{ __('admin.homepage.about_layout.'.$layout.'_hint') }}</span>
                                        </span>
                                    </label>
                                @endforeach
                            </div>
                        </fieldset>
                    @endif
                    @if (in_array($section, ['about', 'projects', 'properties', 'services', 'cities'], true))
                        <p class="text-sm text-gray-600">{{ __('admin.homepage.section_hints.'.$section) }}</p>
                    @endif
                    @if ($section === 'banner')
                        <p class="text-sm text-gray-600">{{ __('admin.homepage.banner_hint') }}</p>
                        <div class="grid gap-5 lg:grid-cols-2">
                            @foreach (['ar', 'en'] as $bannerLocale)
                                @php($preview = $homepage->banner($bannerLocale))
                                <fieldset class="space-y-3 rounded-xl border border-gray-200 p-4">
                                    <legend class="px-1 text-sm font-semibold">{{ __('admin.homepage.banner_'.$bannerLocale) }}</legend>
                                    @if ($preview)
                                        <img src="{{ $preview['url'] }}" alt="" width="{{ $preview['width'] }}" height="{{ $preview['height'] }}" class="max-h-40 w-full rounded-lg object-contain">
                                        <label class="flex items-center gap-2 text-sm">
                                            <input type="checkbox" name="remove_{{ $bannerLocale }}" value="1" class="rounded border-gray-300 text-brand-600">
                                            {{ __('admin.homepage.banner_remove') }}
                                        </label>
                                    @endif
                                    <label class="block text-sm" for="banner-{{ $bannerLocale }}">{{ __('admin.homepage.banner_upload') }}</label>
                                    <input id="banner-{{ $bannerLocale }}" type="file" name="banner_{{ $bannerLocale }}" accept="image/png,image/jpeg,image/webp" class="block w-full text-sm">
                                    <x-input-label :for="'banner-url-'.$bannerLocale" :value="__('admin.homepage.banner_url')" />
                                    <input id="banner-url-{{ $bannerLocale }}" type="text" name="banner_{{ $bannerLocale }}_url" maxlength="500" dir="ltr" value="{{ old('banner_'.$bannerLocale.'_url', $settings['links'][$bannerLocale] ?? '') }}" placeholder="/pricing or https://example.com" class="w-full rounded-md border-gray-300 text-sm">
                                </fieldset>
                            @endforeach
                        </div>
                    @endif
                    @if ($section === 'stats')
                        <p class="text-sm text-gray-600">{{ __('admin.homepage.stats_hint') }}</p>
                        <label class="flex items-center gap-2 text-sm">
                            <input type="hidden" name="animate" value="0">
                            <input type="checkbox" name="animate" value="1" @checked($settings['animate']) class="rounded border-gray-300 text-brand-600">
                            {{ __('admin.homepage.animate') }}
                        </label>
                        <fieldset class="space-y-3" data-test="stats-figures">
                            <legend class="mb-1 text-sm font-medium">{{ __('admin.homepage.metrics') }}</legend>
                            <p class="text-xs text-gray-500">{{ __('admin.homepage.figures_hint') }}</p>
                            @foreach ($homepage->statFigures() as $metric => $figure)
                                <div class="flex flex-wrap items-center gap-3 rounded-lg border border-gray-200 p-3 text-sm" x-data="{ mode: @js(old('figures.'.$metric.'.mode', $figure['mode'])) }">
                                    <label class="flex min-w-40 items-center gap-2 font-medium">
                                        <input type="checkbox" name="metrics[]" value="{{ $metric }}" @checked(in_array($metric, $settings['metrics'])) class="rounded border-gray-300 text-brand-600">
                                        {{ __('public.home.stats.'.$metric) }}
                                    </label>
                                    <label class="text-xs text-gray-600">{{ __('admin.homepage.figure_mode') }}
                                        <select name="figures[{{ $metric }}][mode]" x-model="mode" class="mt-1 block rounded-md border-gray-300 text-sm">
                                            @foreach (\App\Branding\Homepage::STAT_MODES as $mode)
                                                <option value="{{ $mode }}">{{ __('admin.homepage.figure_modes.'.$mode) }}</option>
                                            @endforeach
                                        </select>
                                    </label>
                                    <label class="text-xs text-gray-600" x-show="mode !== 'live'" x-cloak>{{ __('admin.homepage.figure_value') }}
                                        <input type="number" min="0" max="1000000000" name="figures[{{ $metric }}][value]" value="{{ old('figures.'.$metric.'.value', $figure['value']) }}" class="mt-1 block w-36 rounded-md border-gray-300 text-sm">
                                    </label>
                                    <x-input-error :messages="$errors->get('figures.'.$metric.'.value')" class="w-full" />
                                </div>
                            @endforeach
                        </fieldset>
                    @endif
                    @if ($section === 'final')
                        @php($finalBackground = $homepage->finalBackground())
                        <fieldset class="space-y-3 rounded-lg border border-gray-200 p-4" data-test="final-background">
                            <legend class="px-1 text-sm font-semibold">{{ __('admin.homepage.final_background') }}</legend>
                            <p class="text-xs text-gray-500">{{ __('admin.homepage.final_background_hint') }}</p>
                            @if ($finalBackground)
                                <img src="{{ $finalBackground['url'] }}" alt="" class="h-28 rounded-lg object-cover">
                                <label class="flex items-center gap-2 text-sm">
                                    <input type="checkbox" name="remove_background" value="1" class="rounded border-gray-300">
                                    {{ __('admin.homepage.final_background_remove') }}
                                </label>
                            @endif
                            <label class="block text-sm" for="final-background">{{ __('admin.homepage.final_background_upload') }}</label>
                            <input id="final-background" type="file" name="background" accept="image/png,image/jpeg,image/webp" class="block w-full text-sm">
                            <x-input-error :messages="$errors->get('background')" />
                            <label class="block text-sm" for="final-overlay">{{ __('admin.homepage.final_overlay') }}</label>
                            <input id="final-overlay" type="number" name="overlay" min="0" max="90" value="{{ old('overlay', $settings['overlay']) }}" class="block w-24 rounded-md border-gray-300 text-sm">
                            <p class="text-xs text-gray-500">{{ __('admin.homepage.final_overlay_hint') }}</p>
                        </fieldset>
                    @endif
                    @if ($section === 'faq')
                        <a href="{{ route('admin.faqs.index') }}" class="text-sm text-brand-700 underline">{{ __('admin.homepage.manage_faq') }}</a>
                    @endif
                    @if ($section === 'testimonials')
                        <a href="{{ route('admin.testimonials.index') }}" class="text-sm text-brand-700 underline">{{ __('admin.homepage.manage_reviews') }}</a>
                        <label class="flex items-center gap-2 text-sm">
                            <input type="hidden" name="show_samples" value="0">
                            <input type="checkbox" name="show_samples" value="1" @checked($settings['show_samples']) class="rounded border-gray-300 text-brand-600">
                            {{ __('admin.homepage.show_review_samples') }}
                        </label>
                    @endif
                    @if ($section !== 'banner')<p class="text-xs text-gray-500">{{ __('admin.homepage.text_hint') }}</p>@endif
                    <div class="grid gap-5 lg:grid-cols-2">
                        @foreach ($homepage->copyKeys($section) as $key)
                            @php($field = $homepage->field($key))
                            <x-admin.localized-field :name="'texts['.$field.']'" :label="__($key)" :value="$settings['texts'][$field] ?? []" textarea :rows="2" />
                        @endforeach
                    </div>
                    <x-primary-button>{{ __('admin.homepage.save') }}</x-primary-button>
                </form>
            </div>
            </x-admin.tab-panel>
        @endforeach
    </x-admin.tabs>
</x-layouts.admin>
