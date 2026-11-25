<section data-test="footer-settings">
    <p class="text-sm text-gray-600">{{ __('admin.footer.hint') }}</p>
    @if (session('status') === 'footer-saved')<p role="status" class="mt-4 rounded-lg bg-green-50 p-3 text-sm text-green-800">{{ __('admin.branding.saved') }}</p>@endif
    @if (old('description') !== null)<x-input-error :messages="$errors->all()" class="mt-4" />@endif
    <form action="{{ route('admin.branding.footer.update') }}" method="POST" enctype="multipart/form-data" class="mt-6 space-y-6"
          x-data="footerEditor(@js(['socials' => old('socials', $footer['socials']), 'assets' => old('assets', $footer['assets'])]))">
        @csrf @method('PUT')
        <div class="grid gap-6 lg:grid-cols-2">
            <fieldset class="space-y-4 rounded-xl border border-gray-200 bg-white p-5">
                <legend class="px-1 font-semibold">{{ __('admin.footer.identity') }}</legend>
                @foreach (['show_logo', 'show_tagline', 'show_payment_provider'] as $key)
                    <label class="flex items-center gap-2 text-sm">
                        <input type="hidden" name="{{ $key }}" value="0">
                        <input type="checkbox" name="{{ $key }}" value="1" @checked(old($key, $footer[$key] ?? true)) class="rounded border-gray-300 text-brand-600">
                        {{ __('admin.footer.'.$key) }}
                    </label>
                @endforeach
                <x-admin.localized-field name="description" :label="__('admin.footer.description')" :value="$footer['description']" textarea :rows="3" />
            </fieldset>
            <fieldset class="space-y-4 rounded-xl border border-gray-200 bg-white p-5">
                <legend class="px-1 font-semibold">{{ __('admin.footer.legal') }}</legend>
                <x-admin.localized-field name="legal_text" :label="__('admin.footer.legal_text')" :value="$footer['legal_text']" textarea :rows="3" />
                <x-input-label for="footer-legal-url" :value="__('admin.footer.legal_url')" />
                <input id="footer-legal-url" name="legal_url" type="text" dir="ltr" maxlength="500" value="{{ old('legal_url', $footer['legal_url']) }}" class="w-full rounded-md border-gray-300 text-sm">
                <x-admin.localized-field name="contact_text" :label="__('admin.footer.contact_text')" :value="$footer['contact_text']" textarea :rows="2" />
            </fieldset>
        </div>
        <fieldset class="space-y-4 rounded-xl border border-gray-200 bg-white p-5">
            <legend class="px-1 font-semibold">{{ __('admin.footer.socials') }}</legend>
            <template x-for="(social, index) in socials" :key="social._key">
                <div class="grid items-end gap-3 rounded-lg border border-gray-200 p-3 sm:grid-cols-[1fr_2fr_1fr_auto]">
                    <label class="text-sm">{{ __('admin.footer.label') }}<input :name="`socials[${index}][label]`" x-model="social.label" required maxlength="80" class="mt-1 w-full rounded-md border-gray-300 text-sm"></label>
                    <label class="text-sm">{{ __('admin.footer.url') }}<input :name="`socials[${index}][url]`" x-model="social.url" required maxlength="500" dir="ltr" class="mt-1 w-full rounded-md border-gray-300 text-sm"></label>
                    <label class="text-sm">{{ __('admin.footer.icon') }}<select :name="`socials[${index}][icon]`" x-model="social.icon" class="mt-1 w-full rounded-md border-gray-300 text-sm">
                        @foreach (\App\Branding\Footer::ICONS as $icon)<option value="{{ $icon }}">{{ $icon }}</option>@endforeach
                    </select></label>
                    <button type="button" @click="removeSocial(social._key)" class="px-3 py-2 text-sm text-red-700">{{ __('admin.branding.remove') }}</button>
                </div>
            </template>
            <x-secondary-button type="button" @click="addSocial()">{{ __('admin.footer.add_social') }}</x-secondary-button>
        </fieldset>
        <fieldset class="space-y-4 rounded-xl border border-gray-200 bg-white p-5">
            <legend class="px-1 font-semibold">{{ __('admin.footer.assets') }}</legend>
            <p class="text-xs text-gray-500">{{ __('admin.footer.assets_hint') }}</p>
            <template x-for="(asset, index) in assets" :key="asset._key">
                <div class="space-y-3 rounded-lg border border-gray-200 p-4">
                    <input type="hidden" :name="`assets[${index}][id]`" :value="asset.id">
                    <div class="grid gap-3 sm:grid-cols-3">
                        <label class="text-sm">{{ __('admin.footer.kind') }}<select :name="`assets[${index}][kind]`" x-model="asset.kind" class="mt-1 w-full rounded-md border-gray-300 text-sm">
                            <option value="payment">{{ __('admin.footer.payment') }}</option><option value="verification">{{ __('admin.footer.verification') }}</option>
                        </select></label>
                        <label class="text-sm">{{ __('admin.footer.label') }}<input :name="`assets[${index}][label]`" x-model="asset.label" required maxlength="80" class="mt-1 w-full rounded-md border-gray-300 text-sm"></label>
                        <label class="text-sm">{{ __('admin.footer.url') }}<input :name="`assets[${index}][url]`" x-model="asset.url" maxlength="500" dir="ltr" class="mt-1 w-full rounded-md border-gray-300 text-sm"></label>
                    </div>
                    <div class="flex flex-wrap items-center gap-4">
                        <template x-if="asset.file"><img :src="@js(url('/media/footer')) + '/' + asset.file" alt="" class="h-12 w-24 object-contain"></template>
                        <input type="file" :name="`assets[${index}][upload]`" accept="image/png,image/jpeg,image/webp" :required="!asset.id" class="max-w-full text-sm">
                        <input type="hidden" :name="`assets[${index}][enabled]`" value="0">
                        <label class="flex items-center gap-2 text-sm"><input type="checkbox" :name="`assets[${index}][enabled]`" value="1" x-model="asset.enabled" class="rounded border-gray-300">{{ __('admin.footer.enabled') }}</label>
                        <button type="button" @click="removeAsset(asset._key)" class="text-sm text-red-700">{{ __('admin.branding.remove') }}</button>
                    </div>
                </div>
            </template>
            <div class="flex flex-wrap gap-3">
                <x-secondary-button type="button" @click="addAsset('payment')">{{ __('admin.footer.add_payment') }}</x-secondary-button>
                <x-secondary-button type="button" @click="addAsset('verification')">{{ __('admin.footer.add_verification') }}</x-secondary-button>
            </div>
        </fieldset>
        <div class="grid gap-6 lg:grid-cols-2">
            <fieldset class="space-y-4 rounded-xl border border-gray-200 bg-white p-5">
                <legend class="px-1 font-semibold">{{ __('admin.footer.seal') }}</legend>
                <input type="hidden" name="seal_enabled" value="0">
                <label class="flex items-center gap-2 text-sm"><input type="checkbox" name="seal_enabled" value="1" @checked(old('seal_enabled', $footer['seal_enabled'])) class="rounded border-gray-300">{{ __('admin.footer.enabled') }}</label>
                <p class="text-xs leading-relaxed text-gray-500">{{ __('admin.footer.seal_hint') }}</p>
                <textarea name="seal_token" rows="3" dir="ltr" class="w-full rounded-md border-gray-300 text-sm">{{ old('seal_token', $footer['seal_token']) }}</textarea>
                <div data-test="seal-pages">
                    <p class="text-sm font-medium text-gray-800">{{ __('admin.footer.seal_pages') }}</p>
                    <p class="mt-0.5 text-xs text-gray-500">{{ __('admin.footer.seal_pages_hint') }}</p>
                    <div class="mt-2 grid grid-cols-2 gap-2 sm:grid-cols-3">
                        @foreach (\App\Branding\Footer::SEAL_PAGES as $page)
                            <label class="flex items-center gap-2 text-sm"><input type="checkbox" name="seal_pages[]" value="{{ $page }}" @checked(in_array($page, old('seal_pages', $footer['seal_pages']), true)) class="rounded border-gray-300">{{ __('admin.footer.seal_page_names.'.$page) }}</label>
                        @endforeach
                    </div>
                </div>
                <div class="flex flex-wrap gap-4">
                    @foreach (['seal_mobile', 'seal_desktop'] as $device)
                        <input type="hidden" name="{{ $device }}" value="0">
                        <label class="flex items-center gap-2 text-sm"><input type="checkbox" name="{{ $device }}" value="1" @checked(old($device, $footer[$device])) class="rounded border-gray-300">{{ __('admin.footer.'.$device) }}</label>
                    @endforeach
                </div>
            </fieldset>
            <fieldset class="space-y-4 rounded-xl border border-gray-200 bg-white p-5">
                <legend class="px-1 font-semibold">{{ __('admin.footer.stores') }}</legend>
                @foreach (\App\Branding\Footer::STORES as $key => $icon)
                    <div class="space-y-2">
                        <input type="hidden" name="stores[{{ $key }}][enabled]" value="0">
                        <label class="flex items-center gap-2 text-sm"><input type="checkbox" name="stores[{{ $key }}][enabled]" value="1" @checked(old('stores.'.$key.'.enabled', $footer['stores'][$key]['enabled'])) class="rounded border-gray-300">{{ __('ui.footer.stores.'.$key) }}</label>
                        <input name="stores[{{ $key }}][url]" value="{{ old('stores.'.$key.'.url', $footer['stores'][$key]['url']) }}" type="text" dir="ltr" maxlength="500" class="w-full rounded-md border-gray-300 text-sm" aria-label="{{ __('ui.footer.stores.'.$key).' '.__('admin.footer.url') }}">
                    </div>
                @endforeach
            </fieldset>
        </div>
        <x-primary-button>{{ __('admin.common.save') }}</x-primary-button>
    </form>
</section>
