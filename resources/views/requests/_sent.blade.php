@if (session('status') === 'request-sent')
    <div role="status" class="rounded-xl bg-green-50 p-4 text-green-900 ring-1 ring-green-200" data-test="request-sent">
        <p class="font-semibold">{{ __('requests.sent.title') }}</p>
        <p class="mt-1 text-sm">{{ __('requests.sent.body', ['reference' => session('request_reference')]) }}</p>
    </div>
@endif
