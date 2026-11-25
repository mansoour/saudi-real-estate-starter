{{-- The alert after a form failed unexpectedly (App\Http\FormFailureRenderer): what was typed is kept, with a reference to quote. --}}
@if ($failure = session(\App\Http\FormFailureRenderer::FLASH_KEY))
    <div role="alert" {{ $attributes->merge(['class' => 'mb-4 flex gap-3 rounded-xl border border-red-200 bg-red-50 p-4 text-sm text-red-900']) }} data-test="form-failure">
        @svg('lucide-triangle-alert', 'mt-0.5 h-5 w-5 shrink-0 text-red-600', ['aria-hidden' => 'true'])
        <div class="min-w-0">
            <p class="font-semibold">{{ __('ui.form_failure.title') }}</p>
            <p class="mt-1">{{ __('ui.form_failure.body') }}</p>
            <p class="mt-1 text-xs text-red-800">{{ __('ui.form_failure.reference', ['reference' => $failure['reference'] ?? '']) }}</p>
            @if (! empty($failure['detail']))
                <p class="mt-2 break-words rounded-md bg-white/70 px-2 py-1 font-mono text-xs text-red-800" dir="ltr">{{ $failure['detail'] }}</p>
            @endif
        </div>
    </div>
@endif
