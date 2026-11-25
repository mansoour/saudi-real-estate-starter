{{-- A member's profile photo, or their initial on a brand-coloured circle. --}}
@props(['user', 'size' => 'h-10 w-10', 'text' => 'text-sm'])
@if ($photo = $user->avatarUrl())
    <img src="{{ $photo }}" alt="{{ $user->publicName() }}" loading="lazy"
         {{ $attributes->merge(['class' => "{$size} shrink-0 rounded-full object-cover ring-1 ring-gray-200"]) }}>
@else
    <span aria-hidden="true" {{ $attributes->merge(['class' => "{$size} {$text} inline-flex shrink-0 items-center justify-center rounded-full bg-brand-100 font-semibold uppercase text-brand-700"]) }}>{{ mb_substr($user->publicName(), 0, 1) }}</span>
@endif
