<x-layouts.admin :title="__('requests.forms.title')">
    <p class="max-w-3xl text-sm text-gray-600">{{ __('requests.forms.intro') }}</p>
    <ul class="mt-6 divide-y divide-gray-100 overflow-hidden rounded-lg border border-gray-200 bg-white" data-test="request-forms">
        @foreach ($forms as $form)
            <li class="flex flex-wrap items-center justify-between gap-3 px-4 py-4" data-test="request-form-{{ $form->key }}">
                <div class="min-w-0">
                    <p class="font-medium text-gray-900"><a href="{{ route('admin.request-forms.edit', $form) }}" class="hover:underline">{{ $form->label() }}</a>@if ($form->is_custom) <span class="ms-1 rounded-full bg-sage px-2 py-0.5 text-xs font-medium text-brand-800">{{ __('requests.forms.custom_badge') }}</span>@endif</p>
                    <p class="mt-0.5 flex flex-wrap gap-x-3 gap-y-1 text-xs text-gray-500">
                        <span>{{ $form->requires_login ? __('requests.forms.login_needed') : __('requests.forms.anyone') }}</span>
                        <span>{{ $form->payment_mode === 'none' ? __('requests.forms.free') : __('requests.payment.modes.'.$form->payment_mode).' · '.\App\Billing\Money::amount((float) $form->payment_amount, (string) config('saas.currency', 'SAR')) }}</span>
                        <span>{{ trans_choice('requests.forms.questions_count', count($form->fields ?? []), ['count' => count($form->fields ?? [])]) }}</span>
                    </p>
                </div>
                <div class="flex items-center gap-2 text-xs">
                    <span @class(['rounded-full px-2 py-0.5 font-medium', 'bg-green-50 text-green-700' => $form->is_enabled, 'bg-gray-100 text-gray-600' => ! $form->is_enabled])>{{ $form->is_enabled ? __('places.admin.shown') : __('places.admin.hidden') }}</span>
                    <a href="{{ route('admin.request-forms.edit', $form) }}" class="rounded-md px-2 py-1 text-brand-700 ring-1 ring-gray-200 hover:bg-gray-50">{{ __('admin.common.edit') }}</a>
                </div>
            </li>
        @endforeach
    </ul>

    @if (session('status') === 'deleted')
        <p role="status" class="mt-4 rounded-md bg-green-50 px-3 py-2 text-sm text-green-800">{{ __('places.admin.flash.deleted') }}</p>
    @endif
    <form method="POST" action="{{ route('admin.request-forms.store') }}" class="mt-6 rounded-lg border border-gray-200 bg-white p-5" data-test="request-form-create">
        @csrf
        <h2 class="font-semibold text-gray-900">{{ __('requests.forms.add_form') }}</h2>
        <p class="mt-1 text-xs text-gray-500">{{ __('requests.forms.add_form_hint') }}</p>
        <div class="mt-3">
            <x-admin.localized-field name="name" :label="__('requests.forms.form_name')" :value="[]" required />
        </div>
        <x-input-error :messages="$errors->all()" class="mt-2" />
        <x-primary-button class="mt-3">{{ __('places.admin.add') }}</x-primary-button>
    </form>
</x-layouts.admin>
