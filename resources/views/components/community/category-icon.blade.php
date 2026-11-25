{{-- A category's image, else its icon on a tinted tile. --}}
@props(['category', 'size' => 'h-11 w-11', 'tone' => 'bg-brand-50 text-brand-600'])
@if ($url = $category->imageUrl())
    <img src="{{ $url }}" alt="{{ $category->localized('name') }}" class="{{ $size }} shrink-0 rounded-xl object-cover" loading="lazy">
@else
    <span class="{{ $size }} {{ $tone }} flex shrink-0 items-center justify-center rounded-xl" aria-hidden="true">
        @svg('lucide-'.($category->icon ?: 'messages-square'), 'h-5 w-5')
    </span>
@endif
