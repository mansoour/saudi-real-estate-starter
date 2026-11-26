@php
    $tz = config('saas.business_timezone');
    $date = fn ($value) => $value?->timezone($tz)->locale(app()->getLocale())->translatedFormat('j M Y, H:i');
    $withKey = fn (string $url) => $key ? $url.(str_contains($url, '?') ? '&' : '?').'key='.$key : $url;
    $address = (array) $order->shipping_address;
@endphp
<x-layouts.public :title="__('store.orders.title', ['number' => $order->number])">
    <div class="mx-auto max-w-5xl space-y-6 px-4 py-8 sm:px-6 lg:px-8" data-test="order-page">
        <div class="flex flex-wrap items-start justify-between gap-3">
            <div>
                <h1 class="font-display text-3xl font-bold text-gray-900">{{ __('store.orders.title', ['number' => $order->number]) }}</h1>
                <p class="mt-1 text-sm text-gray-600">{{ __('store.orders.placed_on', ['date' => $date($order->created_at)]) }}</p>
            </div>
            <div class="flex flex-wrap items-center gap-2">
                @include('store.orders._status', ['order' => $order])
                @if ($order->isPaid() || $order->payment_status === 'refunded')
                    <a href="{{ $withKey(route('orders.invoice', $order)) }}" target="_blank" class="rounded-lg px-3 py-1.5 text-sm font-medium text-brand-700 ring-1 ring-gray-200 hover:bg-gray-50">{{ __('store.orders.invoice') }}</a>
                @endif
            </div>
        </div>

        @if (session('order-status'))
            <p role="status" @class(['rounded-xl px-4 py-3 text-sm', 'bg-red-50 text-red-800' => session('order-status') === 'payment-failed', 'bg-green-50 text-green-800' => session('order-status') !== 'payment-failed']) data-test="order-flash">{{ __('store.orders.flash.'.session('order-status')) }}</p>
        @endif
        @error('request')<p role="alert" class="rounded-xl bg-red-50 px-4 py-3 text-sm text-red-800">{{ $message }}</p>@enderror

        {{-- What the customer needs to do now. --}}
        @if ($order->awaitsPayment())
            <section class="rounded-2xl border border-amber-200 bg-amber-50 p-5" aria-labelledby="pay-title" data-test="order-pay">
                <h2 id="pay-title" class="font-semibold text-amber-900">{{ __('store.orders.waiting_payment') }}</h2>
                @if ($order->expires_at)
                    <p class="mt-1 text-sm text-amber-900">{{ __('store.orders.pay_before', ['date' => $date($order->expires_at)]) }}</p>
                @endif
                @if ($order->payment_method === 'online')
                    <form method="POST" action="{{ $withKey(route('orders.pay', $order)) }}" class="mt-3">
                        @csrf
                        <x-primary-button>{{ __('store.orders.pay_now', ['amount' => $order->money($order->total)]) }}</x-primary-button>
                    </form>
                @elseif ($order->payment_method === 'transfer' && $payment)
                    @php($account = $payment->paymentAccount)
                    @if ($account)
                        <dl class="mt-3 grid gap-1 text-sm text-amber-950 sm:grid-cols-2">
                            <div><dt class="text-xs text-amber-800">{{ __('store.orders.account_name') }}</dt><dd class="font-medium">{{ $account->account_name }}</dd></div>
                            @if ($account->iban)<div><dt class="text-xs text-amber-800">{{ __('store.orders.iban') }}</dt><dd class="font-mono" dir="ltr">{{ $account->iban }}</dd></div>@endif
                            @if ($account->account_number)<div><dt class="text-xs text-amber-800">{{ __('store.orders.account_number') }}</dt><dd class="font-mono" dir="ltr">{{ $account->account_number }}</dd></div>@endif
                            @if ($account->phone)<div><dt class="text-xs text-amber-800">{{ __('store.orders.wallet_phone') }}</dt><dd class="font-mono" dir="ltr">{{ $account->phone }}</dd></div>@endif
                            <div><dt class="text-xs text-amber-800">{{ __('store.orders.amount') }}</dt><dd class="font-semibold">{{ $order->money($order->total) }}</dd></div>
                            <div><dt class="text-xs text-amber-800">{{ __('store.orders.reference') }}</dt><dd class="font-mono" dir="ltr">{{ $order->number }}</dd></div>
                        </dl>
                    @endif
                    @if ($payment->inReview())
                        <p class="mt-3 text-sm font-medium text-amber-900">{{ __('store.orders.receipt_in_review') }}</p>
                    @elseif ($payment->status === 'failed' && $payment->review_note)
                        <p class="mt-3 text-sm text-red-800">{{ __('store.orders.receipt_rejected', ['note' => $payment->review_note]) }}</p>
                    @endif
                    <form method="POST" action="{{ $withKey(route('orders.receipt', $order)) }}" enctype="multipart/form-data" class="mt-3 flex flex-wrap items-end gap-3" data-test="receipt-form">
                        @csrf
                        <div>
                            <label for="receipt" class="text-sm font-medium text-amber-950">{{ $payment->receipt_path ? __('store.orders.replace_receipt') : __('store.orders.send_receipt') }}</label>
                            <input id="receipt" name="receipt" type="file" accept="image/*,application/pdf" required class="mt-1 block text-sm">
                            <x-input-error :messages="$errors->get('receipt')" class="mt-1" />
                        </div>
                        <x-primary-button>{{ __('store.orders.upload') }}</x-primary-button>
                    </form>
                @endif
            </section>
        @elseif ($order->payment_status === 'cod' && ! in_array($order->status, ['cancelled', 'refunded'], true))
            <p class="rounded-2xl border border-blue-200 bg-blue-50 p-4 text-sm text-blue-900">{{ __('store.orders.cod_note', ['amount' => $order->money($order->total)]) }}</p>
        @endif

        {{-- Digital items: links, keys and instructions once delivered. --}}
        @php($digitalItems = $order->items->filter->isDigital())
        @if ($digitalItems->isNotEmpty() && $order->isPaid())
            <section class="rounded-2xl border border-gray-200 bg-white p-5" aria-labelledby="digital-title" data-test="order-digital">
                <h2 id="digital-title" class="font-semibold">{{ __('store.orders.your_digital') }}</h2>
                <ul class="mt-3 space-y-4">
                    @foreach ($digitalItems as $item)
                        <li>
                            <p class="font-medium">{{ $item->displayName() }}@if ($item->variantLabel()) <span class="text-gray-500">· {{ $item->variantLabel() }}</span>@endif</p>
                            @if ($item->delivered_at === null)
                                <p class="text-sm text-gray-600">{{ __('store.orders.being_prepared') }}</p>
                            @else
                                <div class="mt-2 space-y-2 text-sm">
                                    @foreach ($item->downloads as $grant)
                                        <div class="flex flex-wrap items-center gap-3">
                                            @if ($grant->problem() === null)
                                                <a href="{{ $grant->url() }}" class="inline-flex items-center gap-1.5 rounded-lg bg-brand-600 px-3 py-1.5 font-medium text-on-primary hover:bg-brand-700">@svg('lucide-download', 'h-4 w-4', ['aria-hidden' => 'true']) {{ $grant->file?->name }}</a>
                                            @else
                                                <span class="text-gray-500">{{ $grant->file?->name }}: {{ __('store.downloads.problems.'.$grant->problem()) }}</span>
                                            @endif
                                            <span class="text-xs text-gray-500">
                                                @if ($grant->remaining() !== null){{ trans_choice('store.downloads.left', $grant->remaining(), ['count' => $grant->remaining()]) }}@endif
                                                @if ($grant->expires_at) · {{ __('store.downloads.until', ['date' => $grant->expires_at->timezone($tz)->translatedFormat('j M Y')]) }}@endif
                                            </span>
                                        </div>
                                    @endforeach
                                    @foreach ($item->licenseKeys as $licenseKey)
                                        <p class="flex items-center gap-2" x-data="{ copied: false }">
                                            <code class="rounded bg-gray-100 px-2 py-1 font-mono" dir="ltr">{{ $licenseKey->code }}</code>
                                            <button type="button" class="text-xs text-brand-700 underline" @click="navigator.clipboard.writeText(@js($licenseKey->code)); copied = true">{{ __('store.orders.copy') }}</button>
                                            <span x-show="copied" x-cloak class="text-xs text-green-700">{{ __('store.orders.copied') }}</span>
                                        </p>
                                    @endforeach
                                    @if ($text = $digital->text($item))
                                        <p class="whitespace-pre-line rounded-lg bg-gray-50 p-3" dir="auto">{{ $text }}</p>
                                    @endif
                                </div>
                            @endif
                        </li>
                    @endforeach
                </ul>
            </section>
        @endif

        <div class="grid gap-6 lg:grid-cols-[1fr_20rem]">
            <section class="rounded-2xl border border-gray-200 bg-white p-5" aria-labelledby="items-title">
                <h2 id="items-title" class="font-semibold">{{ __('store.orders.items') }}</h2>
                <ul class="mt-3 divide-y divide-gray-100">
                    @foreach ($order->items as $item)
                        @php($cover = $item->product?->images->first())
                        <li class="flex gap-3 py-3">
                            <span class="h-14 w-14 shrink-0 overflow-hidden rounded-lg bg-gray-50">@if ($cover)<img src="{{ $cover->url(480) }}" alt="" class="h-full w-full object-cover">@endif</span>
                            <span class="min-w-0 flex-1">
                                @if ($item->product?->isVisible())
                                    <a href="{{ $item->product->url() }}" class="font-medium hover:underline">{{ $item->displayName() }}</a>
                                @else
                                    <span class="font-medium">{{ $item->displayName() }}</span>
                                @endif
                                @if ($item->variantLabel())<span class="block text-sm text-gray-600">{{ $item->variantLabel() }}</span>@endif
                                <span class="block text-sm text-gray-600">{{ $order->money($item->unit_price) }} × {{ $item->quantity }}</span>
                                @if ($item->refunded_quantity > 0)<span class="block text-xs text-gray-500">{{ __('store.orders.refunded_quantity', ['count' => $item->refunded_quantity]) }}</span>@endif
                            </span>
                            <span class="shrink-0 font-medium tabular-nums">{{ $order->money($item->total) }}</span>
                        </li>
                    @endforeach
                </ul>
                <dl class="mt-3 space-y-1 border-t border-gray-100 pt-3 text-sm">
                    <div class="flex justify-between"><dt>{{ __('store.totals.subtotal') }}</dt><dd class="tabular-nums">{{ $order->money($order->subtotal) }}</dd></div>
                    @if ((float) $order->discount_amount > 0)<div class="flex justify-between text-green-700"><dt>{{ __('store.totals.discount') }} @if ($order->coupon_code)<span class="font-mono" dir="ltr">{{ $order->coupon_code }}</span>@endif</dt><dd class="tabular-nums">−{{ $order->money($order->discount_amount) }}</dd></div>@endif
                    @if ($order->requires_shipping)<div class="flex justify-between"><dt>{{ __('store.totals.shipping') }}</dt><dd class="tabular-nums">{{ (float) $order->shipping_amount > 0 ? $order->money($order->shipping_amount) : __('store.checkout.free') }}</dd></div>@endif
                    @if ((float) $order->cod_fee > 0)<div class="flex justify-between"><dt>{{ __('store.totals.cod_fee') }}</dt><dd class="tabular-nums">{{ $order->money($order->cod_fee) }}</dd></div>@endif
                    @if (! $order->prices_include_tax && (float) $order->tax_amount > 0)<div class="flex justify-between"><dt>{{ __('store.totals.tax', ['percent' => (float) $order->tax_percent]) }}</dt><dd class="tabular-nums">{{ $order->money($order->tax_amount) }}</dd></div>@endif
                    <div class="flex justify-between border-t border-gray-100 pt-2 text-base font-semibold"><dt>{{ __('store.totals.total') }}</dt><dd class="tabular-nums">{{ $order->money($order->total) }}</dd></div>
                    @if ($order->prices_include_tax && (float) $order->tax_amount > 0)<p class="text-xs text-gray-500">{{ __('store.totals.tax_included', ['percent' => (float) $order->tax_percent]) }}: {{ $order->money($order->tax_amount) }}</p>@endif
                    @if ((float) $order->refunded_amount > 0)<div class="flex justify-between text-gray-600"><dt>{{ __('store.totals.refunded') }}</dt><dd class="tabular-nums">−{{ $order->money($order->refunded_amount) }}</dd></div>@endif
                </dl>
            </section>

            <div class="space-y-6">
                <section class="rounded-2xl border border-gray-200 bg-white p-5 text-sm" aria-labelledby="details-title">
                    <h2 id="details-title" class="font-semibold">{{ __('store.orders.details') }}</h2>
                    <dl class="mt-2 space-y-2">
                        <div><dt class="text-xs text-gray-500">{{ __('store.orders.payment') }}</dt><dd>{{ __('store.payment_methods.'.$order->payment_method) }} · {{ __('store.payment_statuses.'.$order->payment_status) }}</dd></div>
                        <div><dt class="text-xs text-gray-500">{{ __('store.orders.contact') }}</dt><dd>{{ $order->customer_name }}<br><span dir="ltr">{{ $order->customer_email }}</span>@if ($order->customer_phone)<br><span dir="ltr">{{ $order->customer_phone }}</span>@endif</dd></div>
                        @if ($order->requires_shipping)
                            <div><dt class="text-xs text-gray-500">{{ __('store.orders.ship_to') }}</dt><dd>{{ collect([$address['street'] ?? null, $address['building'] ?? null, $address['district'] ?? null, $address['city'] ?? null, isset($address['country']) ? \App\Support\Countries::name($address['country']) : null])->filter()->implode(app()->getLocale() === 'ar' ? '، ' : ', ') }}</dd></div>
                            @if ($order->shippingMethodLabel())<div><dt class="text-xs text-gray-500">{{ __('store.orders.shipping_method') }}</dt><dd>{{ $order->shippingMethodLabel() }}</dd></div>@endif
                        @endif
                    </dl>
                </section>

                @if ($order->shipments->isNotEmpty())
                    <section class="rounded-2xl border border-gray-200 bg-white p-5 text-sm" aria-labelledby="shipments-title" data-test="order-shipments">
                        <h2 id="shipments-title" class="font-semibold">{{ __('store.orders.shipments') }}</h2>
                        <ul class="mt-2 space-y-3">
                            @foreach ($order->shipments as $shipment)
                                <li>
                                    <p class="font-medium">{{ __('store.shipment_statuses.'.$shipment->status) }} · {{ $date($shipment->shipped_at) }}</p>
                                    @if ($shipment->carrier_name)<p>{{ $shipment->carrier_name }} @if ($shipment->tracking_number)<span class="font-mono" dir="ltr">{{ $shipment->tracking_number }}</span>@endif</p>@endif
                                    @if ($shipment->tracking_url)<a href="{{ $shipment->tracking_url }}" target="_blank" rel="noopener noreferrer" class="font-medium text-brand-700 underline">{{ __('store.mail.track') }}</a>@endif
                                </li>
                            @endforeach
                        </ul>
                    </section>
                @endif

                <section class="rounded-2xl border border-gray-200 bg-white p-5 text-sm" aria-labelledby="history-title">
                    <h2 id="history-title" class="font-semibold">{{ __('store.orders.history') }}</h2>
                    <ol class="mt-2 space-y-2 border-s border-gray-200 ps-4">
                        @foreach ($order->events as $event)
                            <li>
                                <p class="font-medium">{{ __('store.events.'.$event->type) }}</p>
                                @if ($event->type === 'message' && filled($event->data['text'] ?? null))<p class="whitespace-pre-line text-gray-700" dir="auto">{{ $event->data['text'] }}</p>@endif
                                <p class="text-xs text-gray-500">{{ $date($event->created_at) }}</p>
                            </li>
                        @endforeach
                    </ol>
                </section>
            </div>
        </div>

        {{-- Cancel or return. --}}
        @if ($canCancel || $canReturn)
            <section class="rounded-2xl border border-gray-200 bg-white p-5" aria-labelledby="request-title" x-data="{ open: false }" data-test="order-request">
                <div class="flex flex-wrap items-center justify-between gap-3">
                    <h2 id="request-title" class="font-semibold">{{ $canCancel ? __('store.orders.cancel_title') : __('store.orders.return_title') }}</h2>
                    <button type="button" class="text-sm font-medium text-brand-700 underline" @click="open = ! open" :aria-expanded="open.toString()">{{ $canCancel ? __('store.orders.cancel_button') : __('store.orders.return_button') }}</button>
                </div>
                <form method="POST" action="{{ $withKey(route('orders.request', $order)) }}" x-show="open" x-cloak class="mt-4 space-y-3">
                    @csrf
                    <input type="hidden" name="type" value="{{ $canCancel ? 'cancel' : 'return' }}">
                    @if ($canReturn && ! $canCancel)
                        <fieldset class="space-y-2">
                            <legend class="text-sm font-medium text-gray-700">{{ __('store.orders.return_which') }}</legend>
                            @foreach ($order->items->filter->isPhysical() as $item)
                                <label class="flex items-center gap-3 text-sm">
                                    <input type="number" name="items[{{ $item->id }}]" min="0" max="{{ $item->quantity }}" value="0" class="w-20 rounded-md border-gray-300 text-sm">
                                    {{ $item->displayName() }} @if ($item->variantLabel())· {{ $item->variantLabel() }}@endif <span class="text-gray-500">(× {{ $item->quantity }})</span>
                                </label>
                            @endforeach
                        </fieldset>
                    @endif
                    <div>
                        <x-input-label for="reason" :value="__('store.orders.reason')" />
                        <select id="reason" name="reason" class="mt-1 block w-full rounded-md border-gray-300 text-sm shadow-sm">
                            @foreach (\App\Models\OrderRequest::REASONS as $reason)
                                <option value="{{ $reason }}">{{ __('store.orders.reasons.'.$reason) }}</option>
                            @endforeach
                        </select>
                    </div>
                    <div>
                        <x-input-label for="details" :value="__('store.orders.details_optional')" />
                        <textarea id="details" name="details" rows="2" maxlength="1000" class="mt-1 block w-full rounded-md border-gray-300 text-sm shadow-sm"></textarea>
                    </div>
                    <x-danger-button>{{ __('store.orders.send_request') }}</x-danger-button>
                </form>
            </section>
        @endif
        @foreach ($order->requests as $orderRequest)
            <p class="rounded-xl bg-gray-50 px-4 py-3 text-sm text-gray-700">{{ __('store.orders.request_line', ['type' => __('store.requests.types.'.$orderRequest->type), 'status' => __('store.requests.statuses.'.$orderRequest->status)]) }}@if ($orderRequest->staff_note) · {{ $orderRequest->staff_note }}@endif</p>
        @endforeach

        @guest
            <p class="text-center text-sm text-gray-600">{{ __('store.orders.keep_link') }}</p>
        @endguest
    </div>
</x-layouts.public>
