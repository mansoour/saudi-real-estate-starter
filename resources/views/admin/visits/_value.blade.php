{{-- One value of a visits list, as staff read it: a country with its flag, a named source (a click shows only its visits) or device, or a page or site address. Expects $breakdown and $value. --}}
@switch($breakdown)
    @case('country')
        <span class="inline-flex min-w-0 items-center gap-1.5"><span class="country-code shrink-0" aria-hidden="true">{{ strtoupper((string) $value) }}</span><span class="truncate">{{ \App\Support\Countries::name($value) }}</span></span>
        @break
    @case('source')
        <a href="{{ route('admin.visits.index', [...array_filter($filters ?? []), 'source' => $value]) }}#visits-overview" class="truncate text-brand-700 hover:underline" data-test="source-filter">{{ __('admin.visits.sources.'.$value) }}</a>
        @break
    @case('device')
        <span class="truncate">{{ __('admin.visits.devices.'.$value) }}</span>
        @break
    @case('locale')
    @case('browser_language')
        <span class="truncate">{{ strtoupper($value) }}</span>
        @break
    @case('referrer')
        {{-- The page that linked here when the other site says (most say only their address), opening it. --}}
        <a href="{{ $value }}" target="_blank" rel="noopener noreferrer" class="block min-w-0 truncate font-mono text-xs text-brand-700 hover:underline" dir="ltr" title="{{ $value }}">{{ preg_replace('#^https?://(www\.)?#', '', $value) }}</a>
        @break
    @case('referrer_host')
        <a href="https://{{ $value }}" target="_blank" rel="noopener noreferrer" class="block min-w-0 truncate font-mono text-xs text-brand-700 hover:underline" dir="ltr" title="{{ $value }}">{{ $value }}</a>
        @break
    @case('landing_path')
    @case('exit_path')
    @case('pages')
        <x-admin.page-link :path="$value" />
        @break
    @default
        <span class="truncate" dir="auto">{{ $value }}</span>
@endswitch
