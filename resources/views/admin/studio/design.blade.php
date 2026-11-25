{{-- The designer: a picture for an idea ($idea), or a template's defaults with sample words ($idea null). Expects $defaults, $brand, $templates and $template. --}}
@php
    // An idea's picture, a template's defaults, or a blog cover (the cover studio, for $post when chosen).
    $mode ??= $idea ? 'idea' : 'template';
    $sizes ??= \App\Models\SocialPost::SIZES;
    $saveUrl ??= $idea ? route('admin.studio.images.store', $idea) : null;
    $templateOptions = app(\App\Services\Studio\Templates::class);
@endphp
<x-layouts.admin :title="match ($mode) { 'idea' => __('studio.design.title', ['label' => \Illuminate\Support\Str::limit($idea->label, 60)]), 'cover' => __('admin.cover_studio.templates_title'), default => __('studio.templates.names.'.$template) }">
    <a href="{{ match ($mode) { 'idea' => route('admin.studio.index'), 'cover' => route('admin.blog.cover-studio.index'), default => route('admin.studio.templates') } }}" class="inline-flex items-center gap-1 text-sm text-gray-600 hover:text-gray-900">@svg('lucide-arrow-left', 'h-4 w-4 rtl:rotate-180', ['aria-hidden' => 'true']){{ match ($mode) { 'idea' => __('studio.design.back'), 'cover' => __('admin.cover_studio.title'), default => __('studio.templates.title') } }}</a>
    <p class="mt-2 max-w-2xl text-sm text-gray-600">{{ match ($mode) { 'idea' => __('studio.design.intro'), 'cover' => $post ? __('admin.cover_studio.templates_for', ['title' => $post->title]) : __('admin.cover_studio.templates_intro'), default => __('studio.templates.intro') } }}</p>

    @if (session('status') && Lang::has('studio.status.'.session('status')))
        <p role="status" class="mt-4 rounded-md bg-green-50 px-3 py-2 text-sm text-green-800">{{ __('studio.status.'.session('status')) }}</p>
    @endif
    <p role="status" class="mt-4 hidden rounded-md bg-brand-50 px-3 py-2 text-sm text-brand-900" data-editing>{{ __('studio.design.editing') }}</p>

    {{-- The picture is drawn in the browser (Arabic joined and right to left, in the site's fonts) from these fields. --}}
    <div class="mt-6 grid gap-6 lg:grid-cols-[minmax(0,24rem)_minmax(0,1fr)]" data-studio-designer
         data-config="{{ json_encode([
            'id' => $idea?->id ?? $template,
            'defaults' => $defaults,
            'brand' => $brand,
            'sizes' => $sizes,
            'templates' => $templates,
            'template' => $template,
            'site' => __('studio.design.site'),
            'handle' => __('studio.design.handle'),
            'button' => ['ar' => __('studio.design.button', [], 'ar'), 'en' => __('studio.design.button', [], 'en')],
            'saveUrl' => $saveUrl,
            'templateUrl' => route('admin.studio.templates.update', '__template__'),
            'maxUpload' => \App\Http\Controllers\Admin\StudioController::uploadLimit(),
            'messages' => collect(['saving', 'saved', 'save_failed', 'too_large', 'session_expired', 'offline', 'unexportable', 'saving_default', 'saved_default', 'default_failed'])
                ->mapWithKeys(fn (string $key) => [$key => __($key === 'saved_default' ? 'studio.templates.saved_default' : 'studio.design.save_status.'.$key)])->all(),
         ], JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES) }}">
        <div class="space-y-4 rounded-xl border border-gray-200 bg-white p-4 text-sm">
            <div class="grid grid-cols-2 gap-3">
                <div class="col-span-2">
                    <label for="design-template" class="text-xs font-medium text-gray-600">{{ __('studio.templates.template') }}</label>
                    {{-- In the order set in Studio → Templates; the default template is marked. --}}
                    <select id="design-template" data-field="template" @disabled($mode === 'template') class="mt-1 block w-full rounded-md border-gray-300 text-sm" data-test="design-template">
                        @php($defaultTemplate = $templateOptions->options()['default'])
                        @foreach ($templateOptions->ordered() as $name)
                            <option value="{{ $name }}" @selected($template === $name)>{{ __('studio.templates.names.'.$name) }}@if ($name === $defaultTemplate) · {{ __('studio.templates.is_default') }}@endif</option>
                        @endforeach
                    </select>
                </div>
                <div>
                    <label for="design-locale" class="text-xs font-medium text-gray-600">{{ __('studio.design.language') }}</label>
                    <select id="design-locale" data-field="locale" class="mt-1 block w-full rounded-md border-gray-300 text-sm">
                        <option value="ar">العربية</option>
                        <option value="en">English</option>
                    </select>
                </div>
                <div>
                    <label for="design-size" class="text-xs font-medium text-gray-600">{{ __('studio.design.size') }}</label>
                    <select id="design-size" data-field="size" class="mt-1 block w-full rounded-md border-gray-300 text-sm">
                        @foreach (array_keys($sizes) as $size)
                            <option value="{{ $size }}">{{ __('studio.design.sizes.'.$size) }}</option>
                        @endforeach
                    </select>
                </div>
            </div>
            {{-- A carousel: pick the slide to design; each is saved on its own. --}}
            <div data-slides-field class="hidden">
                <label for="design-slide" class="text-xs font-medium text-gray-600">{{ __('studio.design.slide') }}</label>
                <select id="design-slide" data-field="slide" class="mt-1 block w-full rounded-md border-gray-300 text-sm" data-test="design-slide">
                    @foreach (['overview', 'requirements', 'apply'] as $index => $slide)
                        <option value="{{ $index }}">{{ $index + 1 }} · {{ __('studio.design.slides.'.$slide) }}</option>
                    @endforeach
                </select>
            </div>
            <div>
                <label for="design-badge" class="text-xs font-medium text-gray-600">{{ __('studio.design.badge') }}</label>
                <input id="design-badge" data-field="badge" maxlength="60" class="mt-1 block w-full rounded-md border-gray-300 text-sm" dir="auto">
            </div>
            <div>
                <label for="design-headline" class="text-xs font-medium text-gray-600">{{ __('studio.design.headline') }}</label>
                <textarea id="design-headline" data-field="headline" rows="3" maxlength="200" class="mt-1 block w-full rounded-md border-gray-300 text-sm" dir="auto" aria-describedby="design-headline-hint"></textarea>
                <p id="design-headline-hint" class="mt-1 text-xs text-gray-500">{{ __('studio.design.headline_hint') }}</p>
            </div>
            <div>
                <label for="design-number" class="text-xs font-medium text-gray-600">{{ __('studio.design.number') }}</label>
                <input id="design-number" data-field="number" maxlength="24" class="mt-1 block w-full rounded-md border-gray-300 text-sm" dir="auto" aria-describedby="design-number-hint" data-test="design-number">
                <p id="design-number-hint" class="mt-1 text-xs text-gray-500">{{ __('studio.design.number_hint') }}</p>
            </div>
            <div>
                <label for="design-lines" class="text-xs font-medium text-gray-600">{{ __('studio.design.lines') }}</label>
                <textarea id="design-lines" data-field="lines" rows="5" maxlength="600" class="mt-1 block w-full rounded-md border-gray-300 text-sm" dir="auto"></textarea>
            </div>
            <div>
                <label for="design-tagline" class="text-xs font-medium text-gray-600">{{ __('studio.templates.fields.tagline.label') }}</label>
                <input id="design-tagline" data-field="tagline" maxlength="80" class="mt-1 block w-full rounded-md border-gray-300 text-sm" dir="auto">
            </div>
            <label class="flex items-center gap-2"><input type="checkbox" data-field="photo" checked class="rounded border-gray-300"> {{ __('studio.design.use_photo') }}</label>
            {{-- The staff's own photo for this picture (kept in the browser), and where the photo sits in its place. --}}
            <div class="space-y-3 rounded-lg border border-gray-200 p-3" data-test="design-photo">
                <div>
                    <label for="design-own-photo" class="text-xs font-medium text-gray-600">{{ __('studio.design.own_photo') }}</label>
                    <input id="design-own-photo" type="file" accept="image/png,image/jpeg,image/webp" data-field="own_photo" class="mt-1 block w-full text-xs" aria-describedby="design-own-photo-hint">
                    <p id="design-own-photo-hint" class="mt-1 text-xs text-gray-500">{{ __('studio.design.own_photo_hint') }}</p>
                    <p class="mt-1 hidden rounded bg-amber-50 px-2 py-1 text-xs text-amber-900" data-photo-again>{{ __('studio.design.choose_photo_again') }}</p>
                    <button type="button" data-action="original-photo" class="mt-1 hidden text-xs text-gray-600 underline">{{ __('studio.design.original_photo') }}</button>
                </div>
                <div>
                    <label for="design-zoom" class="text-xs text-gray-600">{{ __('studio.design.photo_zoom') }}</label>
                    <input id="design-zoom" type="range" min="100" max="250" step="5" value="100" data-field="photo_zoom" class="mt-1 block w-full">
                </div>
                <div class="grid grid-cols-2 gap-3">
                    <div>
                        <label for="design-photo-x" class="text-xs text-gray-600">{{ __('studio.design.photo_x') }}</label>
                        <input id="design-photo-x" type="range" min="0" max="100" step="5" value="50" data-field="photo_x" class="mt-1 block w-full">
                    </div>
                    <div>
                        <label for="design-photo-y" class="text-xs text-gray-600">{{ __('studio.design.photo_y') }}</label>
                        <input id="design-photo-y" type="range" min="0" max="100" step="5" value="50" data-field="photo_y" class="mt-1 block w-full">
                    </div>
                </div>
            </div>

            {{-- The template's settings: start from the template, change them for this picture, or save them as its default. --}}
            <fieldset class="rounded-lg border border-gray-200 p-3" data-test="design-settings">
                <legend class="px-1 text-xs font-semibold text-gray-700">{{ __('studio.templates.settings') }}</legend>
                <div class="grid grid-cols-2 gap-3">
                    @foreach (\App\Services\Studio\Templates::SCHEMA as $key => $allowed)
                        @if ($allowed === 'bool')
                            <label class="col-span-2 flex items-center gap-2 text-xs"><input type="checkbox" data-setting="{{ $key }}" class="rounded border-gray-300"> {{ __('studio.templates.fields.'.$key.'.label') }}</label>
                        @elseif (is_int($allowed[0]))
                            <div class="col-span-2">
                                <label for="setting-{{ $key }}" class="text-xs text-gray-600">{{ __('studio.templates.fields.'.$key.'.label') }}</label>
                                <input id="setting-{{ $key }}" type="range" min="{{ $allowed[0] }}" max="{{ $allowed[1] }}" step="5" data-setting="{{ $key }}" class="mt-1 block w-full">
                            </div>
                        @else
                            <div>
                                <label for="setting-{{ $key }}" class="text-xs text-gray-600">{{ __('studio.templates.fields.'.$key.'.label') }}</label>
                                <select id="setting-{{ $key }}" data-setting="{{ $key }}" class="mt-1 block w-full rounded-md border-gray-300 py-1 text-xs">
                                    @foreach ($allowed as $option)
                                        <option value="{{ $option }}">{{ __('studio.templates.fields.'.$key.'.options.'.$option) }}</option>
                                    @endforeach
                                </select>
                            </div>
                        @endif
                    @endforeach
                </div>
            </fieldset>

            <div class="flex flex-wrap gap-2 pt-2">
                <button type="button" data-action="download" class="inline-flex items-center gap-2 rounded-md bg-gray-100 px-3 py-2 font-medium hover:bg-gray-200">@svg('lucide-download', 'h-4 w-4', ['aria-hidden' => 'true']){{ __('studio.design.download') }}</button>
                @if ($saveUrl)
                    <button type="button" data-action="save" class="inline-flex items-center gap-2 rounded-md bg-brand-600 px-3 py-2 font-medium text-on-primary hover:bg-brand-700 disabled:cursor-wait disabled:opacity-70" data-test="design-save">
                        <span data-idle>@svg('lucide-save', 'h-4 w-4', ['aria-hidden' => 'true'])</span><span data-busy class="hidden">@svg('lucide-loader-circle', 'h-4 w-4 animate-spin', ['aria-hidden' => 'true'])</span>{{ $mode === 'cover' ? __('admin.cover_studio.use_design') : __('studio.design.save') }}
                    </button>
                @endif
                @if ($mode !== 'cover')
                <button type="button" data-action="save-default" @class(['inline-flex items-center gap-2 rounded-md px-3 py-2 font-medium disabled:cursor-wait disabled:opacity-70', 'bg-brand-600 text-on-primary hover:bg-brand-700' => ! $idea, 'bg-white text-brand-800 ring-1 ring-brand-200 hover:bg-brand-50' => $idea]) data-test="design-save-default">
                    <span data-idle>@svg('lucide-layout-template', 'h-4 w-4', ['aria-hidden' => 'true'])</span><span data-busy class="hidden">@svg('lucide-loader-circle', 'h-4 w-4 animate-spin', ['aria-hidden' => 'true'])</span>{{ __('studio.templates.save_default') }}
                </button>
                @endif
            </div>
            {{-- Saving, beside the buttons: how far the upload is, then saved or why not. --}}
            <div class="hidden space-y-1.5" data-save-status data-test="design-save-status">
                <div class="h-1.5 overflow-hidden rounded-full bg-brand-100" role="progressbar" aria-valuemin="0" aria-valuemax="100" aria-label="{{ __('studio.design.save_status.saving') }}" data-save-progress>
                    <div class="h-full w-0 rounded-full bg-brand-600 transition-[width] duration-200" data-save-bar></div>
                </div>
                <p role="status" aria-live="polite" class="text-xs" data-save-message></p>
            </div>
        </div>
        {{-- Stays in view while the settings beside it scroll. --}}
        <div class="min-w-0 self-start rounded-xl border border-gray-200 bg-gray-50 p-4 lg:sticky lg:top-20">
            <canvas data-canvas class="mx-auto block h-auto max-h-[calc(100vh-8rem)] w-auto max-w-full rounded-lg shadow" aria-label="{{ __('studio.design.headline') }}"></canvas>
        </div>
    </div>

    @if ($idea?->images)
        <section class="mt-6 rounded-xl border border-gray-200 bg-white p-4" data-test="design-saved">
            <h2 class="text-sm font-semibold">{{ __('studio.design.saved_images') }}</h2>
            <ul class="mt-3 flex flex-wrap gap-4">
                @foreach ($idea->images as $index => $image)
                    <li class="w-40 text-xs">
                        <a href="{{ route('admin.studio.images.show', [$idea, $index]) }}" class="block" data-no-loader>
                            <img src="{{ route('admin.studio.images.show', [$idea, $index]) }}" alt="" class="w-full rounded-md border border-gray-200" loading="lazy">
                            <span class="mt-1 block text-gray-600">{{ $image['locale'] === 'ar' ? 'العربية' : 'English' }} · {{ __('studio.design.sizes.'.$image['size']) }}@if (($image['slide'] ?? 1) > 1) · {{ __('studio.design.slide') }} {{ $image['slide'] }}@endif</span>
                        </a>
                        {{-- Back into the designer with the settings it was saved with (pictures saved before designs were kept have none). --}}
                        @if ($image['design'] ?? null)
                            <button type="button" class="mt-1 inline-flex items-center gap-1 font-medium text-brand-700 hover:underline" data-edit-design="{{ json_encode(['locale' => $image['locale'], 'size' => $image['size'], 'slide' => $image['slide'] ?? 1] + $image['design'], JSON_UNESCAPED_UNICODE) }}" data-test="design-edit">@svg('lucide-pencil', 'h-3.5 w-3.5', ['aria-hidden' => 'true']){{ __('studio.design.edit_image') }}</button>
                        @endif
                    </li>
                @endforeach
            </ul>
        </section>
    @endif

    @vite('resources/js/studio-designer.ts')
</x-layouts.admin>
