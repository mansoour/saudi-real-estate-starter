<x-layouts.admin :title="__('studio.templates.title')">
    <a href="{{ route('admin.studio.index') }}" class="inline-flex items-center gap-1 text-sm text-gray-600 hover:text-gray-900">@svg('lucide-arrow-left', 'h-4 w-4 rtl:rotate-180', ['aria-hidden' => 'true']){{ __('studio.design.back') }}</a>
    <p class="mt-2 max-w-2xl text-sm text-gray-600">{{ __('studio.templates.intro') }}</p>

    @if (session('status') && Lang::has('studio.status.'.session('status')))
        <p role="status" class="mt-4 rounded-md bg-green-50 px-3 py-2 text-sm text-green-800">{{ __('studio.status.'.session('status')) }}</p>
    @endif

    {{-- The default template, and the order the templates are listed in when choosing one (moved up or down here). --}}
    <form method="POST" action="{{ route('admin.studio.templates.options') }}" class="mt-6 max-w-3xl space-y-4 rounded-xl border border-gray-200 bg-white p-4"
          x-data="{ order: @js($ordered), names: @js(collect($ordered)->mapWithKeys(fn ($name) => [$name => __('studio.templates.names.'.$name)])), move(index, to) { const [name] = this.order.splice(index, 1); this.order.splice(to, 0, name); } }" data-test="studio-template-options">
        @csrf
        @method('PUT')
        <div>
            <label for="studio-default-template" class="text-sm font-semibold text-gray-800">{{ __('studio.templates.default_template') }}</label>
            <select id="studio-default-template" name="default" class="mt-1 block w-full max-w-sm rounded-md border-gray-300 text-sm" data-test="studio-default-template">
                <option value="">{{ __('studio.templates.by_kind') }}</option>
                @foreach ($ordered as $name)
                    <option value="{{ $name }}" @selected($options['default'] === $name)>{{ __('studio.templates.names.'.$name) }}</option>
                @endforeach
            </select>
            <p class="mt-1 text-xs text-gray-500">{{ __('studio.templates.default_hint') }}</p>
        </div>
        <details>
            <summary class="cursor-pointer text-sm font-semibold text-gray-800">{{ __('studio.templates.order') }}</summary>
            <p class="mt-1 text-xs text-gray-500">{{ __('studio.templates.order_hint') }}</p>
            <ol class="mt-3 max-h-96 divide-y divide-gray-100 overflow-y-auto rounded-lg border border-gray-200 text-sm" data-test="studio-template-order">
                <template x-for="(name, index) in order" :key="name">
                    <li class="flex items-center gap-2 px-3 py-1.5">
                        <input type="hidden" name="order[]" :value="name">
                        <span class="w-6 text-xs tabular-nums text-gray-400" x-text="index + 1"></span>
                        <span class="min-w-0 flex-1 truncate" x-text="names[name]"></span>
                        <button type="button" class="rounded p-1 text-gray-500 hover:bg-gray-100 disabled:opacity-30" :disabled="index === 0" @click="move(index, 0)" aria-label="{{ __('studio.templates.move_top') }}" title="{{ __('studio.templates.move_top') }}">@svg('lucide-chevrons-up', 'h-4 w-4', ['aria-hidden' => 'true'])</button>
                        <button type="button" class="rounded p-1 text-gray-500 hover:bg-gray-100 disabled:opacity-30" :disabled="index === 0" @click="move(index, index - 1)" aria-label="{{ __('studio.templates.move_up') }}" title="{{ __('studio.templates.move_up') }}">@svg('lucide-chevron-up', 'h-4 w-4', ['aria-hidden' => 'true'])</button>
                        <button type="button" class="rounded p-1 text-gray-500 hover:bg-gray-100 disabled:opacity-30" :disabled="index === order.length - 1" @click="move(index, index + 1)" aria-label="{{ __('studio.templates.move_down') }}" title="{{ __('studio.templates.move_down') }}">@svg('lucide-chevron-down', 'h-4 w-4', ['aria-hidden' => 'true'])</button>
                    </li>
                </template>
            </ol>
        </details>
        <x-primary-button>{{ __('studio.templates.save_options') }}</x-primary-button>
    </form>

    {{-- Each template's preview is drawn in the browser with sample words (resources/js/studio-designer.ts). --}}
    <div data-template-previews data-config="{{ json_encode([
        'id' => 'preview',
        'defaults' => $defaults,
        'brand' => $brand,
        'sizes' => \App\Models\SocialPost::SIZES,
        'templates' => $templates,
        'template' => '',
        'site' => __('studio.design.site'),
        'handle' => __('studio.design.handle'),
        'button' => ['ar' => __('studio.design.button', [], 'ar'), 'en' => __('studio.design.button', [], 'en')],
        'samples' => ['ar' => __('studio.templates.samples', [], 'ar'), 'en' => __('studio.templates.samples', [], 'en')],
        'saveUrl' => null,
        'templateUrl' => '',
    ], JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES) }}">
    @foreach (collect($templates)->groupBy(fn ($settings, $name) => strtok($name, '_'), preserveKeys: true) as $family => $versions)
    <h2 class="mt-6 text-sm font-semibold text-gray-700">{{ __('studio.templates.names.'.$family) }}</h2>
    <ul class="mt-2 grid gap-4 sm:grid-cols-2 xl:grid-cols-3">
        @foreach ($versions as $name => $settings)
            <li class="rounded-xl border border-gray-200 bg-white p-4" data-test="studio-template">
                <a href="{{ route('admin.studio.templates.edit', $name) }}" class="mb-3 block">
                    <img data-preview="{{ $name }}" alt="{{ __('studio.templates.names.'.$name) }}" width="420" height="420" class="aspect-square w-full rounded-lg bg-gray-100 object-cover">
                </a>
                <h3 class="flex items-center gap-2 font-semibold">{{ __('studio.templates.names.'.$name) }}@if ($options['default'] === $name)<span class="rounded-full bg-brand-50 px-2 py-0.5 text-xs font-medium text-brand-800">{{ __('studio.templates.is_default') }}</span>@endif</h3>
                <p class="mt-1 text-sm text-gray-600">{{ __('studio.templates.hints.'.$name) }}</p>
                <div class="mt-4 flex flex-wrap items-center gap-3">
                    <a href="{{ route('admin.studio.templates.edit', $name) }}" class="inline-flex items-center gap-1.5 rounded-md bg-brand-600 px-3 py-1.5 text-sm font-medium text-on-primary hover:bg-brand-700">@svg('lucide-sliders-horizontal', 'h-4 w-4', ['aria-hidden' => 'true']){{ __('studio.templates.open') }}</a>
                    <form method="POST" action="{{ route('admin.studio.templates.reset', $name) }}" onsubmit="return confirm(@js(__('studio.templates.reset_confirm')))">
                        @csrf
                        <button type="submit" class="text-sm text-gray-600 underline">{{ __('studio.templates.reset') }}</button>
                    </form>
                </div>
            </li>
        @endforeach
    </ul>
    @endforeach
    </div>

    @vite('resources/js/studio-designer.ts')
</x-layouts.admin>
