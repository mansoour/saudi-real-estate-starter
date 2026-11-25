<section class="flex justify-center">

    <a href="{{ route('account.export') }}" class="inline-flex items-center gap-2 rounded-xl bg-brand-600 px-4 py-2.5 text-sm font-semibold text-on-primary shadow-sm hover:bg-brand-700" data-test="export-link">@svg('lucide-download', 'h-4 w-4', ['aria-hidden' => 'true'])
        {{ __('account.export.download') }}
    </a>
</section>
