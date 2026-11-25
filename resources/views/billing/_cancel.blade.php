{{--
    Cancelling an order (on Billing and the payment page): an unpaid one is cancelled here; once
    money has been sent (a receipt with staff), the member asks through the contact form instead.
    Expects $payment; $compact for the payments list.
--}}
@php($contact = route('contact', ['topic' => 'refund', 'reference' => $payment->reference()]))
@if ($payment->status === \App\Models\Payment::PENDING)
    <form method="POST" action="{{ route('billing.cancel', $payment) }}" onsubmit="return confirm(@js(__('billing.cancel.confirm')))" @class(['inline' => $compact ?? false]) data-test="cancel-payment">
        @csrf
        <button type="submit" @class(['font-medium text-red-700 underline' => $compact ?? false, 'rounded-xl border border-red-200 bg-white px-4 py-2 text-sm font-semibold text-red-700 hover:bg-red-50' => ! ($compact ?? false)])>{{ __('billing.cancel.button') }}</button>
    </form>
    @unless ($compact ?? false)
        <p class="mt-2 text-xs text-gray-500">{!! str_replace(':contact', '<a href="'.e($contact).'" class="text-brand-700 underline">'.e(__('billing.cancel.contact')).'</a>', e(__('billing.cancel.already_paid'))) !!}</p>
    @endunless
@elseif ($payment->inReview())
    <p @class(['text-xs text-gray-600' => true, 'mt-2' => ! ($compact ?? false)]) data-test="cancel-review">{!! str_replace(':contact', '<a href="'.e($contact).'" class="text-brand-700 underline">'.e(__('billing.cancel.contact')).'</a>', e(__('billing.cancel.in_review'))) !!}</p>
@endif
