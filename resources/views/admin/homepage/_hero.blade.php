{{--
    Admin / Homepage / Hero. Its own form, so saving it never changes the site palette.
    $hero holds the saved settings (or the submitted ones after a failed save), $heroLibrary the
    pictures staff can choose. Scenes and per-picture motion are folded to keep the page readable.
--}}
@php
    $libraryValues = array_column($heroLibrary, 'value');
    $field = 'mt-1 w-full rounded-md border-gray-300 text-sm focus:border-brand-500 focus:ring-brand-500';
    $number = 'mt-1 w-full rounded-md border-gray-300 text-sm tabular-nums focus:border-brand-500 focus:ring-brand-500';
    $check = 'rounded border-gray-300 text-brand-600 focus:ring-brand-500';
@endphp

<section aria-labelledby="hero-settings-title" data-test="hero-settings"
         x-data="heroEditor(@js($hero), @js($heroLibrary))">
    <div class="flex flex-wrap items-start justify-between gap-4">
        <div class="max-w-3xl">
            <h2 id="hero-settings-title" class="text-xl font-semibold">{{ __('admin.hero.title') }}</h2>
            <p class="mt-1 text-sm text-gray-600">{{ __('admin.hero.intro') }}</p>
        </div>
        <a href="{{ route('home') }}" target="_blank" rel="noopener" class="text-sm font-medium text-brand-700 underline">{{ __('admin.hero.open_home') }}</a>
    </div>
    @php($heroStatus = ['hero-saved' => 'admin.hero.saved', 'hero-reset' => 'admin.hero.reset_done', 'hero-scene-reset' => 'admin.hero.scene_reset_done'][session('status')] ?? null)
    @if ($heroStatus)
        <p role="status" class="mt-4 rounded-lg bg-green-50 p-3 text-sm text-green-800" data-test="hero-status">{{ __($heroStatus) }}</p>
    @endif

    <div class="mt-6 grid items-start gap-6 xl:grid-cols-[minmax(0,1fr)_28rem]">
        <form method="POST" action="{{ route('admin.homepage.hero.update') }}" enctype="multipart/form-data" class="min-w-0 space-y-6" data-test="hero-form">
            @csrf
            @method('PUT')

            {{-- Common settings --}}
            <fieldset class="space-y-4 rounded-xl border border-gray-200 bg-white p-5">
                <legend class="px-1 text-lg font-semibold">{{ __('admin.hero.common') }}</legend>
                @foreach (['enabled', 'animations', 'autoplay', 'show_scene_buttons', 'show_pause_button'] as $flag)
                    <label class="flex items-start gap-2 text-sm">
                        <input type="hidden" name="{{ $flag }}" value="0">
                        <input type="checkbox" name="{{ $flag }}" value="1" x-model="hero.{{ $flag }}" class="mt-0.5 {{ $check }}">
                        <span>{{ __('admin.hero.'.$flag) }}</span>
                    </label>
                @endforeach
                <p class="text-xs text-gray-500">{{ __('admin.hero.motion_hint') }}</p>
                <div class="max-w-xs">
                    <x-input-label for="hero-duration" :value="__('admin.hero.fields.duration')" />
                    <input id="hero-duration" name="duration" type="number" min="4" max="20" required x-model="hero.duration" class="{{ $number }}">
                </div>
            </fieldset>

            {{-- Background --}}
            <fieldset class="space-y-4 rounded-xl border border-gray-200 bg-white p-5" data-test="hero-logo-settings">
                <legend class="px-1 text-lg font-semibold">{{ __('admin.hero.logo.title') }}</legend>
                <p class="text-sm text-gray-600">{{ __('admin.hero.logo.hint') }}</p>
                @php($heroLogoImage = app(\App\Branding\Hero::class)->resolve($hero['logo']['image'] ?? null))
                <div class="flex flex-wrap items-center gap-4 rounded-lg border border-dashed border-gray-300 p-3" data-test="hero-logo-image-field">
                    <span class="flex h-14 min-w-[7rem] items-center justify-center rounded-md bg-gray-50 px-3">
                        @if ($heroLogoImage)
                            <img src="{{ $heroLogoImage['url'] }}" alt="" class="max-h-10 w-auto">
                        @else
                            <x-brand-mark size="h-8" class="font-display text-lg font-bold text-brand-700" />
                        @endif
                    </span>
                    <div class="min-w-0 flex-1 space-y-1">
                        <x-input-label for="hero-logo-upload" :value="__('admin.hero.logo.image')" />
                        <input id="hero-logo-upload" name="logo_upload" type="file" accept="image/png,image/jpeg,image/webp" class="block text-sm">
                        <p class="text-xs text-gray-500">{{ $heroLogoImage ? __('admin.hero.logo.image_custom') : __('admin.hero.logo.image_site') }}</p>
                        @if ($heroLogoImage)
                            <label class="flex items-center gap-1.5 text-xs text-red-700"><input type="checkbox" name="logo_image_remove" value="1" class="{{ $check }}"> {{ __('admin.hero.logo.image_remove') }}</label>
                        @endif
                        <x-input-error :messages="$errors->get('logo_upload')" />
                    </div>
                </div>
                @foreach (['enabled', 'scroll'] as $flag)
                    <label class="flex items-start gap-2 text-sm">
                        <input type="hidden" name="logo[{{ $flag }}]" value="0">
                        <input type="checkbox" name="logo[{{ $flag }}]" value="1" x-model="hero.logo.{{ $flag }}" class="mt-0.5 {{ $check }}">
                        <span>{{ __('admin.hero.logo.'.$flag) }}</span>
                    </label>
                @endforeach
                <div class="grid gap-4 sm:grid-cols-2">
                    @foreach (['width' => [100, 240], 'target_width' => [32, 96], 'trigger' => [40, 95], 'blur' => [0, 10]] as $key => $range)
                        <div>
                            <x-input-label :for="'hero-logo-'.$key" :value="__('admin.hero.logo.'.$key)" />
                            <input id="hero-logo-{{ $key }}" name="logo[{{ $key }}]" type="number" min="{{ $range[0] }}" max="{{ $range[1] }}" required x-model="hero.logo.{{ $key }}" class="{{ $number }}">
                            <x-input-error :messages="$errors->get('logo.'.$key)" class="mt-1" />
                        </div>
                    @endforeach
                </div>
                <p class="text-xs text-gray-500">{{ __('admin.hero.logo.trigger_hint') }}</p>
            </fieldset>

            <fieldset class="space-y-4 rounded-xl border border-gray-200 bg-white p-5">
                <legend class="px-1 text-lg font-semibold">{{ __('admin.hero.background_title') }}</legend>
                <div class="grid gap-4 sm:grid-cols-2">
                    <div>
                        <x-input-label for="hero-background" :value="__('admin.hero.fields.background')" />
                        <select id="hero-background" name="background" x-model="hero.background" class="{{ $field }}">
                            @unless (in_array($hero['background'], $libraryValues, true))
                                <option value="">{{ __('admin.hero.no_image') }}</option>
                            @endunless
                            @foreach ($heroLibrary as $item)
                                <option value="{{ $item['value'] }}">{{ $item['label'] }}</option>
                            @endforeach
                        </select>
                        @unless (in_array($hero['background'], $libraryValues, true))
                            <p class="mt-1 text-xs text-red-700" data-test="hero-missing">{{ __('admin.hero.missing') }}</p>
                        @endunless
                    </div>
                    <div>
                        <x-input-label for="hero-background-upload" :value="__('admin.hero.fields.background_upload')" />
                        <input id="hero-background-upload" name="background_upload" type="file" accept="image/png,image/jpeg,image/webp" class="mt-1 block w-full text-sm">
                        <p class="mt-1 text-xs text-gray-500">{{ __('admin.hero.fields.background_upload_hint') }}</p>
                    </div>
                </div>
                <div class="grid gap-4 sm:grid-cols-2">
                    @foreach (['desktop', 'mobile'] as $screen)
                        <fieldset>
                            <legend class="text-sm font-medium text-gray-700">{{ __('admin.hero.position_'.$screen) }}</legend>
                            <div class="mt-1 grid grid-cols-2 gap-2">
                                @foreach (['x', 'y'] as $axis)
                                    <label class="text-xs text-gray-600">{{ __('admin.hero.fields.'.$axis) }} (%)
                                        <input name="bg_{{ $screen }}_{{ $axis }}" type="number" min="0" max="100" required x-model="hero.bg_{{ $screen }}_{{ $axis }}" class="{{ $number }}">
                                    </label>
                                @endforeach
                            </div>
                        </fieldset>
                    @endforeach
                </div>
                <p class="text-xs text-gray-500">{{ __('admin.hero.position_hint') }}</p>
                <div class="grid gap-4 sm:grid-cols-2">
                    <div>
                        <x-input-label for="hero-overlay-opacity" :value="__('admin.hero.fields.overlay_opacity')" />
                        <input id="hero-overlay-opacity" name="overlay_opacity" type="number" min="0" max="90" required x-model="hero.overlay_opacity" class="{{ $number }}">
                        <p class="mt-1 text-xs text-gray-500">{{ __('admin.hero.fields.overlay_hint') }}</p>
                    </div>
                </div>
            </fieldset>

            {{-- Common buttons --}}
            <fieldset class="space-y-4 rounded-xl border border-gray-200 bg-white p-5">
                <legend class="px-1 text-lg font-semibold">{{ __('admin.hero.buttons_title') }}</legend>
                <p class="text-sm text-gray-600">{{ __('admin.hero.buttons_hint') }}</p>
                @foreach ([0, 1] as $b)
                    <fieldset class="rounded-lg border border-gray-200 p-4" data-test="hero-button-settings">
                        <legend class="px-1 text-sm font-semibold">{{ __('admin.hero.button', ['number' => $b + 1]) }}</legend>
                        <label class="flex items-center gap-2 text-sm">
                            <input type="hidden" name="buttons[{{ $b }}][enabled]" value="0">
                            <input type="checkbox" name="buttons[{{ $b }}][enabled]" value="1" x-model="hero.buttons[{{ $b }}].enabled" class="{{ $check }}">
                            {{ __('admin.hero.fields.button_enabled') }}
                        </label>
                        <div class="mt-3 grid gap-3 sm:grid-cols-2">
                            <div>
                                <x-input-label :for="'hero-button-'.$b.'-ar'" :value="__('admin.hero.fields.label_ar')" />
                                <input id="hero-button-{{ $b }}-ar" name="buttons[{{ $b }}][label_ar]" type="text" dir="rtl" lang="ar" maxlength="40" x-model="hero.buttons[{{ $b }}].label_ar" class="{{ $field }}">
                            </div>
                            <div>
                                <x-input-label :for="'hero-button-'.$b.'-en'" :value="__('admin.hero.fields.label_en')" />
                                <input id="hero-button-{{ $b }}-en" name="buttons[{{ $b }}][label_en]" type="text" dir="ltr" lang="en" maxlength="40" x-model="hero.buttons[{{ $b }}].label_en" class="{{ $field }}">
                            </div>
                            <div class="sm:col-span-2">
                                <x-input-label :for="'hero-button-'.$b.'-url'" :value="__('admin.hero.fields.url')" />
                                <input id="hero-button-{{ $b }}-url" name="buttons[{{ $b }}][url]" type="text" dir="ltr" maxlength="300" x-model="hero.buttons[{{ $b }}].url" class="{{ $field }}">
                                <p class="mt-1 text-xs text-gray-500">{{ __('admin.hero.fields.url_hint') }}</p>
                            </div>
                            <div>
                                <x-input-label :for="'hero-button-'.$b.'-style'" :value="__('admin.hero.fields.style')" />
                                <select id="hero-button-{{ $b }}-style" name="buttons[{{ $b }}][style]" x-model="hero.buttons[{{ $b }}].style" class="{{ $field }}">
                                    @foreach (['primary', 'secondary'] as $style)
                                        <option value="{{ $style }}">{{ __('admin.hero.styles.'.$style) }}</option>
                                    @endforeach
                                </select>
                            </div>
                            <div>
                                <x-input-label :for="'hero-button-'.$b.'-action'" :value="__('admin.hero.fields.action')" />
                                <select id="hero-button-{{ $b }}-action" name="buttons[{{ $b }}][action]" x-model="hero.buttons[{{ $b }}].action" class="{{ $field }}">
                                    @foreach (['link', 'video'] as $action)
                                        <option value="{{ $action }}">{{ __('admin.hero.actions.'.$action) }}</option>
                                    @endforeach
                                </select>
                            </div>
                            <div class="sm:col-span-2" x-show="hero.buttons[{{ $b }}].action === 'video'">
                                <x-input-label :for="'hero-button-'.$b.'-video'" :value="__('admin.hero.fields.video_url')" />
                                <input id="hero-button-{{ $b }}-video" name="buttons[{{ $b }}][video_url]" type="url" dir="ltr" maxlength="300" placeholder="https://www.youtube.com/watch?v=…" x-model="hero.buttons[{{ $b }}].video_url" class="{{ $field }}">
                                <p class="mt-1 text-xs text-gray-500">{{ __('admin.hero.fields.video_hint') }}</p>
                                <x-input-error :messages="$errors->get('buttons.'.$b.'.video_url')" class="mt-1" />
                            </div>
                            <label class="flex items-center gap-2 self-end pb-2 text-sm">
                                <input type="hidden" name="buttons[{{ $b }}][new_tab]" value="0">
                                <input type="checkbox" name="buttons[{{ $b }}][new_tab]" value="1" x-model="hero.buttons[{{ $b }}].new_tab" class="{{ $check }}">
                                {{ __('admin.hero.fields.new_tab') }}
                            </label>
                        </div>
                    </fieldset>
                @endforeach
            </fieldset>

            {{-- Colours: scoped to the hero, never the rest of the site --}}
            <fieldset class="space-y-4 rounded-xl border border-gray-200 bg-white p-5">
                <legend class="px-1 text-lg font-semibold">{{ __('admin.hero.colors_title') }}</legend>
                <p class="text-sm text-gray-600">{{ __('admin.hero.colors_hint') }}</p>
                <div class="grid gap-4 sm:grid-cols-2">
                    @foreach (array_keys(\App\Branding\Hero::COLORS) as $color)
                        <div>
                            <x-input-label :for="'hero-color-'.$color" :value="__('admin.hero.colors.'.$color)" />
                            <div class="mt-1 flex gap-2">
                                <input type="color" x-model="hero.colors.{{ $color }}" aria-label="{{ __('admin.hero.colors.'.$color) }}" class="h-10 w-12 shrink-0 cursor-pointer rounded border border-gray-200">
                                <input id="hero-color-{{ $color }}" name="colors[{{ $color }}]" type="text" dir="ltr" required pattern="#[0-9a-fA-F]{6}" maxlength="7" x-model="hero.colors.{{ $color }}" class="min-w-0 flex-1 rounded-md border-gray-300 text-sm focus:border-brand-500 focus:ring-brand-500">
                            </div>
                        </div>
                    @endforeach
                </div>
            </fieldset>

            {{-- Scenes --}}
            <div class="space-y-3">
                <h3 class="text-lg font-semibold">{{ __('admin.hero.scenes_title') }}</h3>
                @foreach ($hero['scenes'] as $s => $scene)
                    <details class="rounded-xl border border-gray-200 bg-white" @if ($s === 0) open @endif data-test="hero-scene-settings">
                        <summary class="flex cursor-pointer items-center justify-between gap-3 p-4 font-semibold">
                            <span>{{ __('admin.hero.scene', ['number' => $s + 1]) }} · <span x-text="hero.scenes[{{ $s }}].name"></span></span>
                            <span class="rounded-full px-2 py-0.5 text-xs font-medium" :class="hero.scenes[{{ $s }}].enabled ? 'bg-green-50 text-green-800' : 'bg-gray-100 text-gray-600'"
                                  x-text="hero.scenes[{{ $s }}].enabled ? @js(__('admin.hero.scene_enabled')) : @js(__('admin.hero.scene_disabled'))"></span>
                        </summary>
                        <div class="space-y-4 border-t border-gray-100 p-4">
                            <div class="grid gap-3 sm:grid-cols-[minmax(0,1fr)_7rem]">
                                <div>
                                    <x-input-label :for="'hero-scene-'.$s.'-name'" :value="__('admin.hero.fields.name')" />
                                    <input id="hero-scene-{{ $s }}-name" name="scenes[{{ $s }}][name]" type="text" required maxlength="60" x-model="hero.scenes[{{ $s }}].name" class="{{ $field }}">
                                </div>
                                <div>
                                    <x-input-label :for="'hero-scene-'.$s.'-order'" :value="__('admin.hero.fields.order')" />
                                    <input id="hero-scene-{{ $s }}-order" name="scenes[{{ $s }}][order]" type="number" min="1" max="{{ \App\Branding\Hero::SCENES }}" required x-model="hero.scenes[{{ $s }}].order" class="{{ $number }}">
                                </div>
                            </div>
                            <label class="flex items-center gap-2 text-sm">
                                <input type="hidden" name="scenes[{{ $s }}][enabled]" value="0">
                                <input type="checkbox" name="scenes[{{ $s }}][enabled]" value="1" x-model="hero.scenes[{{ $s }}].enabled" class="{{ $check }}">
                                {{ __('admin.hero.fields.scene_enabled') }}
                            </label>
                            <div class="grid gap-3 sm:grid-cols-2">
                                @foreach (['ar' => 'rtl', 'en' => 'ltr'] as $lang => $dir)
                                    <div class="space-y-3">
                                        <div>
                                            <x-input-label :for="'hero-scene-'.$s.'-title-'.$lang" :value="__('admin.hero.fields.title_'.$lang)" />
                                            <input id="hero-scene-{{ $s }}-title-{{ $lang }}" name="scenes[{{ $s }}][title_{{ $lang }}]" type="text" dir="{{ $dir }}" lang="{{ $lang }}" maxlength="120" x-model="hero.scenes[{{ $s }}].title_{{ $lang }}" class="{{ $field }}">
                                        </div>
                                        <div>
                                            <x-input-label :for="'hero-scene-'.$s.'-description-'.$lang" :value="__('admin.hero.fields.description_'.$lang)" />
                                            <textarea id="hero-scene-{{ $s }}-description-{{ $lang }}" name="scenes[{{ $s }}][description_{{ $lang }}]" rows="3" dir="{{ $dir }}" lang="{{ $lang }}" maxlength="300" x-model="hero.scenes[{{ $s }}].description_{{ $lang }}" class="{{ $field }}"></textarea>
                                        </div>
                                    </div>
                                @endforeach
                            </div>

                            <details class="rounded-lg border border-gray-200 p-3" @if ($scene['descent']['enabled']) open @endif data-test="hero-descent-settings">
                                <summary class="cursor-pointer text-sm font-semibold">{{ __('admin.hero.descent_title') }}</summary>
                                <div class="mt-3 space-y-3">
                                    @foreach (['enabled' => 'descent_enabled', 'mobile' => 'descent_mobile'] as $flag => $label)
                                        <label class="flex items-start gap-2 text-sm">
                                            <input type="hidden" name="scenes[{{ $s }}][descent][{{ $flag }}]" value="0">
                                            <input type="checkbox" name="scenes[{{ $s }}][descent][{{ $flag }}]" value="1" x-model="hero.scenes[{{ $s }}].descent.{{ $flag }}" class="mt-0.5 {{ $check }}">
                                            <span>{{ __('admin.hero.fields.'.$label) }}</span>
                                        </label>
                                    @endforeach
                                    <div class="grid gap-3 sm:grid-cols-2">
                                        @foreach (['range' => [40, 150], 'travel' => [50, 200], 'blur' => [0, 12]] as $key => [$min, $max])
                                            <label class="text-xs text-gray-600">{{ __('admin.hero.fields.descent_'.$key) }}
                                                <input name="scenes[{{ $s }}][descent][{{ $key }}]" type="number" min="{{ $min }}" max="{{ $max }}" required x-model="hero.scenes[{{ $s }}].descent.{{ $key }}" class="{{ $number }}">
                                            </label>
                                        @endforeach
                                    </div>
                                    <p class="text-xs text-gray-500">{{ __('admin.hero.fields.descent_hint') }}</p>
                                </div>
                            </details>

                            <div>
                                <h4 class="font-semibold">{{ __('admin.hero.elements_title') }}</h4>
                                <p class="text-xs text-gray-500">{{ __('admin.hero.elements_hint') }}</p>
                                <div class="mt-3 space-y-3">
                                    @foreach ($scene['elements'] as $e => $element)
                                        @php($base = "scenes[{$s}][elements][{$e}]")
                                        @php($model = "hero.scenes[{$s}].elements[{$e}]")
                                        @php($missing = filled($element['asset']) && ! in_array($element['asset'], $libraryValues, true))
                                        <fieldset class="rounded-lg border border-gray-200 p-3" data-test="hero-element-settings">
                                            <legend class="px-1 text-sm font-semibold">{{ __('admin.hero.element', ['number' => $e + 1]) }} · {{ __('admin.hero.roles.'.($element['role'] ?? 'element')) }}</legend>
                                            <div class="flex flex-wrap items-start gap-3">
                                                <span class="flex h-14 w-14 shrink-0 items-center justify-center overflow-hidden rounded-md bg-gray-100">
                                                    <img x-show="imageUrl({{ $model }}.asset)" :src="imageUrl({{ $model }}.asset)" alt="" class="max-h-full max-w-full object-contain">
                                                </span>
                                                <div class="min-w-[12rem] flex-1">
                                                    <x-input-label :for="'hero-el-'.$s.'-'.$e" :value="__('admin.hero.fields.asset')" />
                                                    <select id="hero-el-{{ $s }}-{{ $e }}" name="{{ $base }}[asset]" x-model="{{ $model }}.asset" class="{{ $field }}">
                                                        <option value="">{{ __('admin.hero.no_image') }}</option>
                                                        @foreach ($heroLibrary as $item)
                                                            <option value="{{ $item['value'] }}">{{ $item['label'] }}</option>
                                                        @endforeach
                                                    </select>
                                                    @if ($missing)
                                                        <p class="mt-1 text-xs text-red-700" data-test="hero-missing">{{ __('admin.hero.missing') }}</p>
                                                    @endif
                                                </div>
                                                <div class="min-w-[12rem] flex-1">
                                                    <x-input-label :for="'hero-el-upload-'.$s.'-'.$e" :value="__('admin.hero.upload')" />
                                                    <input id="hero-el-upload-{{ $s }}-{{ $e }}" name="{{ $base }}[upload]" type="file" accept="image/png,image/webp" class="mt-1 block w-full text-xs">
                                                    <p class="mt-1 text-xs text-gray-500">{{ __('admin.hero.upload_hint') }}</p>
                                                </div>
                                            </div>
                                            <div class="mt-3 grid grid-cols-2 gap-2 sm:grid-cols-4">
                                                @foreach (['x' => [0, 100], 'y' => [0, 100], 'w' => [5, 100], 'z' => [1, 10]] as $key => [$min, $max])
                                                    <label class="text-xs text-gray-600">{{ __('admin.hero.fields.'.$key) }}{{ $key === 'z' ? '' : ' (%)' }}
                                                        <input name="{{ $base }}[{{ $key }}]" type="number" min="{{ $min }}" max="{{ $max }}" required x-model="{{ $model }}.{{ $key }}" class="{{ $number }}">
                                                    </label>
                                                @endforeach
                                            </div>
                                            <div class="mt-3 flex flex-wrap gap-4 text-sm">
                                                @foreach (['mobile', 'float'] as $flag)
                                                    <label class="flex items-center gap-2">
                                                        <input type="hidden" name="{{ $base }}[{{ $flag }}]" value="0">
                                                        <input type="checkbox" name="{{ $base }}[{{ $flag }}]" value="1" x-model="{{ $model }}.{{ $flag }}" class="{{ $check }}">
                                                        {{ __('admin.hero.fields.'.$flag) }}
                                                    </label>
                                                @endforeach
                                            </div>
                                            <details class="mt-3">
                                                <summary class="cursor-pointer text-xs font-medium text-brand-700">{{ __('admin.hero.advanced') }}</summary>
                                                <div class="mt-2 grid grid-cols-2 gap-2 sm:grid-cols-3">
                                                    <label class="text-xs text-gray-600">{{ __('admin.hero.fields.enter') }}
                                                        <select name="{{ $base }}[enter]" x-model="{{ $model }}.enter" class="{{ $field }}">
                                                            @foreach (array_keys(\App\Branding\Hero::ENTRANCES) as $entrance)
                                                                <option value="{{ $entrance }}">{{ __('admin.hero.entrances.'.$entrance) }}</option>
                                                            @endforeach
                                                        </select>
                                                    </label>
                                                    <label class="text-xs text-gray-600">{{ __('admin.hero.fields.anchor') }}
                                                        <select name="{{ $base }}[anchor]" x-model="{{ $model }}.anchor" class="{{ $field }}">
                                                            @foreach (\App\Branding\Hero::ANCHORS as $anchor)
                                                                <option value="{{ $anchor }}">{{ __('admin.hero.anchors.'.$anchor) }}</option>
                                                            @endforeach
                                                        </select>
                                                    </label>
                                                    <label class="flex items-center gap-2 self-end pb-2 text-xs text-gray-600">
                                                        <input type="hidden" name="{{ $base }}[descend]" value="0">
                                                        <input type="checkbox" name="{{ $base }}[descend]" value="1" x-model="{{ $model }}.descend" class="{{ $check }}">
                                                        {{ __('admin.hero.fields.descend') }}
                                                    </label>
                                                    @foreach (['delay' => [0, 3000, 50], 'enter_duration' => [200, 2000, 50], 'enter_distance' => [0, 80, 1], 'scroll_drift' => [-300, 300, 10], 'float_x' => [-20, 20, 1], 'float_y' => [-20, 20, 1], 'float_rotate' => [-5, 5, 0.5], 'float_seconds' => [2, 12, 0.5]] as $key => [$min, $max, $step])
                                                        <label class="text-xs text-gray-600">{{ __('admin.hero.fields.'.$key) }}
                                                            <input name="{{ $base }}[{{ $key }}]" type="number" min="{{ $min }}" max="{{ $max }}" step="{{ $step }}" required x-model="{{ $model }}.{{ $key }}" class="{{ $number }}">
                                                        </label>
                                                    @endforeach
                                                </div>
                                            </details>
                                        </fieldset>
                                    @endforeach
                                </div>
                            </div>
                            <x-secondary-button type="submit" form="hero-scene-reset-{{ $s }}" data-test="hero-scene-reset"
                                                @click="if (!confirm({{ \Illuminate\Support\Js::from(__('admin.hero.reset_scene_confirm')) }})) { $event.preventDefault(); }">
                                {{ __('admin.hero.reset_scene') }}
                            </x-secondary-button>
                        </div>
                    </details>
                @endforeach
            </div>

            <x-primary-button>{{ __('admin.hero.save') }}</x-primary-button>
        </form>
        {{-- Forms cannot nest: each scene's reset button submits one of these by its form attribute. --}}
        @foreach ($hero['scenes'] as $s => $scene)
            <form id="hero-scene-reset-{{ $s }}" method="POST" action="{{ route('admin.homepage.hero.scene.reset', $s) }}" hidden>@csrf</form>
        @endforeach

        {{-- Preview: the chosen scene, Arabic layout, with the colours and positions being edited. --}}
        <aside class="space-y-3 xl:sticky xl:top-6">
            <div class="flex flex-wrap items-center justify-between gap-3">
                <h3 class="font-semibold">{{ __('admin.hero.preview') }}</h3>
                <select x-model.number="previewScene" aria-label="{{ __('admin.hero.scenes_title') }}" class="rounded-md border-gray-300 text-sm">
                    @foreach ($hero['scenes'] as $s => $scene)
                        <option value="{{ $s }}">{{ __('admin.hero.scene', ['number' => $s + 1]) }}</option>
                    @endforeach
                </select>
            </div>
            <div class="relative aspect-[16/10] overflow-hidden rounded-xl border border-gray-200 bg-cream" dir="rtl" lang="ar" data-test="hero-preview">
                <img x-show="imageUrl(hero.background)" :src="imageUrl(hero.background)" alt="" class="absolute inset-0 h-full w-full object-cover"
                     :style="{ objectPosition: `${hero.bg_desktop_x}% ${hero.bg_desktop_y}%` }">
                <div class="absolute inset-0" :style="{ backgroundColor: hero.colors.overlay, opacity: hero.overlay_opacity / 100 }"></div>
                <div class="absolute inset-y-0 end-[3%] my-auto aspect-[5/4] w-[50%]">
                    <template x-for="(element, index) in previewElements('center')" :key="index">
                        <img :src="imageUrl(element.asset)" alt="" class="absolute" :style="elementStyle(element)">
                    </template>
                </div>
                {{-- Pictures anchored to the bottom stand on the hero's lower edge, as on the home page. --}}
                <div class="absolute bottom-0 end-[3%] top-[6%] w-[50%]">
                    <template x-for="(element, index) in previewElements('bottom')" :key="index">
                        <img :src="imageUrl(element.asset)" alt="" class="absolute" :style="elementStyle(element)">
                    </template>
                </div>
                <div class="absolute inset-y-0 start-[5%] flex w-[42%] flex-col justify-center gap-2">
                    <div x-show="hero.logo.enabled" class="brand-transfer-slot" :style="{ width: `${Number(hero.logo.width) * 0.38}px` }">
                        <x-brand-mark size="h-full" class="brand-transfer-mark" />
                    </div>
                    <p class="text-base font-bold leading-snug" :style="{ color: hero.colors.title }" x-text="scene.title_ar"></p>
                    <p class="text-[0.6rem] leading-relaxed" :style="{ color: hero.colors.description }" x-text="scene.description_ar"></p>
                    <div class="mt-1 flex flex-wrap gap-1.5">
                        <template x-for="(button, index) in hero.buttons" :key="index">
                            <span x-show="button.enabled" class="rounded-full border px-2.5 py-1 text-[0.6rem] font-semibold" :style="buttonStyle(button)" x-text="button.label_ar"></span>
                        </template>
                    </div>
                </div>
            </div>
            <p class="text-xs text-gray-500">{{ __('admin.hero.preview_hint') }}</p>
            <form method="POST" action="{{ route('admin.homepage.hero.reset') }}" x-data @submit="if (!confirm(@js(__('admin.hero.reset_confirm')))) { $event.preventDefault(); }">
                @csrf
                <x-secondary-button type="submit" data-test="hero-reset">{{ __('admin.hero.reset') }}</x-secondary-button>
            </form>
        </aside>
    </div>
</section>
