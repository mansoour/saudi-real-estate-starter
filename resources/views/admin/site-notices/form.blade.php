<x-layouts.admin :title="$notice->exists ? __('admin.site_notices.edit') : __('admin.site_notices.new')">
    @php($zone = config('saas.business_timezone'))
    <a href="{{ route('admin.site-notices.index') }}" class="text-sm text-gray-600 underline">{{ __('admin.common.back') }}</a>

    <form method="POST" action="{{ $notice->exists ? route('admin.site-notices.update', $notice) : route('admin.site-notices.store') }}" class="mt-4 max-w-2xl space-y-5 rounded-lg border border-gray-200 bg-white p-5">
        @csrf
        @if ($notice->exists) @method('PUT') @endif

        <x-admin.localized-field name="message" :label="__('admin.site_notices.message')" :value="old('message', $notice->message ?? [])" textarea :rows="2" required />

        <div class="grid gap-4 sm:grid-cols-2">
            <div>
                <x-input-label for="link_url" :value="__('admin.site_notices.link_url')" />
                <x-text-input id="link_url" name="link_url" type="url" :value="old('link_url', $notice->link_url)" dir="ltr" placeholder="https://" class="mt-1 block w-full" />
                <x-input-error :messages="$errors->get('link_url')" class="mt-1" />
            </div>
            <x-admin.localized-field name="link_label" :label="__('admin.site_notices.link_label')" :value="old('link_label', $notice->link_label ?? [])" />
        </div>

        <div class="grid gap-4 sm:grid-cols-2">
            <div>
                <x-input-label for="tone" :value="__('admin.site_notices.tone')" />
                <select id="tone" name="tone" class="mt-1 block w-full rounded-md border-gray-300 shadow-sm">
                    @foreach (\App\Models\SiteNotice::TONES as $tone)
                        <option value="{{ $tone }}" @selected(old('tone', $notice->tone) === $tone)>{{ __('admin.site_notices.tones.'.$tone) }}</option>
                    @endforeach
                </select>
            </div>
            <div>
                <x-input-label for="position" :value="__('admin.site_notices.position')" />
                <select id="position" name="position" class="mt-1 block w-full rounded-md border-gray-300 shadow-sm">
                    @foreach (\App\Models\SiteNotice::POSITIONS as $position)
                        <option value="{{ $position }}" @selected(old('position', $notice->position) === $position)>{{ __('admin.site_notices.positions.'.$position) }}</option>
                    @endforeach
                </select>
            </div>
            <div>
                <x-input-label for="starts_at" :value="__('admin.site_notices.starts_at')" />
                <x-text-input id="starts_at" name="starts_at" type="datetime-local" :value="old('starts_at', $notice->starts_at?->setTimezone($zone)->format('Y-m-d\TH:i'))" dir="ltr" class="mt-1 block w-full" />
            </div>
            <div>
                <x-input-label for="ends_at" :value="__('admin.site_notices.ends_at')" />
                <x-text-input id="ends_at" name="ends_at" type="datetime-local" :value="old('ends_at', $notice->ends_at?->setTimezone($zone)->format('Y-m-d\TH:i'))" dir="ltr" class="mt-1 block w-full" />
                <x-input-error :messages="$errors->get('ends_at')" class="mt-1" />
            </div>
        </div>
        <p class="text-xs text-gray-500">{{ __('admin.site_notices.dates_hint') }}</p>

        <div>
            <x-input-label for="sort_order" :value="__('admin.forums.fields.sort_order')" />
            <x-text-input id="sort_order" name="sort_order" type="number" min="0" max="1000" :value="old('sort_order', $notice->sort_order)" class="mt-1 block w-32" />
        </div>

        @foreach (['is_active', 'dismissible'] as $flag)
            <label class="flex items-start gap-2 text-sm">
                <input type="hidden" name="{{ $flag }}" value="0">
                <input type="checkbox" name="{{ $flag }}" value="1" @checked(old($flag, $notice->{$flag})) class="mt-0.5 rounded border-gray-300">
                <span><span class="font-medium text-gray-800">{{ __("admin.site_notices.{$flag}") }}</span><span class="block text-xs text-gray-500">{{ __("admin.site_notices.{$flag}_hint") }}</span></span>
            </label>
        @endforeach

        <x-primary-button>{{ __('ui.actions.save') }}</x-primary-button>
    </form>
</x-layouts.admin>
