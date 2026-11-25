<x-layouts.public :title="__('community.post.edit').' · '.__('community.title')">
    <x-community.header :title="__('community.post.edit')" :crumbs="[$post->thread->title => $post->thread->url()]" />

    <div class="mx-auto max-w-3xl px-4 py-8 sm:px-6 lg:px-8">
        <form method="POST" action="{{ route('community.posts.update', $post) }}" class="member-card space-y-5 p-5 sm:p-6">
            @csrf
            @method('PUT')
            @if ($post->is_first)
                <div>
                    <x-input-label for="title" :value="__('community.create.title')" />
                    <x-text-input id="title" name="title" :value="old('title', $post->thread->title)" required minlength="8" maxlength="150" class="mt-1 block w-full" />
                    <x-input-error :messages="$errors->get('title')" class="mt-1" />
                </div>
            @endif
            <x-community.editor :label="__('community.create.body')" :value="old('body', $post->body)" :rows="10" />
            <div class="flex items-center gap-4">
                <x-primary-button>{{ __('ui.actions.save') }}</x-primary-button>
                <a href="{{ $post->thread->url() }}" class="text-sm text-gray-600 underline">{{ __('community.cancel') }}</a>
            </div>
        </form>
    </div>
</x-layouts.public>
