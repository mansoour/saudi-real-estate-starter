<x-layouts.public :title="app(\App\Support\SitePages::class)->title('contact', __('public.contact.title'))">
    <section class="public-document-shell mx-auto max-w-6xl px-4 py-12 sm:px-6 lg:px-8">
        <x-public-page-heading page="contact" :title="__('public.contact.title')" :intro="__('public.contact.intro')" icon="mail" illustration="contact">
        <p class="mt-5 border-t border-gray-200 pt-5 text-sm leading-relaxed text-gray-500">{{ __('public.contact.official_note') }}</p>
        @if ($priority ?? false)
            <p class="mt-3 rounded-md bg-amber-50 px-3 py-2 text-sm text-amber-900" data-test="priority-note">{{ __('public.contact.priority') }}</p>
        @endif
        <div class="public-heading-actions">
            @if (app(\App\Support\SitePages::class)->url('help'))
            <a href="{{ route('help') }}" class="public-heading-button public-heading-button--primary">{{ __('public.home.faq_help') }} @svg('lucide-arrow-right', 'button-arrow button-arrow--right h-4 w-4 rtl:rotate-180', ['aria-hidden' => 'true'])</a>
            @endif
            @if (app(\App\Support\SitePages::class)->url('community'))
            <a href="{{ route('community.categories.show', 'help') }}" class="public-heading-button public-heading-button--secondary">{{ __('ui.community_support') }}</a>
            @endif
        </div>
        </x-public-page-heading>

        @php
            $settings = app(\App\Settings\SettingsService::class);
            $inLocale = fn (string $key) => ((array) $settings->get($key))[app()->getLocale()] ?? null;
            $details = array_filter([
                'email' => ($email = $settings->get('contact.email')) ? ['mail', $email, 'mailto:'.$email, 'from-brand-700 to-brand-500', true] : null,
                'phone' => ($phone = $settings->get('contact.phone')) ? ['phone', $phone, 'tel:'.preg_replace('/[^0-9+]/', '', $phone), 'from-brand-600 to-accent', true] : null,
                'whatsapp' => ($whatsapp = $settings->get('contact.whatsapp')) ? ['message-circle', __('public.contact.whatsapp_open'), 'https://wa.me/'.ltrim($whatsapp, '+'), 'from-brand-600 to-accent', false] : null,
                'address' => ($address = $inLocale('contact.address')) ? ['map-pin', $address, $settings->get('contact.map_url'), 'from-brand-800 to-brand-500', false] : null,
                'hours' => ($hours = $inLocale('contact.hours')) ? ['clock', $hours, null, 'from-brand-800 to-brand-500', false] : null,
            ]);
        @endphp

        <div @class(['mx-auto mt-8 grid max-w-6xl gap-6', 'lg:grid-cols-[minmax(0,1fr)_22rem] lg:items-start' => $details !== []])>
        <div class="public-surface-card rounded-3xl border border-gray-200 p-6 sm:p-8">
        <h2 class="mb-5 flex items-center gap-2 font-display text-lg font-bold text-gray-900">@svg('lucide-send', 'h-5 w-5 text-brand-600', ['aria-hidden' => 'true']){{ __('public.contact.form_title') }}</h2>

        @if (session('status') === 'contact-sent')
            <p role="status" class="mb-6 rounded-md bg-green-50 p-4 font-medium text-green-800" data-test="contact-sent">{{ __('public.contact.sent') }}</p>
        @endif

        @php
            $reference = preg_match('/^MB-\d{6,}$/', (string) request('reference')) === 1 ? request('reference') : null;
            $policyLink = '<a href="'.e(route('refunds')).'" class="text-brand-700 underline">'.e(__('public.contact.refund_policy')).'</a>';
        @endphp
        <form method="POST" action="{{ route('contact.store') }}" class="space-y-5" novalidate x-data="{ topic: @js(old('topic', request('topic', $topics[0]))) }">
            @csrf

            <div>
                <x-input-label for="name" :value="__('public.contact.fields.name')" />
                <x-text-input id="name" name="name" type="text" class="mt-1 block w-full" :value="old('name', auth()->user()?->name)" required maxlength="120" autocomplete="name"
                              :aria-describedby="$errors->has('name') ? 'name-error' : null" :aria-invalid="$errors->has('name') ? 'true' : null" />
                <x-input-error id="name-error" :messages="$errors->get('name')" class="mt-2" />
            </div>

            <div>
                <x-input-label for="email" :value="__('public.contact.fields.email')" />
                <x-text-input id="email" name="email" type="email" class="mt-1 block w-full" :value="old('email', auth()->user()?->email)" required autocomplete="email" dir="ltr"
                              :aria-describedby="$errors->has('email') ? 'email-error' : null" :aria-invalid="$errors->has('email') ? 'true' : null" />
                <x-input-error id="email-error" :messages="$errors->get('email')" class="mt-2" />
            </div>

            <div>
                <x-input-label for="topic" :value="__('public.contact.fields.topic')" />
                <select id="topic" name="topic" required x-model="topic" class="mt-1 block w-full rounded-md border-gray-300 shadow-sm focus:border-brand-500 focus:ring-brand-500"
                        @if ($errors->has('topic')) aria-invalid="true" aria-describedby="topic-error" @endif>
                    @foreach ($topics as $topic)
                        <option value="{{ $topic }}" @selected(old('topic', request('topic')) === $topic)>{{ __("public.contact.topics.{$topic}") }}</option>
                    @endforeach
                </select>
                <x-input-error id="topic-error" :messages="$errors->get('topic')" class="mt-2" />
                <p x-show="topic === 'refund'" @if (old('topic', request('topic')) !== 'refund') x-cloak @endif class="mt-2 rounded-md bg-brand-50 px-3 py-2 text-sm text-gray-700" data-test="refund-note">
                    {!! str_replace(':policy', $policyLink, e(__('public.contact.refund_note'))) !!}
                </p>
            </div>

            <div>
                <x-input-label for="message" :value="__('public.contact.fields.message')" />
                <textarea id="message" name="message" rows="6" required maxlength="5000"
                          class="mt-1 block w-full rounded-md border-gray-300 shadow-sm focus:border-brand-500 focus:ring-brand-500"
                          @if ($errors->has('message')) aria-invalid="true" aria-describedby="message-error" @endif>{{ old('message', $reference ? __('public.contact.refund_message', ['reference' => $reference]).PHP_EOL.PHP_EOL : '') }}</textarea>
                <x-input-error id="message-error" :messages="$errors->get('message')" class="mt-2" />
            </div>

            {{-- Honeypot: hidden from people and assistive technology. --}}
            <div class="hidden" aria-hidden="true">
                <label for="website">{{ __('public.contact.fields.website') }}</label>
                <input id="website" name="website" type="text" tabindex="-1" autocomplete="off">
            </div>

            <p class="text-sm text-gray-500">
                {{ __('public.contact.privacy_note') }}
                <a href="{{ route('privacy') }}" class="text-brand-700 underline">{{ __('public.contact.privacy_link') }}</a>
            </p>

            <x-recaptcha form="contact" />

            <div class="flex justify-end">
                <x-primary-button>{{ __('public.contact.submit') }}</x-primary-button>
            </div>
        </form>
        </div>

        @if ($details !== [])
            <aside class="blog-side-card rounded-3xl p-6" data-test="contact-details">
                <h2 class="flex items-center gap-2.5 font-display text-lg font-bold text-gray-900"><span class="flex h-9 w-9 shrink-0 items-center justify-center rounded-xl bg-gradient-to-br from-brand-800 to-brand-600 text-accent shadow-sm" aria-hidden="true">@svg('lucide-messages-square', 'h-5 w-5', ['aria-hidden' => 'true'])</span>{{ __('public.contact.details_title') }}</h2>
                <ul class="mt-5 grid gap-3">
                    @foreach ($details as $kind => [$icon, $value, $href, $tone, $ltr])
                        <li class="flex items-start gap-3 rounded-2xl border border-gray-100 bg-white p-3 shadow-sm dark:bg-surface">
                            <span class="flex h-10 w-10 shrink-0 items-center justify-center rounded-xl bg-gradient-to-br {{ $tone }} text-white shadow-sm" aria-hidden="true">@svg('lucide-'.$icon, 'h-5 w-5', ['aria-hidden' => 'true'])</span>
                            <div class="min-w-0">
                                <p class="text-xs font-medium text-gray-500">{{ __('public.contact.'.$kind) }}</p>
                                @if ($href)
                                    <a href="{{ $href }}" @if (str_starts_with($href, 'http')) target="_blank" rel="noopener noreferrer" @endif class="break-words font-semibold text-brand-700 hover:underline" @if ($ltr) dir="ltr" @endif>{{ $value }}</a>
                                    @if ($kind === 'address')<a href="{{ $href }}" target="_blank" rel="noopener noreferrer" class="mt-0.5 block text-xs text-gray-500 underline">{{ __('public.contact.map') }}</a>@endif
                                @else
                                    <p class="break-words font-semibold text-gray-900" @if ($ltr) dir="ltr" @endif>{{ $value }}</p>
                                @endif
                            </div>
                        </li>
                    @endforeach
                </ul>
            </aside>
        @endif
        </div>
    </section>
</x-layouts.public>
