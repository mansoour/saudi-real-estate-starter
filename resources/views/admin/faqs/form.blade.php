<x-layouts.admin :title="$faq->exists ? __('admin.faqs.edit') : __('admin.faqs.new')">
    <a href="{{ route('admin.faqs.index') }}" class="text-sm text-gray-600 underline">{{ __('admin.common.back') }}</a>

    <form method="POST" action="{{ $faq->exists ? route('admin.faqs.update', $faq) : route('admin.faqs.store') }}" class="mt-4 max-w-2xl space-y-5 rounded-lg border border-gray-200 bg-white p-5">
        @csrf
        @if ($faq->exists) @method('PUT') @endif

        <x-admin.localized-field name="question" :label="__('admin.faqs.question')" :value="old('question', $faq->question ?? [])" required />
        <x-admin.localized-field name="answer" :label="__('admin.faqs.answer')" :value="old('answer', $faq->answer ?? [])" textarea :rows="4" required />

        <fieldset class="space-y-3 rounded-md border border-gray-200 p-4" data-test="faq-source">
            <div>
                <x-input-label for="source_url" :value="__('admin.faqs.scope.source_url')" />
                <x-text-input id="source_url" name="source_url" type="url" dir="ltr" :value="old('source_url', $faq->source_url)" class="mt-1 block w-full" />
                <p class="mt-1 text-xs text-gray-500">{{ __('admin.faqs.scope.source_url_hint') }}</p>
                <x-input-error :messages="$errors->get('source_url')" class="mt-1" />
            </div>
        </fieldset>

        <div>
            <x-input-label for="sort_order" :value="__('admin.forums.fields.sort_order')" />
            <x-text-input id="sort_order" name="sort_order" type="number" min="0" max="1000" :value="old('sort_order', $faq->sort_order)" class="mt-1 block w-32" />
            <p class="mt-1 text-xs text-gray-500">{{ __('admin.faqs.order_hint') }}</p>
        </div>

        @foreach (['is_published', 'on_home'] as $flag)
            <label class="flex items-start gap-2 text-sm">
                <input type="hidden" name="{{ $flag }}" value="0">
                <input type="checkbox" name="{{ $flag }}" value="1" @checked(old($flag, $faq->{$flag})) class="mt-0.5 rounded border-gray-300">
                <span><span class="font-medium text-gray-800">{{ __("admin.faqs.{$flag}") }}</span><span class="block text-xs text-gray-500">{{ __("admin.faqs.{$flag}_hint") }}</span></span>
            </label>
        @endforeach

        <x-primary-button>{{ __('ui.actions.save') }}</x-primary-button>
    </form>
</x-layouts.admin>
