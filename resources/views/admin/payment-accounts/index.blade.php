<x-layouts.admin :title="__('admin.payment_accounts.title')">
    <x-admin.section-tabs section="billing" />
    <p class="max-w-3xl text-sm text-gray-600">{{ __('admin.payment_accounts.intro') }}</p>

    @if (session('status') && Lang::has('admin.payment_accounts.flash.'.session('status')))
        <p role="status" class="mt-4 rounded-md bg-green-50 px-3 py-2 text-sm text-green-800">{{ __('admin.payment_accounts.flash.'.session('status')) }}</p>
    @endif

    {{-- The accounts offered on a request's payment page, with an edit form each. --}}
    <ul class="mt-6 space-y-3" data-test="payment-accounts">
        @forelse ($accounts as $account)
            <li class="rounded-lg border border-gray-200 bg-white" x-data="{ editing: false }" data-test="payment-account">
                <div class="flex flex-wrap items-start justify-between gap-3 p-4">
                    <div class="min-w-0">
                        <p class="flex flex-wrap items-center gap-2 font-medium text-gray-900">
                            @if ($logo = $account->logoUrl())
                                <img src="{{ $logo }}" alt="" width="24" height="24" class="h-6 w-6 rounded-md object-cover">
                            @else
                                @svg($account->kind === 'bank' ? 'lucide-landmark' : 'lucide-wallet', 'h-4 w-4 text-brand-700', ['aria-hidden' => 'true'])
                            @endif
                            {{ $account->name() }}
                            <span @class(['rounded-full px-2 py-0.5 text-xs font-medium', 'bg-green-50 text-green-700' => $account->is_active, 'bg-gray-100 text-gray-600' => ! $account->is_active])>{{ $account->is_active ? __('admin.payment_accounts.shown') : __('admin.payment_accounts.hidden') }}</span>
                        </p>
                        <p class="mt-1 text-sm text-gray-600">{{ $account->account_name }}</p>
                        <p class="mt-0.5 font-mono text-xs text-gray-500" dir="ltr">{{ $account->iban ?? $account->phone }}@if ($account->account_number) · {{ $account->account_number }}@endif</p>
                        <p class="mt-1 text-xs text-gray-500">{{ trans_choice('admin.payment_accounts.payments', $account->property_requests_count, ['count' => $account->property_requests_count]) }}</p>
                    </div>
                    <div class="flex items-center gap-2 text-sm">
                        <button type="button" class="rounded-md px-3 py-1.5 text-brand-700 ring-1 ring-gray-200 hover:bg-gray-50" @click="editing = ! editing" :aria-expanded="editing.toString()">{{ __('admin.common.edit') }}</button>
                        <form method="POST" action="{{ route('admin.payment-accounts.destroy', $account) }}" onsubmit="return confirm(@js(__('admin.payment_accounts.delete_confirm')))">
                            @csrf
                            @method('DELETE')
                            <button type="submit" class="rounded-md px-3 py-1.5 text-red-700 ring-1 ring-gray-200 hover:bg-red-50">{{ __('admin.common.delete') }}</button>
                        </form>
                    </div>
                </div>
                <div x-show="editing" x-cloak class="border-t border-gray-100 p-4">
                    @include('admin.payment-accounts._form', ['account' => $account, 'action' => route('admin.payment-accounts.update', $account), 'method' => 'PUT'])
                </div>
            </li>
        @empty
            <li class="rounded-lg border border-dashed border-gray-300 bg-white p-6 text-sm text-gray-500">{{ __('admin.payment_accounts.empty') }}</li>
        @endforelse
    </ul>

    <div class="mt-6">
        <section class="rounded-lg border border-gray-200 bg-white p-5" aria-labelledby="new-account">
            <h2 id="new-account" class="font-semibold text-gray-900">{{ __('admin.payment_accounts.add') }}</h2>
            <div class="mt-4">
                @include('admin.payment-accounts._form', ['account' => new \App\Models\PaymentAccount(['kind' => 'bank', 'is_active' => true]), 'action' => route('admin.payment-accounts.store'), 'method' => 'POST'])
            </div>
        </section>

    </div>
</x-layouts.admin>
