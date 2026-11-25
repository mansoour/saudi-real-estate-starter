@php($preferences = \App\Notifications\NotificationCatalog::preferences($user))
{{-- The Telegram and WhatsApp columns show once the member has linked them (the cards above). --}}
@php($channels = \App\Notifications\NotificationCatalog::shownChannels($user))
<section id="notifications" class="scroll-mt-6" data-test="notification-preferences">

    @if (session('status') === 'notification-preferences-saved')
        <p role="status" class="mt-4 text-sm text-green-700">{{ __('notifications.preferences.saved') }}</p>
    @endif

    <form method="POST" action="{{ route('notifications.preferences') }}" class="mt-6">
        @csrf
        @method('PUT')
        <div class="overflow-x-auto">
            <table class="min-w-full text-sm">
                <thead>
                    <tr class="text-xs uppercase text-gray-500">
                        <th scope="col" class="py-2 pe-4 text-start font-medium">{{ __('notifications.preferences.type') }}</th>
                        @foreach ($channels as $channel)
                            <th scope="col" class="px-3 py-2 text-center font-medium">{{ __('notifications.preferences.'.$channel) }}</th>
                        @endforeach
                    </tr>
                </thead>
                @foreach (\App\Notifications\NotificationCatalog::grouped($user) as $group => $types)
                <tbody class="divide-y divide-gray-100" data-test="notification-group-{{ $group }}">
                    <tr>
                        <th scope="rowgroup" colspan="{{ count($channels) + 1 }}"class="pb-1 pt-4 text-start text-xs font-semibold uppercase tracking-wide text-gray-500">{{ __("notifications.preferences.groups.{$group}") }}</th>
                    </tr>
                    @foreach ($types as $type)
                        @php($icon = \App\Notifications\NotificationCatalog::icon($type))
                        <tr>
                            <th scope="row" class="py-3 pe-4 text-start font-normal">
                                <span class="flex items-start gap-2">
                                    <span class="mt-0.5 text-gray-500">@svg('lucide-'.$icon, 'h-4 w-4', ['aria-hidden' => 'true'])</span>
                                    <span>
                                        <span class="block font-medium text-gray-800">{{ __("notifications.preferences.types.{$type}.label") }}</span>
                                        <span class="block text-xs text-gray-500">{{ __("notifications.preferences.types.{$type}.hint") }}</span>
                                    </span>
                                </span>
                            </th>
                            @foreach ($channels as $channel)
                                @php($locked = $channel === 'email' && in_array($type, \App\Notifications\NotificationCatalog::ALWAYS_EMAIL, true))
                                <td class="px-3 py-3 text-center">
                                    <input type="hidden" name="preferences[{{ $type }}][{{ $channel }}]" value="{{ $locked ? 1 : 0 }}">
                                    <input type="checkbox" name="preferences[{{ $type }}][{{ $channel }}]" value="1" @checked($preferences[$type][$channel]) @disabled($locked)
                                           aria-label="{{ __("notifications.preferences.types.{$type}.label") }}: {{ __("notifications.preferences.{$channel}") }}"
                                           class="rounded border-gray-300 text-brand-600 focus:ring-brand-500 disabled:opacity-50">
                                </td>
                            @endforeach
                        </tr>
                    @endforeach
                </tbody>
                @endforeach
            </table>
        </div>
        <p class="mt-3 text-xs text-gray-500">{{ __('notifications.preferences.security_note') }}</p>

        <div class="mt-6 rounded-lg border border-gray-200 p-4" data-test="newsletter-preference">
            <input type="hidden" name="marketing_opt_in" value="0">
            <label class="flex items-start gap-3">
                <input type="checkbox" name="marketing_opt_in" value="1" @checked($user->marketing_opt_in) class="mt-0.5 rounded border-gray-300 text-brand-600 focus:ring-brand-500">
                <span>
                    <span class="flex items-center gap-2 font-medium text-gray-800">@svg('lucide-mail-open', 'h-4 w-4 text-gray-500', ['aria-hidden' => 'true']) {{ __('notifications.preferences.newsletter.label') }}</span>
                    <span class="block text-xs text-gray-500">{{ __('notifications.preferences.newsletter.hint') }}</span>
                    @if ($user->marketing_opt_in && $user->marketing_opt_in_at)
                        <span class="block text-xs text-gray-500">{{ __('notifications.preferences.newsletter.since', ['date' => $user->marketing_opt_in_at->timezone(config('saas.business_timezone'))->translatedFormat('j F Y')]) }}</span>
                    @endif
                </span>
            </label>
        </div>
        <div class="mt-4 flex justify-center">
            <x-primary-button>{{ __('ui.actions.save') }}</x-primary-button>
        </div>
    </form>
</section>
