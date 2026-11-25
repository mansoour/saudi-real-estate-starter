@php
    $faq = old('faq', $post->faq ?? []);
    $faqRows = max(6, count($faq) + 2);
    $field = 'mt-1 block w-full rounded-md border-gray-300 text-sm shadow-sm';
@endphp
<x-layouts.admin :title="$post->exists ? __('admin.blog.edit_title') : __('admin.blog.new')">
    @include('admin.blog._tabs')
    <a href="{{ route('admin.blog.index') }}" class="text-sm text-gray-600 underline">{{ __('admin.common.back') }}</a>

    @if (session('status') && Lang::has('admin.blog.status.'.session('status')))
        <p role="status" class="mt-4 rounded-md bg-green-50 px-3 py-2 text-sm text-green-800">{{ __('admin.blog.status.'.session('status')) }}</p>
    @endif

    <form method="POST" action="{{ $post->exists ? route('admin.blog.update', $post) : route('admin.blog.store') }}" enctype="multipart/form-data"
          class="mt-4 grid gap-6 lg:grid-cols-3"
          x-data="{ title: @js(old('title', $post->title ?? '')), metaTitle: @js(old('meta_title', $post->meta_title ?? '')), description: @js(old('meta_description', $post->meta_description ?? '')), slug: @js(old('slug', $post->slug ?? '')) }">
        @csrf
        @if ($post->exists)
            @method('PUT')
        @endif

        <div class="space-y-6 lg:col-span-2">
            <section class="space-y-4 rounded-lg border border-gray-200 bg-white p-4">
                <div>
                    <x-input-label for="title" :value="__('admin.blog.fields.title')" />
                    <x-text-input id="title" name="title" x-model="title" dir="auto" required maxlength="190" class="mt-1 block w-full text-lg" />
                    <p class="mt-1 text-xs text-gray-500">{{ __('admin.blog.title_hint') }}</p>
                    <x-input-error :messages="$errors->get('title')" class="mt-1" />
                </div>
                <div>
                    <x-input-label for="slug" :value="__('admin.blog.fields.slug')" />
                    <x-text-input id="slug" name="slug" x-model="slug" dir="auto" maxlength="180" class="mt-1 block w-full" />
                    <p class="mt-1 text-xs text-gray-500">{{ __('admin.blog.slug_hint') }}</p>
                    <x-input-error :messages="$errors->get('slug')" class="mt-1" />
                </div>
                <div>
                    <x-input-label for="excerpt" :value="__('admin.blog.fields.excerpt')" />
                    <textarea id="excerpt" name="excerpt" rows="2" dir="auto" maxlength="500" class="{{ $field }}">{{ old('excerpt', $post->excerpt) }}</textarea>
                    <x-input-error :messages="$errors->get('excerpt')" class="mt-1" />
                </div>
                <x-admin.markdown-editor name="body" :value="old('body', $post->body)" :rows="28" required :label="__('admin.blog.fields.body')" :hint="__('admin.blog.body_hint')" />
            </section>

            <section class="rounded-lg border border-gray-200 bg-white p-4">
                <h2 class="font-semibold text-gray-900">{{ __('admin.blog.faq_title') }}</h2>
                <p class="mt-1 text-xs text-gray-500">{{ __('admin.blog.faq_hint') }}</p>
                <div class="mt-3 space-y-3">
                    @for ($i = 0; $i < $faqRows; $i++)
                        <div class="grid gap-2 sm:grid-cols-2">
                            <input type="text" name="faq[{{ $i }}][question]" value="{{ $faq[$i]['question'] ?? '' }}" dir="auto" maxlength="200" placeholder="{{ __('admin.blog.faq_question') }}" aria-label="{{ __('admin.blog.faq_question') }}" class="rounded-md border-gray-300 text-sm shadow-sm">
                            <textarea name="faq[{{ $i }}][answer]" rows="2" dir="auto" maxlength="1200" placeholder="{{ __('admin.blog.faq_answer') }}" aria-label="{{ __('admin.blog.faq_answer') }}" class="rounded-md border-gray-300 text-sm shadow-sm">{{ $faq[$i]['answer'] ?? '' }}</textarea>
                        </div>
                    @endfor
                </div>
                <x-input-error :messages="collect($errors->get('faq.*'))->flatten()->all()" class="mt-1" />
            </section>
        </div>

        <div class="space-y-6">
            <section class="space-y-4 rounded-lg border border-gray-200 bg-white p-4">
                <div class="grid grid-cols-2 gap-3">
                    <div>
                        <x-input-label for="status" :value="__('admin.blog.fields.status')" />
                        <select id="status" name="status" class="{{ $field }}">
                            @foreach (\App\Models\Post::STATUSES as $status)
                                <option value="{{ $status }}" @selected(old('status', $post->status) === $status)>{{ __("admin.blog.statuses.{$status}") }}</option>
                            @endforeach
                        </select>
                    </div>
                    <div>
                        <x-input-label for="published_at" :value="__('admin.blog.fields.published_at')" />
                        <x-text-input id="published_at" name="published_at" type="datetime-local" :value="old('published_at', $post->published_at?->format('Y-m-d\TH:i'))" class="mt-1 block w-full text-sm" />
                    </div>
                    <div>
                        <x-input-label for="locale" :value="__('admin.blog.fields.locale')" />
                        <select id="locale" name="locale" class="{{ $field }}">
                            @foreach (\App\Models\Post::LOCALES as $locale)
                                <option value="{{ $locale }}" @selected(old('locale', $post->locale) === $locale)>{{ __("admin.blog.locales.{$locale}") }}</option>
                            @endforeach
                        </select>
                    </div>
                    <div>
                        <x-input-label for="category_id" :value="__('admin.blog.fields.category')" />
                        <select id="category_id" name="category_id" required class="{{ $field }}">
                            @foreach ($categories as $category)
                                <option value="{{ $category->id }}" @selected((int) old('category_id', $post->category_id) === $category->id)>{{ $category->localized('name') }}</option>
                            @endforeach
                        </select>
                        <x-input-error :messages="$errors->get('category_id')" class="mt-1" />
                    </div>
                </div>
                <div>
                    <x-input-label for="translation_of_id" :value="__('admin.blog.fields.translation_of')" />
                    <select id="translation_of_id" name="translation_of_id" class="{{ $field }}">
                        <option value="">{{ __('admin.blog.no_translation') }}</option>
                        @foreach ($originals as $id => $originalTitle)
                            <option value="{{ $id }}" @selected((int) old('translation_of_id', $post->translation_of_id) === $id)>{{ $originalTitle }}</option>
                        @endforeach
                    </select>
                    <x-input-error :messages="$errors->get('translation_of_id')" class="mt-1" />
                </div>
                <label class="flex items-center gap-2 text-sm">
                    <input type="hidden" name="allow_comments" value="0">
                    <input type="checkbox" name="allow_comments" value="1" @checked(old('allow_comments', $post->allow_comments ?? true)) class="rounded border-gray-300">
                    {{ __('admin.blog.fields.allow_comments') }}
                </label>
                @if ($post->exists)
                    <p class="text-xs text-gray-500">{{ __('admin.blog.sources.'.$post->source) }} · {{ __('admin.blog.views', ['count' => $post->views]) }} · <a href="{{ $post->url() }}" target="_blank" rel="noopener" class="text-brand-700 underline">{{ __('admin.blog.view') }}</a></p>
                @endif
                <x-primary-button class="w-full justify-center">{{ __('admin.common.save') }}</x-primary-button>
            </section>

            <section class="space-y-4 rounded-lg border border-gray-200 bg-white p-4">
                <h2 class="font-semibold text-gray-900">{{ __('admin.blog.seo_title') }}</h2>
                <div>
                    <x-input-label for="focus_keyword" :value="__('admin.blog.fields.focus_keyword')" />
                    <x-text-input id="focus_keyword" name="focus_keyword" :value="old('focus_keyword', $post->focus_keyword)" dir="auto" maxlength="120" class="mt-1 block w-full" />
                    <p class="mt-1 text-xs text-gray-500">{{ __('admin.blog.focus_keyword_hint') }}</p>
                </div>
                <div>
                    <x-input-label for="keywords" :value="__('admin.blog.fields.keywords')" />
                    <textarea id="keywords" name="keywords" rows="2" dir="auto" class="{{ $field }}">{{ old('keywords', implode('، ', $post->keywords ?? [])) }}</textarea>
                    <p class="mt-1 text-xs text-gray-500">{{ __('admin.blog.keywords_hint') }}</p>
                </div>
                <div>
                    <x-input-label for="meta_title" :value="__('admin.blog.fields.meta_title')" />
                    <x-text-input id="meta_title" name="meta_title" x-model="metaTitle" dir="auto" maxlength="70" class="mt-1 block w-full" />
                    <p class="mt-1 text-xs text-gray-500"><span x-text="(metaTitle || title).length"></span>/65</p>
                </div>
                <div>
                    <x-input-label for="meta_description" :value="__('admin.blog.fields.meta_description')" />
                    <textarea id="meta_description" name="meta_description" x-model="description" rows="3" dir="auto" maxlength="170" class="{{ $field }}"></textarea>
                    <p class="mt-1 text-xs text-gray-500"><span x-text="description.length"></span>/160</p>
                </div>
                <div class="rounded-md border border-gray-100 bg-gray-50 p-3" dir="auto">
                    <p class="text-xs text-gray-500">{{ __('admin.blog.preview') }}</p>
                    <p class="mt-1 truncate text-xs text-green-800" dir="ltr">{{ url('/blog') }}/<span x-text="slug"></span></p>
                    <p class="truncate text-base text-brand-800" x-text="metaTitle || title"></p>
                    <p class="line-clamp-2 text-sm text-gray-600" x-text="description"></p>
                </div>

                @if ($checks !== [])
                    <div data-test="seo-checklist">
                        <p class="text-sm font-medium text-gray-900">{{ __('admin.blog.checklist', ['passed' => collect($checks)->where('ok', true)->count(), 'total' => count($checks)]) }}</p>
                        <ul class="mt-2 space-y-1 text-sm">
                            @foreach ($checks as $check)
                                <li class="flex items-start gap-2" data-test="seo-check" data-ok="{{ $check['ok'] ? '1' : '0' }}">
                                    @if ($check['ok'])
                                        @svg('lucide-circle-check', 'mt-0.5 h-4 w-4 shrink-0 text-green-600', ['aria-hidden' => 'true'])
                                    @else
                                        @svg('lucide-circle-alert', 'mt-0.5 h-4 w-4 shrink-0 text-amber-600', ['aria-hidden' => 'true'])
                                    @endif
                                    <span @class(['text-gray-600' => $check['ok'], 'text-gray-900' => ! $check['ok']])>{{ __('admin.blog.checks.'.$check['key'], $check['params']) }}</span>
                                </li>
                            @endforeach
                        </ul>
                    </div>
                @else
                    <p class="text-xs text-gray-500">{{ __('admin.blog.checklist_after_save') }}</p>
                @endif
            </section>

            <section class="space-y-4 rounded-lg border border-gray-200 bg-white p-4">
                <div>
                    <x-input-label for="cover" :value="__('admin.blog.fields.cover')" />
                    @if ($post->coverUrl())
                        <img src="{{ $post->coverUrl() }}" alt="" class="mt-1 aspect-video w-full rounded-md object-cover">
                        <label class="mt-2 flex items-center gap-2 text-sm">
                            <input type="hidden" name="remove_cover" value="0">
                            <input type="checkbox" name="remove_cover" value="1" class="rounded border-gray-300"> {{ __('admin.blog.remove_cover') }}
                        </label>
                    @endif
                    <input id="cover" name="cover" type="file" accept="image/png,image/jpeg,image/webp" class="mt-1 block w-full text-sm">
                    <p class="mt-1 text-xs text-gray-500">{{ __('admin.blog.cover_hint') }}</p>
                    <x-input-error :messages="$errors->get('cover')" class="mt-1" />
                </div>
                <div>
                    <x-input-label for="cover_alt" :value="__('admin.blog.fields.cover_alt')" />
                    <x-text-input id="cover_alt" name="cover_alt" :value="old('cover_alt', $post->cover_alt)" dir="auto" maxlength="190" class="mt-1 block w-full" />
                </div>
            </section>
        </div>
    </form>
</x-layouts.admin>
