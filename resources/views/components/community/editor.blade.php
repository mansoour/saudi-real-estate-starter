{{--
    The community post editor: Markdown with a formatting toolbar, a preview rendered by the server exactly as the post
    will show (raw HTML is never allowed), a character count, Ctrl/⌘+Enter to send, and the unsent text kept in this
    browser until the form is sent ($draftKey). See resources/js/markdown-editor.ts.
--}}
@props(['name' => 'body', 'id' => 'body', 'value' => '', 'rows' => 8, 'minlength' => 2, 'maxlength' => 20000, 'label' => null, 'draftKey' => null])
@php
    $tools = [['bold', 'bold'], ['italic', 'italic'], ['strike', 'strikethrough'], ['link', 'link'], ['ul', 'list'], ['ol', 'list-ordered'], ['quote', 'quote'], ['code', 'code']];
@endphp
<div x-data="markdownEditor(@js(route('community.preview')), { draftKey: @js($draftKey), submitOnEnter: true })" data-test="community-editor">
    <div class="flex flex-wrap items-end justify-between gap-2">
        @if ($label)
            <x-input-label :for="$id" :value="$label" />
        @endif
        <div class="ms-auto flex gap-1 rounded-xl bg-gray-100 p-1 text-sm" role="tablist">
            <button type="button" role="tab" :aria-selected="(tab === 'write').toString()" @click="tab = 'write'"
                    :class="tab === 'write' ? 'bg-white text-brand-800 shadow-sm' : 'text-gray-600 hover:text-gray-900'" class="inline-flex items-center gap-1.5 rounded-lg px-3 py-1 font-medium">@svg('lucide-pencil', 'h-3.5 w-3.5', ['aria-hidden' => 'true']){{ __('community.editor.write') }}</button>
            <button type="button" role="tab" :aria-selected="(tab === 'preview').toString()" @click="showPreview()"
                    :class="tab === 'preview' ? 'bg-white text-brand-800 shadow-sm' : 'text-gray-600 hover:text-gray-900'" class="inline-flex items-center gap-1.5 rounded-lg px-3 py-1 font-medium" data-test="editor-preview">@svg('lucide-eye', 'h-3.5 w-3.5', ['aria-hidden' => 'true']){{ __('community.editor.preview') }}</button>
        </div>
    </div>

    <div x-show="tab === 'write'" class="mt-2 overflow-hidden rounded-2xl border border-gray-300 bg-white shadow-sm focus-within:border-brand-500 focus-within:ring-1 focus-within:ring-brand-500">
        <div role="toolbar" aria-label="{{ __('community.editor.toolbar') }}" class="flex flex-wrap items-center gap-0.5 border-b border-gray-100 bg-gray-50/80 px-1.5 py-1">
            @foreach ($tools as [$action, $icon])
                <button type="button" @click="apply(@js($action))" title="{{ __("community.editor.tools.{$action}") }}" aria-label="{{ __("community.editor.tools.{$action}") }}"
                        class="rounded-lg p-1.5 text-gray-600 transition hover:bg-white hover:text-brand-800 hover:shadow-sm">
                    @svg('lucide-'.$icon, 'h-4 w-4 rtl:-scale-x-100', ['aria-hidden' => 'true'])
                </button>
                @if (in_array($action, ['strike', 'link'], true))<span class="mx-1 h-5 w-px bg-gray-200" aria-hidden="true"></span>@endif
            @endforeach
        </div>
        <textarea id="{{ $id }}" name="{{ $name }}" x-ref="area" rows="{{ $rows }}" dir="auto" required minlength="{{ $minlength }}" maxlength="{{ $maxlength }}" @keydown="keys($event)"
                  class="block w-full resize-y border-0 px-4 py-3 text-[15px] leading-relaxed focus:ring-0" placeholder="{{ __('community.editor.placeholder') }}">{{ $value }}</textarea>
        <div class="flex flex-wrap items-center justify-between gap-2 border-t border-gray-100 px-3 py-1.5 text-xs text-gray-500">
            <span class="inline-flex items-center gap-1.5">@svg('lucide-at-sign', 'h-3.5 w-3.5', ['aria-hidden' => 'true']){{ __('community.editor.mention_hint') }}</span>
            <span class="inline-flex items-center gap-3">
                <span x-show="restored" x-cloak class="inline-flex items-center gap-1 text-brand-700">@svg('lucide-history', 'h-3.5 w-3.5', ['aria-hidden' => 'true']){{ __('community.editor.restored') }}</span>
                <span class="hidden sm:inline">{{ __('community.editor.send_hint') }}</span>
                <span class="tabular-nums" :class="length > {{ $maxlength }} * 0.9 ? 'font-semibold text-amber-700' : ''" x-text="length.toLocaleString() + ' / ' + ({{ $maxlength }}).toLocaleString()"></span>
            </span>
        </div>
    </div>

    <div x-show="tab === 'preview'" x-cloak class="mt-2 min-h-[10rem] rounded-2xl border border-gray-200 bg-white px-5 py-4">
        <p x-show="loading" class="text-sm text-gray-500">{{ __('community.editor.loading') }}</p>
        <p x-show="failed" class="text-sm text-red-700">{{ __('community.editor.failed') }}</p>
        {{-- Rendered by the server from Markdown, exactly as the post will show, with any HTML escaped. --}}
        <div x-show="! loading && ! failed" x-html="preview" dir="auto" class="prose prose-sm max-w-none break-words dark:prose-invert prose-a:text-brand-700 [&_.mention]:font-medium [&_.mention]:no-underline"></div>
    </div>
    <x-input-error :messages="$errors->get($name)" class="mt-1" />
</div>
