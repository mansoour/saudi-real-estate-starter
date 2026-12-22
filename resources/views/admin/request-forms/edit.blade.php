@php
    $locales = app(\App\Localization\LocaleRegistry::class)->active();
    $field = 'mt-1 block w-full rounded-md border-gray-300 text-sm shadow-sm focus:border-brand-500 focus:ring-brand-500';
    // The questions as the editor works on them: choices as lines of "English | Arabic".
    $questions = collect(old('fields', $form->fields ?? []))->values()->map(fn ($question) => [
        'key' => $question['key'] ?? '',
        'label' => array_merge(array_fill_keys(array_keys($locales), ''), (array) ($question['label'] ?? [])),
        'type' => $question['type'] ?? 'text',
        'required' => (bool) ($question['required'] ?? false),
        'options' => is_string($question['options'] ?? null) ? $question['options'] : collect($question['options'] ?? [])->map(fn ($option) => trim(($option['en'] ?? '').' | '.($option['ar'] ?? ''), ' |'))->implode("\n"),
    ])->all();
@endphp
<x-layouts.admin :title="$form->label()">
    <a href="{{ route('admin.request-forms.index') }}" class="inline-flex items-center gap-1 text-sm font-medium text-brand-700 hover:underline">@svg('lucide-arrow-left', 'h-4 w-4 rtl:rotate-180', ['aria-hidden' => 'true']) {{ __('requests.forms.title') }}</a>
    @if (in_array(session('status'), ['saved', 'created'], true))
        <p role="status" class="mt-4 rounded-md bg-green-50 px-3 py-2 text-sm text-green-800">{{ __('places.admin.flash.'.session('status')) }}</p>
    @elseif (session('status') === 'in-use')
        <p role="status" class="mt-4 rounded-md bg-amber-50 px-3 py-2 text-sm text-amber-900">{{ __('requests.forms.in_use') }}</p>
    @endif
    <x-input-error :messages="$errors->all()" class="mt-4" />

    <form method="POST" action="{{ route('admin.request-forms.update', $form) }}" class="mt-4 space-y-6" data-test="request-form-editor"
          x-data="{ mode: @js(old('payment_mode', $form->payment_mode)), questions: @js($questions), add() { this.questions.push({ key: '', label: @js(array_fill_keys(array_keys($locales), '')), type: 'text', required: false, options: '' }); }, move(index, step) { const target = index + step; if (target < 0 || target >= this.questions.length) return; const [item] = this.questions.splice(index, 1); this.questions.splice(target, 0, item); } }">
        @csrf
        @method('PUT')

        @if ($form->is_custom)
            <section class="space-y-4 rounded-2xl border border-gray-200 bg-white p-5" data-test="custom-form-texts">
                <div class="flex flex-wrap items-center justify-between gap-3">
                    <h2 class="font-semibold">{{ __('requests.forms.page') }}</h2>
                    <a href="{{ route('forms.show', $form->key) }}" target="_blank" rel="noopener" class="font-mono text-xs text-brand-700 underline" dir="ltr">{{ route('forms.show', $form->key) }}</a>
                </div>
                <x-admin.localized-field name="name" :label="__('requests.forms.form_name')" :value="$form->name ?? []" required />
                <x-admin.localized-field name="intro" :label="__('requests.forms.form_intro')" :value="$form->intro ?? []" textarea :rows="2" />
                <p class="text-xs text-gray-500">{{ __('requests.forms.page_hint') }}</p>
            </section>
        @endif

        <section class="space-y-4 rounded-2xl border border-gray-200 bg-white p-5">
            <h2 class="font-semibold">{{ __('requests.forms.settings') }}</h2>
            <label class="flex items-start gap-2 text-sm"><input type="checkbox" name="is_enabled" value="1" @checked(old('is_enabled', $form->is_enabled)) class="mt-0.5 rounded border-gray-300 text-brand-600"><span>{{ __('requests.forms.enabled') }}<span class="block text-xs text-gray-500">{{ __('requests.forms.enabled_hint') }}</span></span></label>
            <label class="flex items-start gap-2 text-sm"><input type="checkbox" name="requires_login" value="1" @checked(old('requires_login', $form->requires_login)) class="mt-0.5 rounded border-gray-300 text-brand-600"><span>{{ __('requests.forms.requires_login') }}<span class="block text-xs text-gray-500">{{ __('requests.forms.requires_login_hint') }}</span></span></label>
            @if ($form->key === 'listing')
                <label class="flex items-start gap-2 text-sm" data-test="request-form-auto-publish"><input type="checkbox" name="auto_publish" value="1" @checked(old('auto_publish', $form->auto_publish)) class="mt-0.5 rounded border-gray-300 text-brand-600"><span>{{ __('requests.forms.auto_publish') }}<span class="block text-xs text-gray-500">{{ __('requests.forms.auto_publish_hint') }}</span></span></label>
            @endif
            <div class="grid gap-4 sm:grid-cols-2">
                <div>
                    <x-input-label for="payment_mode" :value="__('requests.forms.payment')" />
                    <select id="payment_mode" name="payment_mode" x-model="mode" class="{{ $field }}">
                        @foreach (\App\Models\RequestForm::PAYMENT_MODES as $mode)
                            <option value="{{ $mode }}">{{ __('requests.forms.payment_modes.'.$mode) }}</option>
                        @endforeach
                    </select>
                </div>
                <div x-show="mode !== 'none'" x-cloak>
                    <x-input-label for="payment_amount" :value="__('requests.forms.amount', ['currency' => \App\Billing\Money::symbol((string) config('saas.currency', 'SAR'))])" />
                    <input id="payment_amount" name="payment_amount" type="number" min="1" step="0.01" dir="ltr" value="{{ old('payment_amount', $form->payment_amount) }}" class="{{ $field }}" :disabled="mode === 'none'">
                </div>
                <div x-show="mode === 'deposit'" x-cloak class="sm:col-span-2">
                    <x-input-label for="payment_total" :value="__('requests.forms.total', ['currency' => \App\Billing\Money::symbol((string) config('saas.currency', 'SAR'))])" />
                    <input id="payment_total" name="payment_total" type="number" min="1" step="0.01" dir="ltr" value="{{ old('payment_total', $form->payment_total) }}" class="{{ $field }}" :disabled="mode !== 'deposit'">
                    <p class="mt-1 text-xs text-gray-500">{{ __('requests.forms.total_hint') }}</p>
                    <x-input-error :messages="$errors->get('payment_total')" class="mt-1" />
                </div>
            </div>
            <p class="text-xs text-gray-500">{{ __('requests.forms.payment_hint') }}</p>
        </section>

        <section class="space-y-4 rounded-2xl border border-gray-200 bg-white p-5" data-test="request-form-questions">
            <div class="flex flex-wrap items-center justify-between gap-3">
                <div>
                    <h2 class="font-semibold">{{ __('requests.forms.questions') }}</h2>
                    <p class="text-xs text-gray-500">{{ __('requests.forms.questions_hint') }}</p>
                </div>
                <button type="button" class="inline-flex items-center gap-1.5 rounded-md px-3 py-1.5 text-sm font-medium text-brand-700 ring-1 ring-gray-200 hover:bg-gray-50" @click="add()" data-test="add-question">@svg('lucide-plus', 'h-4 w-4', ['aria-hidden' => 'true']) {{ __('requests.forms.add_question') }}</button>
            </div>
            <p x-show="questions.length === 0" class="rounded-lg border border-dashed border-gray-300 p-4 text-center text-sm text-gray-500">{{ __('requests.forms.no_questions') }}</p>
            <template x-for="(question, index) in questions" :key="index">
                <div class="rounded-xl border border-gray-200 bg-gray-50 p-4" data-test="question-row">
                    <input type="hidden" :name="`fields[${index}][key]`" :value="question.key">
                    <div class="grid gap-3 sm:grid-cols-2 lg:grid-cols-4">
                        @foreach ($locales as $code => $locale)
                            <div class="lg:col-span-1">
                                <label class="block text-xs font-medium text-gray-600">{{ __('requests.forms.question') }} · {{ $locale['native_name'] }}</label>
                                <input :name="`fields[${index}][label][{{ $code }}]`" x-model="question.label['{{ $code }}']" maxlength="200" dir="{{ $locale['direction'] }}" class="{{ $field }}">
                            </div>
                        @endforeach
                        <div>
                            <label class="block text-xs font-medium text-gray-600">{{ __('requests.forms.type') }}</label>
                            <select :name="`fields[${index}][type]`" x-model="question.type" class="{{ $field }}">
                                @foreach (\App\Models\RequestForm::FIELD_TYPES as $type)
                                    <option value="{{ $type }}">{{ __('requests.forms.types.'.$type) }}</option>
                                @endforeach
                            </select>
                        </div>
                        <div class="flex items-end gap-2">
                            <label class="flex items-center gap-2 pb-2 text-sm"><input type="hidden" :name="`fields[${index}][required]`" value="0"><input type="checkbox" :name="`fields[${index}][required]`" value="1" x-model="question.required" class="rounded border-gray-300 text-brand-600"> {{ __('requests.forms.required') }}</label>
                        </div>
                    </div>
                    <div class="mt-3" x-show="question.type === 'select'">
                        <label class="block text-xs font-medium text-gray-600">{{ __('requests.forms.options') }}</label>
                        <textarea :name="`fields[${index}][options]`" x-model="question.options" rows="3" class="{{ $field }}" placeholder="Apartment | شقة"></textarea>
                        <p class="mt-1 text-xs text-gray-500">{{ __('requests.forms.options_hint') }}</p>
                    </div>
                    <div class="mt-3 flex flex-wrap gap-2 text-xs">
                        <button type="button" class="rounded-md px-2 py-1 ring-1 ring-gray-200 hover:bg-white" @click="move(index, -1)" :disabled="index === 0">{{ __('requests.forms.up') }}</button>
                        <button type="button" class="rounded-md px-2 py-1 ring-1 ring-gray-200 hover:bg-white" @click="move(index, 1)" :disabled="index === questions.length - 1">{{ __('requests.forms.down') }}</button>
                        <button type="button" class="rounded-md px-2 py-1 text-red-700 ring-1 ring-gray-200 hover:bg-red-50" @click="questions.splice(index, 1)">{{ __('admin.common.delete') }}</button>
                    </div>
                </div>
            </template>
        </section>

        <x-primary-button>{{ __('places.admin.save') }}</x-primary-button>
    </form>

    @if ($form->is_custom)
        <form method="POST" action="{{ route('admin.request-forms.destroy', $form) }}" class="mt-6" onsubmit="return confirm(@js(__('requests.forms.delete_confirm')))">
            @csrf
            @method('DELETE')
            <button type="submit" class="text-sm font-medium text-red-700 underline" data-test="request-form-delete">{{ __('requests.forms.delete') }}</button>
        </form>
    @endif
</x-layouts.admin>
