@php($tz = config('saas.business_timezone'))
<x-layouts.admin :title="__('store.admin.nav.requests')">
    <x-admin.section-tabs section="orders" />
    <p class="max-w-3xl text-sm text-gray-600">{{ __('store.admin.requests.intro') }}</p>

    <div class="mt-4 flex flex-wrap gap-2">
        @foreach (\App\Models\OrderRequest::STATUSES as $option)
            <a href="{{ route('admin.store.requests.index', ['status' => $option]) }}" @class(['rounded-full px-3 py-1.5 text-sm font-medium', 'bg-brand-800 text-white' => $status === $option, 'bg-white text-gray-700 ring-1 ring-gray-200' => $status !== $option])>
                {{ __('store.requests.statuses.'.$option) }}@if ($option === 'open' && $openCount > 0) ({{ $openCount }})@endif
            </a>
        @endforeach
    </div>
    @if (session('status'))<p role="status" class="mt-4 rounded-md bg-green-50 px-3 py-2 text-sm text-green-800">{{ __('store.admin.requests.status.'.session('status')) }}</p>@endif
    @error('request')<p role="alert" class="mt-4 rounded-md bg-red-50 px-3 py-2 text-sm text-red-800">{{ $message }}</p>@enderror

    @if ($requests->isEmpty())
        <p class="mt-6 rounded-2xl border border-dashed border-gray-300 bg-white px-6 py-10 text-center text-sm text-gray-500">{{ __('store.admin.requests.empty') }}</p>
    @else
        <ul class="mt-6 space-y-4">
            @foreach ($requests as $orderRequest)
                @php($order = $orderRequest->order)
                <li class="rounded-2xl border border-gray-200 bg-white p-5" data-test="request-row">
                    <div class="flex flex-wrap items-start justify-between gap-3">
                        <div>
                            <p class="font-semibold">{{ __('store.requests.types.'.$orderRequest->type) }} · <a href="{{ route('admin.store.orders.show', $order) }}" class="text-brand-700 underline">{{ $order->label() }}</a></p>
                            <p class="text-sm text-gray-600">{{ $order->customer_name }} · {{ $orderRequest->created_at->timezone($tz)->translatedFormat('j M Y, H:i') }} · {{ __('store.orders.reasons.'.$orderRequest->reason) }}</p>
                            @if ($orderRequest->details)<p class="mt-2 text-sm text-gray-800" dir="auto">{{ $orderRequest->details }}</p>@endif
                            @if ($orderRequest->items)
                                <p class="mt-2 text-sm text-gray-700">{{ collect($orderRequest->items)->map(fn ($quantity, $itemId) => ($order->items->firstWhere('id', (int) $itemId)?->displayName() ?? '—').' × '.$quantity)->implode(' · ') }}</p>
                            @endif
                            @if ($orderRequest->decided_at)<p class="mt-2 text-xs text-gray-500">{{ $orderRequest->decidedBy?->name }} · {{ $orderRequest->decided_at->timezone($tz)->translatedFormat('j M Y') }}@if ($orderRequest->staff_note) · {{ $orderRequest->staff_note }}@endif</p>@endif
                        </div>
                        <span class="text-sm font-semibold">{{ $order->money($order->total) }} · {{ __('store.payment_statuses.'.$order->payment_status) }}</span>
                    </div>
                    @if ($orderRequest->status === 'open')
                        @can(\App\Enums\Permission::OrdersManage->value)
                            <form method="POST" action="{{ route('admin.store.requests.decide', $orderRequest) }}" class="mt-4 flex flex-wrap items-end gap-3 border-t border-gray-100 pt-4">
                                @csrf
                                <div class="flex-1">
                                    <x-input-label :for="'note-'.$orderRequest->id" :value="__('store.admin.requests.note')" />
                                    <x-text-input :id="'note-'.$orderRequest->id" name="note" maxlength="1000" class="mt-1 block w-full" />
                                </div>
                                @if ($orderRequest->type === 'cancel' && $order->payments->contains(fn ($payment) => $payment->isPaid() && in_array($payment->provider, ['paymob', ...\App\Models\Payment::INSTALMENTS], true)))
                                    <label class="flex items-center gap-2 text-sm"><input type="hidden" name="send_back" value="0"><input type="checkbox" name="send_back" value="1" checked class="rounded border-gray-300"> {{ __('store.admin.orders.send_back') }}</label>
                                @endif
                                <button type="submit" name="approve" value="1" class="rounded-lg bg-green-700 px-3 py-2 text-sm font-semibold text-white hover:bg-green-800">{{ $orderRequest->type === 'cancel' ? __('store.admin.requests.approve_cancel') : __('store.admin.requests.approve_return') }}</button>
                                <button type="submit" name="approve" value="0" class="rounded-lg px-3 py-2 text-sm font-semibold text-gray-700 ring-1 ring-gray-200 hover:bg-gray-50">{{ __('store.admin.requests.decline') }}</button>
                            </form>
                            @if ($orderRequest->type === 'return')<p class="mt-2 text-xs text-gray-500">{{ __('store.admin.requests.return_hint') }}</p>@endif
                        @endcan
                    @endif
                </li>
            @endforeach
        </ul>
        <div class="mt-4">{{ $requests->links() }}</div>
    @endif
</x-layouts.admin>
