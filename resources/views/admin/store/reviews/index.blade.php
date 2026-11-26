<x-layouts.admin :title="__('store.admin.nav.reviews')">
    <x-admin.section-tabs section="catalog" />
    <div class="flex flex-wrap gap-2">
        @foreach (\App\Models\ProductReview::STATUSES as $option)
            <a href="{{ route('admin.store.reviews.index', ['status' => $option]) }}" @class(['rounded-full px-3 py-1.5 text-sm font-medium', 'bg-brand-800 text-white' => $status === $option, 'bg-white text-gray-700 ring-1 ring-gray-200' => $status !== $option])>{{ __('store.admin.reviews.statuses.'.$option) }}@if ($option === 'pending' && $pending > 0) ({{ $pending }})@endif</a>
        @endforeach
    </div>
    @if (session('status'))<p role="status" class="mt-4 rounded-md bg-green-50 px-3 py-2 text-sm text-green-800">{{ __('store.admin.common.'.session('status')) }}</p>@endif

    @if ($reviews->isEmpty())
        <p class="mt-6 rounded-2xl border border-dashed border-gray-300 bg-white px-6 py-10 text-center text-sm text-gray-500">{{ __('store.admin.reviews.empty') }}</p>
    @else
        <ul class="mt-6 space-y-4">
            @foreach ($reviews as $review)
                <li class="rounded-2xl border border-gray-200 bg-white p-5 text-sm" data-test="review-row">
                    <p class="flex items-center gap-2 font-semibold">
                        <span class="flex gap-0.5" aria-label="{{ __('store.product.rating', ['rating' => $review->rating]) }}">@foreach (range(1, 5) as $n)@svg('lucide-star', 'h-4 w-4 '.($n <= $review->rating ? 'fill-current text-amber-500' : 'text-gray-300'), ['aria-hidden' => 'true'])@endforeach</span>
                        {{ $review->title }}
                    </p>
                    @if ($review->body)<p class="mt-1 text-gray-800" dir="auto">{{ $review->body }}</p>@endif
                    <p class="mt-1 text-xs text-gray-500">{{ $review->user?->name }} · @if ($review->product)<a href="{{ route('admin.store.products.edit', $review->product) }}" class="underline">{{ $review->product->localized('name') }}</a>@endif · {{ $review->created_at->translatedFormat('j M Y') }}</p>
                    <form method="POST" action="{{ route('admin.store.reviews.update', $review) }}" class="mt-3 space-y-2">
                        @csrf @method('PATCH')
                        <label for="reply-{{ $review->id }}" class="text-xs font-medium text-gray-700">{{ __('store.admin.reviews.reply') }}</label>
                        <textarea id="reply-{{ $review->id }}" name="reply" rows="2" maxlength="2000" class="block w-full rounded-md border-gray-300 text-sm shadow-sm">{{ $review->reply }}</textarea>
                        <div class="flex flex-wrap gap-2">
                            <button type="submit" name="status" value="approved" class="rounded-lg bg-green-700 px-3 py-1.5 text-sm font-semibold text-white hover:bg-green-800">{{ __('store.admin.reviews.approve') }}</button>
                            <button type="submit" name="status" value="rejected" class="rounded-lg px-3 py-1.5 text-sm font-semibold text-gray-700 ring-1 ring-gray-200 hover:bg-gray-50">{{ __('store.admin.reviews.reject') }}</button>
                        </div>
                    </form>
                    <form method="POST" action="{{ route('admin.store.reviews.destroy', $review) }}" class="mt-2" onsubmit="return confirm(@js(__('store.admin.reviews.delete_confirm')))">@csrf @method('DELETE')<button type="submit" class="text-xs text-red-700 underline">{{ __('store.admin.common.delete') }}</button></form>
                </li>
            @endforeach
        </ul>
        <div class="mt-4">{{ $reviews->links() }}</div>
    @endif
</x-layouts.admin>
