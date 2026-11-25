{{-- A payment's status as a coloured badge, for members and staff. --}}
@props(['status'])
<span {{ $attributes->class([
    'inline-block rounded-full px-2 py-0.5 text-xs font-medium',
    'bg-amber-100 text-amber-800' => $status === 'pending',
    'bg-accent/15 text-brand-800' => $status === 'review',
    'bg-green-100 text-green-800' => $status === 'paid',
    'bg-red-100 text-red-800' => $status === 'failed',
    'bg-gray-100 text-gray-700' => in_array($status, ['cancelled', 'expired'], true),
    'bg-brand-100 text-brand-800' => $status === 'refunded',
]) }} data-test="payment-status">{{ __('billing.statuses.'.$status) }}</span>
