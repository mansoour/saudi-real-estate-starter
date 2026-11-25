@props(['status'])
<span @class([
    'inline-block rounded-full px-2 py-0.5 text-xs font-medium',
    'bg-red-50 text-red-700' => in_array($status, ['bounced', 'complained', 'failed'], true),
    'bg-amber-50 text-amber-800' => $status === 'delivery_delayed',
    'bg-green-50 text-green-700' => in_array($status, ['delivered', 'opened', 'clicked'], true),
    'bg-gray-100 text-gray-700' => $status === 'sent',
]) data-test="email-status">{{ __("admin.emails.statuses.{$status}") }}</span>
