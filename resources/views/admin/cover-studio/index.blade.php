<x-layouts.admin :title="__('admin.blog.title')">
    @include('admin.blog._tabs')
    @php
        [$width, $height] = \App\Services\Blog\CoverStudio::SIZES[$settings['size']] ?? \App\Services\Blog\CoverStudio::SIZES['blog'];
        $time = fn (string $iso) => \Illuminate\Support\Carbon::parse($iso)->timezone(config('saas.business_timezone'))->locale(app()->getLocale())->translatedFormat('j M، H:i');
        $left = fn (string $iso) => \Illuminate\Support\Carbon::parse($iso)->locale(app()->getLocale())->diffForHumans(syntax: \Carbon\CarbonInterface::DIFF_RELATIVE_TO_NOW);
    @endphp
    <p class="max-w-3xl text-sm text-gray-600">{{ __('admin.cover_studio.intro') }}</p>

    @if (session('status'))
        <p role="status" class="mt-4 rounded-md bg-green-50 px-3 py-2 text-sm text-green-800">
            {{ __('admin.cover_studio.statuses.'.session('status')) }}
            @if (session('used_post'))
                <a href="{{ route('admin.blog.edit', session('used_post')) }}" class="ms-1 font-medium underline" data-test="cover-used-post">{{ __('admin.cover_studio.open_post') }}</a>
            @endif
        </p>
    @endif
    <x-input-error :messages="$errors->all()" class="mt-4" />

    {{-- The Studio's templates for a cover: for a chosen post (saved as its cover) or to download. --}}
    <form method="GET" action="{{ route('admin.blog.cover-studio.design') }}" class="mt-6 flex flex-wrap items-end gap-4 rounded-xl border border-brand-200 bg-brand-50/40 p-5" data-test="cover-templates">
        <div class="min-w-0 flex-1 basis-72">
            <h2 class="flex items-center gap-2 font-semibold">@svg('lucide-layout-template', 'h-5 w-5 text-brand-600', ['aria-hidden' => 'true']){{ __('admin.cover_studio.templates') }}</h2>
            <p class="mt-1 text-sm text-gray-600">{{ __('admin.cover_studio.templates_hint') }}</p>
        </div>
        <div class="min-w-0 flex-1 basis-72">
            <x-input-label for="cover-template-post" :value="__('admin.cover_studio.templates_post')" />
            <x-admin.search-select name="post" id="cover-template-post" :options="$posts" :value="request('post')"
                :placeholder="__('admin.cover_studio.choose_post')" :search-label="__('admin.cover_studio.search_post')" :empty-label="__('admin.cover_studio.no_match')" />
        </div>
        <button type="submit" class="inline-flex items-center gap-2 rounded-md bg-brand-600 px-4 py-2 text-sm font-medium text-on-primary hover:bg-brand-700">@svg('lucide-palette', 'h-4 w-4', ['aria-hidden' => 'true']){{ __('admin.cover_studio.templates_open') }}</button>
    </form>

    <div class="mt-6 grid items-start gap-6 lg:grid-cols-2">
        {{-- Upload and design. --}}
        <form method="POST" action="{{ route('admin.blog.cover-studio.store') }}" enctype="multipart/form-data" class="rounded-xl border border-gray-200 bg-white p-5" data-test="cover-form"
              x-data="{ photo: null, logo: null, source: @js(old('logo_source', 'none')), show(event, key) { const file = event.target.files[0]; this[key] = file ? URL.createObjectURL(file) : null; } }">
            @csrf
            <h2 class="flex items-center gap-2 font-semibold">@svg('lucide-wand-sparkles', 'h-5 w-5 text-brand-600', ['aria-hidden' => 'true']){{ __('admin.cover_studio.design') }}</h2>

            <div class="mt-4">
                <x-input-label for="cover-photo" :value="__('admin.cover_studio.photo')" />
                <input id="cover-photo" type="file" name="photo" required accept="image/png,image/jpeg,image/webp" @change="show($event, 'photo')" class="mt-1 block w-full text-sm">
                <p class="mt-1 text-xs text-gray-500">{{ __('admin.cover_studio.photo_hint') }}</p>
                <img x-show="photo" x-cloak :src="photo" alt="" class="mt-2 max-h-40 rounded-lg object-cover ring-1 ring-gray-200">
            </div>

            <fieldset class="mt-4">
                <legend class="text-sm font-medium text-gray-700">{{ __('admin.cover_studio.logo') }}</legend>
                <p class="mt-1 text-xs text-gray-500">{{ __('admin.cover_studio.logo_hint') }}</p>
                <div class="mt-2 flex flex-wrap gap-x-4 gap-y-1 text-sm">
                    @foreach (['none', 'upload'] as $source)
                        <label class="flex items-center gap-2"><input type="radio" name="logo_source" value="{{ $source }}" x-model="source" class="border-gray-300 text-brand-600" data-test="logo-source-{{ $source }}">{{ __('admin.cover_studio.logo_sources.'.$source) }}</label>
                    @endforeach
                </div>
                <div x-show="source === 'upload'" x-cloak class="mt-2">
                    <input id="cover-logo" type="file" name="logo" accept="image/png,image/jpeg,image/webp" @change="show($event, 'logo')" aria-label="{{ __('admin.cover_studio.logo_sources.upload') }}" class="block w-full text-sm">
                    <img x-show="logo" x-cloak :src="logo" alt="" class="mt-2 max-h-16 rounded-lg bg-white object-contain p-1 ring-1 ring-gray-200">
                </div>
            </fieldset>

            <fieldset class="mt-4">
                <legend class="text-sm font-medium text-gray-700">{{ __('admin.cover_studio.brand_logo') }}</legend>
                <div class="mt-2 flex gap-4 text-sm">
                    @foreach (['ar' => 'العربية', 'en' => 'English'] as $locale => $label)
                        <label class="flex items-center gap-2"><input type="radio" name="locale" value="{{ $locale }}" @checked(old('locale', config('saas.default_locale')) === $locale) class="border-gray-300 text-brand-600">{{ $label }}</label>
                    @endforeach
                </div>
            </fieldset>

            <p class="mt-4 flex flex-wrap items-center gap-2 text-xs text-gray-600">
                <span class="rounded-full bg-gray-100 px-2.5 py-1">{{ __('admin.cover_studio.sizes.'.$settings['size']) }} · <span dir="ltr">{{ $width }}×{{ $height }}</span></span>
                <span class="rounded-full bg-gray-100 px-2.5 py-1 uppercase" dir="ltr">{{ $settings['format'] }}</span>
                <span class="rounded-full bg-gray-100 px-2.5 py-1">{{ trans_choice('admin.cover_studio.kept_for', $settings['keep_hours'], ['count' => $settings['keep_hours']]) }}</span>
            </p>

            <button type="submit" class="mt-5 inline-flex items-center gap-2 rounded-lg bg-brand-600 px-5 py-2.5 text-sm font-semibold text-on-primary hover:bg-brand-700" data-test="cover-create">
                @svg('lucide-wand-sparkles', 'h-4 w-4', ['aria-hidden' => 'true']){{ __('admin.cover_studio.create') }}
            </button>
        </form>

        {{-- The cover just designed. --}}
        <section class="rounded-xl border border-gray-200 bg-white p-5" aria-labelledby="cover-result-title" data-test="cover-result">
            <h2 id="cover-result-title" class="flex items-center gap-2 font-semibold">@svg('lucide-image', 'h-5 w-5 text-brand-600', ['aria-hidden' => 'true']){{ __('admin.cover_studio.result') }}</h2>
            @if ($latest)
                <img src="{{ route('admin.blog.cover-studio.file', [$latest['token'], 'cover']) }}" alt="{{ __('admin.cover_studio.result') }}" class="mt-4 w-full rounded-lg ring-1 ring-gray-200" data-test="cover-preview">
                <div class="mt-4 flex flex-wrap items-center gap-2">
                    <a href="{{ route('admin.blog.cover-studio.file', [$latest['token'], 'cover', 'download' => 1]) }}" class="inline-flex items-center gap-2 rounded-lg bg-brand-600 px-4 py-2 text-sm font-semibold text-on-primary hover:bg-brand-700" data-test="cover-download">
                        @svg('lucide-download', 'h-4 w-4', ['aria-hidden' => 'true']){{ __('admin.cover_studio.download') }}
                    </a>
                    <span class="inline-flex items-center gap-1 text-xs text-gray-500">@svg('lucide-clock', 'h-3.5 w-3.5', ['aria-hidden' => 'true']){{ __('admin.cover_studio.deleted', ['when' => $left($latest['expires_at'])]) }}</span>
                </div>

                {{-- Copy it into the blog as a post's cover. --}}
                <form method="POST" action="{{ route('admin.blog.cover-studio.use', $latest['token']) }}" class="mt-5 border-t border-gray-100 pt-4" data-test="cover-use">
                    @csrf
                    <x-input-label for="cover-post" :value="__('admin.cover_studio.use_for_post')" />
                    <p class="mt-1 text-xs text-gray-500">{{ __('admin.cover_studio.use_hint') }}</p>
                    <div class="mt-1 flex flex-wrap items-start gap-2 sm:flex-nowrap">
                        <div class="min-w-0 flex-1">
                            <x-admin.search-select name="post_id" id="cover-post" :options="$posts" :value="old('post_id')"
                                :placeholder="__('admin.cover_studio.choose_post')" :search-label="__('admin.cover_studio.search_post')" :empty-label="__('admin.cover_studio.no_match')" />
                        </div>
                        <button type="submit" class="mt-1 inline-flex shrink-0 items-center gap-2 rounded-lg border border-brand-600 px-4 py-2 text-sm font-semibold text-brand-700 hover:bg-brand-50" data-test="cover-use-button">
                            @svg('lucide-image-up', 'h-4 w-4', ['aria-hidden' => 'true']){{ __('admin.cover_studio.use') }}
                        </button>
                    </div>
                </form>
            @else
                <p class="mt-4 rounded-lg border border-dashed border-gray-300 p-8 text-center text-sm text-gray-500">{{ __('admin.cover_studio.empty') }}</p>
            @endif
        </section>
    </div>

    {{-- The format every new cover uses. --}}
    <form method="POST" action="{{ route('admin.blog.cover-studio.settings') }}" class="mt-6 rounded-xl border border-gray-200 bg-white p-5" data-test="cover-settings">
        @csrf
        @method('PUT')
        <h2 class="flex items-center gap-2 font-semibold">@svg('lucide-settings-2', 'h-5 w-5 text-brand-600', ['aria-hidden' => 'true']){{ __('admin.cover_studio.format') }}</h2>
        <p class="mt-1 text-sm text-gray-600">{{ __('admin.cover_studio.format_hint') }}</p>
        <div class="mt-4 grid gap-4 sm:grid-cols-3">
            <div>
                <x-input-label for="cover-size" :value="__('admin.cover_studio.size')" />
                <select id="cover-size" name="size" class="mt-1 block w-full rounded-md border-gray-300 text-sm">
                    @foreach (\App\Services\Blog\CoverStudio::SIZES as $size => [$w, $h])
                        <option value="{{ $size }}" @selected($settings['size'] === $size)>{{ __('admin.cover_studio.sizes.'.$size) }} ({{ $w }}×{{ $h }})</option>
                    @endforeach
                </select>
            </div>
            <div>
                <x-input-label for="cover-format" :value="__('admin.cover_studio.file_type')" />
                <select id="cover-format" name="format" class="mt-1 block w-full rounded-md border-gray-300 text-sm">
                    @foreach (\App\Services\Blog\CoverDesigner::FORMATS as $format)
                        <option value="{{ $format }}" @selected($settings['format'] === $format)>{{ strtoupper($format) }}</option>
                    @endforeach
                </select>
            </div>
            <div>
                <x-input-label for="cover-keep" :value="__('admin.cover_studio.keep')" />
                <select id="cover-keep" name="keep_hours" class="mt-1 block w-full rounded-md border-gray-300 text-sm">
                    @foreach (\App\Services\Blog\CoverStudio::KEEP_HOURS as $hours)
                        <option value="{{ $hours }}" @selected($settings['keep_hours'] === $hours)>{{ trans_choice('admin.cover_studio.hours', $hours, ['count' => $hours]) }}</option>
                    @endforeach
                </select>
            </div>
        </div>
        <button type="submit" class="mt-4 rounded-lg border border-gray-300 px-4 py-2 text-sm font-medium text-gray-700 hover:bg-gray-50">{{ __('admin.cover_studio.save') }}</button>
    </form>

    {{-- Covers still kept. --}}
    <section class="mt-6 rounded-xl border border-gray-200 bg-white p-5" aria-labelledby="cover-recent-title" data-test="cover-recent">
        <h2 id="cover-recent-title" class="font-semibold">{{ __('admin.cover_studio.recent') }}</h2>
        @if ($covers === [])
            <p class="mt-3 text-sm text-gray-500">{{ __('admin.cover_studio.none') }}</p>
        @else
            <ul class="mt-4 grid gap-4 sm:grid-cols-2 lg:grid-cols-3">
                @foreach ($covers as $cover)
                    <li class="overflow-hidden rounded-xl border border-gray-200" data-test="cover-item">
                        <a href="{{ route('admin.blog.cover-studio.file', [$cover['token'], 'cover']) }}" target="_blank" rel="noopener"><img src="{{ route('admin.blog.cover-studio.file', [$cover['token'], 'cover']) }}" alt="" loading="lazy" class="aspect-video w-full bg-gray-50 object-contain"></a>
                        <div class="space-y-2 p-3 text-xs">
                            <p class="truncate font-medium text-gray-900" dir="auto">{{ $cover['name'] }}</p>
                            <p class="text-gray-500"><span dir="ltr">{{ $cover['width'] }}×{{ $cover['height'] }} · {{ strtoupper($cover['format']) }}</span> · {{ $time($cover['created_at']) }}</p>
                            <p class="inline-flex items-center gap-1 text-amber-700">@svg('lucide-clock', 'h-3.5 w-3.5', ['aria-hidden' => 'true']){{ __('admin.cover_studio.deleted', ['when' => $left($cover['expires_at'])]) }}</p>
                            <div class="flex flex-wrap items-center gap-2 pt-1">
                                <a href="{{ route('admin.blog.cover-studio.file', [$cover['token'], 'cover', 'download' => 1]) }}" class="inline-flex items-center gap-1 rounded-md bg-brand-600 px-2.5 py-1.5 font-medium text-on-primary hover:bg-brand-700">@svg('lucide-download', 'h-3.5 w-3.5', ['aria-hidden' => 'true']){{ __('admin.cover_studio.download') }}</a>
                                <a href="{{ route('admin.blog.cover-studio.index', ['cover' => $cover['token']]) }}#cover-result-title" class="rounded-md px-2 py-1.5 text-brand-700 hover:bg-gray-50" data-test="cover-pick">{{ __('admin.cover_studio.pick') }}</a>
                                <a href="{{ route('admin.blog.cover-studio.file', [$cover['token'], 'photo', 'download' => 1]) }}" class="rounded-md px-2 py-1.5 text-brand-700 hover:bg-gray-50">{{ __('admin.cover_studio.original') }}</a>
                                @isset($cover['files']['logo'])
                                    <a href="{{ route('admin.blog.cover-studio.file', [$cover['token'], 'logo', 'download' => 1]) }}" class="rounded-md px-2 py-1.5 text-brand-700 hover:bg-gray-50">{{ __('admin.cover_studio.logo_file') }}</a>
                                @endisset
                                <form method="POST" action="{{ route('admin.blog.cover-studio.destroy', $cover['token']) }}" class="ms-auto" onsubmit="return confirm(@js(__('admin.cover_studio.delete_confirm')))">
                                    @csrf
                                    @method('DELETE')
                                    <button type="submit" class="inline-flex items-center gap-1 rounded-md px-2 py-1.5 text-red-700 hover:bg-red-50">@svg('lucide-trash-2', 'h-3.5 w-3.5', ['aria-hidden' => 'true']){{ __('admin.cover_studio.delete') }}</button>
                                </form>
                            </div>
                        </div>
                    </li>
                @endforeach
            </ul>
        @endif
    </section>
</x-layouts.admin>
