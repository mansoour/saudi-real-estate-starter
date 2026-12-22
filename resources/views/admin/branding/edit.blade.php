<x-layouts.admin :title="__('admin.branding.title')">
    <p class="text-sm text-gray-600">{{ __('admin.branding.intro') }}</p>

    @if (session('status') === 'saved')
        <p role="status" class="mt-4 rounded-md bg-green-50 px-3 py-2 text-sm text-green-800">{{ __('admin.branding.saved') }}</p>
    @endif

    <x-admin.tabs id="branding" :label="__('admin.branding.title')" :tabs="[
        'identity' => ['label' => __('admin.branding.identity'), 'icon' => 'badge-check'],
        'cookies' => ['label' => __('admin.branding.cookies'), 'icon' => 'cookie'],
        'footer' => ['label' => __('admin.footer.title'), 'icon' => 'panel-bottom'],
        'styling' => ['label' => __('admin.styling.title'), 'icon' => 'palette'],
    ]">
    <form method="POST" action="{{ route('admin.branding.update') }}" enctype="multipart/form-data">
        @csrf
        @method('PUT')

        <x-admin.tab-panel name="identity" class="mt-6 max-w-3xl space-y-4">
        <section class="space-y-4 rounded-lg border border-gray-200 bg-white p-4" aria-labelledby="identity-title">
            <h2 id="identity-title" class="font-semibold text-gray-900">{{ __('admin.branding.identity') }}</h2>
            <x-admin.localized-field name="name" :label="__('admin.branding.name')" :value="$branding['name']" :hint="__('admin.branding.name_hint')" />

            <button type="button" @click="open('styling')" class="inline-flex text-sm text-brand-700 underline">{{ __('admin.styling.manage') }}</button>

            @foreach (['logo' => $service->logoUrl('ar'), 'logo_en' => $branding['logo_en_path'] ? $service->logoUrl('en') : null, 'favicon' => $service->faviconUrl()] as $kind => $url)
                <div data-test="branding-{{ $kind }}">
                    <x-input-label :for="$kind" :value="__('admin.branding.'.$kind)" />
                    @if ($url)
                        <div class="mt-1 flex items-center gap-3">
                            <img src="{{ $url }}" alt="" class="{{ $kind !== 'favicon' ? 'h-10 w-auto' : 'h-8 w-8' }} rounded border border-gray-100 bg-white p-1">
                            <label class="flex items-center gap-1 text-xs text-red-700">
                                <input type="checkbox" name="remove_{{ $kind }}" value="1" class="rounded border-gray-300">
                                {{ __('admin.branding.remove') }}
                            </label>
                        </div>
                    @endif
                    <input id="{{ $kind }}" name="{{ $kind }}" type="file" accept="{{ $kind !== 'favicon' ? 'image/png,image/jpeg,image/webp' : 'image/png,image/x-icon,.ico' }}" class="mt-2 block w-full text-sm">
                    <p class="mt-1 text-xs text-gray-500">{{ __('admin.branding.'.$kind.'_hint') }}</p>
                    <x-input-error :messages="$errors->get($kind)" class="mt-1" />
                </div>
            @endforeach

            {{-- The picture apps show when a link to the site is shared. --}}
            <div data-test="branding-share" class="border-t border-gray-100 pt-4">
                <x-input-label for="share" :value="__('admin.branding.share')" />
                @if ($shareUrl = $service->shareUrl())
                    <div class="mt-1 flex items-center gap-3">
                        <img src="{{ $shareUrl }}" alt="" class="h-20 w-auto rounded border border-gray-100">
                        <label class="flex items-center gap-1 text-xs text-red-700">
                            <input type="checkbox" name="remove_share" value="1" class="rounded border-gray-300">
                            {{ __('admin.branding.remove') }}
                        </label>
                    </div>
                @endif
                <input id="share" name="share" type="file" accept="image/png,image/jpeg,image/webp" class="mt-2 block w-full text-sm">
                <p class="mt-1 text-xs text-gray-500">{{ __('admin.branding.share_hint') }}</p>
                <x-input-error :messages="$errors->get('share')" class="mt-1" />
            </div>

            {{-- The pictures beside the sign-in and sign-up forms. --}}
            <h3 class="border-t border-gray-100 pt-4 text-sm font-semibold text-gray-900">{{ __('admin.branding.auth_backgrounds') }}</h3>
            @foreach (['login_bg' => $service->authBackgroundUrl('login'), 'register_bg' => $service->authBackgroundUrl('register')] as $kind => $url)
                <div data-test="branding-{{ $kind }}">
                    <x-input-label :for="$kind" :value="__('admin.branding.'.$kind)" />
                    @if ($url)
                        <div class="mt-1 flex items-center gap-3">
                            <img src="{{ $url }}" alt="" class="h-20 w-32 rounded border border-gray-100 object-cover">
                            <label class="flex items-center gap-1 text-xs text-red-700">
                                <input type="checkbox" name="remove_{{ $kind }}" value="1" class="rounded border-gray-300">
                                {{ __('admin.branding.remove') }}
                            </label>
                        </div>
                    @endif
                    <input id="{{ $kind }}" name="{{ $kind }}" type="file" accept="image/png,image/jpeg,image/webp" class="mt-2 block w-full text-sm">
                    <p class="mt-1 text-xs text-gray-500">{{ __('admin.branding.auth_background_hint') }}</p>
                    <x-input-error :messages="$errors->get($kind)" class="mt-1" />
                </div>
            @endforeach
        </section>
        <x-primary-button>{{ __('admin.common.save') }}</x-primary-button>
        </x-admin.tab-panel>

        <x-admin.tab-panel name="cookies" class="mt-6 max-w-3xl space-y-4">
        <section class="space-y-4 rounded-lg border border-gray-200 bg-white p-4" aria-labelledby="cookies-title">
            <h2 id="cookies-title" class="font-semibold text-gray-900">{{ __('admin.branding.cookies') }}</h2>
            <label class="flex items-start gap-2 text-sm">
                <input type="hidden" name="cookie_notice" value="0">
                <input type="checkbox" name="cookie_notice" value="1" @checked(old('cookie_notice', $branding['cookie_notice'])) class="mt-0.5 rounded border-gray-300">
                <span>{{ __('admin.branding.cookie_notice') }}<span class="block text-xs text-gray-500">{{ __('admin.branding.cookie_notice_hint') }}</span></span>
            </label>
            <x-admin.localized-field name="cookie_text" :label="__('admin.branding.cookie_text')" :value="$branding['cookie_text']" textarea :rows="2" :hint="__('admin.branding.cookie_text_hint', ['default' => __('ui.cookies.text')])" />
            <p class="text-sm"><a href="{{ route('admin.pages.index') }}" class="text-brand-700 underline">{{ __('admin.branding.edit_policy') }}</a></p>
        </section>
        <x-primary-button>{{ __('admin.common.save') }}</x-primary-button>
        </x-admin.tab-panel>
    </form>
    <x-admin.tab-panel name="footer">@include('admin.branding._footer')</x-admin.tab-panel>
    <x-admin.tab-panel name="styling">@include('admin.branding._styling')</x-admin.tab-panel>
    </x-admin.tabs>
</x-layouts.admin>
