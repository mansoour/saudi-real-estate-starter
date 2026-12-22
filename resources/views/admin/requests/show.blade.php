<x-layouts.admin :title="$item->kindLabel().' '.$item->reference()">
    @php
        $tz = config('saas.business_timezone');
        $currency = (string) config('saas.currency', 'SAR');
        $city = $item->detail('city');
        // What the request is about, in words: [label, value, left-to-right].
        $details = [];
        foreach (\App\Services\Properties\PropertyRequests::DETAILS[$item->kind] as $key) {
            $value = $item->detail($key);
            if ($value === null || $value === '' || $value === false || $value === [] || in_array($key, ['latitude', 'longitude'], true)) {
                continue;
            }
            $details[] = match ($key) {
                'purpose' => [__('requests.fields.purpose_'.$item->kind), __('requests.purposes_'.$item->kind.'.'.$value), false],
                'type' => [__('requests.fields.type'), $realEstate->typeName($value), false],
                'city' => [__('requests.fields.city'), $realEstate->cityName($value), false],
                'district' => [__('requests.fields.district'), $realEstate->districtName($city, $value), false],
                'reason' => [__('requests.fields.reason'), __('requests.reasons.'.$value), false],
                'budget_min', 'budget_max', 'price' => [__('requests.fields.'.$key), \App\Billing\Money::amount((float) $value, $currency), false],
                'area', 'area_min' => [__('requests.fields.'.$key), __('properties.area_value', ['area' => number_format((float) $value)]), false],
                'bedrooms' => [__($item->kind === 'wanted' ? 'requests.fields.bedrooms_min' : 'requests.fields.bedrooms'), $value, false],
                'ad_license' => [__('requests.fields.ad_license'), $value, true],
                'title' => [__('requests.fields.listing_title'), $value, false],
                'rent_period' => [__('properties.admin.fields.rent_period'), __('properties.rent_periods.'.$value), false],
                'negotiable' => [__('properties.admin.fields.negotiable'), __('requests.admin.yes'), false],
                'living_rooms', 'floor', 'street_width', 'streets_count' => [__('properties.admin.fields.'.$key), $value, false],
                'facing' => [__('properties.admin.fields.facing'), __('properties.facings.'.$value), false],
                'furnishing' => [__('properties.admin.fields.furnishing'), __('properties.furnishing.'.$value), false],
                'usage' => [__('properties.admin.fields.usage'), __('properties.usages.'.$value), false],
                'condition' => [__('properties.admin.fields.condition'), __('properties.conditions.'.$value), false],
                'amenities', 'utilities' => [__('requests.listing.'.$key), collect((array) $value)->map(fn ($code) => __('properties.'.$key.'.'.$code))->implode(__('requests.admin.list_separator')), false],
                'ad_license_expires_on' => [__('properties.admin.fields.ad_license_expires_on'), $value, true],
                'fal_licence' => [__('properties.admin.fields.fal_licence'), $value, true],
                default => [__('requests.fields.'.$key), $value, false],
            };
        }
        $lat = $item->detail('latitude');
        $lng = $item->detail('longitude');
    @endphp

    <a href="{{ route('admin.requests.index') }}" class="inline-flex items-center gap-1 text-sm font-medium text-brand-700 hover:underline">@svg('lucide-arrow-left', 'h-4 w-4 rtl:rotate-180', ['aria-hidden' => 'true']) {{ __('requests.admin.back') }}</a>
    @if (session('status') && Lang::has('requests.admin.flash.'.session('status')))
        <p role="status" class="mt-4 rounded-md bg-green-50 px-3 py-2 text-sm text-green-800">{{ __('requests.admin.flash.'.session('status')) }}</p>
    @endif

    <div class="mt-4 grid gap-6 lg:grid-cols-[minmax(0,1fr)_22rem] lg:items-start">
        <div class="space-y-6">
            <section class="rounded-lg border border-gray-200 bg-white p-5" aria-labelledby="from-title">
                <h2 id="from-title" class="font-semibold text-gray-900">{{ __('requests.admin.from') }}</h2>
                <dl class="mt-3 grid gap-3 text-sm sm:grid-cols-2">
                    <div><dt class="text-gray-500">{{ __('requests.fields.name') }}</dt><dd class="font-medium text-gray-900">{{ $item->name }}@if ($item->user && auth()->user()->can('users.view')) <a href="{{ route('admin.members.show', $item->user) }}" class="ms-1 text-xs text-brand-700 underline">{{ __('requests.admin.member') }}</a>@endif</dd></div>
                    <div><dt class="text-gray-500">{{ __('requests.fields.phone') }}</dt><dd class="font-medium text-gray-900" dir="ltr">{{ $item->phone }}</dd></div>
                    @if ($item->email)<div><dt class="text-gray-500">{{ __('requests.fields.email') }}</dt><dd class="font-medium text-gray-900" dir="ltr">{{ $item->email }}</dd></div>@endif
                    <div><dt class="text-gray-500">{{ __('requests.admin.received') }}</dt><dd class="text-gray-900">{{ $item->created_at->timezone($tz)->translatedFormat('j F Y, H:i') }}</dd></div>
                </dl>
                <div class="mt-4 flex flex-wrap gap-2">
                    <a href="tel:{{ $item->phone }}" class="inline-flex items-center gap-2 rounded-xl bg-brand-800 px-3 py-2 text-sm font-semibold text-white hover:bg-brand-900" data-test="request-call">@svg('lucide-phone', 'h-4 w-4', ['aria-hidden' => 'true']) {{ __('requests.admin.call') }}</a>
                    <a href="https://wa.me/{{ $item->whatsappNumber() }}" target="_blank" rel="noopener noreferrer" class="inline-flex items-center gap-2 rounded-xl px-3 py-2 text-sm font-semibold text-brand-800 ring-1 ring-brand-300 hover:bg-brand-50" data-test="request-whatsapp">@svg('lucide-message-circle', 'h-4 w-4', ['aria-hidden' => 'true']) {{ __('requests.admin.whatsapp') }}</a>
                    @if ($item->email)
                        <a href="mailto:{{ $item->email }}?subject={{ rawurlencode($item->reference()) }}" class="inline-flex items-center gap-2 rounded-xl px-3 py-2 text-sm font-semibold text-brand-800 ring-1 ring-brand-300 hover:bg-brand-50">@svg('lucide-mail', 'h-4 w-4', ['aria-hidden' => 'true']) {{ __('requests.admin.email') }}</a>
                    @endif
                </div>
            </section>

            <section class="rounded-lg border border-gray-200 bg-white p-5" aria-labelledby="about-title">
                <h2 id="about-title" class="font-semibold text-gray-900">{{ __('requests.admin.about') }}</h2>
                @if ($item->property)
                    <p class="mt-3 text-sm">
                        <a href="{{ $item->property->url() }}" target="_blank" rel="noopener" class="font-medium text-brand-700 hover:underline">{{ $item->property->localized('title') }}</a>
                        <span class="font-mono text-xs text-gray-500" dir="ltr">{{ $item->property->reference() }}</span>
                        · {{ $item->property->priceLabel() }}
                    </p>
                @elseif ($item->property_id === null && in_array($item->kind, ['viewing', 'interest'], true))
                    <p class="mt-3 text-sm text-gray-500">{{ __('requests.admin.property_gone') }}</p>
                @endif
                @if ($item->kind === 'viewing')
                    <p class="mt-3 flex items-center gap-2 text-sm text-gray-800" data-test="request-viewing-time">@svg('lucide-calendar-clock', 'h-4 w-4 shrink-0 text-brand-700', ['aria-hidden' => 'true'])
                        {{ $item->preferred_date ? $item->preferred_date->translatedFormat('l j F Y') : __('requests.admin.any_day') }}{{ __('properties.location_separator') }}{{ $item->preferred_time ? __('requests.times.'.$item->preferred_time) : __('requests.any_time') }}</p>
                @endif
                @if ($details !== [])
                    <dl class="mt-3 grid gap-3 text-sm sm:grid-cols-2" data-test="request-details">
                        @foreach ($details as [$label, $value, $ltr])
                            <div><dt class="text-gray-500">{{ $label }}</dt><dd class="font-medium text-gray-900" @if ($ltr) dir="ltr" @endif>{{ $value }}</dd></div>
                        @endforeach
                    </dl>
                @endif
                @if ($lat !== null && $lng !== null)
                    <a href="https://www.google.com/maps/search/?api=1&query={{ $lat }},{{ $lng }}" target="_blank" rel="noopener" class="mt-3 inline-flex items-center gap-1.5 text-sm font-medium text-brand-700 underline">@svg('lucide-map', 'h-4 w-4', ['aria-hidden' => 'true']) {{ __('requests.admin.open_map') }}</a>
                @endif
                @if ($answers = $item->detail('answers'))
                    <dl class="mt-4 grid gap-3 border-t border-gray-100 pt-4 text-sm sm:grid-cols-2" data-test="request-answers">
                        @foreach ($answers as $answer)
                            @php $pick = fn ($value) => is_array($value) ? ($value[app()->getLocale()] ?? $value['en'] ?? reset($value)) : $value; @endphp
                            <div><dt class="text-gray-500">{{ $pick($answer['label']) }}</dt><dd class="whitespace-pre-line font-medium text-gray-900">{{ $pick($answer['value']) }}</dd></div>
                        @endforeach
                    </dl>
                @endif
                @if ($item->message)
                    <div class="mt-4 border-t border-gray-100 pt-4">
                        <p class="text-sm text-gray-500">{{ __('requests.fields.message') }}</p>
                        <p class="mt-1 whitespace-pre-line text-sm text-gray-900">{{ $item->message }}</p>
                    </div>
                @endif
            </section>

            @if ($item->images->isNotEmpty())
                <section class="rounded-lg border border-gray-200 bg-white p-5" aria-labelledby="photos-title">
                    <h2 id="photos-title" class="font-semibold text-gray-900">{{ __('requests.fields.photos') }}</h2>
                    <ul class="mt-3 grid grid-cols-2 gap-3 sm:grid-cols-4">
                        @foreach ($item->images as $image)
                            <li><a href="{{ $image->url() }}" target="_blank" rel="noopener"><img src="{{ $image->url(480) }}" alt="{{ __('requests.admin.photo', ['number' => $loop->iteration]) }}" class="aspect-[4/3] w-full rounded-md object-cover" loading="lazy"></a></li>
                        @endforeach
                    </ul>
                </section>
            @endif
            {{-- Everything that happened, newest first. --}}
            <section class="rounded-lg border border-gray-200 bg-white p-5" aria-labelledby="history-title" data-test="request-history">
                <h2 id="history-title" class="font-semibold text-gray-900">{{ __('requests.manage.history') }}</h2>
                <ol class="mt-3 space-y-3">
                    @foreach ($item->events as $event)
                        @php $d = $event->data ?? []; @endphp
                        <li class="flex gap-3 text-sm">
                            <span class="mt-1.5 h-2 w-2 shrink-0 rounded-full bg-brand-600" aria-hidden="true"></span>
                            <div class="min-w-0">
                                <p class="text-gray-900">
                                    @switch($event->type)
                                        @case('created') {{ __('requests.manage.events.created') }} @break
                                        @case('assigned') {{ $d['to'] ?? null ? __('requests.manage.events.assigned', ['name' => $d['to']]) : __('requests.manage.events.unassigned') }} @break
                                        @case('note') {{ __('requests.manage.events.note') }} @break
                                        @case('listing_property') {{ __($d['listed'] ?? false ? 'requests.manage.events.listing_listed' : 'requests.manage.events.listing_draft', ['reference' => $d['property'] ?? '']) }} @break
                                        @case('listing_published') {{ __('requests.manage.events.listing_published', ['reference' => $d['property'] ?? '']) }} @break
                                        @case('receipt_uploaded') {{ __('requests.manage.events.receipt_uploaded', ['account' => $d['account'] ?? '']) }} @break
                                        @default {{ __('requests.manage.events.'.($d['action'] ?? 'start'), ['amount' => $d['amount'] ?? '']) }}
                                    @endswitch
                                    @if ($d['reference'] ?? null)<span class="font-mono text-xs text-gray-500" dir="ltr">· {{ $d['reference'] }}</span>@endif
                                </p>
                                @if ($d['message'] ?? null)<p class="mt-0.5 whitespace-pre-line text-gray-600">{{ $d['message'] }}</p>@endif
                                <p class="mt-0.5 text-xs text-gray-500">{{ $event->created_at?->timezone($tz)->translatedFormat('j M Y, H:i') }}@if ($event->user) · {{ $event->user->name }}@endif @if ($d['notified'] ?? false) · {{ __('requests.manage.emailed') }}@endif</p>
                            </div>
                        </li>
                    @endforeach
                </ol>
            </section>
        </div>


        <aside class="space-y-4">
            @if ($item->kind === 'listing')
                <section class="rounded-lg border border-gray-200 bg-white p-5" data-test="request-convert">
                    <h2 class="font-semibold text-gray-900">{{ __('requests.admin.convert') }}</h2>
                    @if ($item->listedProperty && $item->listedProperty->status === 'draft')
                        {{-- The owner's listing waits: staff check (and can edit) the draft, then list it. --}}
                        <p class="mt-2 text-sm text-gray-700" data-test="listing-awaiting">{{ __('requests.admin.listing_awaiting') }}</p>
                        @can('properties.manage')
                            <a href="{{ route('admin.properties.edit', $item->listedProperty) }}" class="mt-2 inline-flex text-sm font-medium text-brand-700 underline">{{ __('requests.admin.listing_review', ['reference' => $item->listedProperty->reference()]) }}</a>
                            <form method="POST" action="{{ route('admin.requests.action', $item) }}" class="mt-3" data-test="listing-approve">
                                @csrf
                                <input type="hidden" name="action" value="approve_listing">
                                @if ($item->email)<label class="mb-2 flex items-center gap-2 text-sm"><input type="checkbox" name="notify" value="1" checked class="rounded border-gray-300 text-brand-600"> {{ __('requests.manage.notify', ['email' => $item->email]) }}</label>@endif
                                <x-primary-button>{{ __('requests.manage.actions.approve_listing') }}</x-primary-button>
                            </form>
                        @endcan
                    @elseif ($item->listedProperty)
                        <p class="mt-2 text-sm text-gray-700">{{ __('requests.admin.listing_live') }}</p>
                        @can('properties.manage')
                            <a href="{{ route('admin.properties.edit', $item->listedProperty) }}" class="mt-2 inline-flex text-sm font-medium text-brand-700 underline">{{ $item->listedProperty->reference() }}</a>
                        @endcan
                    @elseif (auth()->user()->can('properties.manage'))
                        <p class="mt-2 text-sm text-gray-600">{{ __('requests.admin.convert_hint') }}</p>
                        <form method="POST" action="{{ route('admin.requests.convert', $item) }}" class="mt-3">
                            @csrf
                            <x-primary-button>{{ __('requests.admin.convert_button') }}</x-primary-button>
                        </form>
                    @else
                        <p class="mt-2 text-sm text-gray-600">{{ __('requests.admin.convert_no_permission') }}</p>
                    @endif
                </section>
            @endif

            @php
                $currency = (string) config('saas.currency', 'SAR');
                $open = in_array($item->status, ['new', 'in_progress'], true);
                $statusActions = $open ? array_keys(array_filter(['start' => $item->status === 'new', 'complete' => true, 'close' => true, 'cancel' => true])) : ['reopen'];
                $tone = ['new' => 'bg-amber-100 text-amber-900', 'in_progress' => 'bg-sky-100 text-sky-900', 'completed' => 'bg-green-100 text-green-900', 'closed' => 'bg-gray-200 text-gray-800', 'cancelled' => 'bg-gray-100 text-gray-700'];
                $notify = $item->email ? true : false;
            @endphp

            {{-- Where it stands, and what to do next; a message can go to the visitor by email. --}}
            <section class="rounded-lg border border-gray-200 bg-white p-5" data-test="request-actions">
                <div class="flex items-center justify-between gap-3">
                    <h2 class="font-semibold text-gray-900">{{ __('requests.manage.title') }}</h2>
                    <span class="rounded-full px-2.5 py-0.5 text-xs font-semibold {{ $tone[$item->status] ?? '' }}" data-test="request-status">{{ __('requests.admin.statuses.'.$item->status) }}</span>
                </div>
                <form method="POST" action="{{ route('admin.requests.action', $item) }}" class="mt-4 space-y-3">
                    @csrf
                    <div>
                        <x-input-label for="action_message" :value="__('requests.manage.message')" />
                        <textarea id="action_message" name="message" rows="2" maxlength="2000" class="mt-1 block w-full rounded-md border-gray-300 text-sm shadow-sm" placeholder="{{ __('requests.manage.message_hint') }}"></textarea>
                    </div>
                    @if ($notify)
                        <label class="flex items-center gap-2 text-sm"><input type="checkbox" name="notify" value="1" class="rounded border-gray-300 text-brand-600"> {{ __('requests.manage.notify', ['email' => $item->email]) }}</label>
                    @endif
                    <div class="flex flex-wrap gap-2">
                        @foreach ($statusActions as $action)
                            <button type="submit" name="action" value="{{ $action }}" @class([
                                'rounded-md px-3 py-2 text-sm font-semibold',
                                'bg-brand-800 text-white hover:bg-brand-900' => in_array($action, ['start', 'complete', 'reopen'], true),
                                'text-gray-800 ring-1 ring-gray-300 hover:bg-gray-50' => $action === 'close',
                                'text-red-700 ring-1 ring-red-200 hover:bg-red-50' => $action === 'cancel',
                            ]) data-test="request-action-{{ $action }}">{{ __('requests.manage.actions.'.$action) }}</button>
                        @endforeach
                    </div>
                </form>
                @if ($item->handled_at)
                    <p class="mt-3 text-xs text-gray-500">{{ __('requests.admin.handled', ['date' => $item->handled_at->timezone($tz)->translatedFormat('j F Y, H:i')]) }}</p>
                @endif
            </section>

            {{-- A request that costs something: what is owed, paid and paid back. --}}
            @if ($item->payment_status)
                <section class="space-y-4 rounded-lg border border-gray-200 bg-white p-5" data-test="request-payment-admin">
                    <div class="flex items-center justify-between gap-3">
                        <h2 class="font-semibold text-gray-900">{{ __('requests.payment.what') }}</h2>
                        <span class="rounded-full bg-sage px-2.5 py-0.5 text-xs font-semibold text-brand-900" data-test="request-payment-status">{{ __('requests.payment.statuses.'.$item->payment_status) }}</span>
                    </div>
                    <dl class="space-y-1.5 text-sm">
                        <div class="flex justify-between gap-3"><dt class="text-gray-500">{{ __('requests.payment.modes.'.$item->payment_mode) }}</dt><dd class="font-medium">{{ \App\Billing\Money::amount((float) $item->payment_amount, $currency) }}</dd></div>
                        @if ($item->paid_amount !== null)
                            <div class="flex justify-between gap-3"><dt class="text-gray-500">{{ __('requests.manage.paid') }}</dt><dd class="font-medium">{{ \App\Billing\Money::amount((float) $item->paid_amount, $currency) }}</dd></div>
                        @endif
                        @if ($item->payment_total !== null)
                            <div class="flex justify-between gap-3"><dt class="text-gray-500">{{ __('requests.payment.total') }}</dt><dd class="font-medium">{{ \App\Billing\Money::amount((float) $item->payment_total, $currency) }}</dd></div>
                        @endif
                        @if ($item->paymentAccount)
                            <div class="flex justify-between gap-3"><dt class="text-gray-500">{{ __('requests.manage.paid_into') }}</dt><dd class="font-medium">{{ $item->paymentAccount->name() }}</dd></div>
                        @endif
                        @if ($item->receipt_path)
                            <div class="flex justify-between gap-3"><dt class="text-gray-500">{{ __('requests.manage.receipt') }}</dt><dd><a href="{{ route('admin.requests.receipt', $item) }}" target="_blank" rel="noopener" class="font-medium text-brand-700 underline" data-test="request-receipt-link">{{ __('requests.manage.receipt_open') }}</a> <span class="text-xs text-gray-500">{{ $item->receipt_uploaded_at?->timezone(config('saas.business_timezone'))->translatedFormat('j M, H:i') }}</span></dd></div>
                        @endif
                        @if ($item->payment_reference)
                            <div class="flex justify-between gap-3"><dt class="text-gray-500">{{ __('requests.manage.reference') }}</dt><dd class="font-mono text-xs" dir="ltr">{{ $item->payment_reference }}</dd></div>
                        @endif
                        @if ((float) $item->refunded_amount > 0)
                            <div class="flex justify-between gap-3"><dt class="text-gray-500">{{ __('requests.manage.refunded') }}</dt><dd class="font-medium text-red-700">{{ \App\Billing\Money::amount((float) $item->refunded_amount, $currency) }}</dd></div>
                        @endif
                    </dl>
                    @if (in_array($item->payment_status, ['pending', 'review', 'waived'], true))
                        <form method="POST" action="{{ route('admin.requests.action', $item) }}" class="space-y-2 border-t border-gray-100 pt-4" data-test="request-mark-paid">
                            @csrf
                            <input type="hidden" name="action" value="mark_paid">
                            <div class="grid gap-2 sm:grid-cols-2">
                                <div>
                                    <x-input-label for="paid_amount" :value="__('requests.manage.amount', ['currency' => $currency])" />
                                    <input id="paid_amount" name="amount" type="number" min="0.01" step="0.01" dir="ltr" value="{{ old('amount', $item->payment_amount) }}" class="mt-1 block w-full rounded-md border-gray-300 text-sm shadow-sm">
                                </div>
                                <div>
                                    <x-input-label for="paid_reference" :value="__('requests.manage.reference')" />
                                    <input id="paid_reference" name="reference" maxlength="120" dir="ltr" class="mt-1 block w-full rounded-md border-gray-300 text-sm shadow-sm">
                                </div>
                            </div>
                            @if ($notify)<label class="flex items-center gap-2 text-sm"><input type="checkbox" name="notify" value="1" class="rounded border-gray-300 text-brand-600"> {{ __('requests.manage.notify', ['email' => $item->email]) }}</label>@endif
                            <div class="flex flex-wrap gap-2">
                                <x-primary-button>{{ __('requests.manage.actions.mark_paid') }}</x-primary-button>
                            </div>
                        </form>
                        @if ($item->payment_status === 'review')
                            <form method="POST" action="{{ route('admin.requests.action', $item) }}" class="space-y-2 border-t border-gray-100 pt-4" data-test="request-reject-receipt">
                                @csrf
                                <input type="hidden" name="action" value="reject_receipt">
                                <x-input-label for="reject_note" :value="__('requests.manage.reject_note')" />
                                <input id="reject_note" name="note" maxlength="300" class="block w-full rounded-md border-gray-300 text-sm shadow-sm">
                                @if ($notify)<label class="flex items-center gap-2 text-sm"><input type="checkbox" name="notify" value="1" checked class="rounded border-gray-300 text-brand-600"> {{ __('requests.manage.notify', ['email' => $item->email]) }}</label>@endif
                                <x-secondary-button type="submit">{{ __('requests.manage.actions.reject_receipt') }}</x-secondary-button>
                            </form>
                        @endif
                        @if ($item->payment_status === 'pending')
                            <form method="POST" action="{{ route('admin.requests.action', $item) }}">
                                @csrf
                                <input type="hidden" name="action" value="waive">
                                <button type="submit" class="text-sm font-medium text-gray-700 underline" data-test="request-waive">{{ __('requests.manage.actions.waive') }}</button>
                            </form>
                        @endif
                    @endif
                    @if ($item->refundable() > 0)
                        <form method="POST" action="{{ route('admin.requests.action', $item) }}" class="space-y-2 border-t border-gray-100 pt-4" data-test="request-refund"
                              onsubmit="return confirm(@js(__('requests.manage.refund_confirm')))">
                            @csrf
                            <input type="hidden" name="action" value="refund">
                            <x-input-label for="refund_amount" :value="__('requests.manage.refund_amount', ['amount' => \App\Billing\Money::amount($item->refundable(), $currency)])" />
                            <input id="refund_amount" name="amount" type="number" min="0.01" max="{{ $item->refundable() }}" step="0.01" dir="ltr" value="{{ old('amount', $item->refundable()) }}" class="block w-full rounded-md border-gray-300 text-sm shadow-sm">
                            <x-input-error :messages="$errors->get('amount')" />
                            <textarea name="message" rows="2" maxlength="2000" class="block w-full rounded-md border-gray-300 text-sm shadow-sm" placeholder="{{ __('requests.manage.refund_note') }}"></textarea>
                            @if ($notify)<label class="flex items-center gap-2 text-sm"><input type="checkbox" name="notify" value="1" class="rounded border-gray-300 text-brand-600"> {{ __('requests.manage.notify', ['email' => $item->email]) }}</label>@endif
                            <button type="submit" class="rounded-md px-3 py-2 text-sm font-semibold text-red-700 ring-1 ring-red-200 hover:bg-red-50">{{ __('requests.manage.actions.refund') }}</button>
                            <p class="text-xs text-gray-500">{{ __('requests.manage.refund_hint') }}</p>
                        </form>
                    @endif
                </section>
            @endif

            <section class="rounded-lg border border-gray-200 bg-white p-5">
                <h2 class="font-semibold text-gray-900">{{ __('requests.admin.follow_up') }}</h2>
                <form method="POST" action="{{ route('admin.requests.update', $item) }}" class="mt-3 space-y-4">
                    @csrf
                    @method('PUT')
                    <div>
                        <x-input-label for="assigned_to" :value="__('requests.admin.assigned_to')" />
                        <select id="assigned_to" name="assigned_to" class="mt-1 block w-full rounded-md border-gray-300 text-sm shadow-sm">
                            <option value="">{{ __('requests.admin.nobody') }}</option>
                            @foreach ($staff as $member)
                                <option value="{{ $member->id }}" @selected((int) old('assigned_to', $item->assigned_to) === $member->id)>{{ $member->name }}</option>
                            @endforeach
                        </select>
                    </div>
                    <div>
                        <x-input-label for="staff_note" :value="__('requests.admin.staff_note')" />
                        <textarea id="staff_note" name="staff_note" rows="5" maxlength="5000" class="mt-1 block w-full rounded-md border-gray-300 text-sm shadow-sm">{{ old('staff_note', $item->staff_note) }}</textarea>
                        <p class="mt-1 text-xs text-gray-500">{{ __('requests.admin.staff_note_hint') }}</p>
                    </div>
                    <x-primary-button>{{ __('requests.admin.save') }}</x-primary-button>
                </form>
            </section>

            <form method="POST" action="{{ route('admin.requests.destroy', $item) }}" onsubmit="return confirm(@js(__('requests.admin.delete_confirm')))">
                @csrf
                @method('DELETE')
                <button type="submit" class="text-sm font-medium text-red-700 underline">{{ __('requests.admin.delete') }}</button>
            </form>
        </aside>
    </div>
</x-layouts.admin>
