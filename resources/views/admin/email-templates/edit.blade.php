<x-layouts.admin :title="app(\App\Notifications\EmailTemplates::class)->label($key)">
    <a href="{{ route('admin.email-templates.index') }}" class="text-sm text-gray-600 underline">{{ __('admin.common.back') }}</a>

    @if (session('status') && Lang::has('admin.email_templates.status.'.session('status')))
        <p role="status" @class(['mt-4 rounded-md px-3 py-2 text-sm', 'bg-red-50 text-red-800' => session('status') === 'test-failed', 'bg-green-50 text-green-800' => session('status') !== 'test-failed'])>{{ __('admin.email_templates.status.'.session('status')) }}</p>
    @endif

    @php($first = array_key_first($locales))
    <div class="mt-4 grid gap-6 xl:grid-cols-2" data-keep-tab
         x-data="{ locale: @js($first), open(code) { this.locale = code; history.replaceState(null, '', '#language-' + code); } }"
         x-init="const fromHash = location.hash.replace('#language-', ''); if (@js(array_keys($locales)).includes(fromHash)) { locale = fromHash; }">
        <form method="POST" action="{{ route('admin.email-templates.update', $key) }}" class="space-y-5 rounded-lg border border-gray-200 bg-white p-5" data-test="template-form">
            @csrf
            @method('PUT')

            <p class="text-sm text-gray-600">{{ app(\App\Notifications\EmailTemplates::class)->label($key, 'hint') }}</p>

            <div class="rounded-md bg-gray-50 p-3 text-xs text-gray-600">
                <p class="font-medium text-gray-700">{{ __('admin.email_templates.placeholders') }}</p>
                <ul class="mt-1 flex flex-wrap gap-2" dir="ltr">
                    @foreach ($meta[1] as $placeholder)
                        <li><code class="rounded bg-white px-1.5 py-0.5 ring-1 ring-gray-200">{{ '{'.$placeholder.'}' }}</code> <span class="text-gray-500">{{ __('admin.email_templates.placeholder_names.'.$placeholder) }}</span></li>
                    @endforeach
                </ul>
            </div>

            <div role="tablist" aria-label="{{ __('admin.email_templates.language') }}" class="admin-tabs flex gap-1 overflow-x-auto border-b border-gray-200">
                @foreach ($locales as $code => $locale)
                    <button type="button" role="tab" @click="open(@js($code))" :aria-selected="(locale === @js($code)).toString()" lang="{{ $code }}"
                            class="-mb-px rounded-t-lg border-b-2 px-3 py-2 text-sm font-medium" :class="locale === @js($code) ? 'border-brand-600 bg-brand-50 text-brand-800' : 'border-transparent text-gray-600'">{{ $locale['native_name'] }}</button>
                @endforeach
            </div>

            @foreach ($locales as $code => $locale)
                <div x-show="locale === @js($code)" @if ($code !== $first) x-cloak @endif class="space-y-4" role="tabpanel" lang="{{ $code }}" dir="{{ $locale['direction'] }}">
                    @foreach (\App\Notifications\EmailTemplates::PARTS as $part)
                        @php($name = "content[{$code}][{$part}]")
                        <div>
                            <label for="{{ $code }}-{{ $part }}" class="block text-sm font-medium text-gray-700">{{ __("admin.email_templates.parts.{$part}") }}</label>
                            @if (in_array($part, ['intro', 'outro'], true))
                                <textarea id="{{ $code }}-{{ $part }}" name="{{ $name }}" rows="4" placeholder="{{ $defaults[$code][$part] }}"
                                          class="mt-1 block w-full rounded-md border-gray-300 text-sm shadow-sm focus:border-brand-500 focus:ring-brand-500">{{ old("content.{$code}.{$part}", $content[$code][$part] ?? '') }}</textarea>
                            @else
                                <input id="{{ $code }}-{{ $part }}" name="{{ $name }}" value="{{ old("content.{$code}.{$part}", $content[$code][$part] ?? '') }}" placeholder="{{ $defaults[$code][$part] }}"
                                       class="mt-1 block w-full rounded-md border-gray-300 text-sm shadow-sm focus:border-brand-500 focus:ring-brand-500">
                            @endif
                            <x-input-error :messages="$errors->get("content.{$code}.{$part}")" class="mt-1" />
                        </div>
                    @endforeach
                </div>
            @endforeach

            <p class="text-xs text-gray-500">{{ __('admin.email_templates.empty_hint') }}</p>

            @if ($meta[2])
                <label class="flex items-start gap-2 text-sm">
                    <input type="hidden" name="is_enabled" value="0">
                    <input type="checkbox" name="is_enabled" value="1" @checked(old('is_enabled', $enabled)) class="mt-0.5 rounded border-gray-300">
                    <span><span class="font-medium text-gray-800">{{ __('admin.email_templates.enabled') }}</span><span class="block text-xs text-gray-500">{{ __('admin.email_templates.enabled_hint') }}</span></span>
                </label>
            @else
                <p class="text-xs text-gray-500">{{ __('admin.email_templates.always_on') }}</p>
            @endif

            <div class="flex flex-wrap items-center gap-3">
                <x-primary-button>{{ __('ui.actions.save') }}</x-primary-button>
            </div>
        </form>

        <section class="space-y-3" aria-labelledby="preview-title">
            <div class="flex flex-wrap items-center justify-between gap-2">
                <h2 id="preview-title" class="font-semibold">{{ __('admin.email_templates.preview') }}</h2>
                <form method="POST" action="{{ route('admin.email-templates.reset', $key) }}" onsubmit="return confirm(@js(__('admin.email_templates.reset_confirm')))">
                    @csrf
                    <button type="submit" class="text-sm text-red-700 underline">{{ __('admin.email_templates.reset') }}</button>
                </form>
            </div>
            <p class="text-xs text-gray-500">{{ __('admin.email_templates.preview_hint') }}</p>
            <form method="POST" action="{{ route('admin.email-templates.test', $key) }}" class="flex flex-wrap items-center gap-3" data-test="template-send-test">
                @csrf
                <input type="hidden" name="locale" :value="locale">
                <button type="submit" class="inline-flex items-center gap-2 rounded-md px-3 py-1.5 text-sm font-medium text-brand-700 ring-1 ring-gray-200 hover:bg-gray-50">@svg('lucide-send', 'h-4 w-4 rtl:-scale-x-100', ['aria-hidden' => 'true']){{ __('admin.email_templates.send_test') }}</button>
                <span class="text-xs text-gray-500">{{ __('admin.email_templates.send_test_hint', ['email' => auth()->user()->email]) }}</span>
            </form>
            <iframe :src="@js(route('admin.email-templates.preview', $key)).concat('?locale=', locale)" title="{{ __('admin.email_templates.preview') }}"
                    class="h-[36rem] w-full rounded-lg border border-gray-200 bg-white" data-test="template-preview"></iframe>
        </section>
    </div>
</x-layouts.admin>
