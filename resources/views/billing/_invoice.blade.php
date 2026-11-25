{{-- A paid payment's invoice: opened as a PDF in the page's language, or saved in Arabic or English. Expects $payment and $route (billing.invoice or admin.payments.invoice). --}}
@if ($payment->hasInvoice())
    <span class="inline-flex flex-wrap items-center gap-x-2 gap-y-1 text-sm" data-test="invoice-links">
        <a href="{{ route($route, $payment) }}" target="_blank" rel="noopener" class="inline-flex items-center gap-1 font-medium text-brand-700 hover:underline" data-test="invoice-view">@svg('lucide-file-text', 'h-4 w-4', ['aria-hidden' => 'true']){{ __('billing.invoice.view') }}</a>
        <span class="inline-flex items-center gap-1.5 text-xs text-gray-600">
            @svg('lucide-download', 'h-3.5 w-3.5', ['aria-hidden' => 'true'])<span>{{ __('billing.invoice.download') }}:</span>
            <a href="{{ route($route, [$payment, 'in' => 'ar', 'download' => 1]) }}" download class="underline hover:text-gray-900" lang="ar" data-test="invoice-download-ar">{{ __('billing.invoice.in_arabic') }}</a>
            <span aria-hidden="true">·</span>
            <a href="{{ route($route, [$payment, 'in' => 'en', 'download' => 1]) }}" download class="underline hover:text-gray-900" lang="en" data-test="invoice-download-en">{{ __('billing.invoice.in_english') }}</a>
        </span>
    </span>
@endif
