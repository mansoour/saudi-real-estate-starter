<section>
    <p class="max-w-3xl text-sm text-gray-600">{{ __('admin.styling.intro') }}</p>
    @if (session('status') === 'styling-saved')
        <p role="status" class="mt-4 rounded-lg bg-green-50 p-3 text-sm text-green-800">{{ __('admin.styling.saved') }}</p>
    @endif
    @if (old('light') !== null)<x-input-error :messages="$errors->all()" class="mt-4" />@endif

    <div class="mt-6 grid items-start gap-6 xl:grid-cols-2" x-data="stylingEditor(@js(['light' => old('light', $styling['light']), 'dark' => old('dark', $styling['dark']), 'fonts' => old('fonts', $styling['fonts'])]), @js(\App\Branding\Styling::LOCAL_FONTS), @js(\App\Branding\Styling::GOOGLE_WEIGHTS))">
        <form method="POST" action="{{ route('admin.branding.styling.update') }}" class="space-y-6">
            @csrf
            @method('PUT')
            @foreach (['light', 'dark'] as $mode)
                <section class="rounded-xl border border-gray-200 bg-white p-5">
                    <h2 class="text-lg font-semibold">{{ __('admin.styling.'.$mode) }}</h2>
                    <div class="mt-4 grid gap-4 sm:grid-cols-2">
                        @foreach ($defaults[$mode] as $name => $hex)
                            <div>
                                <x-input-label :for="$mode.'-'.$name" :value="__('admin.styling.colors.'.$name)" />
                                <div class="mt-1 flex gap-2">
                                    <input type="color" x-model="values.{{ $mode }}.{{ $name }}" value="{{ old($mode.'.'.$name, $styling[$mode][$name]) }}" aria-label="{{ __('admin.styling.colors.'.$name) }}" class="h-10 w-12 shrink-0 cursor-pointer rounded border border-gray-200">
                                    <input id="{{ $mode }}-{{ $name }}" name="{{ $mode }}[{{ $name }}]" type="text" dir="ltr" required pattern="#[0-9a-fA-F]{6}" maxlength="7" x-model="values.{{ $mode }}.{{ $name }}" value="{{ old($mode.'.'.$name, $styling[$mode][$name]) }}" class="min-w-0 flex-1 rounded-md border-gray-300 text-sm focus:border-brand-500 focus:ring-brand-500">
                                </div>
                            </div>
                        @endforeach
                    </div>
                </section>
            @endforeach
            <section class="space-y-4 rounded-xl border border-gray-200 bg-white p-5">
                <h2 class="text-lg font-semibold">{{ __('admin.styling.fonts') }}</h2>
                <p class="text-sm text-gray-600">{{ __('admin.styling.font_hint') }}</p>
                @foreach (\App\Branding\Styling::LOCAL_FONTS as $role => $family)
                    <div>
                        <x-input-label :for="'font-'.$role" :value="__('admin.styling.'.$role)" />
                        <select id="font-{{ $role }}" name="fonts[{{ $role }}]" x-model="values.fonts.{{ $role }}" required class="mt-1 w-full rounded-md border-gray-300 text-sm focus:border-brand-500 focus:ring-brand-500">
                            <option value="local" @selected(old('fonts.'.$role, $styling['fonts'][$role]) === 'local')>{{ __('admin.styling.local', ['font' => $family]) }}</option>
                            <optgroup label="Google Fonts">
                                @foreach (\App\Branding\Styling::GOOGLE_FONTS[$role] as $font)
                                    <option value="{{ $font }}" @selected(old('fonts.'.$role, $styling['fonts'][$role]) === $font)>{{ $font }}</option>
                                @endforeach
                            </optgroup>
                        </select>
                    </div>
                @endforeach
                <button type="button" @click="values.fonts = { body: 'local', heading: 'local', arabic: 'local' }" class="text-sm text-brand-700 underline">{{ __('admin.styling.reset_fonts') }}</button>
            </section>
            <x-primary-button>{{ __('admin.common.save') }}</x-primary-button>
        </form>

        <aside class="space-y-4 xl:sticky xl:top-6">
            <div class="flex flex-wrap items-center justify-between gap-3">
                <h2 class="font-semibold">{{ __('admin.styling.preview') }}</h2>
                <label class="flex items-center gap-2 text-sm">
                    <span>{{ __('admin.styling.preview_mode') }}</span>
                    <select x-model="mode" class="rounded-md border-gray-300 text-sm">
                        <option value="light">{{ __('admin.styling.light') }}</option>
                        <option value="dark">{{ __('admin.styling.dark') }}</option>
                    </select>
                </label>
            </div>
            <div class="overflow-hidden rounded-2xl border" :style="{ backgroundColor: colors.surface, color: colors.text, borderColor: colors.border, fontFamily: family('body') }" data-test="styling-preview">
                <div class="p-6" :style="{ backgroundColor: colors.cream }">
                    <span class="inline-block rounded-full px-3 py-1 text-xs" :style="{ backgroundColor: colors.sage }">{{ __('admin.styling.preview_badge') }}</span>
                    <h3 lang="en" dir="ltr" class="mt-4 text-3xl font-bold" :style="{ fontFamily: family('heading') }">{{ __('admin.styling.sample_title', [], 'en') }}</h3>
                    <p lang="en" dir="ltr" class="mt-3 text-sm" :style="{ color: colors.muted }">{{ __('admin.styling.sample_body', [], 'en') }}</p>
                    <button type="button" class="mt-5 rounded-lg px-4 py-2 text-sm font-semibold" :style="{ backgroundColor: colors.primary, color: contrast(colors.primary) }">{{ __('admin.styling.sample_button') }}</button>
                </div>
                <div lang="ar" dir="rtl" class="space-y-3 p-6" :style="{ fontFamily: family('arabic') }">
                    <h3 class="text-2xl font-semibold" :style="{ fontFamily: family('arabic') }">{{ __('admin.styling.sample_title', [], 'ar') }}</h3>
                    <p class="text-sm" :style="{ color: colors.muted }">{{ __('admin.styling.sample_body', [], 'ar') }}</p>
                </div>
                <div class="p-6" :style="{ backgroundColor: colors.primary, color: contrast(colors.primary) }">
                    <p class="text-sm">{{ __('admin.styling.sample_dark') }}</p>
                    <button type="button" class="mt-3 rounded-lg px-4 py-2 text-sm font-semibold" :style="{ backgroundColor: colors.accent, color: contrast(colors.accent) }">{{ __('admin.styling.sample_button') }}</button>
                </div>
            </div>
            <p class="text-xs text-gray-500">{{ __('admin.styling.preview_hint') }}</p>
            <form method="POST" action="{{ route('admin.branding.styling.reset') }}" x-data @submit="if (!confirm(@js(__('admin.styling.reset_confirm')))) { $event.preventDefault(); }">
                @csrf
                <x-secondary-button type="submit">{{ __('admin.styling.reset') }}</x-secondary-button>
            </form>
        </aside>
    </div>

</section>
