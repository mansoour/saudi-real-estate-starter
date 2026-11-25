<x-layouts.admin :title="__('telegram.admin.nav.templates')">
    <x-admin.section-tabs section="telegram" />
    @include('admin.telegram._status')

    <p class="max-w-3xl text-sm text-gray-600">{{ __('telegram.admin.templates.intro') }}</p>

    <form method="POST" action="{{ route('admin.telegram.templates.update') }}" class="mt-6 space-y-4" data-test="telegram-templates">
        @csrf
        @method('PUT')
        @foreach ($events as $event)
            <section class="rounded-lg border border-gray-200 bg-white p-4" aria-labelledby="template-{{ $event }}">
                <h2 id="template-{{ $event }}" class="font-semibold">{{ __('telegram.admin.events.'.$event.'.label') }}</h2>
                <p class="mt-1 text-xs text-gray-500">{{ __('telegram.admin.events.'.$event.'.hint') }}</p>
                <ul class="mt-2 flex flex-wrap gap-2 text-xs" dir="ltr">
                    @foreach (\App\Services\Telegram\TelegramTemplates::PLACEHOLDERS[$event] as $placeholder)
                        <li><code class="rounded bg-gray-50 px-1.5 py-0.5 ring-1 ring-gray-200">{{ '{'.$placeholder.'}' }}</code></li>
                    @endforeach
                </ul>
                <div class="mt-3 grid gap-4 lg:grid-cols-2">
                    @foreach (['ar' => 'rtl', 'en' => 'ltr'] as $locale => $direction)
                        <div class="space-y-2" lang="{{ $locale }}">
                            <x-input-label :for="$event.'-'.$locale" :value="__('telegram.admin.templates.text_in.'.$locale)" />
                            <textarea id="{{ $event }}-{{ $locale }}" name="templates[{{ $event }}][{{ $locale }}][text]" rows="5" dir="{{ $direction }}" placeholder="{{ $defaults[$event][$locale]['text'] }}"
                                      class="block w-full rounded-md border-gray-300 font-mono text-sm shadow-sm focus:border-brand-500 focus:ring-brand-500">{{ old("templates.{$event}.{$locale}.text", $overrides[$event][$locale]['text'] ?? '') }}</textarea>
                            <x-input-error :messages="$errors->get('templates.'.$event.'.'.$locale.'.text')" />
                            <x-input-label :for="$event.'-'.$locale.'-button'" :value="__('telegram.admin.templates.button_in.'.$locale)" />
                            <x-text-input :id="$event.'-'.$locale.'-button'" name="templates[{{ $event }}][{{ $locale }}][button]" :dir="$direction" :placeholder="$defaults[$event][$locale]['button']"
                                          :value="old('templates.'.$event.'.'.$locale.'.button', $overrides[$event][$locale]['button'] ?? '')" class="block w-full text-sm" />
                        </div>
                    @endforeach
                </div>
            </section>
        @endforeach
        <p class="text-xs text-gray-500">{{ __('telegram.admin.templates.hint') }}</p>
        <x-primary-button>{{ __('ui.actions.save') }}</x-primary-button>
    </form>
</x-layouts.admin>
