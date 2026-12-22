{{-- A form staff added (Admin → Properties → Request forms): its name and introduction, its own questions and the visitor's details in numbered cards; beside them, for a paid form, its price with the one button that opens the payment page. --}}
@php
    $pick = fn (array $names) => ($names = array_filter($names, 'filled')) ? ($names[app()->getLocale()] ?? $names[config('app.fallback_locale', 'en')] ?? reset($names)) : null;
    $title = $pick($form['name']) ?? $key;
    $blocked = $form['requires_login'] && ! auth()->check();
    $charges = $form['payment_mode'] !== 'none' && ($form['payment_amount'] ?? 0) > 0;
    $step = 0;
@endphp
<x-layouts.public :title="$title">
    <section @class(['mx-auto px-4 py-10 sm:px-6 lg:px-8', 'max-w-6xl' => $charges, 'max-w-3xl' => ! $charges]) data-test="custom-form" data-form="{{ $key }}">
        <x-public-page-heading :title="$title" :intro="$pick($form['intro'])" icon="clipboard-list" />
        <div @class(['mt-8 grid gap-6', 'lg:grid-cols-[minmax(0,1fr)_22rem] lg:items-start' => $charges])>
            <div class="min-w-0 space-y-6">
                @if (session('status') === 'request-sent' || $blocked)
                    <div class="form-section">
                        @include('requests._sent')
                        @include('requests._gate', ['form' => $form, 'showCost' => false])
                    </div>
                @endif
                @unless ($blocked)
                    <form id="custom-request-form" method="POST" action="{{ route('forms.store', $key) }}" class="space-y-6" novalidate>
                        @csrf
                        @if ($form['fields'] !== [])
                            <fieldset class="form-section space-y-4">
                                <legend class="sr-only">{{ __('requests.custom.about') }}</legend>
                                <p class="form-section-head" aria-hidden="true"><span class="form-step">{{ ++$step }}</span>{{ __('requests.custom.about') }}</p>
                                @include('requests._questions', ['questions' => $form['fields']])
                            </fieldset>
                        @endif
                        <fieldset class="form-section space-y-4">
                            <legend class="sr-only">{{ __('requests.your_details') }}</legend>
                            <p class="form-section-head" aria-hidden="true"><span class="form-step">{{ ++$step }}</span>{{ __('requests.your_details') }}</p>
                            @include('requests._contact', ['idPrefix' => 'cf'])
                        </fieldset>
                        @unless ($charges)
                            <div class="flex justify-end">
                                <button type="submit" class="home-btn" data-test="request-submit">{{ __('requests.custom.submit') }} @svg('lucide-arrow-right', 'h-4 w-4 rtl:rotate-180', ['aria-hidden' => 'true'])</button>
                            </div>
                        @endunless
                    </form>
                @endunless
            </div>
            @if ($charges && ! $blocked)
                <div class="lg:sticky lg:top-24">
                    @include('requests._pricing', ['form' => $form, 'formId' => 'custom-request-form', 'service' => $title])
                </div>
            @endif
        </div>
    </section>
</x-layouts.public>
