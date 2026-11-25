<x-layouts.admin :title="__('chats.admin.nav.answers')">
    <x-admin.section-tabs section="chats" />
    @include('admin.chats._status')
    @if ($errors->any())
        <ul role="alert" class="mb-4 list-inside list-disc rounded-md bg-red-50 px-3 py-2 text-sm text-red-800">
            @foreach ($errors->all() as $error)
                <li>{{ $error }}</li>
            @endforeach
        </ul>
    @endif

    <p class="max-w-3xl text-sm text-gray-600">{{ __('chats.admin.answers.intro') }}</p>

    <div class="mt-6 grid gap-6 xl:grid-cols-3">
        <div class="space-y-4 xl:col-span-2">
            <h2 class="font-semibold">{{ __('chats.admin.answers.replies') }}</h2>
            @foreach ($replies as $reply)
                <details class="rounded-lg border border-gray-200 bg-white" data-test="telegram-auto-reply">
                    <summary class="flex cursor-pointer flex-wrap items-center justify-between gap-2 px-4 py-3 text-sm">
                        <span class="min-w-0">
                            @if ($reply->command)
                                <code class="rounded bg-gray-100 px-1.5 py-0.5" dir="ltr">/{{ $reply->command }}</code>
                            @endif
                            @if ($reply->keywords)
                                <span class="text-gray-600" dir="auto">{{ implode('، ', $reply->keywords) }}</span>
                            @endif
                            <span class="mt-0.5 block line-clamp-1 text-xs text-gray-500" dir="auto">{{ strip_tags($reply->reply_ar) }}</span>
                        </span>
                        <span class="flex items-center gap-2 text-xs">
                            <span class="text-gray-500">{{ trans_choice('chats.admin.answers.hits', $reply->hits, ['count' => $reply->hits]) }}</span>
                            <span @class(['rounded-full px-2 py-0.5 font-medium', 'bg-green-50 text-green-700' => $reply->is_active, 'bg-gray-100 text-gray-600' => ! $reply->is_active])>{{ __($reply->is_active ? 'chats.admin.answers.on' : 'chats.admin.answers.off') }}</span>
                        </span>
                    </summary>
                    <div class="border-t border-gray-100 p-4">
                        @include('admin.chats._answer-form', ['reply' => $reply])
                        <form method="POST" action="{{ route('admin.chats.answers.destroy', $reply) }}" onsubmit="return confirm(@js(__('chats.admin.answers.remove_confirm')))" class="mt-3">
                            @csrf
                            @method('DELETE')
                            <button type="submit" class="text-sm text-red-700 underline">{{ __('chats.admin.answers.remove') }}</button>
                        </form>
                    </div>
                </details>
            @endforeach

            <section class="rounded-lg border border-gray-200 bg-white p-4" aria-labelledby="new-answer-title">
                <h3 id="new-answer-title" class="font-semibold">{{ __('chats.admin.answers.new') }}</h3>
                @if ($suggested)
                    <p class="mt-2 rounded-md bg-amber-50 px-3 py-2 text-sm text-amber-900">{{ __('chats.admin.answers.from_flagged') }} <span dir="auto">«{{ $suggested }}»</span></p>
                @endif
                <div class="mt-3">
                    @include('admin.chats._answer-form', ['reply' => new \App\Models\TelegramAutoReply(['is_active' => true, 'keywords' => $suggested ? [$suggested] : null])])
                </div>
            </section>
        </div>

        <aside class="h-fit space-y-2 rounded-lg border border-gray-200 bg-white p-4 text-sm" data-test="telegram-ai-pointer">
            <h2 class="font-semibold">{{ __('chats.admin.answers.ai_title') }}</h2>
            <p class="text-xs text-gray-600">{{ __('chats.admin.answers.ai_moved') }}</p>
            @can(\App\Enums\Permission::KnowledgeManage->value)
                <a href="{{ route('admin.knowledge.settings') }}" class="inline-block font-medium text-brand-700 underline">{{ __('chats.admin.answers.ai_settings_link') }}</a>
            @endcan
        </aside>
    </div>
</x-layouts.admin>
