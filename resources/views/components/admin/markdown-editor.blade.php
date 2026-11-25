{{-- A Markdown field with a formatting toolbar and a preview rendered by the server (resources/js/markdown-editor.ts). --}}
@props(['name', 'value' => '', 'rows' => 24, 'required' => false, 'label' => null, 'hint' => null])
@php
    $tools = [
        ['h2', 'heading-2'], ['h3', 'heading-3'], ['bold', 'bold'], ['italic', 'italic'], ['link', 'link'],
        ['ul', 'list'], ['ol', 'list-ordered'], ['quote', 'quote'], ['table', 'table'],
    ];
@endphp
<div x-data="markdownEditor(@js(route('admin.blog.preview')))" data-test="markdown-editor">
    <div class="flex flex-wrap items-end justify-between gap-2">
        @if ($label)
            <x-input-label :for="$name" :value="$label" />
        @endif
        <div class="flex gap-1 text-sm" role="tablist">
            <button type="button" role="tab" :aria-selected="(tab === 'write').toString()" @click="tab = 'write'"
                    :class="tab === 'write' ? 'bg-primary text-on-primary' : 'text-gray-600 hover:bg-gray-100'" class="rounded-md px-3 py-1 font-medium">{{ __('admin.blog.editor.write') }}</button>
            <button type="button" role="tab" :aria-selected="(tab === 'preview').toString()" @click="showPreview()"
                    :class="tab === 'preview' ? 'bg-primary text-on-primary' : 'text-gray-600 hover:bg-gray-100'" class="rounded-md px-3 py-1 font-medium" data-test="editor-preview">{{ __('admin.blog.editor.preview') }}</button>
        </div>
    </div>

    <div x-show="tab === 'write'" class="mt-1 overflow-hidden rounded-md border border-gray-300 shadow-sm focus-within:border-brand-500 focus-within:ring-1 focus-within:ring-brand-500">
        <div role="toolbar" aria-label="{{ __('admin.blog.editor.toolbar') }}" class="flex flex-wrap gap-0.5 border-b border-gray-200 bg-gray-50 p-1">
            @foreach ($tools as [$action, $icon])
                <button type="button" @click="apply(@js($action))" title="{{ __("admin.blog.editor.tools.{$action}") }}" aria-label="{{ __("admin.blog.editor.tools.{$action}") }}"
                        class="rounded p-1.5 text-gray-600 hover:bg-white hover:text-gray-900">
                    @svg('lucide-'.$icon, 'h-4 w-4 rtl:-scale-x-100', ['aria-hidden' => 'true'])
                </button>
            @endforeach
        </div>
        <textarea id="{{ $name }}" name="{{ $name }}" x-ref="area" rows="{{ $rows }}" dir="auto" @if ($required) required @endif @keydown="keys($event)"
                  class="block w-full border-0 font-mono text-sm focus:ring-0">{{ $value }}</textarea>
    </div>

    <div x-show="tab === 'preview'" x-cloak class="mt-1 min-h-[16rem] rounded-md border border-gray-200 bg-white p-4">
        <p x-show="loading" class="text-sm text-gray-500">{{ __('admin.blog.editor.loading') }}</p>
        <p x-show="failed" class="text-sm text-red-700">{{ __('admin.blog.editor.failed') }}</p>
        {{-- Rendered by the server from Markdown, with any HTML escaped. --}}
        <div x-show="! loading && ! failed" x-html="preview" dir="auto" class="prose prose-gray max-w-none prose-a:text-brand-700"></div>
    </div>

    @if ($hint)
        <p class="mt-1 text-xs text-gray-500">{{ $hint }}</p>
    @endif
    <x-input-error :messages="$errors->get($name)" class="mt-1" />
</div>
