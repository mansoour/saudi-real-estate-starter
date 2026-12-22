<x-mail::message audience="request">
# {{ __('requests.mail.heading', ['name' => $name]) }}

{{ __('requests.update_mail.intro', ['kind' => $kindLabel, 'reference' => $reference]) }}

**{{ $line }}**

@if ($staffMessage)
{{ $staffMessage }}
@endif

@if ($paymentUrl)
<x-mail::button :url="$paymentUrl">
{{ __('requests.mail.pay') }}
</x-mail::button>
@endif

{{ __('requests.update_mail.questions', ['reference' => $reference]) }}
</x-mail::message>
