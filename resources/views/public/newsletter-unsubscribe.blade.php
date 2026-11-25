<x-layouts.public :title="__('public.newsletter.unsubscribe.title')">
    <section class="mx-auto flex max-w-xl flex-col items-center px-4 py-16 text-center sm:px-6 sm:py-20" data-test="newsletter-unsubscribe">
        <span class="flex h-16 w-16 items-center justify-center rounded-2xl bg-accent text-on-accent shadow-sm">@svg('lucide-mail-x', 'h-8 w-8', ['aria-hidden' => 'true'])</span>
        <h1 class="mt-6 font-display text-2xl font-bold text-gray-900 sm:text-3xl">{{ __('public.newsletter.unsubscribe.title') }}</h1>
        @if ($subscriber->unsubscribed_at)
            <p class="mt-4 leading-relaxed text-gray-600">{{ __('public.newsletter.unsubscribe.already', ['email' => $subscriber->email]) }}</p>
        @else
            <p class="mt-4 leading-relaxed text-gray-600">{{ __('public.newsletter.unsubscribe.body', ['email' => $subscriber->email]) }}</p>
            <form method="POST" action="{{ route('newsletter.unsubscribe.store', $subscriber->token) }}" class="mt-8">
                @csrf
                <button type="submit" class="inline-flex items-center gap-2 rounded-xl bg-red-600 px-6 py-3 text-sm font-semibold text-white hover:bg-red-700" data-test="newsletter-unsubscribe-button">
                    @svg('lucide-mail-x', 'h-4 w-4', ['aria-hidden' => 'true']){{ __('public.newsletter.unsubscribe.button') }}
                </button>
            </form>
        @endif
        <p class="mt-6 text-sm text-gray-500">
            @if ($subscriber->user_id)
                {{ __('public.newsletter.unsubscribe.member_hint') }} <a href="{{ route('notifications.settings') }}" class="font-semibold text-brand-700 underline">{{ __('ui.account_nav.notification_settings') }}</a>
            @else
                <a href="{{ route('home') }}" class="font-semibold text-brand-700 underline">{{ __('ui.error_pages.home') }}</a>
            @endif
        </p>
    </section>
</x-layouts.public>
