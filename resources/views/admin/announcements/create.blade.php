<x-layouts.admin :title="__('admin.announcements.new')">
    <a href="{{ route('admin.announcements.index') }}" class="text-sm text-gray-600 underline">{{ __('admin.common.back') }}</a>

    <form method="POST" action="{{ route('admin.announcements.store') }}" class="mt-4 max-w-2xl space-y-6 rounded-lg border border-gray-200 bg-white p-5"
          onsubmit="return confirm(@js(__('admin.announcements.confirm')))">
        @csrf
        <x-admin.localized-field name="title" :label="__('admin.announcements.subject')" :value="old('title', [])" required />
        <x-admin.localized-field name="body" :label="__('admin.announcements.body')" :value="old('body', [])" textarea :rows="5" required :hint="__('admin.announcements.body_hint')" />

        <div>
            <x-input-label for="url" :value="__('admin.announcements.url')" />
            <x-text-input id="url" name="url" type="url" :value="old('url')" dir="ltr" placeholder="https://" class="mt-1 block w-full" />
            <p class="mt-1 text-xs text-gray-500">{{ __('admin.announcements.url_hint') }}</p>
            <x-input-error :messages="$errors->get('url')" class="mt-1" />
        </div>

        <div>
            <x-input-label for="audience" :value="__('admin.announcements.audience')" />
            <select id="audience" name="audience" class="mt-1 block rounded-md border-gray-300 shadow-sm focus:border-brand-500 focus:ring-brand-500">
                <option value="all" @selected(old('audience') === 'all')>{{ __('admin.announcements.audiences.all') }}</option>
                <option value="newsletter" @selected(old('audience') === 'newsletter')>{{ __('admin.announcements.audiences.newsletter') }}</option>
                <option value="extension" @selected(old('audience', request('audience')) === 'extension')>{{ __('admin.announcements.audiences.extension') }}</option>
                <option value="staff" @selected(old('audience') === 'staff')>{{ __('admin.announcements.audiences.staff') }}</option>
                @foreach ($plans as $plan)
                    <option value="plan:{{ $plan->code }}" @selected(old('audience') === 'plan:'.$plan->code)>{{ __('admin.announcements.audiences.plan', ['plan' => $plan->localized('name')]) }}</option>
                @endforeach
            </select>
            <p class="mt-1 text-xs text-gray-500">{{ __('admin.announcements.audience_hint') }}</p>
            <x-input-error :messages="$errors->get('audience')" class="mt-1" />
        </div>

        <label class="flex items-start gap-2 text-sm">
            <input type="hidden" name="send_email" value="0">
            <input type="checkbox" name="send_email" value="1" @checked(old('send_email')) class="mt-0.5 rounded border-gray-300 text-brand-600 focus:ring-brand-500">
            <span><span class="font-medium text-gray-800">{{ __('admin.announcements.send_email') }}</span>
                <span class="block text-xs text-gray-500">{{ __('admin.announcements.send_email_hint') }}</span></span>
        </label>

        <x-primary-button>{{ __('admin.announcements.send') }}</x-primary-button>
    </form>
</x-layouts.admin>
