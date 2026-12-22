{{-- Reviews: the heading and a link to every review beside the home page's reviews (two columns for four, three otherwise). Published, consented reviews take precedence over labelled illustrative copy. --}}
@php
    $isSample = $testimonials->isEmpty();
    $reviews = $testimonials->map(fn ($review) => [
        'author' => $review->displayName(), 'title' => $review->isMemberReview() ? __('public.reviews.member') : $review->localized('author_title'),
        'quote' => $review->localized('quote'), 'rating' => $review->rating, 'photo' => $review->photoUrl(),
    ]);
    if ($isSample && $homepage->section('testimonials')['show_samples']) {
        $reviews = collect(['organize', 'assistant', 'team'])->map(fn ($key) => [
            'author' => $homepage->text('public.home.testimonials_samples.'.$key.'.author'),
            'title' => $homepage->text('public.home.testimonials_samples.'.$key.'.title'),
            'quote' => $homepage->text('public.home.testimonials_samples.'.$key.'.quote'),
            'rating' => null, 'photo' => null,
        ]);
    }
@endphp
@if (app(\App\Settings\SettingsService::class)->get('engagement.testimonials') && $reviews->isNotEmpty())
    <section class="home-testimonials mx-auto max-w-7xl px-4 py-16 sm:px-6 lg:px-8" aria-labelledby="testimonials-title" data-test="testimonials">
        <div class="grid gap-10 lg:grid-cols-[minmax(0,1fr)_minmax(0,2.6fr)] lg:items-center">
            <div data-reveal="start" class="text-center lg:text-start">
                <p class="home-pill">{{ $homepage->text('public.home.testimonials_kicker') }}</p>
                <h2 id="testimonials-title" class="mt-5 font-display text-4xl font-black leading-tight text-gray-900">{{ $homepage->text('public.home.testimonials_title') }}</h2>
                <p class="mt-3 text-gray-600">{{ $homepage->text('public.home.testimonials_intro') }}</p>
                @if ($isSample)
                    <p class="mt-4 rounded-xl border border-gray-200 bg-white px-4 py-3 text-sm leading-relaxed text-gray-600" data-test="testimonial-sample-notice">{{ $homepage->text('public.home.testimonials_sample_notice') }}</p>
                @endif
                @if (app(\App\Support\SitePages::class)->url('reviews'))
                    <a href="{{ route('reviews.index') }}" class="home-btn mt-8">{{ $homepage->text('public.home.testimonials_more') }} @svg('lucide-arrow-right', 'h-4 w-4 rtl:rotate-180', ['aria-hidden' => 'true'])</a>
                @endif
            </div>
            <ul @class(['grid min-w-0 gap-5', 'sm:grid-cols-2 xl:grid-cols-3' => $reviews->count() === 3 || $reviews->count() > 4, 'sm:grid-cols-2' => in_array($reviews->count(), [2, 4], true), 'mx-auto w-full max-w-md lg:mx-0' => $reviews->count() === 1])>
                @foreach ($reviews as $review)
                    <li data-reveal="zoom" class="min-w-0" style="--reveal-delay: {{ 150 + $loop->index * 120 }}ms">
                        {{-- The sister store's review card: a large quote mark, the stars, the words, and the author in a cut-out at the bottom corner. --}}
                        <figure class="review-card">
                            <div class="flex items-start justify-between gap-3">
                                <span class="review-mark" aria-hidden="true">&ldquo;</span>
                                @if ($review['rating'])
                                    <span class="flex shrink-0 gap-0.5 pt-1 text-accent" role="img" aria-label="{{ __('public.home.rating', ['stars' => $review['rating']]) }}">
                                        @foreach (range(1, 5) as $star)
                                            @svg('lucide-star', ['class' => 'h-4 w-4 '.($star <= $review['rating'] ? 'fill-current' : 'text-gray-300'), 'aria-hidden' => 'true'])
                                        @endforeach
                                    </span>
                                @endif
                            </div>
                            <blockquote class="mt-2 leading-loose text-gray-600">{{ $review['quote'] }}</blockquote>
                            @if ($isSample)
                                <span class="mt-4 self-start rounded-full bg-sage px-3 py-1 text-xs font-medium text-brand-800">{{ $homepage->text('public.home.testimonials_sample_label') }}</span>
                            @endif
                            <figcaption class="review-author">
                                @if ($review['photo'])
                                    <img src="{{ $review['photo'] }}" alt="{{ $review['author'] }}" width="48" height="48" loading="lazy" decoding="async" class="h-12 w-12 shrink-0 rounded-full object-cover">
                                @else
                                    <span class="flex h-12 w-12 shrink-0 items-center justify-center rounded-full bg-sage font-semibold text-brand-800" aria-hidden="true">
                                        @if ($isSample)
                                            @svg('lucide-user-round', 'h-5 w-5', ['aria-hidden' => 'true'])
                                        @else
                                            {{ mb_substr($review['author'], 0, 1) }}
                                        @endif
                                    </span>
                                @endif
                                <span class="min-w-0">
                                    <span class="block font-semibold text-gray-900">{{ $review['author'] }}</span>
                                    @if ($review['title'])<span class="mt-0.5 block text-xs text-gray-500">{{ $review['title'] }}</span>@endif
                                </span>
                            </figcaption>
                        </figure>
                    </li>
                @endforeach
            </ul>
        </div>
    </section>
@endif
