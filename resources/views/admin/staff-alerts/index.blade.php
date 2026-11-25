<x-layouts.admin :title="__('admin.staff_alerts.title')">
    <x-admin.section-tabs section="members" />
    <p class="max-w-3xl text-sm text-gray-600">{{ __('admin.staff_alerts.intro') }}</p>

    @if (session('status'))
        <p role="status" class="mt-4 rounded-md bg-green-50 px-3 py-2 text-sm text-green-800">{{ __('admin.staff_alerts.saved') }}</p>
    @endif

    <form method="POST" action="{{ route('admin.staff-alerts.update') }}" class="mt-6 space-y-4">
        @csrf
        @method('PUT')

        {{-- Which bot staff alerts come from on Telegram, and linking one's own Telegram to it. --}}
        <section class="rounded-lg border border-accent/30 bg-accent/60 p-4 text-sm" data-test="staff-alerts-telegram">
            <h2 class="flex items-center gap-2 font-semibold text-gray-900">@svg('lucide-send', 'h-4 w-4 text-brand-700 rtl:-scale-x-100', ['aria-hidden' => 'true']){{ __('admin.staff_alerts.telegram.title') }}</h2>
            <p class="mt-1 text-gray-600">{{ __('admin.staff_alerts.telegram.intro') }}</p>
            <div class="mt-3 flex flex-wrap items-end gap-4">
                <div>
                    <label for="telegram_bot" class="text-xs font-medium text-gray-600">{{ __('admin.staff_alerts.telegram.bot') }}</label>
                    <select id="telegram_bot" name="telegram_bot" class="mt-1 block rounded-md border-gray-300 text-sm" data-test="staff-alerts-bot">
                        <option value="">{{ __('admin.staff_alerts.telegram.members_bot') }}</option>
                        @foreach ($bots as $bot)
                            <option value="{{ $bot->id }}" @selected((int) $chosenBot === $bot->id)>{{ $bot->name }} ({{ '@'.$bot->username }})</option>
                        @endforeach
                    </select>
                </div>
                @if ($staffBot)
                    @if ($linked)
                        <p class="inline-flex items-center gap-1.5 text-green-800" data-test="staff-alerts-linked">@svg('lucide-circle-check', 'h-4 w-4', ['aria-hidden' => 'true']){{ __('admin.staff_alerts.telegram.linked', ['bot' => '@'.$staffBot->username]) }}</p>
                    @else
                        <a href="{{ route('admin.staff-alerts.telegram') }}" target="_blank" rel="noopener" class="inline-flex items-center gap-1.5 rounded-md bg-brand-600 px-3 py-2 font-medium text-white hover:bg-brand-700" data-test="staff-alerts-link">@svg('lucide-link', 'h-4 w-4', ['aria-hidden' => 'true']){{ __('admin.staff_alerts.telegram.link', ['bot' => '@'.$staffBot->username]) }}</a>
                    @endif
                @else
                    <p class="text-amber-800">{{ __('admin.staff_alerts.telegram.no_bot') }}</p>
                @endif
            </div>
        </section>

        @foreach ($alerts as $type)
            @php($setting = $settings[$type] ?? ['enabled' => false, 'roles' => [], 'in_app' => true, 'email' => false, 'telegram' => false])
            @php($permission = \App\Notifications\NotificationCatalog::permission($type))
            <fieldset @class(['rounded-lg border border-gray-200 bg-white p-4', 'opacity-75' => ! $setting['enabled']]) data-test="staff-alert-{{ $type }}">
                <div class="flex flex-wrap items-start justify-between gap-3">
                    <legend class="flex items-start gap-2">
                        <span class="mt-0.5 text-gray-500">@svg('lucide-'.\App\Notifications\NotificationCatalog::icon($type), 'h-4 w-4', ['aria-hidden' => 'true'])</span>
                        <span>
                            <span class="block font-medium text-gray-900">{{ __("notifications.preferences.types.{$type}.label") }}</span>
                            <span class="block text-xs text-gray-500">{{ __("notifications.preferences.types.{$type}.hint") }}</span>
                        </span>
                    </legend>
                    <label class="flex items-center gap-2 text-sm font-medium text-gray-700">
                        <input type="hidden" name="alerts[{{ $type }}][enabled]" value="0">
                        <input type="checkbox" name="alerts[{{ $type }}][enabled]" value="1" @checked($setting['enabled']) class="rounded border-gray-300 text-brand-600">
                        {{ __('admin.staff_alerts.enabled') }}
                    </label>
                </div>

                <div class="mt-3 grid gap-4 lg:grid-cols-[1fr_auto]">
                    <div>
                        <p class="text-xs font-semibold uppercase tracking-wide text-gray-500">{{ __('admin.staff_alerts.roles') }}</p>
                        <div class="mt-1 flex flex-wrap gap-x-4 gap-y-1.5">
                            @foreach ($roles as $role)
                                @php($canOpen = $role->name === 'owner' || ($permission && $role->permissions->contains('name', $permission->value)))
                                <label class="flex items-center gap-1.5 text-sm">
                                    <input type="checkbox" name="alerts[{{ $type }}][roles][]" value="{{ $role->name }}" @checked(in_array($role->name, $setting['roles'], true)) class="rounded border-gray-300 text-brand-600">
                                    {{ \App\Support\RoleLabel::of($role->name) }}
                                    @unless ($canOpen)
                                        <span class="text-xs text-amber-700" title="{{ __('admin.staff_alerts.cannot_open_hint') }}">{{ __('admin.staff_alerts.cannot_open') }}</span>
                                    @endunless
                                </label>
                            @endforeach
                        </div>
                        @if ($permission)
                            <p class="mt-1 text-xs text-gray-500">{{ __('admin.staff_alerts.opens', ['permission' => __($permission->labelKey())]) }}</p>
                        @endif
                    </div>
                    <div>
                        <p class="text-xs font-semibold uppercase tracking-wide text-gray-500">{{ __('admin.staff_alerts.channels') }}</p>
                        <div class="mt-1 flex gap-4">
                            @foreach (['in_app', 'email', 'telegram'] as $channel)
                                <label class="flex items-center gap-1.5 text-sm">
                                    <input type="hidden" name="alerts[{{ $type }}][{{ $channel }}]" value="0">
                                    <input type="checkbox" name="alerts[{{ $type }}][{{ $channel }}]" value="1" @checked($setting[$channel] ?? false) class="rounded border-gray-300 text-brand-600">
                                    {{ __("notifications.preferences.{$channel}") }}
                                </label>
                            @endforeach
                        </div>
                    </div>
                </div>
            </fieldset>
        @endforeach

        <p class="text-xs text-gray-500">{{ __('admin.staff_alerts.footnote') }}</p>
        <x-primary-button>{{ __('ui.actions.save') }}</x-primary-button>
    </form>
</x-layouts.admin>
