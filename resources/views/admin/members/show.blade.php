<x-layouts.admin :title="$member->name">
    <x-admin.section-tabs section="members" />
    <a href="{{ route('admin.members.index') }}" class="text-sm text-gray-600 underline">{{ __('admin.common.back') }}</a>

    @if (session('status') && Lang::has('admin.members.status.'.session('status')))
        <p role="status" class="mt-4 rounded-md bg-green-50 px-3 py-2 text-sm text-green-800">{{ __('admin.members.status.'.session('status')) }}</p>
    @endif

    @if ($member->isLockedOut())
        <div class="mt-4 flex flex-wrap items-center justify-between gap-3 rounded-md bg-amber-50 px-3 py-2 text-sm text-amber-800" data-test="locked">
            <span class="inline-flex items-center gap-2">
                @svg('lucide-lock', 'h-4 w-4', ['aria-hidden' => 'true'])
                {{ __('admin.members.locked_until', ['time' => $member->locked_until->timezone(config('saas.business_timezone'))->format('Y-m-d H:i')]) }}
            </span>
            @can(\App\Enums\Permission::UsersManage->value)
                <form method="POST" action="{{ route('admin.members.unlock', $member) }}">
                    @csrf
                    <button type="submit" class="font-medium underline">{{ __('admin.members.unlock') }}</button>
                </form>
            @endcan
        </div>
    @endif

    <dl class="mt-4 grid gap-3 rounded-lg border border-gray-200 bg-white p-4 text-sm sm:grid-cols-4">
        <div><dt class="text-gray-500">{{ __('admin.members.email') }}</dt><dd dir="ltr">{{ $member->email }}</dd></div>
        <div><dt class="text-gray-500">{{ __('admin.members.joined') }}</dt><dd>{{ $member->created_at?->timezone(config('saas.business_timezone'))->format('Y-m-d') }}</dd></div>
        <div data-test="signup-method"><dt class="text-gray-500">{{ __('admin.members.signup.label') }}</dt><dd>{{ __("admin.members.signup.methods.{$member->signup_method}") }}</dd></div>
        <div><dt class="text-gray-500">{{ __('admin.members.verified') }}</dt><dd>{{ $member->email_verified_at ? __('admin.members.yes') : __('admin.members.no') }}</dd></div>
        <div><dt class="text-gray-500">{{ __('admin.members.plan_now') }}</dt><dd class="font-medium" data-test="current-plan">{{ $plan?->localized('name') ?? '—' }}</dd></div>
        <div><dt class="text-gray-500">{{ __('admin.members.terms_accepted') }}</dt><dd>{{ $member->terms_accepted_at?->timezone(config('saas.business_timezone'))->format('Y-m-d') ?? '—' }}</dd></div>
        <div data-test="referral-source"><dt class="text-gray-500">{{ __('admin.members.referral') }}</dt><dd>{{ $member->referral_source ? __("auth.register.referral.options.{$member->referral_source}") : '—' }}</dd></div>
        <div data-test="newsletter-consent"><dt class="text-gray-500">{{ __('admin.members.newsletter') }}</dt><dd>{{ $member->marketing_opt_in ? __('admin.members.newsletter_since', ['date' => $member->marketing_opt_in_at?->timezone(config('saas.business_timezone'))->format('Y-m-d') ?? '—']) : __('admin.members.no') }}</dd></div>
    </dl>

    @php($zone = config('saas.business_timezone'))
    <section class="mt-6 rounded-lg border border-gray-200 bg-white p-4" aria-labelledby="usage-title" data-test="member-usage">
        <h2 id="usage-title" class="font-semibold text-gray-900">{{ __('admin.members.usage.title') }}</h2>
        <p class="mt-1 text-xs text-gray-500">{{ __('admin.members.usage.hint') }}</p>
        <div class="mt-3 overflow-x-auto">
            <table class="min-w-full text-sm">
                <thead class="text-start text-xs text-gray-500">
                    <tr>
                        <th class="py-2 pe-4 text-start font-medium">{{ __('admin.members.usage.feature') }}</th>
                        <th class="py-2 pe-4 text-start font-medium">{{ __('admin.members.usage.used') }}</th>
                        <th class="py-2 pe-4 text-start font-medium">{{ __('admin.members.usage.limit') }}</th>
                        <th class="py-2 pe-4 text-start font-medium">{{ __('admin.members.usage.left') }}</th>
                        <th class="py-2 pe-4 text-start font-medium">{{ __('admin.members.usage.extra') }}</th>
                        <th class="py-2 text-start font-medium">{{ __('admin.members.usage.resets') }}</th>
                    </tr>
                </thead>
                <tbody class="divide-y divide-gray-100">
                    @foreach ($usage as $row)
                        <tr data-test="usage-{{ $row['code'] }}">
                            <td class="py-2 pe-4">{{ $row['name'] }}</td>
                            @if (! $row['included'])
                                <td colspan="5" class="py-2 text-gray-500">{{ __('admin.members.usage.not_included') }}</td>
                            @else
                                <td class="py-2 pe-4">{{ $row['used'] }}</td>
                                <td class="py-2 pe-4">{{ $row['limit'] ?? __('admin.members.usage.unlimited') }}</td>
                                <td class="py-2 pe-4 font-medium" data-test="usage-left">{{ $row['limit'] === null ? __('admin.members.usage.unlimited') : max(0, $row['limit'] - $row['used']) }}</td>
                                <td class="py-2 pe-4">{{ $row['extra'] ? __('admin.members.usage.extra_until', ['count' => $row['extra'], 'date' => $row['extra_until'] ?? __('admin.members.open_ended')]) : '—' }}</td>
                                <td class="py-2" dir="ltr">{{ $row['resets_on'] ?? '—' }}</td>
                            @endif
                        </tr>
                    @endforeach
                </tbody>
            </table>
        </div>

        @if ($credits->isNotEmpty())
            <h3 class="mt-5 text-sm font-semibold text-gray-900">{{ __('admin.members.usage.credits') }}</h3>
            <ul class="mt-2 space-y-1 text-sm" data-test="member-credits">
                @foreach ($credits as $credit)
                    <li class="rounded-md bg-gray-50 px-3 py-2">
                        <span class="font-medium">{{ __('admin.members.usage.credit_line', ['count' => $credit->amount, 'feature' => $featureNames[$credit->feature_code] ?? $credit->feature_code]) }}</span>
                        <span class="text-xs text-gray-500">
                            · {{ $credit->payment_id ? __('admin.members.usage.bought') : __('admin.members.usage.given_by', ['name' => $credit->giver?->name ?? '—']) }}
                            · <span dir="ltr">{{ $credit->granted_at->timezone($zone)->format('Y-m-d') }} – {{ $credit->expires_at?->timezone($zone)->format('Y-m-d') ?? __('admin.members.open_ended') }}</span>
                            @if ($credit->expires_at?->isPast()) · {{ __('admin.members.usage.ended') }} @endif
                        </span>
                        @if ($credit->note)
                            <p class="mt-1 text-xs text-gray-600" dir="auto">{{ $credit->note }}</p>
                        @endif
                    </li>
                @endforeach
            </ul>
        @endif

        <div class="mt-5 flex flex-wrap items-end justify-between gap-3">
            <h3 class="text-sm font-semibold text-gray-900">{{ __('admin.members.usage.log') }}</h3>
            <form method="GET" action="{{ route('admin.members.show', $member) }}" class="flex items-end gap-2 text-sm">
                <label for="usage-feature" class="sr-only">{{ __('admin.members.usage.feature') }}</label>
                <select id="usage-feature" name="feature" class="rounded-md border-gray-300 text-sm shadow-sm">
                    <option value="">{{ __('admin.members.usage.all_features') }}</option>
                    @foreach ($featureNames as $code => $name)
                        @if (array_key_exists($code, \App\Billing\FeatureCatalog::FEATURES) && \App\Billing\FeatureCatalog::meter($code) !== null)
                            <option value="{{ $code }}" @selected($usageFilter === $code)>{{ $name }}</option>
                        @endif
                    @endforeach
                </select>
                <button type="submit" class="rounded-md bg-white px-3 py-2 font-medium text-gray-900 ring-1 ring-gray-300 hover:bg-gray-50">{{ __('admin.members.usage.filter') }}</button>
            </form>
        </div>
        <ul class="mt-2 divide-y divide-gray-100 text-sm" data-test="usage-log">
            @forelse ($uses as $use)
                <li class="flex flex-wrap justify-between gap-2 py-2" data-test="usage-entry">
                    <span>{{ $featureNames[$use->feature_code] ?? $use->feature_code }}</span>
                    <span class="text-xs text-gray-500" dir="ltr">{{ \Illuminate\Support\Carbon::parse($use->created_at)->timezone($zone)->format('Y-m-d H:i') }}</span>
                </li>
            @empty
                <li class="py-2 text-gray-500">{{ __('admin.members.usage.no_uses') }}</li>
            @endforelse
        </ul>
        <div class="mt-3">{{ $uses->links() }}</div>
    </section>

    <div class="mt-6 grid gap-6 lg:grid-cols-2">
        <section class="rounded-lg border border-gray-200 bg-white p-4" aria-labelledby="plan-title">
            <h2 id="plan-title" class="font-semibold text-gray-900">{{ __('admin.members.plan_history') }}</h2>
            <ul class="mt-3 space-y-2 text-sm">
                @forelse ($member->subscriptions as $subscription)
                    @php($current = $subscription->status === 'active' && $subscription->starts_at->isPast() && (! $subscription->ends_at || $subscription->ends_at->isFuture()))
                    @php($state = $current ? 'current' : ($subscription->status !== 'active' ? $subscription->status : ($subscription->starts_at->isFuture() ? 'upcoming' : 'ended')))
                    <li class="flex flex-wrap items-center justify-between gap-2 rounded-md bg-gray-50 px-3 py-2" data-test="subscription">
                        <span>
                            <span class="font-medium">{{ $subscription->plan->localized('name') }}</span>
                            <span class="text-xs text-gray-500">{{ $subscription->starts_at->timezone(config('saas.business_timezone'))->format('Y-m-d') }} – {{ $subscription->ends_at?->timezone(config('saas.business_timezone'))->format('Y-m-d') ?? __('admin.members.open_ended') }} · <span data-test="subscription-state">{{ __('admin.members.statuses.'.$state) }}</span></span>
                        </span>
                        @if ($current)
                            @can(\App\Enums\Permission::BillingManage->value)
                                <form method="POST" action="{{ route('admin.members.subscriptions.cancel', [$member, $subscription]) }}" onsubmit="return confirm(@js(__('admin.members.cancel_confirm')))">
                                    @csrf
                                    <button type="submit" class="text-xs text-red-700 underline">{{ __('admin.members.cancel') }}</button>
                                </form>
                            @endcan
                        @endif
                    </li>
                @empty
                    <li class="text-gray-500">{{ __('admin.members.no_subscriptions') }}</li>
                @endforelse
            </ul>

            @can(\App\Enums\Permission::BillingManage->value)
                <form method="POST" action="{{ route('admin.members.subscribe', $member) }}" class="mt-4 grid gap-3 border-t border-gray-100 pt-4 text-sm sm:grid-cols-3" data-test="subscribe">
                    @csrf
                    <div class="sm:col-span-3">
                        <x-input-label for="plan_id" :value="__('admin.members.put_on_plan')" />
                        <select id="plan_id" name="plan_id" required class="mt-1 block w-full rounded-md border-gray-300 text-sm shadow-sm">
                            @foreach ($plans as $option)
                                <option value="{{ $option->id }}">{{ $option->localized('name') }} · {{ \App\Billing\PlanPresenter::price($option) }}</option>
                            @endforeach
                        </select>
                    </div>
                    <div>
                        <x-input-label for="starts_at" :value="__('admin.members.starts')" />
                        <x-text-input id="starts_at" name="starts_at" type="date" :value="now(config('saas.business_timezone'))->format('Y-m-d')" class="mt-1 block w-full" />
                    </div>
                    <div>
                        <x-input-label for="ends_at" :value="__('admin.members.ends')" />
                        <x-text-input id="ends_at" name="ends_at" type="date" class="mt-1 block w-full" />
                        <x-input-error :messages="$errors->get('ends_at')" class="mt-1" />
                    </div>
                    <div class="sm:col-span-3">
                        <x-input-label for="notes" :value="__('admin.members.notes')" />
                        <x-text-input id="notes" name="notes" maxlength="1000" class="mt-1 block w-full" />
                    </div>
                    <div class="sm:col-span-3"><x-primary-button>{{ __('admin.members.save_plan') }}</x-primary-button></div>
                </form>

                <form method="POST" action="{{ route('admin.members.extra-uses', $member) }}" class="mt-4 grid gap-3 border-t border-gray-100 pt-4 text-sm sm:grid-cols-3" data-test="give-uses">
                    @csrf
                    <p class="font-medium text-gray-900 sm:col-span-3">{{ __('admin.members.gift.title') }}</p>
                    <p class="-mt-2 text-xs text-gray-500 sm:col-span-3">{{ __('admin.members.gift.hint') }}</p>
                    <div class="sm:col-span-2">
                        <x-input-label for="feature_code" :value="__('admin.members.usage.feature')" />
                        <select id="feature_code" name="feature_code" required class="mt-1 block w-full rounded-md border-gray-300 text-sm shadow-sm">
                            @foreach ($usage as $row)
                                @if ($row['included'])
                                    <option value="{{ $row['code'] }}" @selected(old('feature_code') === $row['code'])>{{ $row['name'] }}</option>
                                @endif
                            @endforeach
                        </select>
                        <x-input-error :messages="$errors->get('feature_code')" class="mt-1" />
                    </div>
                    <div>
                        <x-input-label for="amount" :value="__('admin.members.gift.amount')" />
                        <x-text-input id="amount" name="amount" type="number" min="1" max="1000" required :value="old('amount', 5)" class="mt-1 block w-full" />
                        <x-input-error :messages="$errors->get('amount')" class="mt-1" />
                    </div>
                    <div>
                        <x-input-label for="until" :value="__('admin.members.gift.until')" />
                        <x-text-input id="until" name="until" type="date" :value="old('until')" class="mt-1 block w-full" />
                        <x-input-error :messages="$errors->get('until')" class="mt-1" />
                    </div>
                    <div class="sm:col-span-2">
                        <x-input-label for="gift-note" :value="__('admin.members.gift.note')" />
                        <x-text-input id="gift-note" name="note" maxlength="500" :value="old('note')" class="mt-1 block w-full" />
                    </div>
                    <div class="sm:col-span-3"><x-primary-button>{{ __('admin.members.gift.submit') }}</x-primary-button></div>
                </form>
            @endcan
        </section>

        <div class="space-y-6">
        @can(\App\Enums\Permission::UsersManage->value)
            <section class="rounded-lg border border-gray-200 bg-white p-4" aria-labelledby="message-title">
                <h2 id="message-title" class="font-semibold text-gray-900">{{ __('admin.members.message.title') }}</h2>
                <p class="mt-1 text-xs text-gray-500">{{ __('admin.members.message.hint') }}</p>
                <form method="POST" action="{{ route('admin.members.message', $member) }}" class="mt-3 space-y-3 text-sm" data-test="send-message">
                    @csrf
                    <div>
                        <x-input-label for="subject" :value="__('admin.members.message.subject')" />
                        <x-text-input id="subject" name="subject" maxlength="150" required :value="old('subject')" class="mt-1 block w-full" />
                        <x-input-error :messages="$errors->get('subject')" class="mt-1" />
                    </div>
                    <div>
                        <x-input-label for="message" :value="__('admin.members.message.body')" />
                        <textarea id="message" name="message" rows="4" maxlength="3000" required dir="auto" class="mt-1 block w-full rounded-md border-gray-300 text-sm shadow-sm">{{ old('message') }}</textarea>
                        <x-input-error :messages="$errors->get('message')" class="mt-1" />
                    </div>
                    <label class="flex items-center gap-2">
                        <input type="hidden" name="send_email" value="0">
                        <input type="checkbox" name="send_email" value="1" @checked(old('send_email', true)) class="rounded border-gray-300">
                        {{ __('admin.members.message.email') }}
                    </label>
                    <x-primary-button>{{ __('admin.members.message.submit') }}</x-primary-button>
                </form>
            </section>
        @endcan

        <section class="rounded-lg border border-gray-200 bg-white p-4" aria-labelledby="roles-title">
            <h2 id="roles-title" class="font-semibold text-gray-900">{{ __('admin.members.roles') }}</h2>
            <p class="mt-1 text-xs text-gray-500">{{ __('admin.members.roles_hint') }}</p>
            @can(\App\Enums\Permission::RolesManage->value)
                <form method="POST" action="{{ route('admin.members.roles', $member) }}" class="mt-3 space-y-2 text-sm" data-test="member-roles">
                    @csrf
                    @method('PUT')
                    @foreach ($roles as $role)
                        <label class="flex items-center gap-2">
                            <input type="checkbox" name="roles[]" value="{{ $role->name }}" @checked($member->hasRole($role->name)) class="rounded border-gray-300">
                            {{ \App\Support\RoleLabel::of($role->name) }}
                        </label>
                    @endforeach
                    <x-primary-button>{{ __('admin.common.save') }}</x-primary-button>
                </form>
            @else
                <p class="mt-3 text-sm">{{ $member->roles->map(fn ($r) => \App\Support\RoleLabel::of($r->name))->implode(', ') ?: __('admin.members.applicant') }}</p>
            @endcan
        </section>
        </div>
    </div>
</x-layouts.admin>
