<x-app-layout>
    <x-slot name="title">{{ __('account.member.title') }}</x-slot>

    <x-slot name="header">
        <x-account.header icon="id-card" :title="__('account.member.title')" :intro="__('account.member.intro')" />
    </x-slot>

    @php
        $field = fn (string $name, $default = null) => old($name, $profile?->{$name} ?? $default);
        $profileErrors = $errors->memberProfile;
        $input = 'mt-1 block w-full rounded-md border-gray-300 shadow-sm focus:border-brand-500 focus:ring-brand-500';
    @endphp


    <div class="mx-auto max-w-5xl px-4 py-8 sm:px-6 lg:px-8">
        @if (session('status') === 'community-username-needed')
            <p role="status" class="mb-4 rounded-md bg-amber-50 px-3 py-2 text-sm text-amber-800">{{ __('account.member.username_needed') }}</p>
        @endif

        <form method="POST" action="{{ route('member-profile.update') }}" enctype="multipart/form-data" class="grid grid-cols-1 gap-6 lg:grid-cols-2 [&>*]:min-w-0" data-test="member-profile">
            @csrf
            @method('PATCH')

            <section class="space-y-5 rounded-3xl border border-gray-200/80 bg-white p-4 shadow-sm sm:p-6">
                <header class="flex items-start gap-3"><span class="flex h-10 w-10 shrink-0 items-center justify-center rounded-xl bg-accent text-brand-900 ring-1 ring-brand-300">@svg('lucide-id-card', 'h-5 w-5', ['aria-hidden' => 'true'])</span><div><h2 class="font-display text-lg font-semibold text-gray-900">{{ __('account.member.identity') }}</h2><p class="mt-0.5 text-sm text-gray-600">{{ __('account.member.identity_intro') }}</p></div></header>
                <div class="flex items-center gap-4">
                    <x-avatar :user="$user" size="h-20 w-20" text="text-2xl" />
                    <div class="min-w-0 flex-1 space-y-1">
                        <x-input-label for="avatar" :value="__('account.member.avatar')" />
                        <input id="avatar" name="avatar" type="file" accept="image/png,image/jpeg,image/webp" class="block w-full max-w-full text-sm file:me-2 file:rounded-lg file:border-0 file:bg-brand-50 file:px-3 file:py-1.5 file:text-sm file:font-semibold file:text-brand-800">
                        <p class="text-xs text-gray-500">{{ __('account.member.avatar_hint') }}</p>
                        @if ($profile?->avatar_path)
                            <label class="flex items-center gap-1 text-xs text-red-700"><input type="checkbox" name="remove_avatar" value="1" class="rounded border-gray-300"> {{ __('account.member.remove_avatar') }}</label>
                        @endif
                        <x-input-error :messages="$profileErrors->get('avatar')" />
                    </div>
                </div>

                <div class="grid grid-cols-1 gap-4 sm:grid-cols-2">
                    <div>
                        <x-input-label for="username" :value="__('account.member.username')" />
                        <div class="relative mt-1" dir="ltr">
                            <span class="pointer-events-none absolute inset-y-0 left-0 flex items-center pl-3 text-sm font-semibold text-gray-400" aria-hidden="true">@</span>
                            <input id="username" name="username" value="{{ $field('username') }}" required dir="ltr" autocomplete="off" pattern="[a-z0-9_]{3,30}"
                                   class="block w-full min-w-0 rounded-md border-gray-300 pl-8 shadow-sm focus:border-brand-500 focus:ring-brand-500">
                        </div>
                        <p class="mt-1 text-xs text-gray-500">{{ __('account.member.username_hint') }}</p>
                        <x-input-error :messages="$profileErrors->get('username')" class="mt-1" />
                    </div>
                    <div>
                        <x-input-label for="display_name" :value="__('account.member.display_name')" />
                        <input id="display_name" name="display_name" value="{{ $field('display_name') }}" maxlength="60" class="{{ $input }}">
                        <p class="mt-1 text-xs text-gray-500">{{ __('account.member.display_name_hint') }}</p>
                    </div>
                </div>

                <div>
                    <x-input-label for="bio" :value="__('account.member.bio')" />
                    <textarea id="bio" name="bio" rows="3" maxlength="500" class="{{ $input }}">{{ $field('bio') }}</textarea>
                    <x-input-error :messages="$profileErrors->get('bio')" class="mt-1" />
                </div>
            </section>

            <section class="space-y-4 self-start rounded-3xl border border-gray-200/80 bg-white p-4 shadow-sm sm:p-6">
                <header class="flex items-start gap-3"><span class="flex h-10 w-10 shrink-0 items-center justify-center rounded-xl bg-accent text-brand-900 ring-1 ring-brand-300">@svg('lucide-briefcase', 'h-5 w-5', ['aria-hidden' => 'true'])</span><div><h2 class="font-display text-lg font-semibold text-gray-900">{{ __('account.member.work') }}</h2><p class="mt-0.5 text-sm text-gray-600">{{ __('account.member.work_intro') }}</p></div></header>
                <div class="grid grid-cols-1 gap-4 sm:grid-cols-2">
                    <div>
                        <x-input-label for="headline" :value="__('account.member.headline')" />
                        <input id="headline" name="headline" value="{{ $field('headline') }}" maxlength="100" class="{{ $input }}">
                    </div>
                    <div>
                        <x-input-label for="company" :value="__('account.member.company')" />
                        <input id="company" name="company" value="{{ $field('company') }}" maxlength="150" class="{{ $input }}">
                    </div>
                    <div class="grid gap-4 sm:col-span-2 sm:grid-cols-2">
                        <div>
                            <x-input-label for="country_code" :value="__('account.member.country')" />
                            <x-country-select name="country_code" :value="$field('country_code')" />
                        </div>
                        <div>
                            <x-input-label for="city" :value="__('account.member.city')" />
                            <input id="city" name="city" value="{{ $field('city') }}" maxlength="80" class="{{ $input }}">
                        </div>
                    </div>
                </div>
                <x-input-error :messages="array_merge($profileErrors->get('headline'), $profileErrors->get('company'), $profileErrors->get('country_code'))" />
            </section>

            <section class="space-y-4 rounded-3xl border border-gray-200/80 bg-white p-4 shadow-sm sm:p-6">
                <header class="flex items-start gap-3"><span class="flex h-10 w-10 shrink-0 items-center justify-center rounded-xl bg-accent text-brand-900 ring-1 ring-brand-300">@svg('lucide-link', 'h-5 w-5', ['aria-hidden' => 'true'])</span><div><h2 class="font-display text-lg font-semibold text-gray-900">{{ __('account.member.links') }}</h2><p class="mt-0.5 text-sm text-gray-600">{{ __('account.member.links_intro') }}</p></div></header>
                <div class="grid grid-cols-1 gap-4 sm:grid-cols-2">
                    <div>
                        <label for="website_url" class="flex items-center gap-1.5 text-sm font-medium text-gray-700">@svg('lucide-globe', 'h-4 w-4 text-gray-400', ['aria-hidden' => 'true']) {{ __('account.member.website') }}</label>
                        <input id="website_url" name="website_url" type="url" value="{{ $field('website_url') }}" dir="ltr" placeholder="https://" class="{{ $input }}">
                        <x-input-error :messages="$profileErrors->get('website_url')" class="mt-1" />
                    </div>
                    @foreach (\App\Models\MemberProfile::SOCIAL as $network => [$icon, $hosts])
                        <div>
                            <label for="social-{{ $network }}" class="flex items-center gap-1.5 text-sm font-medium text-gray-700">@svg('lucide-'.$icon, 'h-4 w-4 text-gray-400', ['aria-hidden' => 'true']) {{ __("account.member.social.{$network}") }}</label>
                            <input id="social-{{ $network }}" name="social[{{ $network }}]" type="text" value="{{ old("social.{$network}", $profile?->social_links[$network] ?? '') }}" dir="ltr" placeholder="{{ __('account.member.social_placeholder', ['host' => $hosts[0]]) }}" class="{{ $input }}">
                            <x-input-error :messages="$profileErrors->get("social.{$network}")" class="mt-1" />
                        </div>
                    @endforeach
                </div>
            </section>

            <section class="space-y-4 self-start rounded-3xl border border-gray-200/80 bg-white p-4 shadow-sm sm:p-6">
                <header class="flex items-start gap-3"><span class="flex h-10 w-10 shrink-0 items-center justify-center rounded-xl bg-accent text-brand-900 ring-1 ring-brand-300">@svg('lucide-eye', 'h-5 w-5', ['aria-hidden' => 'true'])</span><div><h2 class="font-display text-lg font-semibold text-gray-900">{{ __('account.member.privacy') }}</h2><p class="mt-0.5 text-sm text-gray-600">{{ __('account.member.privacy_intro') }}</p></div></header>
                <fieldset>
                    <legend class="text-sm font-medium text-gray-900">{{ __('account.member.visibility') }}</legend>
                    <div class="mt-2 space-y-2">
                        @foreach (\App\Models\MemberProfile::VISIBILITIES as $visibility)
                            <label class="flex items-start gap-2 text-sm">
                                <input type="radio" name="visibility" value="{{ $visibility }}" @checked($field('visibility', 'members') === $visibility) class="mt-0.5 border-gray-300 text-brand-600 focus:ring-brand-500">
                                <span><span class="font-medium text-gray-800">{{ __("account.member.visibilities.{$visibility}.label") }}</span>
                                    <span class="block text-xs text-gray-500">{{ __("account.member.visibilities.{$visibility}.hint") }}</span></span>
                            </label>
                        @endforeach
                    </div>
                </fieldset>
                <label class="flex items-start gap-2 text-sm">
                    <input type="hidden" name="comments_enabled" value="0">
                    <input type="checkbox" name="comments_enabled" value="1" @checked($field('comments_enabled', true)) class="mt-0.5 rounded border-gray-300 text-brand-600">
                    <span><span class="font-medium text-gray-800">{{ __('account.member.comments_enabled') }}</span>
                        <span class="block text-xs text-gray-500">{{ __('account.member.comments_enabled_hint') }}</span></span>
                </label>
            </section>

            <div class="lg:col-span-2 flex flex-wrap items-center justify-center gap-4">
                <x-primary-button>{{ __('ui.actions.save') }}</x-primary-button>
                @if ($profile?->username)
                    <a href="{{ route('community.members.show', $profile->username) }}" class="text-sm text-gray-600 underline">{{ __('account.member.view') }}</a>
                @endif
            </div>
        </form>
    </div>
</x-app-layout>
