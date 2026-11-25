@php
    $rows = old('items', $items);
    $rows = array_map(fn (array $item) => [
        'target' => (string) ($item['target'] ?? 'page:home'),
        'url' => (string) ($item['url'] ?? ''),
        'label' => ['ar' => (string) ($item['label']['ar'] ?? ''), 'en' => (string) ($item['label']['en'] ?? '')],
        'enabled' => filter_var($item['enabled'] ?? false, FILTER_VALIDATE_BOOLEAN),
    ], array_values($rows));
@endphp
<x-layouts.admin :title="__('admin.pages.menu.title')">
    <a href="{{ route('admin.pages.index') }}" class="text-sm text-gray-600 underline">{{ __('admin.common.back') }}</a>
    <p class="mt-3 max-w-3xl text-sm text-gray-600">{{ __('admin.pages.menu.intro') }}</p>

    @if (session('status') && Lang::has('admin.pages.status.'.session('status')))
        <p role="status" class="mt-4 rounded-md bg-green-50 px-3 py-2 text-sm text-green-800">{{ __('admin.pages.status.'.session('status')) }}</p>
    @endif
    @if ($errors->any())
        <ul role="alert" class="mt-4 list-disc rounded-md bg-red-50 px-3 py-2 ps-6 text-sm text-red-800">
            @foreach (array_unique($errors->all()) as $message)<li>{{ $message }}</li>@endforeach
        </ul>
    @endif

    <form method="POST" action="{{ route('admin.pages.menu.update') }}" class="mt-5 space-y-3" data-test="site-menu-form"
          x-data="{
              items: @js($rows),
              defaults: @js($defaultLabels),
              off: @js($offTargets ?? []),
              max: {{ \App\Branding\SiteMenu::MAX_ITEMS }},
              move(index, by) { const to = index + by; if (to < 0 || to >= this.items.length) return; const [item] = this.items.splice(index, 1); this.items.splice(to, 0, item); },
              add() { if (this.items.length < this.max) this.items.push({ target: 'page:about', url: '', label: { ar: '', en: '' }, enabled: true }); },
              placeholder(item, locale) { return this.defaults[item.target]?.[locale] ?? (item.target === 'link' ? '' : @js(__('admin.pages.menu.page_title'))); },
          }">
        @csrf
        @method('PUT')

        <template x-for="(item, index) in items" :key="index">
            <div class="rounded-lg border border-gray-200 bg-white p-4" :class="item.enabled && ! off.includes(item.target) ? '' : 'bg-gray-50 opacity-60'" data-test="menu-item">
                <p x-show="off.includes(item.target)" x-cloak class="mb-2 text-xs font-medium text-gray-600" data-test="menu-item-off">{{ __('admin.pages.menu.page_off') }}</p>
                <div class="flex flex-wrap items-end gap-3">
                    <span class="flex h-8 w-8 shrink-0 items-center justify-center rounded-full bg-brand-50 text-sm font-semibold text-brand-800" x-text="index + 1"></span>
                    <label class="min-w-0 flex-1 basis-56 text-xs font-medium text-gray-700">{{ __('admin.pages.menu.target') }}
                        <select :name="`items[${index}][target]`" x-model="item.target" class="mt-1 block w-full rounded-md border-gray-300 text-sm shadow-sm">
                            @foreach ($targets as $value => $name)
                                <option value="{{ $value }}">{{ $name }}</option>
                            @endforeach
                        </select>
                    </label>
                    <label class="min-w-0 flex-1 basis-56 text-xs font-medium text-gray-700" x-show="item.target === 'link'">{{ __('admin.pages.menu.url') }}
                        <input :name="`items[${index}][url]`" x-model="item.url" dir="ltr" placeholder="/pages/… or https://…" class="mt-1 block w-full rounded-md border-gray-300 text-sm shadow-sm">
                    </label>
                    <label class="min-w-0 flex-1 basis-40 text-xs font-medium text-gray-700">{{ __('admin.pages.menu.name_ar') }}
                        <input :name="`items[${index}][label][ar]`" x-model="item.label.ar" maxlength="40" dir="rtl" lang="ar" :placeholder="placeholder(item, 'ar')" class="mt-1 block w-full rounded-md border-gray-300 text-sm shadow-sm">
                    </label>
                    <label class="min-w-0 flex-1 basis-40 text-xs font-medium text-gray-700">{{ __('admin.pages.menu.name_en') }}
                        <input :name="`items[${index}][label][en]`" x-model="item.label.en" maxlength="40" dir="ltr" lang="en" :placeholder="placeholder(item, 'en')" class="mt-1 block w-full rounded-md border-gray-300 text-sm shadow-sm">
                    </label>
                    <label class="flex items-center gap-2 pb-2 text-sm">
                        <input type="hidden" :name="`items[${index}][enabled]`" value="0">
                        <input type="checkbox" :name="`items[${index}][enabled]`" value="1" x-model="item.enabled" class="rounded border-gray-300 text-brand-600">
                        {{ __('admin.pages.menu.shown') }}
                    </label>
                    <div class="flex gap-1 pb-1">
                        <button type="button" class="rounded-md p-1.5 text-gray-500 ring-1 ring-gray-200 hover:bg-gray-50 disabled:opacity-40" :disabled="index === 0" @click="move(index, -1)" aria-label="{{ __('admin.pages.menu.up') }}">@svg('lucide-arrow-up', 'h-4 w-4', ['aria-hidden' => 'true'])</button>
                        <button type="button" class="rounded-md p-1.5 text-gray-500 ring-1 ring-gray-200 hover:bg-gray-50 disabled:opacity-40" :disabled="index === items.length - 1" @click="move(index, 1)" aria-label="{{ __('admin.pages.menu.down') }}">@svg('lucide-arrow-down', 'h-4 w-4', ['aria-hidden' => 'true'])</button>
                        <button type="button" class="rounded-md p-1.5 text-red-600 ring-1 ring-gray-200 hover:bg-red-50 disabled:opacity-40" :disabled="items.length === 1" @click="items.splice(index, 1)" aria-label="{{ __('admin.pages.menu.remove') }}">@svg('lucide-trash-2', 'h-4 w-4', ['aria-hidden' => 'true'])</button>
                    </div>
                </div>
            </div>
        </template>

        <div class="flex flex-wrap items-center gap-3">
            <button type="button" class="inline-flex items-center gap-1.5 rounded-md px-3 py-1.5 text-sm font-medium text-brand-700 ring-1 ring-brand-200 hover:bg-brand-50 disabled:opacity-40" :disabled="items.length >= max" @click="add()" data-test="menu-add">
                @svg('lucide-plus', 'h-4 w-4', ['aria-hidden' => 'true']){{ __('admin.pages.menu.add') }}
            </button>
            <p class="text-xs text-gray-500">{{ __('admin.pages.menu.hint') }}</p>
        </div>

        <x-primary-button>{{ __('admin.common.save') }}</x-primary-button>
    </form>

    @if ($customised)
        <form method="POST" action="{{ route('admin.pages.menu.reset') }}" class="mt-4" onsubmit="return confirm(@js(__('admin.pages.menu.reset_confirm')))">
            @csrf
            @method('DELETE')
            <button type="submit" class="text-sm text-gray-600 underline">{{ __('admin.pages.menu.reset') }}</button>
        </form>
    @endif
</x-layouts.admin>
