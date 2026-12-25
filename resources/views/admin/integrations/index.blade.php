<x-layouts.admin :title="__('admin.integrations.title')">
    <p class="text-sm text-gray-600">{{ __('admin.integrations.intro') }}</p>

    @if (session('status') === 'mail-test-sent')
        <p role="status" class="mt-4 rounded-md bg-green-50 px-3 py-2 text-sm text-green-800">{{ __('admin.integrations.mail_test_sent') }}</p>
    @elseif (session('status') === 'mail-test-failed')
        <p role="alert" class="mt-4 rounded-md bg-red-50 px-3 py-2 text-sm text-red-800">{{ __('admin.integrations.mail_test_failed') }}</p>
    @elseif (session('status') === 'storage-test-ok')
        <p role="status" class="mt-4 rounded-md bg-green-50 px-3 py-2 text-sm text-green-800">{{ __('admin.integrations.storage.test_ok') }}</p>
    @elseif (session('status') === 'storage-test-failed')
        <p role="alert" class="mt-4 rounded-md bg-red-50 px-3 py-2 text-sm text-red-800">{{ __('admin.integrations.storage.test_failed') }}</p>
    @elseif (session('status') === 'storage-settings-saved')
        <p role="status" class="mt-4 rounded-md bg-green-50 px-3 py-2 text-sm text-green-800">{{ __('admin.settings.saved') }}</p>
    @elseif (session('status') === 'storage-places-saved')
        <p role="status" class="mt-4 rounded-md bg-green-50 px-3 py-2 text-sm text-green-800">{{ __('admin.integrations.storage.places.saved') }}</p>
    @elseif (session('status') === 'storage-places-not-ready')
        <p role="alert" class="mt-4 rounded-md bg-red-50 px-3 py-2 text-sm text-red-800">{{ __('admin.integrations.storage.places.not_ready') }}</p>
    @elseif (in_array(session('status'), ['ai-model-saved', 'ai-test-ok'], true))
        <p role="status" class="mt-4 rounded-md bg-green-50 px-3 py-2 text-sm text-green-800">{{ __('admin.integrations.ai.'.str_replace(['ai-', '-'], ['', '_'], session('status'))) }}</p>
    @elseif (session('status') === 'ai-test-failed')
        <p role="alert" class="mt-4 rounded-md bg-red-50 px-3 py-2 text-sm text-red-800">{{ __('admin.integrations.ai.test_failed') }}</p>
    @elseif (in_array(session('status'), ['tabby-saved', 'tamara-saved', 'tabby-webhook-ok', 'tamara-webhook-ok'], true))
        <p role="status" class="mt-4 rounded-md bg-green-50 px-3 py-2 text-sm text-green-800">{{ __('admin.integrations.instalments.status.'.str_replace(['tabby-', 'tamara-', '-'], ['', '', '_'], session('status'))) }}</p>
    @elseif (in_array(session('status'), ['tabby-webhook-failed', 'tamara-webhook-failed'], true))
        <p role="alert" class="mt-4 rounded-md bg-red-50 px-3 py-2 text-sm text-red-800">{{ __('admin.integrations.instalments.status.webhook_failed') }} {{ __('admin.integrations.instalments.reasons.'.(session('instalments-reason') ?? 'provider_error')) }}</p>
    @elseif (in_array(session('status'), ['secret-saved', 'secret-removed'], true))
        <p role="status" class="mt-4 rounded-md bg-green-50 px-3 py-2 text-sm text-green-800">{{ __('admin.integrations.'.str_replace('-', '_', session('status'))) }}</p>
    @endif

    @php
        $icons = ['mail' => 'mail', 'ai' => 'sparkles', 'backups' => 'archive', 'storage' => 'cloud', 'recaptcha' => 'shield-check', 'maps' => 'map', 'tabby' => 'calendar-clock', 'tamara' => 'calendar-clock', 'social' => 'log-in', 'tawked' => 'smartphone', 'whatsapp' => 'message-circle', 'x' => 'twitter'];
        // In the order staff set them up: email and AI, maps, payments, the chat apps and sign-in, then files and backups.
        $order = ['mail', 'ai', 'maps', 'tabby', 'tamara', 'whatsapp', 'x', 'social', 'tawked', 'recaptcha', 'storage', 'backups'];
        $integrations = collect($integrations)->sortBy(fn ($integration, $name) => array_search($name, $order, true) === false ? 99 : array_search($name, $order, true))->all();
        $tabs = collect($integrations)->map(fn ($integration, $name) => ['label' => __("admin.integrations.tab_names.{$name}"), 'icon' => $integration['configured'] ? 'circle-check' : 'circle-alert', 'tone' => $integration['configured'] ? 'text-green-600' : 'text-amber-500'])->all();
        // A test or save of one service comes back to its tab.
        $statusTab = preg_match('/^(mail|storage|ai|tabby|tamara)-/', (string) session('status'), $match) ? $match[1] : null;
    @endphp
    <x-admin.tabs id="integrations" :label="__('admin.integrations.title')" :tabs="$tabs" :initial="$statusTab">
        @foreach ($integrations as $name => $integration)
            <x-admin.tab-panel :name="$name" class="mt-6 max-w-4xl">
            <section class="rounded-lg border border-gray-200 bg-white p-4" data-test="integration-{{ $name }}">
                <div class="flex items-center justify-between gap-3">
                    <h2 class="flex items-center gap-2 text-base font-semibold">
                        @svg('lucide-'.$icons[$name], 'h-5 w-5 text-brand-600', ['aria-hidden' => 'true'])
                        {{ __("admin.integrations.{$name}.title") }}
                    </h2>
                    <span @class([
                        'rounded-full px-2 py-0.5 text-xs font-medium',
                        'bg-green-100 text-green-800' => $integration['configured'],
                        'bg-amber-100 text-amber-800' => ! $integration['configured'],
                    ])>
                        {{ $integration['configured'] ? __('admin.integrations.configured') : __('admin.integrations.not_configured') }}
                    </span>
                </div>
                <p class="mt-1 text-sm text-gray-600">{{ __("admin.integrations.{$name}.description") }}</p>

                @if ($integration['details'] !== [])
                    <dl class="mt-3 space-y-1 text-sm">
                        @foreach ($integration['details'] as $detail => $value)
                            <div class="flex gap-2">
                                <dt class="text-gray-500">{{ __("admin.integrations.details.{$detail}") }}</dt>
                                <dd class="font-mono" dir="ltr">{{ $value ?? '—' }}</dd>
                            </div>
                        @endforeach
                    </dl>
                @endif

                <div class="mt-4 space-y-4">
                    @foreach ($integration['secrets'] as $secret)
                        <div class="rounded-md border border-gray-100 bg-gray-50 p-3" data-test="secret-{{ $secret }}">
                            <div class="flex flex-wrap items-center justify-between gap-2">
                                <p class="text-sm font-medium text-gray-800">{{ __("admin.integrations.secrets.{$secret}.label") }}</p>
                                <p class="font-mono text-xs text-gray-600" dir="ltr">{{ $masked[$secret] ?? __('admin.integrations.key_missing') }}</p>
                            </div>
                            <p class="mt-1 text-xs text-gray-500">{{ __("admin.integrations.secrets.{$secret}.hint", ['url' => route('webhooks.resend')]) }}</p>
                            <form method="POST" action="{{ route('admin.integrations.secrets.save', $secret) }}" class="mt-2 flex flex-wrap items-start gap-2">
                                @csrf
                                @method('PUT')
                                <label for="secret-{{ $secret }}" class="sr-only">{{ __('admin.integrations.new_value') }}</label>
                                <input id="secret-{{ $secret }}" name="value" type="password" autocomplete="off" spellcheck="false" dir="ltr" required
                                       placeholder="{{ $masked[$secret] ? __('admin.integrations.replace_placeholder') : __('admin.integrations.new_value') }}"
                                       class="block min-w-0 flex-1 rounded-md border-gray-300 text-sm shadow-sm focus:border-brand-500 focus:ring-brand-500">
                                <x-secondary-button type="submit">{{ __('ui.actions.save') }}</x-secondary-button>
                                <x-input-error :messages="$errors->getBag($secret)->get('value')" class="w-full" />
                            </form>
                            @if ($masked[$secret])
                                <form method="POST" action="{{ route('admin.integrations.secrets.remove', $secret) }}" class="mt-2"
                                      onsubmit="return confirm(@js(__('admin.integrations.remove_confirm')))">
                                    @csrf
                                    @method('DELETE')
                                    <button type="submit" class="text-xs text-red-700 underline">{{ __('admin.integrations.remove') }}</button>
                                </form>
                            @endif
                        </div>
                    @endforeach
                </div>

                @if ($name === 'mail')
                    <form method="POST" action="{{ route('admin.integrations.mail-test') }}" class="mt-4">
                        @csrf
                        <x-secondary-button type="submit">{{ __('admin.integrations.mail_test') }}</x-secondary-button>
                    </form>
                    {{-- Receiving: what Resend needs so email to the domain lands in the support inbox. --}}
                    @php
                        $inboxAddress = app(\App\Services\Inbox\Inbox::class)->address();
                        $receiving = (bool) app(\App\Settings\SettingsService::class)->get('support.receiving');
                    @endphp
                    <div class="mt-5 rounded-xl border border-gray-100 bg-gray-50 p-4 text-sm" data-test="receiving-setup">
                        <p class="flex flex-wrap items-center gap-2 font-semibold text-gray-900">@svg('lucide-inbox', 'h-4 w-4 text-brand-700', ['aria-hidden' => 'true']){{ __('admin.integrations.receiving.title') }}
                            <span @class(['rounded-full px-2 py-0.5 text-xs', 'bg-green-100 text-green-800' => $receiving, 'bg-gray-200 text-gray-700' => ! $receiving])>{{ $receiving ? __('admin.integrations.receiving.on') : __('admin.integrations.receiving.off') }}</span></p>
                        <ol class="mt-2 list-decimal space-y-1.5 ps-5 text-gray-700">
                            <li>{{ __('admin.integrations.receiving.steps.domain', ['domain' => \Illuminate\Support\Str::after($inboxAddress, '@')]) }}</li>
                            <li>{{ __('admin.integrations.receiving.steps.webhook') }} <code class="rounded bg-white px-1 text-xs" dir="ltr">{{ route('webhooks.resend') }}</code></li>
                            <li>{{ __('admin.integrations.receiving.steps.address', ['address' => $inboxAddress]) }}</li>
                        </ol>
                        <p class="mt-2 flex flex-wrap gap-3"><a href="{{ route('admin.settings.edit') }}#settings-general" class="text-brand-700 underline">{{ __('admin.integrations.receiving.settings') }}</a><a href="{{ route('admin.support.index') }}" class="text-brand-700 underline">{{ __('admin.integrations.receiving.inbox') }}</a></p>
                    </div>
                @elseif ($name === 'ai')
                    {{-- The model: suggestions, or any model name Google offers. --}}
                    <form method="POST" action="{{ route('admin.integrations.ai-model') }}" class="mt-4 space-y-2" data-test="ai-model">
                        @csrf
                        @method('PUT')
                        <label for="ai-model" class="block text-sm font-medium text-gray-700">{{ __('admin.integrations.ai.model') }}</label>
                        <div class="flex flex-wrap gap-2">
                            <input id="ai-model" name="model" list="ai-models" value="{{ old('model', $integration['details']['model'] ?? '') }}" placeholder="{{ \App\Services\Ai\GeminiClient::DEFAULT_MODEL }}" dir="ltr"
                                   class="block w-64 rounded-md border-gray-300 text-sm shadow-sm focus:border-brand-500 focus:ring-brand-500">
                            <datalist id="ai-models">
                                @foreach (['gemini-2.5-flash', 'gemini-2.5-flash-lite', 'gemini-2.5-pro'] as $model)
                                    <option value="{{ $model }}">{{ __('admin.integrations.ai.models.'.str_replace(['.', '-'], '_', $model)) }}</option>
                                @endforeach
                            </datalist>
                            <x-secondary-button type="submit">{{ __('admin.common.save') }}</x-secondary-button>
                        </div>
                        <p class="text-xs text-gray-500">{{ __('admin.integrations.ai.model_hint', ['default' => \App\Services\Ai\GeminiClient::DEFAULT_MODEL]) }}</p>
                        <x-input-error :messages="$errors->get('model')" />
                    </form>
                    <form method="POST" action="{{ route('admin.integrations.ai-test') }}" class="mt-3">
                        @csrf
                        <x-secondary-button type="submit" :disabled="! $integration['configured']">{{ __('admin.integrations.ai.test') }}</x-secondary-button>
                    </form>
                @elseif ($name === 'storage')
                    <div class="mt-4 flex flex-wrap items-center gap-3">
                        <form method="POST" action="{{ route('admin.integrations.storage-test') }}">
                            @csrf
                            <x-secondary-button type="submit">{{ __('admin.integrations.storage.test') }}</x-secondary-button>
                        </form>
                    </div>

                    {{-- The bucket itself (address, name, public address), set here beside its keys. --}}
                    <form method="POST" action="{{ route('admin.settings.update') }}" class="mt-5 space-y-5 rounded-md border border-gray-200 p-4" data-test="storage-settings">
                        @csrf
                        @method('PUT')
                        <input type="hidden" name="back" value="integrations">
                        @include('admin.settings._group', ['group' => 'storage', 'definitions' => $storageDefinitions, 'values' => $settingValues, 'icons' => ['storage' => 'hard-drive']])
                        <x-primary-button>{{ __('ui.actions.save') }}</x-primary-button>
                    </form>

                    {{-- Where each kind of file is kept: this server or R2, changeable at any time. --}}
                    <form method="POST" action="{{ route('admin.integrations.storage-places') }}" class="mt-5 rounded-md border border-gray-200" data-test="storage-places">
                        @csrf
                        @method('PUT')
                        <div class="border-b border-gray-100 p-4">
                            <h3 class="text-sm font-semibold text-gray-900">{{ __('admin.integrations.storage.places.title') }}</h3>
                            <p class="mt-1 text-sm text-gray-600">{{ __('admin.integrations.storage.places.hint') }}</p>
                        </div>
                        <ul class="divide-y divide-gray-100">
                            @foreach ($places as $place => $row)
                                <li class="flex flex-wrap items-center justify-between gap-3 px-4 py-3" data-test="place-{{ $place }}">
                                    <div class="min-w-0 flex-1 basis-64">
                                        <p class="text-sm font-medium text-gray-900">{{ __("admin.integrations.storage.places.items.{$place}.label") }}</p>
                                        <p class="text-xs text-gray-500">
                                            {{ __("admin.integrations.storage.places.items.{$place}.hint") }}
                                            · {{ __('admin.integrations.storage.places.on_server', ['size' => \Illuminate\Support\Number::fileSize($row['server_bytes'], precision: 1)]) }}
                                        </p>
                                        @if (is_array($row['transfer']))
                                            <p class="mt-0.5 text-xs text-gray-600" data-test="place-{{ $place }}-copy">
                                                {{ __('admin.integrations.storage.places.directions.'.$row['transfer']['direction']) }}:
                                                {{ __('admin.integrations.storage.places.copy.'.$row['transfer']['state'], [
                                                    'copied' => $row['transfer']['copied'], 'skipped' => $row['transfer']['skipped'], 'failed' => $row['transfer']['failed'],
                                                    'date' => $row['transfer']['finished_at'] ? \Illuminate\Support\Carbon::createFromTimestamp($row['transfer']['finished_at'])->timezone(config('saas.business_timezone'))->translatedFormat('j M Y, H:i') : '',
                                                ]) }}
                                            </p>
                                        @endif
                                    </div>
                                    <div class="flex gap-1 rounded-lg bg-gray-100 p-1 text-sm" role="radiogroup" aria-label="{{ __("admin.integrations.storage.places.items.{$place}.label") }}">
                                        @foreach (['server', 'r2'] as $where)
                                            <label class="cursor-pointer">
                                                <input type="radio" name="places[{{ $place }}]" value="{{ $where }}" class="peer sr-only" @checked(($row['on_r2'] ? 'r2' : 'server') === $where) @disabled($where === 'r2' && ! $integration['configured'])>
                                                <span class="block rounded-md px-3 py-1 text-gray-600 peer-checked:bg-white peer-checked:font-semibold peer-checked:text-brand-800 peer-checked:shadow-sm peer-disabled:cursor-not-allowed peer-disabled:opacity-50 peer-focus-visible:ring-2 peer-focus-visible:ring-brand-500">
                                                    {{ __("admin.integrations.storage.places.{$where}".($place === 'backups' ? '_backups' : '')) }}
                                                </span>
                                            </label>
                                        @endforeach
                                    </div>
                                </li>
                            @endforeach
                        </ul>
                        <div class="flex flex-wrap items-center gap-3 border-t border-gray-100 p-4">
                            <x-primary-button>{{ __('ui.actions.save') }}</x-primary-button>
                            @unless ($integration['configured'])
                                <p class="text-xs text-gray-500">{{ __('admin.integrations.storage.places.not_ready') }}</p>
                            @endunless
                        </div>
                    </form>
                @elseif (in_array($name, ['tabby', 'tamara'], true))
                    @php($options = $instalments[$name])
                    <form method="POST" action="{{ route('admin.integrations.instalments', $name) }}" class="mt-4 space-y-4 border-t border-gray-100 pt-4 text-sm" data-test="{{ $name }}-options">
                        @csrf
                        @method('PUT')
                        <label class="flex items-center gap-2 font-medium">
                            <input type="hidden" name="enabled" value="0">
                            <input type="checkbox" name="enabled" value="1" @checked($options['enabled']) class="rounded border-gray-300">
                            {{ __("admin.integrations.{$name}.enabled") }}
                        </label>
                        @if ($name === 'tabby')
                            <div>
                                <x-input-label for="tabby-merchant-code" :value="__('admin.integrations.tabby.merchant_code')" />
                                <x-text-input id="tabby-merchant-code" name="merchant_code" dir="ltr" autocomplete="off" :value="$options['merchant_code']" class="mt-1 block w-full sm:w-80" />
                                <p class="mt-1 text-xs text-gray-500">{{ __('admin.integrations.tabby.merchant_code_hint') }}</p>
                            </div>
                        @else
                            <div>
                                <x-input-label for="tamara-environment" :value="__('admin.integrations.tamara.environment')" />
                                <select id="tamara-environment" name="environment" class="mt-1 block rounded-md border-gray-300 text-sm shadow-sm">
                                    @foreach (['sandbox', 'production'] as $environment)
                                        <option value="{{ $environment }}" @selected($options['environment'] === $environment)>{{ __('admin.integrations.instalments.environments.'.$environment) }}</option>
                                    @endforeach
                                </select>
                            </div>
                        @endif
                        <div>
                            <x-input-label :for="$name.'-public-key'" :value="__('admin.integrations.instalments.public_key')" />
                            <x-text-input :id="$name.'-public-key'" name="public_key" dir="ltr" autocomplete="off" :value="$options['public_key']" class="mt-1 block w-full" />
                            <p class="mt-1 text-xs text-gray-500">{{ __("admin.integrations.{$name}.public_key_hint") }}</p>
                        </div>
                        <x-input-error :messages="$errors->getBag($name)->all()" />
                        <x-primary-button>{{ __('ui.actions.save') }}</x-primary-button>
                    </form>
                    <div class="mt-4 space-y-3 border-t border-gray-100 pt-4 text-sm">
                        @if ($integration['configured'] && $options['test'])
                            {{-- Test payments move no money: on the live site only this link offers them. --}}
                            <div class="rounded-md bg-amber-50 p-3 text-amber-900" data-test="{{ $name }}-test-link">
                                <p class="font-medium">{{ __('admin.integrations.instalments.test_title') }}</p>
                                <p class="mt-1 text-xs">{{ __('admin.integrations.instalments.test_hint') }}</p>
                                <p class="mt-2 break-all rounded bg-white px-2 py-1 font-mono text-xs" dir="ltr">{{ $instalmentsTestLink }}</p>
                            </div>
                        @endif
                        <div class="rounded-md bg-gray-50 p-3" data-test="{{ $name }}-webhook">
                            <p class="font-medium text-gray-800">{{ __('admin.integrations.instalments.webhook') }}</p>
                            <p class="mt-1 text-xs text-gray-500">{{ __("admin.integrations.{$name}.webhook_hint") }}</p>
                            <p class="mt-2 break-all rounded bg-white px-2 py-1 font-mono text-xs" dir="ltr">{{ route('webhooks.'.$name) }}</p>
                        </div>
                        <form method="POST" action="{{ route('admin.integrations.instalments-webhook', $name) }}">
                            @csrf
                            <x-secondary-button type="submit" :disabled="! $integration['configured']">{{ __('admin.integrations.instalments.register') }}</x-secondary-button>
                        </form>
                    </div>
                @elseif ($name === 'recaptcha')
                    <a href="{{ route('admin.settings.edit') }}#settings-security" class="mt-4 inline-block text-sm text-brand-700 underline">{{ __('admin.integrations.recaptcha.settings') }}</a>
                @endif
            </section>
            </x-admin.tab-panel>
        @endforeach
    </x-admin.tabs>

    <p class="mt-6 text-xs text-gray-500">{{ __('admin.integrations.secrets_note') }}</p>
</x-layouts.admin>
