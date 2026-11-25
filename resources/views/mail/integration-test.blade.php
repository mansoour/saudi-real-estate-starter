<x-mail::message>
# {{ __('admin.integrations.test_mail.heading') }}

{{ __('admin.integrations.test_mail.body', ['mailer' => config('mail.default')]) }}

{{ __('admin.integrations.test_mail.signature') }}
</x-mail::message>
