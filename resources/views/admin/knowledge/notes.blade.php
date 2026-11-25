<x-layouts.admin :title="__('knowledge.admin.nav.notes')">
    <x-admin.section-tabs section="knowledge" />
    @include('admin.knowledge._status')
    @php($zone = config('saas.business_timezone'))

    <p class="max-w-3xl text-sm text-gray-600">{{ __('knowledge.admin.notes.intro') }}</p>

    <div class="mt-6 space-y-4">
        @foreach ($notes as $note)
            <details class="rounded-lg border border-gray-200 bg-white" data-test="knowledge-note">
                <summary class="flex cursor-pointer flex-wrap items-center justify-between gap-2 px-4 py-3 text-sm">
                    <span class="min-w-0">
                        <span class="font-medium text-gray-900" dir="auto">{{ $note->title_ar }}</span>
                        <span class="mt-0.5 block line-clamp-1 text-xs text-gray-500" dir="auto">{{ $note->body_ar }}</span>
                    </span>
                    <span class="flex items-center gap-2 text-xs text-gray-500">
                        @if ($note->valid_until)
                            <span>{{ __('knowledge.admin.notes.until', ['date' => $note->valid_until->format('Y-m-d')]) }}</span>
                        @endif
                        @if ($note->editor)
                            <span>{{ __('knowledge.admin.notes.by', ['name' => $note->editor->name, 'date' => $note->updated_at->setTimezone($zone)->format('Y-m-d')]) }}</span>
                        @endif
                        <span @class(['rounded-full px-2 py-0.5 font-medium', 'bg-green-50 text-green-700' => $note->is_active, 'bg-gray-100 text-gray-600' => ! $note->is_active])>{{ __($note->is_active ? 'knowledge.admin.notes.on' : 'knowledge.admin.notes.off') }}</span>
                    </span>
                </summary>
                <div class="border-t border-gray-100 p-4">
                    @include('admin.knowledge._note-form', ['note' => $note])
                    <form method="POST" action="{{ route('admin.knowledge.notes.destroy', $note) }}" onsubmit="return confirm(@js(__('knowledge.admin.notes.remove_confirm')))" class="mt-3">
                        @csrf
                        @method('DELETE')
                        <button type="submit" class="text-sm text-red-700 underline">{{ __('knowledge.admin.notes.remove') }}</button>
                    </form>
                </div>
            </details>
        @endforeach

        <section class="rounded-lg border border-gray-200 bg-white p-4" aria-labelledby="new-note-title">
            <h2 id="new-note-title" class="font-semibold">{{ __('knowledge.admin.notes.new') }}</h2>
            <div class="mt-3">@include('admin.knowledge._note-form', ['note' => new \App\Models\KnowledgeNote(['is_active' => true])])</div>
        </section>
    </div>
</x-layouts.admin>
