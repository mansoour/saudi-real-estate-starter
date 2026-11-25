<x-mail::message audience="newsletter" :unsubscribe-url="$unsubscribeUrl">
# {{ __('public.newsletter.confirm_mail.heading') }}

{{ __('public.newsletter.confirm_mail.body', ['brand' => app(\App\Branding\Branding::class)->name()]) }}

<x-mail::button :url="$confirmUrl">
{{ __('public.newsletter.confirm_mail.button') }}
</x-mail::button>

{{ __('public.newsletter.confirm_mail.ignore') }}
</x-mail::message>
