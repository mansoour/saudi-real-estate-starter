@php($stars = fn (int $rating, string $size = 'h-4 w-4') => collect(range(1, 5))->map(fn ($n) => svg('lucide-star', ['class' => $size.' '.($n <= $rating ? 'fill-current text-amber-500' : 'text-gray-300'), 'aria-hidden' => 'true'])->toHtml())->implode(''))
<x-layouts.public :title="app(\App\Support\SitePages::class)->title('reviews', __('public.reviews.title'))">
    <div class="mx-auto max-w-6xl space-y-10 px-4 py-10 sm:px-6 sm:py-14 lg:px-8">
        <x-public-page-heading page="reviews" :title="__('public.reviews.title')" :intro="__('public.reviews.intro')" icon="star" data-test="reviews">
            @if ($count > 0)
                <div class="mt-5 flex flex-wrap items-center gap-3" data-test="reviews-summary">
                    <span class="font-display text-4xl font-bold text-brand-800">{{ number_format($average, 1) }}</span>
                    <span class="flex gap-0.5" aria-label="{{ __('public.home.rating', ['stars' => $average]) }}">{!! $stars((int) round($average), 'h-5 w-5') !!}</span>
                    <span class="text-sm text-gray-600">{{ trans_choice('public.reviews.count', $count, ['count' => $count]) }}</span>
                </div>
            @endif
        </x-public-page-heading>

        {{-- Members write (or change) their own review; it shows once staff approve it. --}}
        <section class="rounded-3xl border border-gray-200 bg-cream p-5 sm:p-8" aria-labelledby="my-review-title" data-test="my-review">
            @auth
                <div class="flex flex-wrap items-start justify-between gap-3">
                    <div>
                        <h2 id="my-review-title" class="font-display text-xl font-bold text-brand-800">{{ $mine ? __('public.reviews.yours') : __('public.reviews.write') }}</h2>
                        <p class="mt-1 text-sm text-gray-600">{{ __('public.reviews.write_intro') }}</p>
                    </div>
                    @if ($mine)
                        <span @class(['rounded-full px-3 py-1 text-xs font-semibold', 'bg-amber-100 text-amber-800' => $mine->status === 'pending', 'bg-green-100 text-green-800' => $mine->status === 'approved' && $mine->is_published, 'bg-gray-100 text-gray-700' => $mine->status === 'rejected' || ($mine->status === 'approved' && ! $mine->is_published)]) data-test="my-review-status">
                            {{ __('public.reviews.statuses.'.($mine->status === 'approved' && ! $mine->is_published ? 'hidden' : $mine->status)) }}
                        </span>
                    @endif
                </div>

                @if (session('review'))
                    <p role="status" class="mt-4 rounded-xl bg-brand-100/50 px-4 py-3 text-sm text-brand-900 ring-1 ring-brand-300" data-test="review-result">{{ __('public.reviews.results.'.session('review')) }}</p>
                @endif

                {{-- The form beside a live preview of the review as it will show. --}}
                @php($member = auth()->user())
                @php($photo = $member->avatarUrl())
                @php($plan = app(\App\Billing\Entitlements::class)->planFor($member))
                @php($quote = (string) old('quote', $mine?->localized('quote')))
                @php($showName = (string) old('show_name', $mine ? (int) $mine->show_name : 1) === '1')
                <form method="POST" action="{{ route('reviews.store') }}" class="mt-6 grid gap-6 lg:grid-cols-[minmax(0,1fr)_360px]" novalidate data-test="review-form"
                      x-data="{ rating: {{ (int) old('rating', $mine?->rating ?? 0) }}, hover: 0, quote: @js($quote), showName: @js($showName),
                                labels: @js(collect(range(1, 5))->mapWithKeys(fn ($n) => [$n => __('public.reviews.rating_labels.'.$n)])->all()) }">
                    @csrf
                    <div class="space-y-6 rounded-2xl bg-white p-5 shadow-sm ring-1 ring-gray-100 sm:p-6">
                        <fieldset>
                            <legend class="text-sm font-semibold text-gray-900">{{ __('public.reviews.your_rating') }}</legend>
                            <div class="mt-2 flex flex-wrap items-center gap-3">
                                <div class="flex gap-1" @mouseleave="hover = 0" role="radiogroup">
                                    @foreach (range(1, 5) as $n)
                                        <label class="cursor-pointer rounded-lg p-0.5 focus-within:ring-2 focus-within:ring-brand-500" @mouseenter="hover = {{ $n }}">
                                            <input type="radio" name="rating" value="{{ $n }}" class="sr-only" x-model.number="rating" @checked((int) old('rating', $mine?->rating) === $n)>
                                            <span class="sr-only">{{ trans_choice('public.reviews.stars', $n, ['count' => $n]) }}</span>
                                            @svg('lucide-star', ['class' => 'h-9 w-9 transition hover:scale-110', ':class' => "(hover || rating) >= {$n} ? 'fill-current text-amber-500' : 'text-gray-300'", 'aria-hidden' => 'true'])
                                        </label>
                                    @endforeach
                                </div>
                                <span class="text-sm font-semibold text-amber-700" x-text="labels[hover || rating] ?? ''" data-test="rating-label"></span>
                            </div>
                            <x-input-error :messages="$errors->get('rating')" class="mt-1" />
                        </fieldset>

                        <div>
                            <label for="review-quote" class="text-sm font-semibold text-gray-900">{{ __('public.reviews.your_words') }}</label>
                            <textarea id="review-quote" name="quote" rows="5" minlength="20" maxlength="600" required dir="auto" x-model="quote"
                                      class="mt-2 block w-full rounded-xl border-gray-300 shadow-sm focus:border-brand-500 focus:ring-brand-500" placeholder="{{ __('public.reviews.placeholder') }}">{{ $quote }}</textarea>
                            <div class="mt-1 flex justify-between gap-3 text-xs">
                                <span :class="quote.trim().length > 0 && quote.trim().length < 20 ? 'text-amber-700' : 'text-gray-500'">{{ __('public.reviews.min_chars') }}</span>
                                <span class="tabular-nums text-gray-500" dir="ltr" x-text="quote.length + ' / 600'" data-test="review-count">{{ mb_strlen($quote) }} / 600</span>
                            </div>
                            <x-input-error :messages="$errors->get('quote')" class="mt-1" />
                        </div>

                        <fieldset>
                            <legend class="text-sm font-semibold text-gray-900">{{ __('public.reviews.how_shown') }}</legend>
                            <div class="mt-2 grid gap-3 sm:grid-cols-2">
                                @foreach ([1 => true, 0 => false] as $value => $named)
                                    <label class="flex cursor-pointer items-center gap-3 rounded-xl border-2 p-3 transition" :class="showName === {{ $named ? 'true' : 'false' }} ? 'border-brand-700 bg-brand-50' : 'border-gray-200 hover:border-gray-300'">
                                        <input type="radio" name="show_name" value="{{ $value }}" class="sr-only" @change="showName = {{ $named ? 'true' : 'false' }}" @checked($showName === $named)>
                                        @if ($named && $photo)
                                            <img src="{{ $photo }}" alt="" class="h-9 w-9 shrink-0 rounded-full object-cover">
                                        @else
                                            <span class="flex h-9 w-9 shrink-0 items-center justify-center rounded-full bg-brand-100 font-semibold text-brand-700" aria-hidden="true">@if ($named){{ mb_substr($member->name, 0, 1) }}@else @svg('lucide-user-round', 'h-5 w-5') @endif</span>
                                        @endif
                                        <span class="min-w-0 text-sm">
                                            <span class="block font-semibold text-gray-900">{{ $named ? __('public.reviews.option_named') : __('public.reviews.option_anonymous') }}</span>
                                            <span class="block truncate text-xs text-gray-500">{{ $named ? $member->name : __('public.reviews.anonymous') }}</span>
                                        </span>
                                    </label>
                                @endforeach
                            </div>
                        </fieldset>

                        <div>
                            <label class="flex items-start gap-2 text-sm text-gray-700">
                                <input type="checkbox" name="consent" value="1" required class="mt-0.5 rounded border-gray-300 text-brand-600" @checked(old('consent', $mine !== null))>
                                <span>{{ __('public.reviews.consent') }}</span>
                            </label>
                            <x-input-error :messages="$errors->get('consent')" class="mt-1" />
                        </div>

                        <div class="flex flex-wrap items-center gap-3">
                            <button type="submit" class="inline-flex items-center gap-2 rounded-xl bg-brand-800 px-5 py-3 text-sm font-semibold text-white hover:bg-brand-900" data-test="review-submit">
                                @svg('lucide-send', 'h-4 w-4 rtl:-scale-x-100', ['aria-hidden' => 'true']){{ $mine ? __('public.reviews.update') : __('public.reviews.submit') }}
                            </button>
                            <p class="text-xs text-gray-500">{{ __('public.reviews.moderation') }}</p>
                        </div>
                    </div>

                    {{-- How it will show, as it is written. --}}
                    <aside class="lg:sticky lg:top-24 lg:self-start" aria-label="{{ __('public.reviews.preview') }}" data-test="review-preview">
                        <p class="mb-2 text-xs font-semibold uppercase tracking-wide text-gray-500">{{ __('public.reviews.preview') }}</p>
                        <figure class="flex flex-col rounded-3xl border border-gray-200 bg-white p-6">
                            <div class="flex items-center justify-between gap-3">
                                <span class="flex gap-0.5">
                                    @foreach (range(1, 5) as $n)
                                        @svg('lucide-star', ['class' => 'h-4 w-4', ':class' => "rating >= {$n} ? 'fill-current text-amber-500' : 'text-gray-300'", 'aria-hidden' => 'true'])
                                    @endforeach
                                </span>
                                @if ($plan && ! $plan->is_free)
                                    @include('public._plan-badge', ['code' => $plan->code, 'name' => $plan->localized('name')])
                                @endif
                            </div>
                            <blockquote class="mt-4 min-h-[4.5rem] whitespace-pre-line break-words leading-relaxed text-gray-700" dir="auto">
                                “<span x-text="quote.trim() || @js(__('public.reviews.preview_empty'))"></span>”
                            </blockquote>
                            <figcaption class="mt-5 flex items-center gap-3 border-t border-gray-100 pt-4">
                                @if ($photo)
                                    <img x-show="showName" src="{{ $photo }}" alt="" class="h-10 w-10 shrink-0 rounded-full object-cover">
                                @else
                                    <span x-show="showName" class="flex h-10 w-10 shrink-0 items-center justify-center rounded-full bg-brand-100 font-semibold text-brand-700" aria-hidden="true">{{ mb_substr($member->name, 0, 1) }}</span>
                                @endif
                                <span x-show="! showName" x-cloak class="flex h-10 w-10 shrink-0 items-center justify-center rounded-full bg-brand-100 text-brand-700" aria-hidden="true">@svg('lucide-user-round', 'h-5 w-5')</span>
                                <span class="min-w-0">
                                    <span class="block truncate font-semibold text-gray-900" x-text="showName ? @js($member->publicName()) : @js(__('public.reviews.anonymous'))">{{ $showName ? $member->publicName() : __('public.reviews.anonymous') }}</span>
                                    <span class="block text-xs text-gray-500">{{ __('public.reviews.member') }}</span>
                                </span>
                            </figcaption>
                        </figure>
                    </aside>
                </form>
                @if ($mine)
                    <form method="POST" action="{{ route('reviews.destroy') }}" class="mt-3" onsubmit="return confirm(@js(__('public.reviews.delete_confirm')))">
                        @csrf
                        @method('DELETE')
                        <button type="submit" class="text-sm text-red-700 underline">{{ __('public.reviews.delete') }}</button>
                    </form>
                @endif
            @else
                <div class="flex flex-wrap items-center justify-between gap-4">
                    <div>
                        <h2 id="my-review-title" class="font-display text-xl font-bold text-brand-800">{{ __('public.reviews.write') }}</h2>
                        <p class="mt-1 text-sm text-gray-600">{{ __('public.reviews.sign_in_to_write') }}</p>
                    </div>
                    <a href="{{ route('login') }}" class="inline-flex items-center gap-2 rounded-xl bg-accent px-5 py-3 text-sm font-bold text-on-accent hover:brightness-95">@svg('lucide-log-in', 'h-4 w-4 rtl:rotate-180', ['aria-hidden' => 'true']){{ __('ui.nav.log_in') }}</a>
                </div>
            @endauth
        </section>

        <section aria-labelledby="all-reviews-title">
            <h2 id="all-reviews-title" class="sr-only">{{ __('public.reviews.title') }}</h2>
            @if ($reviews->isEmpty())
                <p class="rounded-3xl border border-dashed border-gray-300 bg-white p-8 text-center text-gray-600" data-test="reviews-empty">{{ __('public.reviews.empty') }}</p>
            @else
                <ul class="grid gap-5 sm:grid-cols-2 lg:grid-cols-3">
                    @foreach ($reviews as $review)
                        <li class="min-w-0" data-test="review-card">
                            <figure class="flex h-full flex-col rounded-3xl border border-gray-200 bg-white p-6">
                                <div class="flex items-center justify-between gap-3">
                                    @if ($review->rating)
                                        <span class="flex gap-0.5" aria-label="{{ __('public.home.rating', ['stars' => $review->rating]) }}">{!! $stars($review->rating) !!}</span>
                                    @endif
                                    @if ($plan = $review->planName())
                                        @include('public._plan-badge', ['code' => $review->plan_code, 'name' => $plan])
                                    @endif
                                </div>
                                <blockquote class="mt-4 flex-1 leading-relaxed text-gray-700" dir="auto">“{{ $review->localized('quote') }}”</blockquote>
                                <figcaption class="mt-5 flex items-center gap-3 border-t border-gray-100 pt-4">
                                    @if ($photo = $review->photoUrl())
                                        <img src="{{ $photo }}" alt="" width="40" height="40" loading="lazy" decoding="async" class="h-10 w-10 shrink-0 rounded-full object-cover">
                                    @else
                                        <span class="flex h-10 w-10 shrink-0 items-center justify-center rounded-full bg-brand-100 font-semibold text-brand-700" aria-hidden="true">
                                            @if ($review->show_name){{ mb_substr($review->displayName(), 0, 1) }}@else @svg('lucide-user-round', 'h-5 w-5') @endif
                                        </span>
                                    @endif
                                    <span class="min-w-0">
                                        <span class="block truncate font-semibold text-gray-900">{{ $review->displayName() }}</span>
                                        <span class="block text-xs text-gray-500">{{ $review->isMemberReview() ? __('public.reviews.member') : $review->localized('author_title') }}</span>
                                    </span>
                                </figcaption>
                            </figure>
                        </li>
                    @endforeach
                </ul>
                <div class="mt-6">{{ $reviews->links() }}</div>
            @endif
        </section>
    </div>
</x-layouts.public>
