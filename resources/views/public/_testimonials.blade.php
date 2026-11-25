{{-- Published, consented reviews take precedence over explicitly labeled illustrative copy. --}}
@php
    $isSample = $testimonials->isEmpty();
    $reviews = $testimonials->map(fn ($review) => [
        'author' => $review->displayName(), 'title' => $review->isMemberReview() ? ($review->planName() ? null : __('public.reviews.member')) : $review->localized('author_title'),
        'plan' => $review->isMemberReview() && ($planName = $review->planName()) ? ['code' => $review->plan_code, 'name' => $planName] : null,
        'quote' => $review->localized('quote'), 'rating' => $review->rating, 'photo' => $review->photoUrl(),
    ]);
    if ($isSample && $homepage->section('testimonials')['show_samples']) {
        $reviews = collect(['organize', 'assistant', 'team'])->map(fn ($key) => [
            'author' => $homepage->text('public.home.testimonials_samples.'.$key.'.author'),
            'title' => $homepage->text('public.home.testimonials_samples.'.$key.'.title'),
            'quote' => $homepage->text('public.home.testimonials_samples.'.$key.'.quote'),
            'rating' => null, 'photo' => null, 'plan' => null,
        ]);
    }
@endphp
@if (app(\App\Settings\SettingsService::class)->get('engagement.testimonials') && $reviews->isNotEmpty())
    <section class="home-testimonials-section" aria-labelledby="testimonials-title" data-test="testimonials">
        <div class="home-section-inner mx-auto max-w-6xl px-4 sm:px-6 lg:px-8">
            <div data-reveal class="max-w-3xl">
                <h2 id="testimonials-title" class="font-display text-2xl font-bold text-gray-900 sm:text-3xl">{{ $homepage->text('public.home.testimonials_title') }}</h2>
                <p class="mt-3 leading-relaxed text-gray-600">{{ $homepage->text('public.home.testimonials_intro') }}</p>
                @if ($isSample)
                    <p class="mt-4 rounded-xl border border-gray-200 bg-brand-50 px-4 py-3 text-sm leading-relaxed text-gray-600" data-test="testimonial-sample-notice">{{ $homepage->text('public.home.testimonials_sample_notice') }}</p>
                @endif
            </div>
            <ul class="mt-10 grid gap-5 sm:grid-cols-2 lg:grid-cols-3">
                @foreach ($reviews as $review)
                    <li data-reveal class="min-w-0" style="--reveal-delay: {{ ($loop->index % 3) * 100 }}ms">
                        <figure class="home-testimonial-card flex h-full flex-col rounded-3xl border border-gray-200 bg-white p-7">
                            <div class="flex items-center justify-between gap-3">
                                <span class="flex h-11 w-11 items-center justify-center rounded-2xl bg-accent/25 text-primary" aria-hidden="true">@svg('lucide-quote', 'h-5 w-5', ['aria-hidden' => 'true'])</span>
                                @if ($isSample)
                                    <span class="rounded-full bg-brand-50 px-3 py-1 text-xs font-medium text-brand-700">{{ $homepage->text('public.home.testimonials_sample_label') }}</span>
                                @elseif ($review['rating'])
                                    <span class="flex gap-0.5 text-brand-700" role="img" aria-label="{{ __('public.home.rating', ['stars' => $review['rating']]) }}">
                                        @foreach (range(1, 5) as $star)
                                            @svg('lucide-star', ['class' => 'h-4 w-4 '.($star <= $review['rating'] ? 'fill-current' : 'text-gray-300'), 'aria-hidden' => 'true'])
                                        @endforeach
                                    </span>
                                @endif
                            </div>
                            <blockquote class="mt-5 flex-1 text-base leading-loose text-gray-700">“{{ $review['quote'] }}”</blockquote>
                            <figcaption class="mt-6 flex items-center gap-3 border-t border-gray-100 pt-5">
                                @if ($review['photo'])
                                    <img src="{{ $review['photo'] }}" alt="{{ $review['author'] }}" width="44" height="44" loading="lazy" decoding="async" class="h-11 w-11 shrink-0 rounded-full object-cover">
                                @else
                                    <span class="flex h-11 w-11 shrink-0 items-center justify-center rounded-full bg-brand-100 font-semibold text-brand-700" aria-hidden="true">
                                        @if ($isSample)
                                            @svg('lucide-user-round', 'h-5 w-5', ['aria-hidden' => 'true'])
                                        @else
                                            {{ mb_substr($review['author'], 0, 1) }}
                                        @endif
                                    </span>
                                @endif
                                <span class="min-w-0">
                                    <span class="block font-semibold text-gray-900">{{ $review['author'] }}</span>
                                    @if ($review['title'])<span class="mt-1 block text-sm text-gray-500">{{ $review['title'] }}</span>@endif
                                    @if ($review['plan'])<span class="mt-1.5 block">@include('public._plan-badge', $review['plan'])</span>@endif
                                </span>
                            </figcaption>
                        </figure>
                    </li>
                @endforeach
            </ul>
        </div>
    </section>
@endif
