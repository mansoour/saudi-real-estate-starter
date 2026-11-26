@php
    $tz = config('saas.business_timezone');
    $date = fn ($value) => $value?->timezone($tz)->translatedFormat('j M Y, H:i');
    $address = (array) $order->shipping_address;
    $toShip = $order->items->sum(fn ($item) => $item->toShip());
    $field = 'mt-1 block w-full rounded-md border-gray-300 text-sm shadow-sm';
    $canManage = auth()->user()->can(\App\Enums\Permission::OrdersManage->value);
    $canRefund = auth()->user()->can(\App\Enums\Permission::RefundsManage->value);
@endphp
<x-layouts.admin :title="__('store.orders.title', ['number' => $order->number])">
    <x-admin.section-tabs section="orders" />
    <a href="{{ route('admin.store.orders.index') }}" class="text-sm text-gray-600 underline">{{ __('admin.common.back') }}</a>

    <div class="mt-3 flex flex-wrap items-start justify-between gap-3">
        <div>
            <h1 class="flex flex-wrap items-center gap-3 text-2xl font-bold text-gray-900">{{ $order->label() }} @include('store.orders._status', ['order' => $order])</h1>
            <p class="mt-1 text-sm text-gray-600">{{ $date($order->created_at) }} · {{ __('store.payment_methods.'.$order->payment_method) }} · {{ __('store.payment_statuses.'.$order->payment_status) }} · {{ __('store.fulfillment.'.$order->fulfillment_status) }}</p>
            @if ($order->payment_method === 'cod' && $order->cod_confirmation !== null)
                {{-- Cash on delivery: whether the customer confirmed on WhatsApp before it is prepared. --}}
                <p class="mt-2 flex flex-wrap items-center gap-2 text-sm" data-test="cod-confirmation">
                    <span @class([
                        'rounded-full px-2 py-0.5 text-xs font-medium',
                        'bg-green-100 text-green-800' => $order->cod_confirmation === 'confirmed',
                        'bg-amber-100 text-amber-800' => in_array($order->cod_confirmation, ['sent', 'failed'], true),
                        'bg-red-100 text-red-800' => $order->cod_confirmation === 'declined',
                    ])>{{ __('store.admin.orders.cod_confirmation.'.$order->cod_confirmation) }}</span>
                    @if ($canManage && in_array($order->cod_confirmation, ['sent', 'failed'], true) && $order->payment_status === 'cod' && $order->status !== 'cancelled')
                        <form method="POST" action="{{ route('admin.store.orders.cod-confirm', $order) }}">@csrf<button type="submit" class="text-xs font-medium text-brand-700 underline">{{ __('store.admin.orders.cod_confirm') }}</button></form>
                    @endif
                </p>
            @endif
        </div>
        <div class="flex flex-wrap gap-2">
            <a href="{{ route('admin.store.orders.invoice', $order) }}" target="_blank" class="rounded-lg px-3 py-1.5 text-sm font-medium text-brand-700 ring-1 ring-gray-200 hover:bg-gray-50">{{ __('store.orders.invoice') }}</a>
            @if ($order->requires_shipping)
                <a href="{{ route('admin.store.orders.packing-slip', $order) }}" target="_blank" class="rounded-lg px-3 py-1.5 text-sm font-medium text-brand-700 ring-1 ring-gray-200 hover:bg-gray-50">{{ __('store.invoice.slip') }}</a>
            @endif
            @if ($canManage)
                <form method="POST" action="{{ route('admin.store.orders.resend', $order) }}">@csrf<button type="submit" class="rounded-lg px-3 py-1.5 text-sm font-medium text-brand-700 ring-1 ring-gray-200 hover:bg-gray-50">{{ __('store.admin.orders.resend') }}</button></form>
                @if (! $order->isPaid() && ! in_array($order->status, ['cancelled', 'refunded'], true))
                    <form method="POST" action="{{ route('admin.store.orders.paid', $order) }}" onsubmit="return confirm(@js(__('store.admin.orders.mark_paid_confirm')))">@csrf<button type="submit" class="rounded-lg bg-green-700 px-3 py-1.5 text-sm font-semibold text-white hover:bg-green-800" data-test="mark-paid">{{ __('store.admin.orders.mark_paid') }}</button></form>
                @endif
                @if ($order->isPaid() && in_array($order->status, ['processing', 'shipped', 'delivered'], true))
                    <form method="POST" action="{{ route('admin.store.orders.complete', $order) }}">@csrf<button type="submit" class="rounded-lg px-3 py-1.5 text-sm font-medium text-gray-700 ring-1 ring-gray-200 hover:bg-gray-50">{{ __('store.admin.orders.complete') }}</button></form>
                @endif
            @endif
        </div>
    </div>

    @if (session('status'))
        <p role="status" class="mt-4 rounded-md bg-green-50 px-3 py-2 text-sm text-green-800">{{ __('store.admin.orders.status.'.session('status')) }}</p>
    @endif
    @foreach (['order', 'ship', 'refund'] as $errorKey)
        @error($errorKey)<p role="alert" class="mt-4 rounded-md bg-red-50 px-3 py-2 text-sm text-red-800">{{ $message }}</p>@enderror
    @endforeach
    @if ($order->requests->where('status', 'open')->isNotEmpty())
        <p class="mt-4 rounded-md bg-amber-50 px-3 py-2 text-sm text-amber-900">{{ __('store.admin.orders.open_request') }} <a href="{{ route('admin.store.requests.index') }}" class="font-medium underline">{{ __('store.admin.nav.requests') }}</a></p>
    @endif

    <div class="mt-6 grid gap-6 xl:grid-cols-[1fr_22rem]">
        <div class="space-y-6">
            {{-- Items, with each digital item's delivery. --}}
            <section class="rounded-2xl border border-gray-200 bg-white p-5" aria-labelledby="items-title">
                <h2 id="items-title" class="font-semibold">{{ __('store.orders.items') }}</h2>
                <ul class="mt-3 divide-y divide-gray-100">
                    @foreach ($order->items as $item)
                        <li class="py-3">
                            <div class="flex gap-3">
                                <div class="min-w-0 flex-1">
                                    @if ($item->product)
                                        <a href="{{ route('admin.store.products.edit', $item->product) }}" class="font-medium text-brand-700 underline">{{ $item->displayName() }}</a>
                                    @else
                                        <span class="font-medium">{{ $item->displayName() }}</span>
                                    @endif
                                    @if ($item->variantLabel())<span class="text-sm text-gray-600"> · {{ $item->variantLabel() }}</span>@endif
                                    <p class="text-xs text-gray-500">@if ($item->sku)<span dir="ltr">{{ $item->sku }}</span> · @endif{{ __('store.types.'.$item->type) }}@if ($item->isDigital()) · {{ __('store.delivery_modes.'.$item->delivery_mode) }}@endif</p>
                                    <p class="text-xs text-gray-500">
                                        @if ($item->isPhysical()){{ __('store.admin.orders.shipped_of', ['shipped' => $item->shipped_quantity, 'count' => $item->quantity]) }}@endif
                                        @if ($item->refunded_quantity > 0) · {{ __('store.orders.refunded_quantity', ['count' => $item->refunded_quantity]) }}@endif
                                        @if ($item->isDigital()) {{ $item->delivered_at ? __('store.admin.orders.delivered_at', ['date' => $date($item->delivered_at)]) : __('store.admin.orders.not_delivered') }}@endif
                                    </p>
                                </div>
                                <div class="text-end text-sm">
                                    <p class="tabular-nums">{{ $order->money($item->unit_price) }} × {{ $item->quantity }}</p>
                                    @if ((float) $item->discount_amount > 0)<p class="text-xs text-green-700">−{{ $order->money($item->discount_amount) }}</p>@endif
                                    <p class="font-semibold tabular-nums">{{ $order->money($item->total) }}</p>
                                </div>
                            </div>
                            @if ($item->isDigital() && $order->isPaid())
                                <div class="mt-2 space-y-2 rounded-lg bg-gray-50 p-3 text-sm">
                                    @foreach ($item->licenseKeys as $licenseKey)
                                        <p><code class="font-mono" dir="ltr">{{ $licenseKey->code }}</code></p>
                                    @endforeach
                                    @foreach ($item->downloads as $grant)
                                        <p>{{ $grant->file?->name }} · {{ __('store.admin.orders.downloads_used', ['count' => $grant->downloads]) }}@if ($grant->problem()) · {{ __('store.downloads.problems.'.$grant->problem()) }}@endif</p>
                                    @endforeach
                                    @if ($item->downloads->isNotEmpty() && $canManage)
                                        <form method="POST" action="{{ route('admin.store.orders.downloads.reset', [$order, $item]) }}">@csrf<button type="submit" class="text-xs font-medium text-brand-700 underline">{{ __('store.admin.orders.reset_downloads') }}</button></form>
                                    @endif
                                    @if ($text = $digital->text($item))<p class="whitespace-pre-line" dir="auto">{{ $text }}</p>@endif
                                    @if ($item->delivered_at === null && $canManage)
                                        <form method="POST" action="{{ route('admin.store.orders.deliver', [$order, $item]) }}" class="space-y-2" data-test="deliver-form">
                                            @csrf
                                            <label for="deliver-{{ $item->id }}" class="text-xs font-medium text-gray-700">{{ __('store.admin.orders.deliver_label') }}</label>
                                            <textarea id="deliver-{{ $item->id }}" name="content" rows="3" required maxlength="5000" class="{{ $field }}" placeholder="{{ __('store.admin.orders.deliver_placeholder') }}"></textarea>
                                            <x-primary-button>{{ __('store.admin.orders.deliver') }}</x-primary-button>
                                        </form>
                                    @endif
                                </div>
                            @endif
                        </li>
                    @endforeach
                </ul>
                <dl class="mt-3 grid gap-1 border-t border-gray-100 pt-3 text-sm sm:ms-auto sm:w-80">
                    <div class="flex justify-between"><dt>{{ __('store.totals.subtotal') }}</dt><dd class="tabular-nums">{{ $order->money($order->subtotal) }}</dd></div>
                    @if ((float) $order->discount_amount > 0)<div class="flex justify-between text-green-700"><dt>{{ __('store.totals.discount') }} <span class="font-mono" dir="ltr">{{ $order->coupon_code }}</span></dt><dd class="tabular-nums">−{{ $order->money($order->discount_amount) }}</dd></div>@endif
                    @if ($order->requires_shipping)<div class="flex justify-between"><dt>{{ __('store.totals.shipping') }}</dt><dd class="tabular-nums">{{ $order->money($order->shipping_amount) }}</dd></div>@endif
                    @if ((float) $order->cod_fee > 0)<div class="flex justify-between"><dt>{{ __('store.totals.cod_fee') }}</dt><dd class="tabular-nums">{{ $order->money($order->cod_fee) }}</dd></div>@endif
                    <div class="flex justify-between text-gray-600"><dt>{{ $order->prices_include_tax ? __('store.totals.tax_included', ['percent' => (float) $order->tax_percent]) : __('store.totals.tax', ['percent' => (float) $order->tax_percent]) }}</dt><dd class="tabular-nums">{{ $order->money($order->tax_amount) }}</dd></div>
                    <div class="flex justify-between border-t border-gray-100 pt-2 font-semibold"><dt>{{ __('store.totals.total') }}</dt><dd class="tabular-nums">{{ $order->money($order->total) }}</dd></div>
                    @if ((float) $order->refunded_amount > 0)<div class="flex justify-between text-red-700"><dt>{{ __('store.totals.refunded') }}</dt><dd class="tabular-nums">−{{ $order->money($order->refunded_amount) }}</dd></div>@endif
                </dl>
            </section>

            {{-- Shipping: new parcels and the ones sent. --}}
            @if ($order->requires_shipping)
                <section class="rounded-2xl border border-gray-200 bg-white p-5" aria-labelledby="ship-title" data-test="shipping-panel">
                    <h2 id="ship-title" class="font-semibold">{{ __('store.orders.shipments') }}</h2>
                    @foreach ($order->shipments as $shipment)
                        <div class="mt-3 flex flex-wrap items-start justify-between gap-3 rounded-lg border border-gray-100 p-3 text-sm">
                            <div>
                                <p class="font-medium">{{ $shipment->carrier_name ?: __('store.admin.orders.no_carrier') }} @if ($shipment->tracking_number)<span class="font-mono" dir="ltr">{{ $shipment->tracking_number }}</span>@endif</p>
                                <p class="text-xs text-gray-500">{{ $date($shipment->shipped_at) }} · {{ collect($shipment->items)->map(fn ($quantity, $itemId) => ($order->items->firstWhere('id', (int) $itemId)?->displayName() ?? '—').' × '.$quantity)->implode('، ') }}</p>
                                @if ($shipment->tracking_url)<a href="{{ $shipment->tracking_url }}" target="_blank" rel="noopener noreferrer" class="text-xs text-brand-700 underline">{{ __('store.mail.track') }}</a>@endif
                            </div>
                            @if ($canManage)
                                <form method="POST" action="{{ route('admin.store.orders.shipments.update', [$order, $shipment]) }}" class="flex flex-wrap items-center gap-2">
                                    @csrf @method('PATCH')
                                    <select name="status" class="rounded-md border-gray-300 text-sm" aria-label="{{ __('store.admin.orders.shipment_status') }}">
                                        @foreach (\App\Models\Shipment::STATUSES as $status)
                                            <option value="{{ $status }}" @selected($shipment->status === $status)>{{ __('store.shipment_statuses.'.$status) }}</option>
                                        @endforeach
                                    </select>
                                    @if ($order->payment_status === 'cod')
                                        <label class="flex items-center gap-1 text-xs"><input type="checkbox" name="collected" value="1" class="rounded border-gray-300"> {{ __('store.admin.orders.cash_collected') }}</label>
                                    @endif
                                    <x-secondary-button type="submit">{{ __('ui.actions.save') }}</x-secondary-button>
                                </form>
                            @endif
                        </div>
                    @endforeach

                    @if ($toShip > 0 && $canManage && in_array($order->status, ['processing', 'shipped'], true))
                        <form method="POST" action="{{ route('admin.store.orders.ship', $order) }}" class="mt-4 space-y-3 border-t border-gray-100 pt-4" data-test="ship-form">
                            @csrf
                            <h3 class="text-sm font-semibold">{{ __('store.admin.orders.new_shipment') }}</h3>
                            @foreach ($order->items->filter(fn ($item) => $item->toShip() > 0) as $item)
                                <label class="flex items-center gap-3 text-sm">
                                    <input type="number" name="items[{{ $item->id }}]" min="0" max="{{ $item->toShip() }}" value="{{ $item->toShip() }}" class="w-20 rounded-md border-gray-300 text-sm">
                                    {{ $item->displayName() }} @if ($item->variantLabel())· {{ $item->variantLabel() }}@endif <span class="text-gray-500">({{ __('store.admin.orders.left_to_ship', ['count' => $item->toShip()]) }})</span>
                                </label>
                            @endforeach
                            <div class="grid gap-3 sm:grid-cols-3">
                                <div>
                                    <x-input-label for="carrier_id" :value="__('store.admin.orders.carrier')" />
                                    <select id="carrier_id" name="carrier_id" class="{{ $field }}">
                                        <option value="">{{ __('store.admin.orders.other_carrier') }}</option>
                                        @foreach ($carriers as $carrier)
                                            <option value="{{ $carrier->id }}" @selected($order->shippingMethod?->store_carrier_id === $carrier->id)>{{ $carrier->name }}</option>
                                        @endforeach
                                    </select>
                                </div>
                                <div>
                                    <x-input-label for="carrier_name" :value="__('store.admin.orders.carrier_name')" />
                                    <x-text-input id="carrier_name" name="carrier_name" maxlength="80" class="mt-1 block w-full" />
                                </div>
                                <div>
                                    <x-input-label for="tracking_number" :value="__('store.admin.orders.tracking_number')" />
                                    <x-text-input id="tracking_number" name="tracking_number" maxlength="80" dir="ltr" class="mt-1 block w-full" />
                                </div>
                            </div>
                            <label class="flex items-center gap-2 text-sm"><input type="hidden" name="notify" value="0"><input type="checkbox" name="notify" value="1" checked class="rounded border-gray-300"> {{ __('store.admin.orders.notify_customer') }}</label>
                            <x-primary-button>{{ __('store.admin.orders.ship') }}</x-primary-button>
                        </form>
                    @endif
                </section>
            @endif

            {{-- Refunds and cancelling. --}}
            @if ($canRefund && $order->isPaid())
                <section class="rounded-2xl border border-gray-200 bg-white p-5" aria-labelledby="refund-title" x-data="{ open: false }" data-test="refund-panel">
                    <div class="flex items-center justify-between">
                        <h2 id="refund-title" class="font-semibold">{{ __('store.admin.orders.refund_title') }}</h2>
                        <button type="button" class="text-sm font-medium text-brand-700 underline" @click="open = ! open" :aria-expanded="open.toString()">{{ __('store.admin.orders.refund') }}</button>
                    </div>
                    <form method="POST" action="{{ route('admin.store.orders.refund', $order) }}" x-show="open" x-cloak class="mt-4 space-y-3">
                        @csrf
                        <p class="text-sm text-gray-600">{{ __('store.admin.orders.refund_left', ['amount' => $order->money((float) $order->total - (float) $order->refunded_amount)]) }}</p>
                        @foreach ($order->items->filter(fn ($item) => $item->quantity > $item->refunded_quantity) as $item)
                            <label class="flex items-center gap-3 text-sm">
                                <input type="number" name="items[{{ $item->id }}]" min="0" max="{{ $item->quantity - $item->refunded_quantity }}" value="0" class="w-20 rounded-md border-gray-300 text-sm">
                                {{ $item->displayName() }} <span class="text-gray-500">({{ $order->money($item->total) }})</span>
                            </label>
                        @endforeach
                        <div class="grid gap-3 sm:grid-cols-2">
                            <div>
                                <x-input-label for="refund_amount" :value="__('store.admin.orders.refund_amount')" />
                                <x-text-input id="refund_amount" name="amount" type="number" step="0.01" min="0.01" :max="(float) $order->total - (float) $order->refunded_amount" :value="old('amount', (float) $order->total - (float) $order->refunded_amount)" required class="mt-1 block w-full" />
                            </div>
                            <div>
                                <x-input-label for="refund_note" :value="__('store.admin.orders.refund_note')" />
                                <x-text-input id="refund_note" name="note" :value="old('note')" required maxlength="1000" class="mt-1 block w-full" />
                            </div>
                        </div>
                        <label class="flex items-center gap-2 text-sm"><input type="hidden" name="restock" value="0"><input type="checkbox" name="restock" value="1" checked class="rounded border-gray-300"> {{ __('store.admin.orders.restock') }}</label>
                        @if ($order->payments->contains(fn ($payment) => $payment->isPaid() && in_array($payment->provider, ['paymob', ...\App\Models\Payment::INSTALMENTS], true)))
                            <label class="flex items-center gap-2 text-sm"><input type="hidden" name="send_back" value="0"><input type="checkbox" name="send_back" value="1" checked class="rounded border-gray-300"> {{ __('store.admin.orders.send_back') }}</label>
                        @endif
                        <x-danger-button onclick="return confirm(@js(__('store.admin.orders.refund_confirm')))">{{ __('store.admin.orders.refund') }}</x-danger-button>
                    </form>
                </section>
            @endif
            @if ($canManage && $order->cancellable() && (! $order->isPaid() || $canRefund))
                <form method="POST" action="{{ route('admin.store.orders.cancel', $order) }}" class="flex flex-wrap items-end gap-3 rounded-2xl border border-red-100 bg-red-50/40 p-5" onsubmit="return confirm(@js(__('store.admin.orders.cancel_confirm')))" data-test="cancel-form">
                    @csrf
                    <div class="flex-1">
                        <x-input-label for="cancel_reason" :value="__('store.admin.orders.cancel_reason')" />
                        <x-text-input id="cancel_reason" name="reason" maxlength="500" class="mt-1 block w-full" />
                        @if ($order->isPaid())<p class="mt-1 text-xs text-gray-600">{{ __('store.admin.orders.cancel_refunds') }}</p>@endif
                    </div>
                    <x-danger-button>{{ __('store.admin.orders.cancel') }}</x-danger-button>
                </form>
            @endif

            {{-- History, notes and messages. --}}
            <section class="rounded-2xl border border-gray-200 bg-white p-5" aria-labelledby="history-title">
                <h2 id="history-title" class="font-semibold">{{ __('store.orders.history') }}</h2>
                @if ($canManage)
                    <form method="POST" action="{{ route('admin.store.orders.notes', $order) }}" class="mt-3 space-y-2" data-test="note-form">
                        @csrf
                        <label for="note-text" class="sr-only">{{ __('store.admin.orders.note') }}</label>
                        <textarea id="note-text" name="text" rows="2" required maxlength="2000" class="{{ $field }}" placeholder="{{ __('store.admin.orders.note_placeholder') }}"></textarea>
                        <div class="flex flex-wrap items-center gap-3">
                            <label class="flex items-center gap-2 text-sm"><input type="hidden" name="to_customer" value="0"><input type="checkbox" name="to_customer" value="1" class="rounded border-gray-300"> {{ __('store.admin.orders.send_to_customer') }}</label>
                            <x-secondary-button type="submit">{{ __('store.admin.orders.add_note') }}</x-secondary-button>
                        </div>
                    </form>
                @endif
                <ol class="mt-4 space-y-3 border-s border-gray-200 ps-4 text-sm">
                    @foreach ($order->events as $event)
                        <li>
                            <p class="font-medium">{{ __('store.events.'.$event->type) }} @unless ($event->is_public)<span class="text-xs font-normal text-gray-500">· {{ __('store.admin.orders.staff_only') }}</span>@endunless</p>
                            @foreach (['text', 'note', 'reason', 'tracking', 'amount', 'carrier'] as $detail)
                                @if (filled($event->data[$detail] ?? null))<p class="whitespace-pre-line text-gray-700" dir="auto">{{ $event->data[$detail] }}</p>@endif
                            @endforeach
                            <p class="text-xs text-gray-500">{{ $date($event->created_at) }}@if ($event->actor) · {{ $event->actor->name }}@endif</p>
                        </li>
                    @endforeach
                </ol>
            </section>
        </div>

        <aside class="space-y-6">
            <section class="rounded-2xl border border-gray-200 bg-white p-5 text-sm" aria-labelledby="customer-title" x-data="{ edit: false }">
                <div class="flex items-center justify-between">
                    <h2 id="customer-title" class="font-semibold">{{ __('store.admin.orders.customer') }}</h2>
                    @if ($canManage)<button type="button" class="text-xs font-medium text-brand-700 underline" @click="edit = ! edit">{{ __('store.admin.orders.edit') }}</button>@endif
                </div>
                <div x-show="! edit" class="mt-2 space-y-2">
                    <p>{{ $order->customer_name }}@if ($order->user) · <a href="{{ route('admin.members.show', $order->user) }}" class="text-brand-700 underline">{{ __('store.admin.orders.member') }}</a>@else <span class="text-xs text-gray-500">· {{ __('store.admin.orders.guest') }}</span>@endif</p>
                    <p dir="ltr" class="text-start"><a href="mailto:{{ $order->customer_email }}" class="underline">{{ $order->customer_email }}</a></p>
                    @if ($order->customer_phone)<p dir="ltr" class="text-start"><a href="tel:{{ $order->customer_phone }}" class="underline">{{ $order->customer_phone }}</a></p>@endif
                    @if ($order->requires_shipping)
                        <div class="border-t border-gray-100 pt-2">
                            <p class="text-xs text-gray-500">{{ __('store.orders.ship_to') }}</p>
                            <p>{{ $address['street'] ?? '' }} {{ $address['building'] ?? '' }}<br>{{ $address['district'] ?? '' }} {{ $address['city'] ?? '' }} {{ $address['postal_code'] ?? '' }}<br>{{ isset($address['country']) ? \App\Support\Countries::name($address['country']) : '' }}</p>
                            @if (filled($address['notes'] ?? null))<p class="text-gray-600">{{ $address['notes'] }}</p>@endif
                            @if ($order->shippingMethodLabel())<p class="mt-1 text-xs text-gray-500">{{ $order->shippingMethodLabel() }}</p>@endif
                        </div>
                    @endif
                    @if ($order->customer_note)<p class="rounded-lg bg-amber-50 p-2 text-amber-900">{{ $order->customer_note }}</p>@endif
                    @if ($order->staff_note)<p class="rounded-lg bg-gray-50 p-2"><span class="text-xs text-gray-500">{{ __('store.admin.orders.staff_note') }}</span><br>{{ $order->staff_note }}</p>@endif
                </div>
                @if ($canManage)
                    <form method="POST" action="{{ route('admin.store.orders.customer', $order) }}" x-show="edit" x-cloak class="mt-3 space-y-2">
                        @csrf @method('PATCH')
                        <x-text-input name="customer_name" :value="$order->customer_name" required maxlength="120" class="block w-full" :aria-label="__('store.checkout.fields.name')" />
                        <x-text-input name="customer_email" type="email" :value="$order->customer_email" required dir="ltr" class="block w-full" :aria-label="__('store.checkout.fields.email')" />
                        <x-text-input name="customer_phone" :value="$order->customer_phone" dir="ltr" class="block w-full" :aria-label="__('store.checkout.fields.phone')" />
                        @if ($order->requires_shipping)
                            @foreach (['city', 'district', 'street', 'building', 'postal_code', 'notes'] as $part)
                                <x-text-input :name="'address['.$part.']'" :value="$address[$part] ?? ''" maxlength="160" class="block w-full" :placeholder="__('store.checkout.fields.'.$part)" :aria-label="__('store.checkout.fields.'.$part)" />
                            @endforeach
                        @endif
                        <textarea name="staff_note" rows="2" maxlength="2000" class="{{ $field }}" placeholder="{{ __('store.admin.orders.staff_note') }}">{{ $order->staff_note }}</textarea>
                        <x-primary-button>{{ __('ui.actions.save') }}</x-primary-button>
                    </form>
                @endif
            </section>

            <section class="rounded-2xl border border-gray-200 bg-white p-5 text-sm" aria-labelledby="payments-title">
                <h2 id="payments-title" class="font-semibold">{{ __('store.admin.orders.payments') }}</h2>
                @forelse ($order->payments as $payment)
                    <p class="mt-2">
                        @can(\App\Enums\Permission::BillingView->value)<a href="{{ route('admin.payments.show', $payment) }}" class="font-mono text-brand-700 underline" dir="ltr">{{ $payment->reference() }}</a>@else<span class="font-mono" dir="ltr">{{ $payment->reference() }}</span>@endcan
                        · {{ __('billing.providers.'.$payment->provider) }} · <x-payment-status :status="$payment->status" />
                    </p>
                    @if ($payment->inReview())<p class="text-xs text-amber-800">{{ __('store.admin.orders.receipt_waiting') }}</p>@endif
                @empty
                    <p class="mt-2 text-gray-600">{{ $order->payment_method === 'cod' ? __('store.admin.orders.cod_collect') : __('store.admin.orders.no_payments') }}</p>
                @endforelse
            </section>

            @if ($otherOrders->isNotEmpty())
                <section class="rounded-2xl border border-gray-200 bg-white p-5 text-sm" aria-labelledby="other-title">
                    <h2 id="other-title" class="font-semibold">{{ __('store.admin.orders.other_orders') }}</h2>
                    <ul class="mt-2 space-y-1">
                        @foreach ($otherOrders as $other)
                            <li class="flex justify-between"><a href="{{ route('admin.store.orders.show', $other) }}" class="text-brand-700 underline">{{ $other->label() }}</a><span>{{ $other->money($other->total) }} · {{ __('store.statuses.'.$other->status) }}</span></li>
                        @endforeach
                    </ul>
                </section>
            @endif
        </aside>
    </div>
</x-layouts.admin>
