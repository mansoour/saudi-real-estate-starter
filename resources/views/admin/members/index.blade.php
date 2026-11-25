<x-layouts.admin :title="__('admin.members.title')">
    <x-admin.section-tabs section="members" />
    <p class="text-sm text-gray-600">{{ __('admin.members.intro', ['all' => $counts['all'], 'staff' => $counts['staff']]) }}</p>
    <x-admin.stats class="mt-4" data-test="members-counts" :items="[
        ['label' => __('admin.members.counts.all'), 'value' => $counts['all'], 'icon' => 'users', 'tone' => 'brand'],
        ['label' => __('admin.members.counts.week'), 'value' => $counts['week'], 'icon' => 'user-plus', 'tone' => 'accent'],
        ['label' => __('admin.members.counts.newsletter'), 'value' => $counts['newsletter'], 'icon' => 'mail-check', 'tone' => 'accent'],
        ['label' => __('admin.members.counts.staff'), 'value' => $counts['staff'], 'icon' => 'shield-check', 'tone' => 'brand'],
    ]" />
    <p class="mt-2 text-xs text-gray-600" data-test="signup-method-counts">
        {{ __('admin.members.signup.label') }}:
        @foreach ($methods as $method)
            <a href="{{ route('admin.members.index', ['method' => $method]) }}" class="ms-2 underline">{{ __("admin.members.signup.methods.{$method}") }} {{ $methodCounts[$method] }}</a>
        @endforeach
    </p>

    <form method="GET" action="{{ route('admin.members.index') }}" role="search" class="mt-4 flex flex-wrap items-end gap-2">
        <div class="grow">
            <label for="search" class="sr-only">{{ __('admin.members.search') }}</label>
            <x-text-input id="search" name="search" type="search" :value="$filters['search']" :placeholder="__('admin.members.search')" class="block w-full" />
        </div>
        <label for="plan-filter" class="sr-only">{{ __('admin.members.plan') }}</label>
        <select id="plan-filter" name="plan" class="rounded-md border-gray-300 text-sm shadow-sm">
            <option value="">{{ __('admin.members.any_plan') }}</option>
            @foreach ($plans as $plan)
                <option value="{{ $plan->code }}" @selected($filters['plan'] === $plan->code)>{{ $plan->localized('name') }}</option>
            @endforeach
        </select>
        <label for="role-filter" class="sr-only">{{ __('admin.members.role') }}</label>
        <select id="role-filter" name="role" class="rounded-md border-gray-300 text-sm shadow-sm">
            <option value="">{{ __('admin.members.anyone') }}</option>
            <option value="members" @selected($filters['role'] === 'members')>{{ __('admin.members.members_only') }}</option>
            <option value="staff" @selected($filters['role'] === 'staff')>{{ __('admin.members.staff_only') }}</option>
            @foreach ($roles as $role)
                <option value="{{ $role }}" @selected($filters['role'] === $role)>{{ \App\Support\RoleLabel::of($role) }}</option>
            @endforeach
        </select>
        <label for="newsletter-filter" class="sr-only">{{ __('admin.members.newsletter') }}</label>
        <select id="newsletter-filter" name="newsletter" class="rounded-md border-gray-300 text-sm shadow-sm">
            <option value="">{{ __('admin.members.newsletter_any') }}</option>
            <option value="yes" @selected($filters['newsletter'] === 'yes')>{{ __('admin.members.newsletter_yes', ['count' => $counts['newsletter']]) }}</option>
            <option value="no" @selected($filters['newsletter'] === 'no')>{{ __('admin.members.newsletter_no') }}</option>
        </select>
        <label for="method-filter" class="sr-only">{{ __('admin.members.signup.label') }}</label>
        <select id="method-filter" name="method" class="rounded-md border-gray-300 text-sm shadow-sm" data-test="signup-method-filter">
            <option value="">{{ __('admin.members.signup.any') }}</option>
            @foreach ($methods as $method)
                <option value="{{ $method }}" @selected($filters['method'] === $method)>{{ __('admin.members.signup.option', ['method' => __("admin.members.signup.methods.{$method}"), 'count' => $methodCounts[$method]]) }}</option>
            @endforeach
        </select>
        <x-primary-button>{{ __('admin.common.search') }}</x-primary-button>
    </form>

    @if ($members->isEmpty())
        <p class="mt-6 rounded-lg border border-dashed border-gray-300 bg-white p-6 text-sm text-gray-500">{{ __('admin.members.empty') }}</p>
    @else
        <div class="mt-4 overflow-x-auto rounded-lg border border-gray-200 bg-white">
            <table class="min-w-full divide-y divide-gray-200 text-sm">
                <thead class="bg-gray-50 text-xs font-medium uppercase text-gray-500">
                    <tr>
                        <th scope="col" class="px-3 py-2 text-start">{{ __('admin.members.member') }}</th>
                        <th scope="col" class="px-3 py-2 text-start">{{ __('admin.members.plan') }}</th>
                        <th scope="col" class="px-3 py-2 text-start">{{ __('admin.members.role') }}</th>
                        <th scope="col" class="px-3 py-2 text-start">{{ __('admin.members.joined') }}</th>
                        <th scope="col" class="px-3 py-2"><span class="sr-only">{{ __('admin.translations.actions') }}</span></th>
                    </tr>
                </thead>
                <tbody class="divide-y divide-gray-100">
                    @foreach ($members as $member)
                        @php($subscription = $member->subscriptions->first())
                        <tr data-test="member-row">
                            <td class="px-3 py-2">
                                <span class="block font-medium text-gray-900">{{ $member->name }}</span>
                                <span class="block text-xs text-gray-500" dir="ltr">{{ $member->email }}</span>
                                @unless ($member->email_verified_at)
                                    <span class="text-xs text-amber-700">{{ __('admin.members.unverified') }}</span>
                                @endunless
                            </td>
                            <td class="px-3 py-2">
                                {{ $subscription?->plan->localized('name') ?? $defaultPlan?->localized('name') ?? '—' }}
                                @if ($subscription?->ends_at)
                                    <span class="block text-xs text-gray-500">{{ __('admin.members.until', ['date' => $subscription->ends_at->timezone(config('saas.business_timezone'))->format('Y-m-d')]) }}</span>
                                @endif
                            </td>
                            <td class="px-3 py-2 text-xs">
                                @forelse ($member->roles as $role)
                                    <span class="me-1 inline-block rounded-full bg-gray-100 px-2 py-0.5 text-gray-800">{{ \App\Support\RoleLabel::of($role->name) }}</span>
                                @empty
                                    <span class="text-gray-400">{{ __('admin.members.applicant') }}</span>
                                @endforelse
                            </td>
                            <td class="whitespace-nowrap px-3 py-2 text-gray-600">
                                {{ $member->created_at?->timezone(config('saas.business_timezone'))->format('Y-m-d') }}
                                <span class="block text-xs text-gray-500" data-test="member-signup-method">{{ __('admin.members.signup.with', ['method' => __("admin.members.signup.methods.{$member->signup_method}")]) }}</span>
                            </td>
                            <td class="px-3 py-2 text-end"><a href="{{ route('admin.members.show', $member) }}" class="text-brand-700 underline">{{ __('admin.members.open') }}</a></td>
                        </tr>
                    @endforeach
                </tbody>
            </table>
        </div>
        <div class="mt-4">{{ $members->links() }}</div>
    @endif
</x-layouts.admin>
