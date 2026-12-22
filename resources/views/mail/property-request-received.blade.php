<x-mail::message audience="request">
# {{ __('requests.mail.heading', ['name' => $name]) }}

{{ __('requests.mail.body', ['kind' => $kindLabel, 'reference' => $reference]) }}

@if ($propertyTitle)
**{{ __('requests.mail.property') }}** {{ $propertyTitle }}
@endif

@if ($propertyUrl)
<x-mail::button :url="$propertyUrl">
{{ __('requests.mail.view_property') }}
</x-mail::button>
@endif

@if ($paymentUrl)
<x-mail::button :url="$paymentUrl">
{{ __('requests.mail.pay') }}
</x-mail::button>
@endif

{{ __('requests.mail.next') }}
</x-mail::message>
