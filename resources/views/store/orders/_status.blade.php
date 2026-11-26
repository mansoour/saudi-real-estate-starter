{{-- An order's status as a coloured pill. --}}
<span @class([
    'inline-flex rounded-full px-2.5 py-0.5 text-xs font-semibold',
    'bg-amber-100 text-amber-800' => $order->status === 'pending',
    'bg-blue-100 text-blue-800' => $order->status === 'processing',
    'bg-indigo-100 text-indigo-800' => $order->status === 'shipped',
    'bg-green-100 text-green-800' => in_array($order->status, ['delivered', 'completed'], true),
    'bg-gray-100 text-gray-700' => in_array($order->status, ['cancelled', 'refunded'], true),
]) data-test="order-status">{{ __('store.statuses.'.$order->status) }}</span>
