<x-mail::message audience="newsletter" :unsubscribe-url="$unsubscribeUrl">
# {{ $title }}

{{ $body }}

@if ($url)
<x-mail::button :url="$url">
{{ __('public.newsletter.issue.read_more') }}
</x-mail::button>
@endif
</x-mail::message>
