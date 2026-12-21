<x-layouts.admin :title="__('admin.faqs.title')">
    <div class="flex flex-wrap items-start justify-between gap-3">
        <p class="max-w-2xl text-sm text-gray-600">{{ __('admin.faqs.intro') }}</p>
        <a href="{{ route('admin.faqs.create') }}" class="inline-flex items-center gap-2 rounded-md bg-brand-600 px-4 py-2 text-sm font-medium text-on-primary hover:bg-brand-700">@svg('lucide-plus', 'h-4 w-4', ['aria-hidden' => 'true']) {{ __('admin.faqs.new') }}</a>
    </div>

    @if (session('status') && Lang::has('admin.faqs.status.'.session('status')))
        <p role="status" class="mt-4 rounded-md bg-green-50 px-3 py-2 text-sm text-green-800">{{ __('admin.faqs.status.'.session('status')) }}</p>
    @endif

    @if ($faqs->isEmpty())
        <p class="mt-6 rounded-lg border border-dashed border-gray-300 bg-white p-6 text-sm text-gray-500">{{ __('admin.faqs.empty') }}</p>
    @else
        <ol class="mt-6 divide-y divide-gray-100 overflow-hidden rounded-lg border border-gray-200 bg-white">
            @foreach ($faqs as $faq)
                <li class="flex flex-wrap items-start justify-between gap-3 px-4 py-3" data-test="faq-row">
                    <div class="min-w-0 flex-1">
                        <p class="font-medium text-gray-900"><span class="me-2 text-xs tabular-nums text-gray-400">{{ $faq->sort_order }}</span>{{ $faq->localized('question') }}</p>
                        <p class="mt-0.5 line-clamp-2 text-sm text-gray-600">{{ $faq->localized('answer') }}</p>
                    </div>
                    <div class="flex flex-wrap items-center gap-2 text-xs">
                        @if ($faq->on_home)
                            <span class="rounded-full bg-brand-50 px-2 py-0.5 font-medium text-brand-700">{{ __('admin.faqs.on_home_badge') }}</span>
                        @endif
                        <span @class(['rounded-full px-2 py-0.5 font-medium', 'bg-green-50 text-green-700' => $faq->is_published, 'bg-gray-100 text-gray-600' => ! $faq->is_published])>{{ $faq->is_published ? __('admin.faqs.published') : __('admin.faqs.hidden') }}</span>
                        <a href="{{ route('admin.faqs.edit', $faq) }}" class="rounded-md px-2 py-1 text-brand-700 ring-1 ring-gray-200 hover:bg-gray-50">{{ __('admin.common.edit') }}</a>
                        <form method="POST" action="{{ route('admin.faqs.destroy', $faq) }}" onsubmit="return confirm(@js(__('admin.faqs.delete_confirm')))">
                            @csrf
                            @method('DELETE')
                            <button type="submit" class="rounded-md px-2 py-1 text-red-700 ring-1 ring-gray-200 hover:bg-red-50">{{ __('admin.common.delete') }}</button>
                        </form>
                    </div>
                </li>
            @endforeach
        </ol>
    @endif
</x-layouts.admin>
