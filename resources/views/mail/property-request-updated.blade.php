<x-mail::message audience="request">
# {{ __('requests.mail.heading', ['name' => $name]) }}

{{ __('requests.update_mail.intro', ['kind' => $kindLabel, 'reference' => $reference]) }}

**{{ $line }}**

@if ($staffMessage)
{{ $staffMessage }}
@endif

{{ __('requests.update_mail.questions', ['reference' => $reference]) }}
</x-mail::message>
