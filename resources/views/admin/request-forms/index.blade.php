<x-layouts.admin :title="__('requests.forms.title')">
    <p class="max-w-3xl text-sm text-gray-600">{{ __('requests.forms.intro') }}</p>
    <ul class="mt-6 divide-y divide-gray-100 overflow-hidden rounded-lg border border-gray-200 bg-white" data-test="request-forms">
        @foreach ($forms as $form)
            <li class="flex flex-wrap items-center justify-between gap-3 px-4 py-4" data-test="request-form-{{ $form->key }}">
                <div class="min-w-0">
                    <p class="font-medium text-gray-900"><a href="{{ route('admin.request-forms.edit', $form) }}" class="hover:underline">{{ __('requests.forms.names.'.$form->key) }}</a></p>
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
</x-layouts.admin>
