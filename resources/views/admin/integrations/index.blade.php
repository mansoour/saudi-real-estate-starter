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
    @elseif (in_array(session('status'), ['payments-saved', 'payments-test-ok', 'payments-webhook-created'], true))
        <p role="status" class="mt-4 rounded-md bg-green-50 px-3 py-2 text-sm text-green-800">{{ __('admin.integrations.payments.status.'.str_replace(['payments-', '-'], ['', '_'], session('status'))) }}</p>
    @elseif (in_array(session('status'), ['paymob-saved', 'paymob-test-ok'], true))
        <p role="status" class="mt-4 rounded-md bg-green-50 px-3 py-2 text-sm text-green-800">{{ __('admin.integrations.paymob.status.'.str_replace(['paymob-', '-'], ['', '_'], session('status'))) }}</p>
    @elseif (session('status') === 'paymob-test-failed')
        <p role="alert" class="mt-4 rounded-md bg-red-50 px-3 py-2 text-sm text-red-800">{{ __('admin.integrations.paymob.status.test_failed') }} {{ __('admin.integrations.paymob.reasons.'.(session('paymob-reason') ?? 'provider_error')) }}</p>
    @elseif (in_array(session('status'), ['tabby-saved', 'tamara-saved', 'tabby-webhook-ok', 'tamara-webhook-ok'], true))
        <p role="status" class="mt-4 rounded-md bg-green-50 px-3 py-2 text-sm text-green-800">{{ __('admin.integrations.instalments.status.'.str_replace(['tabby-', 'tamara-', '-'], ['', '', '_'], session('status'))) }}</p>
    @elseif (in_array(session('status'), ['tabby-webhook-failed', 'tamara-webhook-failed'], true))
        <p role="alert" class="mt-4 rounded-md bg-red-50 px-3 py-2 text-sm text-red-800">{{ __('admin.integrations.instalments.status.webhook_failed') }} {{ __('admin.integrations.instalments.reasons.'.(session('instalments-reason') ?? 'provider_error')) }}</p>
    @elseif (session('status') === 'payments-test-failed')
        <p role="alert" class="mt-4 rounded-md bg-red-50 px-3 py-2 text-sm text-red-800" data-test="payments-test-failed">{{ __('admin.integrations.payments.status.test_failed') }} {{ __('admin.integrations.payments.reasons.'.(session('payments-reason') ?? 'provider_error')) }}</p>
    @elseif (in_array(session('status'), ['secret-saved', 'secret-removed'], true))
        <p role="status" class="mt-4 rounded-md bg-green-50 px-3 py-2 text-sm text-green-800">{{ __('admin.integrations.'.str_replace('-', '_', session('status'))) }}</p>
    @endif

    @php
        $icons = ['mail' => 'mail', 'ai' => 'sparkles', 'backups' => 'archive', 'storage' => 'cloud', 'recaptcha' => 'shield-check', 'payments' => 'credit-card', 'paymob' => 'credit-card', 'tabby' => 'calendar-clock', 'tamara' => 'calendar-clock', 'social' => 'log-in', 'whatsapp' => 'message-circle', 'x' => 'twitter'];
        // In the order staff set them up: email and AI, payments, the chat apps and sign-in, then files and backups.
        $order = ['mail', 'ai', 'payments', 'paymob', 'tabby', 'tamara', 'whatsapp', 'x', 'social', 'recaptcha', 'storage', 'backups'];
        $integrations = collect($integrations)->sortBy(fn ($integration, $name) => array_search($name, $order, true) === false ? 99 : array_search($name, $order, true))->all();
        $tabs = collect($integrations)->map(fn ($integration, $name) => ['label' => __("admin.integrations.tab_names.{$name}"), 'icon' => $integration['configured'] ? 'circle-check' : 'circle-alert', 'tone' => $integration['configured'] ? 'text-green-600' : 'text-amber-500'])->all();
        // A test or save of one service comes back to its tab.
        $statusTab = preg_match('/^(mail|storage|ai|payments|paymob|tabby|tamara)-/', (string) session('status'), $match) ? $match[1] : null;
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
                @elseif ($name === 'paymob')
                    <form method="POST" action="{{ route('admin.integrations.paymob') }}" enctype="multipart/form-data" class="mt-4 space-y-4 border-t border-gray-100 pt-4 text-sm" data-test="paymob-options">
                        @csrf
                        @method('PUT')
                        <label class="flex items-center gap-2">
                            <input type="hidden" name="enabled" value="0">
                            <input type="checkbox" name="enabled" value="1" @checked($paymob['enabled']) class="rounded border-gray-300">
                            {{ __('admin.integrations.paymob.enabled') }}
                        </label>
                        <label class="flex items-start gap-2">
                            <input type="hidden" name="embedded" value="0">
                            <input type="checkbox" name="embedded" value="1" @checked($paymob['embedded']) class="mt-0.5 rounded border-gray-300">
                            <span>{{ __('admin.integrations.paymob.embedded') }}<span class="block text-xs text-gray-500">{{ __('admin.integrations.paymob.embedded_hint') }}</span></span>
                        </label>
                        <fieldset>
                            <legend class="font-medium text-gray-700">{{ __('admin.integrations.paymob.provider') }}</legend>
                            <div class="mt-2 flex flex-wrap gap-4">
                                @foreach (['paymob', 'tuwaiqpay'] as $provider)
                                    <label class="flex items-center gap-2">
                                        <input type="radio" name="provider" value="{{ $provider }}" @checked($paymob['provider'] === $provider) class="border-gray-300">
                                        {{ __('admin.integrations.paymob.providers.'.$provider) }}
                                    </label>
                                @endforeach
                            </div>
                            <p class="mt-1 text-xs text-gray-500">{{ __('admin.integrations.paymob.provider_hint') }}</p>
                        </fieldset>
                        <div class="grid gap-4 sm:grid-cols-2">
                            <div>
                                <x-input-label for="paymob-card" :value="__('admin.integrations.paymob.card_integration')" />
                                <x-text-input id="paymob-card" name="card_integration_id" inputmode="numeric" dir="ltr" :value="$paymob['card']" class="mt-1 block w-full" />
                                <p class="mt-1 text-xs text-gray-500">{{ __('admin.integrations.paymob.card_integration_hint') }}</p>
                            </div>
                            <div>
                                <x-input-label for="paymob-apple" :value="__('admin.integrations.paymob.applepay_integration')" />
                                <x-text-input id="paymob-apple" name="applepay_integration_id" inputmode="numeric" dir="ltr" :value="$paymob['apple']" class="mt-1 block w-full" />
                                <p class="mt-1 text-xs text-gray-500">{{ __('admin.integrations.paymob.applepay_integration_hint') }}</p>
                            </div>
                        </div>
                        <div class="rounded-md border border-gray-200 p-3" data-test="paymob-apple-domain">
                            <x-input-label for="paymob-apple-file" :value="__('admin.integrations.paymob.apple_domain')" />
                            <p class="mt-1 text-xs text-gray-500">{{ __('admin.integrations.paymob.apple_domain_hint') }}</p>
                            <p class="mt-1 font-mono text-xs" dir="ltr">{{ url('/.well-known/apple-developer-merchantid-domain-association') }}</p>
                            @if ($paymob['apple_file'])
                                <p class="mt-2 text-xs font-medium text-green-700">{{ __('admin.integrations.paymob.apple_domain_saved') }}</p>
                                <label class="mt-1 flex items-center gap-2 text-xs"><input type="checkbox" name="remove_apple_domain_file" value="1" class="rounded border-gray-300"> {{ __('admin.integrations.paymob.apple_domain_remove') }}</label>
                            @endif
                            <input id="paymob-apple-file" type="file" name="apple_domain_file" class="mt-2 block w-full text-xs">
                        </div>
                        @foreach ($errors->getBag('paymob')->all() as $message)
                            <p class="text-sm text-red-600">{{ $message }}</p>
                        @endforeach
                        <x-primary-button>{{ __('ui.actions.save') }}</x-primary-button>
                    </form>
                    <div class="mt-4 space-y-3 border-t border-gray-100 pt-4 text-sm">
                        <div class="rounded-md bg-gray-50 p-3" data-test="paymob-callback">
                            <p class="font-medium text-gray-800">{{ __('admin.integrations.paymob.callback') }}</p>
                            <p class="mt-1 text-xs text-gray-500">{{ __('admin.integrations.paymob.callback_hint') }}</p>
                            <p class="mt-2 break-all rounded bg-white px-2 py-1 font-mono text-xs" dir="ltr">{{ route('webhooks.paymob') }}</p>
                        </div>
                        <form method="POST" action="{{ route('admin.integrations.paymob-test') }}">
                            @csrf
                            <x-secondary-button type="submit" :disabled="! $masked['paymob_api_key']">{{ __('admin.integrations.paymob.test') }}</x-secondary-button>
                        </form>
                    </div>
                @elseif (in_array($name, ['tabby', 'tamara'], true))
                    @php
                        $options = $instalments[$name];
                    @endphp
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
                                <x-text-input id="tabby-merchant-code" name="merchant_code" dir="ltr" :value="old('merchant_code', $options['merchant_code'])" class="mt-1 block w-full sm:w-80" />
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
                        @foreach ($errors->getBag($name)->all() as $message)
                            <p class="text-sm text-red-600">{{ $message }}</p>
                        @endforeach
                        <x-primary-button>{{ __('ui.actions.save') }}</x-primary-button>
                    </form>
                    <div class="mt-4 space-y-3 border-t border-gray-100 pt-4 text-sm">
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
                @elseif ($name === 'payments')
                    @php
                        $values = $payments['values'];
                        $chosen = explode(',', (string) $values['payments.methods']);
                    @endphp
                    <form method="POST" action="{{ route('admin.integrations.payments') }}" class="mt-4 space-y-4 border-t border-gray-100 pt-4 text-sm" data-test="payments-options">
                        @csrf
                        @method('PUT')
                        <label class="flex items-center gap-2 font-medium">
                            <input type="hidden" name="enabled" value="0">
                            <input type="checkbox" name="enabled" value="1" @checked($values['payments.enabled']) class="rounded border-gray-300">
                            {{ __('admin.integrations.payments.enabled') }}
                        </label>
                        <div class="grid gap-4 sm:grid-cols-2">
                            <div>
                                <x-input-label for="payments-environment" :value="__('admin.integrations.payments.environment')" />
                                <select id="payments-environment" name="environment" class="mt-1 block w-full rounded-md border-gray-300 text-sm shadow-sm">
                                    @foreach (['uat', 'production'] as $environment)
                                        <option value="{{ $environment }}" @selected($values['payments.environment'] === $environment)>{{ __('admin.integrations.payments.environments.'.$environment) }}</option>
                                    @endforeach
                                </select>
                                <p class="mt-1 text-xs text-gray-500">{{ __('admin.integrations.payments.environment_hint') }}</p>
                            </div>
                            <div>
                                <x-input-label for="payments-username-type" :value="__('admin.integrations.payments.username_type')" />
                                <select id="payments-username-type" name="username_type" class="mt-1 block w-full rounded-md border-gray-300 text-sm shadow-sm">
                                    @foreach (['MOBILE', 'EMAIL'] as $type)
                                        <option value="{{ $type }}" @selected($values['payments.username_type'] === $type)>{{ __('admin.integrations.payments.username_types.'.strtolower($type)) }}</option>
                                    @endforeach
                                </select>
                            </div>
                            <div>
                                <x-input-label for="payments-bill-days" :value="__('admin.integrations.payments.bill_days')" />
                                <x-text-input id="payments-bill-days" name="bill_days" type="number" min="1" max="30" :value="$values['payments.bill_days']" class="mt-1 block w-32" />
                                <p class="mt-1 text-xs text-gray-500">{{ __('admin.integrations.payments.bill_days_hint') }}</p>
                            </div>
                            <div>
                                <x-input-label for="payments-renewal-days" :value="__('admin.integrations.payments.renewal_days')" />
                                <x-text-input id="payments-renewal-days" name="renewal_days" type="number" min="1" max="30" :value="$values['payments.renewal_days']" class="mt-1 block w-32" />
                                <p class="mt-1 text-xs text-gray-500">{{ __('admin.integrations.payments.renewal_days_hint') }}</p>
                            </div>
                        </div>
                        <fieldset>
                            <legend class="font-medium text-gray-700">{{ __('admin.integrations.payments.methods') }}</legend>
                            <div class="mt-2 flex flex-wrap gap-x-4 gap-y-2">
                                @foreach ($payments['methods'] as $method)
                                    <label class="flex items-center gap-2">
                                        <input type="checkbox" name="methods[]" value="{{ $method }}" @checked(in_array($method, $chosen, true)) class="rounded border-gray-300">
                                        {{ __('billing.methods.'.strtolower($method)) }}
                                    </label>
                                @endforeach
                            </div>
                        </fieldset>
                        <label class="flex items-center gap-2">
                            <input type="hidden" name="include_vat" value="0">
                            <input type="checkbox" name="include_vat" value="1" @checked($values['payments.include_vat']) class="rounded border-gray-300">
                            {{ __('admin.integrations.payments.include_vat') }}
                        </label>
                        <div class="rounded-md border border-dashed border-gray-300 p-3">
                            <label class="flex items-center gap-2 font-medium">
                                <input type="hidden" name="recurring_enabled" value="0">
                                <input type="checkbox" name="recurring_enabled" value="1" @checked($values['payments.recurring_enabled']) class="rounded border-gray-300">
                                {{ __('admin.integrations.payments.recurring') }}
                            </label>
                            <p class="mt-1 text-xs text-gray-500">{{ __('admin.integrations.payments.recurring_hint') }}</p>
                        </div>
                        @foreach ($errors->getBag('payments')->all() as $message)
                            <p class="text-sm text-red-600">{{ $message }}</p>
                        @endforeach
                        <x-primary-button>{{ __('admin.common.save') }}</x-primary-button>
                    </form>

                    <div class="mt-4 space-y-3 border-t border-gray-100 pt-4 text-sm">
                        <form method="POST" action="{{ route('admin.integrations.payments-test') }}">
                            @csrf
                            <x-secondary-button type="submit" :disabled="! $integration['configured']">{{ __('admin.integrations.payments.test') }}</x-secondary-button>
                        </form>
                        <div class="rounded-md bg-gray-50 p-3" data-test="payments-webhook">
                            <p class="font-medium text-gray-800">{{ __('admin.integrations.payments.webhook') }}</p>
                            <p class="mt-1 text-xs text-gray-500">{{ __('admin.integrations.payments.webhook_hint') }}</p>
                            @if (session('payments-webhook-url'))
                                <p class="mt-2 break-all rounded bg-white px-2 py-1 font-mono text-xs" dir="ltr" data-test="payments-webhook-url">{{ session('payments-webhook-url') }}</p>
                                <p class="mt-1 text-xs text-amber-700">{{ __('admin.integrations.payments.webhook_once') }}</p>
                            @elseif ($masked['tuwaiqpay_webhook_token'])
                                <p class="mt-2 font-mono text-xs text-gray-600" dir="ltr">{{ url('/webhooks/tuwaiqpay') }}/{{ $masked['tuwaiqpay_webhook_token'] }}</p>
                            @endif
                            <form method="POST" action="{{ route('admin.integrations.payments-webhook') }}" class="mt-2"
                                  @if ($masked['tuwaiqpay_webhook_token']) onsubmit="return confirm(@js(__('admin.integrations.payments.webhook_replace_confirm')))" @endif>
                                @csrf
                                <x-secondary-button type="submit">{{ __('admin.integrations.payments.'.($masked['tuwaiqpay_webhook_token'] ? 'webhook_replace' : 'webhook_create')) }}</x-secondary-button>
                            </form>
                        </div>
                        <p class="text-xs text-gray-500">{{ __('admin.integrations.payments.support_note') }}</p>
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
