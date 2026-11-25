<x-layouts.admin :title="__('admin.translations.title')">
    <p class="text-sm text-gray-600">{{ __('admin.translations.intro') }}</p>

    @if (session('status') && Lang::has('admin.translations.status.'.session('status')))
        <p role="status" class="mt-4 rounded-md bg-gray-100 px-3 py-2 text-sm text-gray-800">{{ __('admin.translations.status.'.session('status'), session('status_params', [])) }}</p>
    @endif

    <div class="mt-6 overflow-x-auto rounded-lg border border-gray-200 bg-white">
        <table class="min-w-full divide-y divide-gray-200 text-sm">
            <thead class="bg-gray-50 text-xs font-medium uppercase text-gray-500">
                <tr>
                    <th scope="col" class="px-3 py-2 text-start">{{ __('admin.translations.language') }}</th>
                    <th scope="col" class="px-3 py-2 text-start">{{ __('admin.translations.completion') }}</th>
                    <th scope="col" class="px-3 py-2 text-start">{{ __('admin.translations.drafts') }}</th>
                    <th scope="col" class="px-3 py-2 text-start">{{ __('admin.translations.observed_missing') }}</th>
                    <th scope="col" class="px-3 py-2 text-start">{{ __('admin.translations.version') }}</th>
                    <th scope="col" class="px-3 py-2 text-start">{{ __('admin.translations.state') }}</th>
                    <th scope="col" class="px-3 py-2 text-start"><span class="sr-only">{{ __('admin.translations.actions') }}</span></th>
                </tr>
            </thead>
            <tbody class="divide-y divide-gray-100">
                @foreach ($locales as $locale)
                    <tr data-test="locale-{{ $locale['code'] }}">
                        <td class="px-3 py-2">
                            <span class="font-medium" lang="{{ $locale['code'] }}" dir="{{ $locale['direction'] }}">{{ $locale['native_name'] }}</span>
                            <span class="text-gray-500" dir="ltr">({{ $locale['code'] }}, {{ strtoupper($locale['direction']) }})</span>
                        </td>
                        <td class="px-3 py-2">
                            @if ($locale['is_source'])
                                <span class="text-gray-500">{{ __('admin.translations.source') }}</span>
                            @else
                                <div class="flex items-center gap-2">
                                    <div class="h-2 w-24 overflow-hidden rounded bg-gray-200" aria-hidden="true">
                                        <div class="h-2 bg-brand-500" style="width: {{ $locale['completion']['percent'] }}%"></div>
                                    </div>
                                    <span class="tabular-nums">{{ \Illuminate\Support\Number::percentage($locale['completion']['percent'], locale: app()->getLocale()) }}</span>
                                </div>
                            @endif
                        </td>
                        <td class="px-3 py-2 tabular-nums">{{ $locale['is_source'] ? '—' : $locale['drafts'] }}</td>
                        <td class="px-3 py-2 tabular-nums">{{ $locale['is_source'] ? '—' : $locale['observed_missing'] }}</td>
                        <td class="px-3 py-2 tabular-nums">{{ $locale['version'] ?: '—' }}</td>
                        <td class="px-3 py-2">
                            {{ $locale['is_active'] ? __('admin.translations.active') : __('admin.translations.inactive') }}
                        </td>
                        <td class="px-3 py-2">
                            <div class="flex flex-wrap items-center justify-end gap-2">
                                @unless ($locale['is_source'])
                                    <a href="{{ route('admin.translations.edit', $locale['code']) }}" class="font-medium text-brand-700 underline">{{ __('admin.translations.open_editor') }}</a>
                                    <form method="POST" action="{{ route('admin.translations.preview', $locale['code']) }}">
                                        @csrf
                                        <button type="submit" class="text-gray-600 underline">{{ __('admin.translations.preview') }}</button>
                                    </form>
                                @endunless
                                @can(\App\Enums\Permission::LocalesManage->value)
                                        <form method="POST" action="{{ route('admin.locales.update', $locale['code']) }}">
                                            @csrf
                                            @method('PATCH')
                                            <input type="hidden" name="active" value="{{ $locale['is_active'] ? 0 : 1 }}">
                                            <button type="submit" class="text-gray-600 underline">
                                                {{ $locale['is_active'] ? __('admin.translations.deactivate') : __('admin.translations.activate') }}
                                            </button>
                                        </form>
                                @endcan
                            </div>
                        </td>
                    </tr>
                @endforeach
            </tbody>
        </table>
    </div>

    @can(\App\Enums\Permission::LocalesManage->value)
        <section class="mt-8 max-w-2xl rounded-lg border border-gray-200 bg-white p-4">
            <h2 class="text-base font-semibold">{{ __('admin.translations.add_title') }}</h2>
            <p class="mt-1 text-sm text-gray-600">{{ __('admin.translations.add_intro') }}</p>

            <form method="POST" action="{{ route('admin.locales.store') }}" class="mt-4 grid gap-4 sm:grid-cols-2">
                @csrf
                <div>
                    <x-input-label for="code" :value="__('admin.translations.locale_code')" />
                    <x-text-input id="code" name="code" :value="old('code')" dir="ltr" class="mt-1 block w-full" placeholder="fr" required />
                    <x-input-error :messages="$errors->get('code')" class="mt-2" />
                </div>
                <div>
                    <x-input-label for="name" :value="__('admin.translations.locale_name')" />
                    <x-text-input id="name" name="name" :value="old('name')" dir="ltr" class="mt-1 block w-full" placeholder="French" required />
                    <x-input-error :messages="$errors->get('name')" class="mt-2" />
                </div>
                <div>
                    <x-input-label for="native_name" :value="__('admin.translations.locale_native_name')" />
                    <x-text-input id="native_name" name="native_name" :value="old('native_name')" class="mt-1 block w-full" placeholder="Français" required />
                    <x-input-error :messages="$errors->get('native_name')" class="mt-2" />
                </div>
                <div>
                    <x-input-label for="direction" :value="__('admin.translations.locale_direction')" />
                    <select id="direction" name="direction" class="mt-1 block w-full rounded-md border-gray-300 shadow-sm focus:border-brand-500 focus:ring-brand-500">
                        <option value="ltr" @selected(old('direction') !== 'rtl')>{{ __('admin.translations.ltr') }}</option>
                        <option value="rtl" @selected(old('direction') === 'rtl')>{{ __('admin.translations.rtl') }}</option>
                    </select>
                </div>
                <div>
                    <x-input-label for="plural_forms" :value="__('admin.translations.locale_plural_forms')" />
                    <x-text-input id="plural_forms" name="plural_forms" type="number" min="1" max="6" :value="old('plural_forms', 2)" class="mt-1 block w-24" required />
                    <p class="mt-1 text-xs text-gray-500">{{ __('admin.translations.plural_forms_hint') }}</p>
                    <x-input-error :messages="$errors->get('plural_forms')" class="mt-2" />
                </div>
                <div class="sm:col-span-2">
                    <x-primary-button>{{ __('admin.translations.add_submit') }}</x-primary-button>
                </div>
            </form>
        </section>
    @endcan
</x-layouts.admin>
