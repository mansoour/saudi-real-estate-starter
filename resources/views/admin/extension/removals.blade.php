<x-layouts.admin :title="__('admin.extension_removals.title')">
    <x-admin.section-tabs section="extension" />
    @php($number = fn (int $value) => \Illuminate\Support\Number::format($value, locale: app()->getLocale()))
    @php($canEdit = auth()->user()->can(\App\Enums\Permission::SettingsManage->value))
    <p class="max-w-3xl text-sm text-gray-600">{{ __('admin.extension_removals.intro') }}</p>

    @if (session('status'))
        <p role="status" class="mt-4 rounded-md bg-green-50 px-3 py-2 text-sm text-green-800">{{ __('admin.extension_removals.done.'.str_replace('reason-', '', session('status'))) }}</p>
    @endif
    @if ($errors->any())
        <p role="alert" class="mt-4 rounded-md bg-red-50 px-3 py-2 text-sm text-red-800">{{ $errors->first() }}</p>
    @endif

    {{-- Each reason with its counts; staff who manage settings edit, remove or add them here. --}}
    <section class="mt-6 overflow-x-auto rounded-lg border border-gray-200 bg-white" data-test="removal-reasons"
                   @if ($canEdit)
                   x-data="{
                       dragging: null, status: '',
                       start(event) { this.dragging = event.currentTarget; event.dataTransfer.effectAllowed = 'move'; event.dataTransfer.setData('text/plain', event.currentTarget.dataset.id); },
                       over(event) {
                           const row = event.currentTarget;
                           if (! this.dragging || row === this.dragging || row.dataset.removed) { return; }
                           event.preventDefault();
                           const box = row.getBoundingClientRect();
                           row.parentNode.insertBefore(this.dragging, event.clientY > box.top + box.height / 2 ? row.nextSibling : row);
                       },
                       end() { if (this.dragging) { this.dragging = null; this.save(); } },
                       move(row, step) {
                           const other = step < 0 ? row.previousElementSibling : row.nextElementSibling;
                           if (! other || other.dataset.removed) { return; }
                           step < 0 ? row.parentNode.insertBefore(row, other) : row.parentNode.insertBefore(other, row);
                           this.save();
                       },
                       async save() {
                           const ids = [...this.$el.querySelectorAll('tr[data-id]:not([data-removed])')].map((row) => Number(row.dataset.id));
                           const response = await fetch(@js(route('admin.extension.removals.reasons.order')), {
                               method: 'POST',
                               headers: { 'Content-Type': 'application/json', Accept: 'application/json', 'X-CSRF-TOKEN': document.querySelector('meta[name=csrf-token]').content },
                               body: JSON.stringify({ ids }),
                           }).catch(() => null);
                           this.status = response?.ok ? @js(__('admin.extension_removals.order_saved')) : @js(__('admin.extension_removals.order_failed'));
                       },
                   }"
                   @endif
    >
        <table class="min-w-full divide-y divide-gray-200 text-sm">
            <thead class="bg-gray-50 text-xs uppercase text-gray-500">
                <tr>
                    <th scope="col" class="px-3 py-2 text-start">{{ __('admin.extension_removals.reason') }}</th>
                    <th scope="col" class="px-3 py-2 text-end">{{ __('admin.extension_removals.last_30_days', ['count' => $number($total['month'])]) }}</th>
                    <th scope="col" class="px-3 py-2 text-end">{{ __('admin.extension_removals.all_time', ['count' => $number($total['all'])]) }}</th>
                    @if ($canEdit)<th scope="col" class="px-3 py-2"><span class="sr-only">{{ __('admin.extension_removals.edit') }}</span></th>@endif
                </tr>
            </thead>
            <tbody class="divide-y divide-gray-100">
                @foreach ($reasons as $reason)
                    <tr data-test="removal-reason-{{ $reason->key }}" data-id="{{ $reason->id }}" @if ($reason->trashed()) data-removed="1" @endif
                        @class(['bg-gray-50 text-gray-500' => $reason->trashed()])
                        @if ($canEdit && ! $reason->trashed()) draggable="true" @dragstart="start($event)" @dragover="over($event)" @dragend="end()" @endif>
                        <td class="px-3 py-2 align-top">
                            @if ($canEdit && ! $reason->trashed())
                                {{-- Drag the grip; the arrows do the same from the keyboard. --}}
                                <span class="me-2 inline-flex items-center gap-0.5 align-middle text-gray-400">
                                    <span class="cursor-grab" title="{{ __('admin.extension_removals.drag') }}" aria-hidden="true">@svg('lucide-grip-vertical', 'h-4 w-4')</span>
                                    <button type="button" class="rounded p-0.5 hover:bg-gray-100 hover:text-gray-700" @click="move($el.closest('tr'), -1)" aria-label="{{ __('admin.extension_removals.move_up') }}">@svg('lucide-chevron-up', 'h-3.5 w-3.5', ['aria-hidden' => 'true'])</button>
                                    <button type="button" class="rounded p-0.5 hover:bg-gray-100 hover:text-gray-700" @click="move($el.closest('tr'), 1)" aria-label="{{ __('admin.extension_removals.move_down') }}">@svg('lucide-chevron-down', 'h-3.5 w-3.5', ['aria-hidden' => 'true'])</button>
                                </span>
                            @endif
                            {{ $reason->localized('label') }}
                            @if ($reason->trashed())<span class="ms-2 rounded-full bg-gray-200 px-2 py-0.5 text-xs">{{ __('admin.extension_removals.removed') }}</span>@endif
                        </td>
                        <td class="px-3 py-2 text-end align-top tabular-nums">{{ $number($month[$reason->key] ?? 0) }}</td>
                        <td class="px-3 py-2 text-end align-top tabular-nums">{{ $number($all[$reason->key] ?? 0) }}</td>
                        @if ($canEdit)
                            <td class="px-3 py-2 text-end align-top">
                                @if ($reason->trashed())
                                    <form method="POST" action="{{ route('admin.extension.removals.reasons.restore', $reason->id) }}">
                                        @csrf
                                        <button type="submit" class="text-xs text-brand-700 underline">{{ __('admin.extension_removals.restore') }}</button>
                                    </form>
                                @else
                                    <details class="text-start" data-test="edit-reason-{{ $reason->key }}">
                                        <summary class="cursor-pointer text-xs text-brand-700 underline">{{ __('admin.extension_removals.edit') }}</summary>
                                        <form method="POST" action="{{ route('admin.extension.removals.reasons.update', $reason) }}" class="mt-2 w-72 space-y-2">
                                            @csrf
                                            @method('PUT')
                                            @foreach (app(\App\Localization\LocaleRegistry::class)->active() as $code => $locale)
                                                <label class="block text-xs text-gray-600">{{ __('admin.extension_removals.label') }} · {{ $locale['native_name'] }}
                                                    <input id="reason-{{ $reason->id }}-{{ $code }}" name="label[{{ $code }}]" value="{{ $reason->label[$code] ?? '' }}" dir="{{ $locale['direction'] }}" lang="{{ $code }}" maxlength="160" @required($code === app(\App\Localization\LocalizedUrls::class)->defaultLocale()) class="mt-1 block w-full rounded-md border-gray-300 text-sm">
                                                </label>
                                            @endforeach
                                            <div class="flex items-center gap-3">
                                                <x-primary-button>{{ __('admin.extension_removals.save') }}</x-primary-button>
                                            </div>
                                        </form>
                                        <form method="POST" action="{{ route('admin.extension.removals.reasons.destroy', $reason) }}" class="mt-2" onsubmit="return confirm(@js(__('admin.extension_removals.remove_confirm')))">
                                            @csrf
                                            @method('DELETE')
                                            <button type="submit" class="text-xs text-red-700 underline">{{ __('admin.extension_removals.remove') }}</button>
                                        </form>
                                    </details>
                                @endif
                            </td>
                        @endif
                    </tr>
                @endforeach
            </tbody>
        </table>
        @if ($canEdit)
            <p class="border-t border-gray-100 px-3 py-2 text-xs text-brand-700" x-show="status" x-text="status" role="status" aria-live="polite"></p>
        @endif
    </section>
    @if ($canEdit)
        <p class="mt-2 text-xs text-gray-500" data-test="order-hint">{{ __('admin.extension_removals.order_hint') }}</p>
    @endif

    @if ($canEdit)
        <details class="mt-4 rounded-lg border border-gray-200 bg-white p-4" data-test="add-reason" @if ($errors->any() && ! old('_method')) open @endif>
            <summary class="cursor-pointer text-sm font-semibold text-brand-700">{{ __('admin.extension_removals.add') }}</summary>
            <form method="POST" action="{{ route('admin.extension.removals.reasons.store') }}" class="mt-3 max-w-md space-y-3">
                @csrf
                <x-admin.localized-field name="label" :label="__('admin.extension_removals.label')" required />
                <x-primary-button>{{ __('admin.extension_removals.add') }}</x-primary-button>
            </form>
        </details>
    @endif

    <h2 class="mt-8 font-semibold text-gray-900">{{ __('admin.extension_removals.answers') }}</h2>
    @if ($answers->isEmpty())
        <p class="mt-3 text-sm text-gray-500">{{ __('admin.extension_removals.empty') }}</p>
    @else
        <ul class="mt-3 space-y-3">
            @foreach ($answers as $answer)
                <li class="rounded-lg border border-gray-200 bg-white p-4 text-sm" data-test="removal-answer">
                    <p class="flex flex-wrap items-center gap-2 text-xs text-gray-500">
                        <span>{{ $answer->created_at->timezone(config('saas.business_timezone'))->translatedFormat('j M Y, H:i') }}</span>
                        @if ($answer->version)<span dir="ltr">v{{ $answer->version }}</span>@endif
                        @if ($answer->user)
                            <a href="{{ route('admin.members.show', $answer->user) }}" class="text-brand-700 underline">{{ $answer->user->name }}</a>
                        @endif
                    </p>
                    <p class="mt-2 flex flex-wrap gap-1.5">
                        @foreach ($answer->reasons as $key)
                            <span class="rounded-full bg-gray-100 px-2 py-0.5 text-xs text-gray-700">{{ $names[$key] ?? $key }}</span>
                        @endforeach
                    </p>
                    @if ($answer->comment)
                        <p class="mt-2 whitespace-pre-line break-words text-gray-700" dir="auto">{{ $answer->comment }}</p>
                    @endif
                </li>
            @endforeach
        </ul>
        <div class="mt-4">{{ $answers->links() }}</div>
    @endif
</x-layouts.admin>
