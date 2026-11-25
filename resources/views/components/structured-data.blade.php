{{-- schema.org blocks in the page head (App\Support\StructuredData); empty ones are skipped. --}}
@props(['items' => []])
@push('head')
    @foreach (array_filter($items) as $item)
        <script type="application/ld+json">{!! json_encode($item, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES | JSON_HEX_TAG) !!}</script>
    @endforeach
@endpush
