<x-mail::message audience="request">
@if ($forOffice)
# {{ __('invoices.mail.office_heading', ['number' => $number]) }}

{{ __('invoices.mail.office_intro', ['name' => $name, 'amount' => $amount, 'kind' => $kindLabel, 'reference' => $reference]) }}
@else
# {{ __('requests.mail.heading', ['name' => $name]) }}

{{ __('invoices.mail.intro', ['amount' => $amount, 'kind' => $kindLabel, 'reference' => $reference, 'number' => $number]) }}
@endif

<x-mail::button :url="$viewUrl">
{{ __('invoices.mail.view') }}
</x-mail::button>

{{ __('invoices.mail.download_line') }} [{{ __('invoices.mail.download') }}]({{ $downloadUrl }})

@if ($adminUrl)
[{{ __('invoices.mail.open_request') }}]({{ $adminUrl }})
@else
{{ __('requests.update_mail.questions', ['reference' => $reference]) }}
@endif
</x-mail::message>
