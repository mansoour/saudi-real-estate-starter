<x-layouts.admin :title="__('admin.testimonials.title')">
    <div class="flex flex-wrap items-start justify-between gap-3">
        <p class="max-w-2xl text-sm text-gray-600">{{ __('admin.testimonials.intro') }}</p>
        <a href="{{ route('admin.testimonials.create') }}" class="inline-flex items-center gap-2 rounded-md bg-brand-600 px-4 py-2 text-sm font-medium text-on-primary hover:bg-brand-700">@svg('lucide-plus', 'h-4 w-4', ['aria-hidden' => 'true']) {{ __('admin.testimonials.new') }}</a>
    </div>

    @if (session('status') && Lang::has('admin.testimonials.status.'.session('status')))
        <p role="status" class="mt-4 rounded-md bg-green-50 px-3 py-2 text-sm text-green-800">{{ __('admin.testimonials.status.'.session('status')) }}</p>
    @endif

    <nav class="mt-5 flex flex-wrap gap-1 rounded-xl bg-gray-100 p-1 text-sm" aria-label="{{ __('admin.testimonials.title') }}" data-test="testimonial-filters">
        @foreach (['all' => null, 'pending' => 'pending', 'approved' => 'approved', 'rejected' => 'rejected'] as $key => $value)
            <a href="{{ route('admin.testimonials.index', $value ? ['status' => $value] : []) }}" @class(['inline-flex items-center gap-1.5 rounded-lg px-3 py-1.5 font-medium', 'bg-white text-brand-800 shadow-sm' => $status === $value, 'text-gray-600 hover:text-gray-900' => $status !== $value])>
                {{ __('admin.testimonials.filters.'.$key) }}
                @if ($value && ($counts[$value] ?? 0) > 0)<span @class(['rounded-full px-1.5 text-xs font-bold', 'bg-amber-500 text-white' => $value === 'pending', 'bg-gray-200 text-gray-700' => $value !== 'pending'])>{{ $counts[$value] }}</span>@endif
            </a>
        @endforeach
    </nav>

    @if ($testimonials->isEmpty())
        <p class="mt-6 rounded-lg border border-dashed border-gray-300 bg-white p-6 text-sm text-gray-500">{{ __('admin.testimonials.empty') }}</p>
    @else
        <ul class="mt-5 grid gap-4 md:grid-cols-2">
            @foreach ($testimonials as $testimonial)
                <li @class(['rounded-lg border bg-white p-4', 'border-amber-300 ring-1 ring-amber-200' => $testimonial->status === 'pending', 'border-gray-200' => $testimonial->status !== 'pending']) data-test="testimonial-row">
                    <div class="flex items-start justify-between gap-3">
                        <div class="min-w-0">
                            <p class="font-medium text-gray-900">
                                @if ($testimonial->user)
                                    <a href="{{ route('admin.members.show', $testimonial->user) }}" class="hover:underline">{{ $testimonial->author_name }}</a>
                                @else
                                    {{ $testimonial->author_name }}
                                @endif
                            </p>
                            <p class="text-xs text-gray-500">
                                {{ $testimonial->isMemberReview() ? __('admin.testimonials.member_review') : __('admin.testimonials.staff_review') }}
                                @if ($plan = $testimonial->planName()) · {{ $plan }} @endif
                                @if ($testimonial->isMemberReview() && ! $testimonial->show_name) · {{ __('admin.testimonials.anonymous_choice') }} @endif
                            </p>
                        </div>
                        <div class="flex shrink-0 flex-col items-end gap-1">
                            <span @class(['rounded-full px-2 py-0.5 text-xs font-medium', 'bg-amber-100 text-amber-800' => $testimonial->status === 'pending', 'bg-green-100 text-green-800' => $testimonial->status === 'approved', 'bg-gray-100 text-gray-700' => $testimonial->status === 'rejected'])>{{ __('admin.testimonials.statuses.'.$testimonial->status) }}</span>
                            @if ($testimonial->status === 'approved' && ! $testimonial->is_published)<span class="text-xs text-gray-500">{{ __('admin.testimonials.hidden') }}</span>@endif
                            @if ($testimonial->on_home)<span class="text-xs font-medium text-brand-700">{{ __('admin.testimonials.on_home') }}</span>@endif
                        </div>
                    </div>
                    @if ($testimonial->rating)
                        <p class="mt-2 flex gap-0.5" aria-label="{{ __('public.home.rating', ['stars' => $testimonial->rating]) }}">
                            @foreach (range(1, 5) as $n)@svg('lucide-star', ['class' => 'h-4 w-4 '.($n <= $testimonial->rating ? 'fill-current text-amber-500' : 'text-gray-300'), 'aria-hidden' => 'true'])@endforeach
                        </p>
                    @endif
                    <p class="mt-2 text-sm text-gray-700" dir="auto">“{{ $testimonial->localized('quote') }}”</p>
                    @unless ($testimonial->consent_confirmed)
                        <p class="mt-2 text-xs text-amber-700">{{ __('admin.testimonials.no_consent') }}</p>
                    @endunless
                    <div class="mt-3 flex flex-wrap items-center gap-2 text-sm">
                        @if ($testimonial->status !== 'approved')
                            <form method="POST" action="{{ route('admin.testimonials.approve', $testimonial) }}">@csrf<button type="submit" class="rounded-md bg-green-600 px-3 py-1.5 font-medium text-white hover:bg-green-700" data-test="testimonial-approve">{{ __('admin.testimonials.approve') }}</button></form>
                        @endif
                        @if ($testimonial->status !== 'rejected')
                            <form method="POST" action="{{ route('admin.testimonials.reject', $testimonial) }}">@csrf<button type="submit" class="rounded-md px-3 py-1.5 font-medium text-red-700 ring-1 ring-red-200 hover:bg-red-50" data-test="testimonial-reject">{{ __('admin.testimonials.reject') }}</button></form>
                        @endif
                        @if ($testimonial->status === 'approved')
                            <form method="POST" action="{{ route('admin.testimonials.visibility', $testimonial) }}">@csrf<input type="hidden" name="is_published" value="{{ $testimonial->is_published ? 0 : 1 }}"><button type="submit" class="rounded-md px-3 py-1.5 font-medium text-gray-700 ring-1 ring-gray-200 hover:bg-gray-50">{{ $testimonial->is_published ? __('admin.testimonials.hide') : __('admin.testimonials.show') }}</button></form>
                            @if ($testimonial->is_published)
                                <form method="POST" action="{{ route('admin.testimonials.visibility', $testimonial) }}">@csrf<input type="hidden" name="on_home" value="{{ $testimonial->on_home ? 0 : 1 }}"><button type="submit" class="rounded-md px-3 py-1.5 font-medium text-brand-800 ring-1 ring-brand-200 hover:bg-brand-50" data-test="testimonial-home">{{ $testimonial->on_home ? __('admin.testimonials.home_off') : __('admin.testimonials.home_on') }}</button></form>
                            @endif
                        @endif
                        <a href="{{ route('admin.testimonials.edit', $testimonial) }}" class="ms-auto text-brand-700 hover:underline">{{ __('admin.forums.edit') }}</a>
                        <form method="POST" action="{{ route('admin.testimonials.destroy', $testimonial) }}" onsubmit="return confirm(@js(__('admin.testimonials.delete_confirm')))">
                            @csrf
                            @method('DELETE')
                            <button type="submit" class="text-red-700 hover:underline">{{ __('admin.forums.delete') }}</button>
                        </form>
                    </div>
                </li>
            @endforeach
        </ul>
    @endif
</x-layouts.admin>
