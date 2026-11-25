<x-layouts.public :title="__('public.extension.removed.title')">
    @push('head')<meta name="robots" content="noindex, follow">@endpush
    <div class="public-canvas">
        <div class="mx-auto max-w-2xl px-4 py-10 sm:px-6 sm:py-14">
            <div class="public-surface-card rounded-3xl p-6 sm:p-8" data-test="extension-removed">
                <h1 class="flex items-center gap-2 font-display text-2xl font-bold text-gray-900 sm:text-3xl">
                    @svg('lucide-chrome', 'h-6 w-6 text-brand-700', ['aria-hidden' => 'true']){{ __('public.extension.removed.title') }}
                </h1>

                @if ($sent)
                    <p role="status" class="mt-4 rounded-2xl bg-brand-100/50 px-4 py-3 text-sm text-brand-900" data-test="removal-thanks">{{ __('public.extension.removed.thanks') }}</p>
                    <p class="mt-6 flex flex-wrap gap-3 text-sm">
                        <a href="{{ route('extension') }}" class="font-semibold text-brand-700 underline">{{ __('public.extension.removed.reinstall') }}</a>
                        <a href="{{ route('home') }}" class="text-gray-600 underline">{{ __('public.extension.removed.home') }}</a>
                    </p>
                @else
                    <p class="mt-3 leading-relaxed text-gray-600">{{ __('public.extension.removed.intro') }}</p>

                    <form method="POST" action="{{ route('extension.removed.store') }}" class="mt-6 space-y-5">
                        @csrf
                        <input type="hidden" name="version" value="{{ $version }}">
                        {{-- Left empty by people; bots fill it. --}}
                        <div class="hidden" aria-hidden="true"><label>Website <input type="text" name="website" tabindex="-1" autocomplete="off"></label></div>

                        <fieldset>
                            <legend class="font-semibold text-gray-900">{{ __('public.extension.removed.question') }}</legend>
                            <div class="mt-3 space-y-2">
                                @foreach ($reasons as $reason)
                                    <label class="flex cursor-pointer items-start gap-3 rounded-2xl border border-gray-200 bg-white px-4 py-3 text-sm hover:border-brand-300">
                                        <input type="checkbox" name="reasons[]" value="{{ $reason->key }}" @checked(in_array($reason->key, (array) old('reasons', []), true)) class="mt-0.5 rounded border-gray-300 text-brand-600 focus:ring-brand-500">
                                        <span>{{ $reason->localized('label') }}</span>
                                    </label>
                                @endforeach
                            </div>
                            <x-input-error :messages="$errors->get('reasons')" class="mt-2" />
                        </fieldset>

                        <div>
                            <x-input-label for="removal-comment" :value="__('public.extension.removed.comment')" />
                            <textarea id="removal-comment" name="comment" rows="3" maxlength="1000" dir="auto" class="mt-1 block w-full rounded-2xl border-gray-300 text-sm shadow-sm focus:border-brand-500 focus:ring-brand-500">{{ old('comment') }}</textarea>
                            <x-input-error :messages="$errors->get('comment')" class="mt-2" />
                        </div>

                        <x-primary-button>{{ __('public.extension.removed.send') }}</x-primary-button>
                    </form>
                @endif
            </div>
        </div>
    </div>
</x-layouts.public>
