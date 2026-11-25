{{-- Posting an approved idea on its own: where, in which language on X, and when. Expects $idea and $channels (which can be used). --}}
@php($zone = config('saas.business_timezone'))
<div class="mt-3 rounded-lg border border-gray-100 bg-gray-50 p-3 text-sm" data-test="studio-publish">
    <h3 class="text-xs font-semibold text-gray-700">@svg('lucide-calendar-clock', 'me-1 inline h-4 w-4', ['aria-hidden' => 'true']){{ __('studio.publish.title') }}</h3>

    @if ($idea->results)
        <ul class="mt-2 space-y-1 text-xs" data-test="studio-results">
            @foreach ($idea->results as $channel => $result)
                <li>
                    <span class="font-medium">{{ __('studio.publish.channel_names.'.$channel) }}:</span>
                    <span @class(['text-green-700' => $result['status'] !== 'failed', 'text-red-700' => $result['status'] === 'failed'])>{{ trans_choice('studio.publish.result.'.$result['status'], $result['chats'] ?? 0, ['count' => $result['chats'] ?? 0]) }}</span>
                    @if (! empty($result['url']))<a href="{{ $result['url'] }}" target="_blank" rel="noopener" class="ms-1 text-brand-700 underline" dir="ltr">{{ $result['url'] }}</a>@endif
                    @if (! empty($result['error']))<span class="ms-1 text-red-700" dir="auto">{{ $result['error'] }}</span>@endif
                </li>
            @endforeach
        </ul>
    @endif

    @if ($idea->status === 'scheduled')
        <div class="mt-2 flex flex-wrap items-center gap-3">
            <span class="rounded-full bg-accent/10 px-2 py-0.5 text-xs font-medium text-brand-800" data-test="studio-scheduled-for">{{ __('studio.publish.scheduled_for', ['date' => $idea->scheduled_at->timezone($zone)->format('Y-m-d H:i')]) }} · {{ collect($idea->channels)->map(fn ($channel) => __('studio.publish.channel_names.'.$channel))->implode('، ') }}</span>
            <form method="POST" action="{{ route('admin.studio.unschedule', $idea) }}">
                @csrf
                <button type="submit" class="text-xs font-medium text-red-700 underline">{{ __('studio.publish.unschedule') }}</button>
            </form>
        </div>
    @elseif ($idea->status === 'ready')
        <form method="POST" action="{{ route('admin.studio.schedule', $idea) }}" class="mt-2 flex flex-wrap items-end gap-3">
            @csrf
            <fieldset>
                <legend class="text-xs text-gray-600">{{ __('studio.publish.channels') }}</legend>
                <div class="mt-1 flex flex-wrap gap-3">
                    @foreach (\App\Models\SocialPost::CHANNELS as $channel)
                        <label class="inline-flex items-center gap-1.5 text-xs" title="{{ $channels[$channel] ? '' : __('studio.publish.channel_off.'.$channel) }}">
                            <input type="checkbox" name="channels[]" value="{{ $channel }}" @disabled(! $channels[$channel]) @checked($channels[$channel]) class="rounded border-gray-300">
                            {{ __('studio.publish.channel_names.'.$channel) }}
                            @unless ($channels[$channel])<span class="text-gray-400">({{ __('studio.publish.channel_off.'.$channel) }})</span>@endunless
                        </label>
                    @endforeach
                </div>
            </fieldset>
            <div>
                <label for="post-locale-{{ $idea->id }}" class="text-xs text-gray-600">{{ __('studio.publish.language') }}</label>
                <select id="post-locale-{{ $idea->id }}" name="post_locale" class="mt-1 block rounded-md border-gray-300 py-1 text-xs">
                    <option value="ar" @selected($idea->post_locale === 'ar')>العربية</option>
                    <option value="en" @selected($idea->post_locale === 'en')>English</option>
                </select>
            </div>
            <div>
                <label for="post-at-{{ $idea->id }}" class="text-xs text-gray-600">{{ __('studio.publish.when') }}</label>
                <input id="post-at-{{ $idea->id }}" type="datetime-local" name="scheduled_at" min="{{ now($zone)->format('Y-m-d\TH:i') }}" class="mt-1 block rounded-md border-gray-300 py-1 text-xs" dir="ltr">
            </div>
            <button type="submit" @disabled(! in_array(true, $channels, true)) class="rounded-md bg-brand-600 px-3 py-1.5 text-xs font-medium text-on-primary hover:bg-brand-700 disabled:opacity-50" data-test="studio-schedule">{{ __('studio.publish.schedule') }}</button>
        </form>
        <x-input-error :messages="$errors->get('channels')" class="mt-1" />
    @elseif (in_array($idea->status, ['idea', 'draft'], true))
        <p class="mt-1 text-xs text-gray-500">{{ __('studio.publish.approve_first') }}</p>
    @endif
</div>
