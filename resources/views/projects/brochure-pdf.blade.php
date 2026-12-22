{{-- A project's plan PDF, drawn by mPDF (App\Services\Projects\ProjectBrochure): a full-colour cover, then the story, the plan from its template, the areas, the list with prices and status, pictures and contact. Table cells carry the layout and colours. --}}
@php
    $start = $rtl ? 'right' : 'left';
    $end = $rtl ? 'left' : 'right';
    $primary = $colors['primary'] ?? '#094F33';
    $accent = $colors['accent'] ?? '#CDAA71';
    $cream = $colors['cream'] ?? '#FCF4E7';
    $muted = $colors['muted'] ?? '#5B655F';
    $border = $colors['border'] ?? '#EBDFCB';
    $text = $colors['text'] ?? '#10231A';
    $statusFill = ['available' => '#FFFAF2', 'reserved' => '#F8E2A8', 'sold' => '#D9D3C8'];
    $statusText = ['available' => '#14532D', 'reserved' => '#854D0E', 'sold' => '#57534E'];
    $amenityFill = ['park' => '#CDE4C4', 'mosque' => '#E7DDC5', 'school' => '#DBE6F2', 'commercial' => '#EFDFCD', 'parking' => '#E4E2DE', 'playground' => '#F3E3C6', 'clubhouse' => '#E2DCEE', 'pool' => '#CBE6EF', 'sports' => '#D4E8D0', 'health' => '#F2D9D9', 'gate' => '#E8DCC8', 'utility' => '#DCDFE3', 'empty' => '#F8F5EE'];
    $amenityText = ['park' => '#3E6B34', 'mosque' => '#6A5A2F', 'pool' => '#2F5A73', 'school' => '#2F5A73'];
    $money = fn (?string $amount) => $amount === null ? '—' : str_replace(\App\Billing\Money::RIYAL_SIGN, '<span style="font-family: riyal;">'.\App\Billing\Money::RIYAL_SIGN.'</span>', e($amount));
    // The plan grid printed as a table: column widths and row heights scaled from the drawing to fit
    // the page (at most 168 mm wide and 185 mm tall), and which tile starts in or covers each cell.
    $scale = min(168 / max(1, array_sum($drawing['colWidths'])), 185 / max(1, array_sum($drawing['rowHeights'])));
    $mm = fn (float $units) => round($units * $scale, 2);
    $starts = [];
    $covered = [];
    foreach ($drawing['tiles'] as $tile) {
        $starts[$tile['row']][$tile['col']] = $tile;
        for ($r = $tile['row']; $r < $tile['row'] + $tile['rowspan']; $r++) {
            for ($c = $tile['col']; $c < $tile['col'] + $tile['colspan']; $c++) {
                $covered[$r][$c] = true;
            }
        }
    }
    // A label's size in points so it fits $width mm.
    $fitPt = fn (string $label, float $width, float $base) => round(min($base, max(4.5, ($width - 1.5) * 2.83 / max(3, mb_strlen($label) * 0.6))), 1);
@endphp
<!DOCTYPE html>
<html lang="{{ app()->getLocale() }}" dir="{{ $rtl ? 'rtl' : 'ltr' }}">
<head>
<meta charset="utf-8">
<style>
    body { font-family: plex; font-size: 10pt; color: {{ $text }}; line-height: 1.6; }
    td { vertical-align: top; }
    h2 { font-size: 17pt; color: {{ $primary }}; margin: 0 0 3mm; }
    .muted { color: {{ $muted }}; }
    .small { font-size: 8.5pt; }
    .kicker { font-size: 8pt; font-weight: bold; color: {{ $accent }}; letter-spacing: .5pt; }
    .card { background-color: {{ $cream }}; padding: 5mm; }
    .figure { font-size: 20pt; font-weight: bold; color: {{ $primary }}; line-height: 1.1; }
    .list th { background-color: {{ $primary }}; color: #FFFFFF; font-size: 8.5pt; padding: 2.2mm 3mm; text-align: {{ $start }}; }
    .list td { padding: 1.8mm 3mm; border-bottom: .25mm solid {{ $border }}; font-size: 9pt; }
    .plan td { border: .2mm solid #B4A790; text-align: center; vertical-align: middle; }
    .street { background-color: #D8D3C7; color: #8A8377; font-size: 7pt; font-weight: bold; text-align: center; vertical-align: middle; border: none !important; }
</style>
</head>
<body>
<!--COVER:{{ $primary }}-->

{{-- 1. The cover. --}}
<div style="padding: 18mm 18mm 0 18mm;">
    <table width="100%"><tr>
        <td style="text-align: {{ $start }}; vertical-align: middle;">@if ($logoReverse)<img src="{{ $logoReverse }}" style="height: 13mm;">@else<span style="font-size: 18pt; font-weight: bold; color: #FFFFFF;">{{ $brand }}</span>@endif</td>
        <td style="text-align: {{ $end }}; vertical-align: middle;"><span style="background-color: {{ $accent }}; color: {{ $primary }}; font-weight: bold; font-size: 9pt; padding: 1.5mm 4mm;">{{ $kind }}</span></td>
    </tr></table>
    <div style="margin-top: 34mm; font-size: 36pt; font-weight: bold; color: #FFFFFF; line-height: 1.15;">{{ $title }}</div>
    @if ($location)<div style="margin-top: 3mm; font-size: 15pt; color: {{ $accent }};">{{ $location }}</div>@endif
    @if ($description)<div style="margin-top: 7mm; font-size: 11pt; color: #E8EFE9; line-height: 1.8;">{{ \Illuminate\Support\Str::limit($description, 260) }}</div>@endif
    <table width="100%" style="margin-top: 9mm;"><tr>
        @foreach ([[$number($total), __('projects.brochure_pdf.total.'.$project->kind)], [$number($counts['available']), __('projects.statuses.available')], [$smallest !== null ? __('projects.area', ['area' => $number($smallest)]) : '—', \Illuminate\Support\Str::ucfirst(__('projects.smallest'))]] as [$value, $label])
            <td width="33%" style="padding: 4mm; border-{{ $start }}: .8mm solid {{ $accent }};">
                <div style="font-size: 20pt; font-weight: bold; color: #FFFFFF; line-height: 1.1;">{{ $value }}</div>
                <div style="font-size: 8.5pt; color: #C9D6CE;">{{ $label }}</div>
            </td>
        @endforeach
    </tr></table>
    @if (isset($images[0]))
        <div style="margin-top: 10mm;"><img src="{{ $images[0] }}" style="width: 174mm; height: 88mm;"></div>
    @endif
    <div style="margin-top: 8mm; font-size: 8.5pt; color: #C9D6CE;">{{ __('projects.brochure_pdf.marketed_by', ['brand' => $brand]) }}@if ($fal) · {{ __('projects.fal', ['number' => $fal]) }}@endif @if ($phone) · <span dir="ltr">{{ $phone }}</span>@endif</div>
</div>

{{-- 2. The story, the figures and the features; the page footer from here on (App\Services\Projects\ProjectBrochure starts this page). --}}
<!--BODY-->
<div class="kicker">{{ $kind }}</div>
<h2>{{ __('projects.about') }}</h2>
@if ($description)<p style="font-size: 11pt; line-height: 1.9;">{{ $description }}</p>@endif

<table width="100%" style="margin-top: 6mm; border-collapse: separate; border-spacing: 2mm;">
    <tr>
        @foreach ([['available', $counts['available']], ['reserved', $counts['reserved']], ['sold', $counts['sold']]] as [$status, $value])
            <td width="25%" style="background-color: {{ $statusFill[$status] }}; border: .3mm solid {{ $border }}; padding: 4mm;">
                <div class="figure" style="color: {{ $statusText[$status] }};">{{ $number($value) }}</div>
                <div class="small" style="color: {{ $statusText[$status] }};">{{ __('projects.count_label', ['noun' => $nounMany, 'status' => __('projects.counts.'.$status)]) }}</div>
            </td>
        @endforeach
        <td width="25%" class="card">
            <div class="figure">{{ $smallest !== null ? __('projects.area', ['area' => $number($smallest)]) : '—' }}</div>
            <div class="small muted">{{ \Illuminate\Support\Str::ucfirst(__('projects.smallest')) }}</div>
        </td>
    </tr>
</table>

@if ($features)
    <h2 style="margin-top: 8mm;">{{ __('projects.features') }}</h2>
    <table width="100%">
        @foreach (array_chunk($features, 2) as $pair)
            <tr>
                @foreach ($pair as $feature)
                    <td width="50%" style="padding: 2mm 0;">
                        <table><tr>
                            <td style="width: 2.4mm; background-color: {{ $accent }};"></td>
                            <td style="padding-{{ $start }}: 3mm; font-size: 10.5pt;">{{ $feature }}</td>
                        </tr></table>
                    </td>
                @endforeach
                @if (count($pair) === 1)<td width="50%"></td>@endif
            </tr>
        @endforeach
    </table>
@endif

@if (count($images) > 1)
    <table width="100%" style="margin-top: 8mm; border-collapse: separate; border-spacing: 2mm;">
        <tr>
            @foreach (array_slice($images, 1, 2) as $image)
                <td width="50%"><img src="{{ $image }}" style="width: 86mm; height: 56mm;"></td>
            @endforeach
        </tr>
    </table>
@endif

{{-- 3. The plan, from its template. --}}
<div class="kicker" style="page-break-before: always;">{{ $title }}</div>
<h2>{{ __('projects.plan_title') }}</h2>
<div style="background-color: #F4F0E6; padding: 5mm; text-align: center;">
    <table class="plan" style="border-collapse: collapse; table-layout: fixed; margin: 0 auto;" dir="ltr">
        @foreach ($drawing['rowHeights'] as $r => $height)
            <tr>
                {{-- A hair-thin first cell holds the row's height. --}}
                <td style="width: .1mm; height: {{ $mm($height) }}mm; border: none; padding: 0;"></td>
                @foreach ($drawing['colWidths'] as $c => $width)
                    @if ($tile = $starts[$r][$c] ?? null)
                        @php($w = $mm($tile['w']))
                        @php($spans = ($tile['rowspan'] > 1 ? ' rowspan="'.$tile['rowspan'].'"' : '').($tile['colspan'] > 1 ? ' colspan="'.$tile['colspan'].'"' : ''))
                        @if ($tile['kind'] === 'street')
                            <td{!! $spans !!} class="street" style="width: {{ $w }}mm; font-size: {{ $fitPt($tile['label'], $tile['vertical'] ? $mm($tile['h']) : $w, 6.5) }}pt; {{ $tile['road'] ? 'background-color: #CDC6B7;' : '' }}" @if ($tile['vertical']) text-rotate="90" @endif>{{ $tile['label'] }}</td>
                        @elseif ($tile['kind'] === 'amenity')
                            @php($kindKey = $tile['amenity'])
                            <td{!! $spans !!} style="width: {{ $w }}mm; background-color: {{ $amenityFill[$kindKey] }}; color: {{ $amenityText[$kindKey] ?? '#5C5446' }}; font-weight: bold; font-size: {{ $fitPt($tile['label'], $w, 11) }}pt;" dir="rtl">{{ $tile['label'] }}</td>
                        @else
                            @php($plot = $tile['plot'])
                            <td style="width: {{ $w }}mm; background-color: {{ $plot ? $statusFill[$plot->status] : '#FBF8F2' }}; padding: 0;">
                                @if ($plot)
                                    <div style="font-size: {{ $fitPt((string) $plot->number, $w, 11) }}pt; font-weight: bold; color: {{ $plot->status === 'sold' ? '#6B655C' : '#2A2A28' }};">{{ $plot->number }}</div>
                                    @if ($plot->area !== null && $w >= 6)<div style="font-size: {{ min(6.5, max(4.5, $w * 0.7)) }}pt; color: #8A8377;">{{ $number($plot->area) }}</div>@endif
                                @endif
                            </td>
                        @endif
                    @elseif (! isset($covered[$r][$c]))
                        <td style="width: {{ $mm($width) }}mm; border: none; background-color: #F4F0E6;"></td>
                    @endif
                @endforeach
            </tr>
        @endforeach
    </table>
</div>
<table style="margin-top: 3mm;"><tr>
    @foreach (['available', 'reserved', 'sold'] as $status)
        <td style="padding-{{ $end }}: 6mm;"><table><tr><td style="width: 4mm; height: 4mm; background-color: {{ $statusFill[$status] }}; border: .3mm solid #B4A790;"></td><td class="small" style="padding-{{ $start }}: 1.5mm;">{{ __('projects.statuses.'.$status) }}</td></tr></table></td>
    @endforeach
    <td class="small muted">{{ __('projects.brochure_pdf.as_of', ['date' => $date]) }}</td>
</tr></table>

<h2 style="margin-top: 8mm;">{{ __('projects.brochure_pdf.areas') }}</h2>
<table class="list" width="100%" style="border-collapse: collapse;">
    <thead><tr><th>{{ __('projects.admin.fields.area') }}</th><th>{{ __('projects.brochure_pdf.count') }}</th><th>{{ __('projects.statuses.available') }}</th>@if ($hasPrices)<th>{{ __('projects.brochure_pdf.from_price') }}</th>@endif</tr></thead>
    <tbody>
        @foreach ($areas as $row)
            <tr><td>{{ $row['area'] === '—' ? '—' : __('projects.area', ['area' => $number($row['area'])]) }}</td><td>{{ $number($row['count']) }}</td><td>{{ $number($row['available']) }}</td>@if ($hasPrices)<td dir="ltr" style="text-align: {{ $start }};">{!! $money($row['from']) !!}</td>@endif</tr>
        @endforeach
    </tbody>
</table>

{{-- 4. Every plot or unit. --}}
<div class="kicker" style="page-break-before: always;">{{ $title }}</div>
<h2>{{ __('projects.plots_titles.'.$project->kind) }}</h2>
<table class="list" width="100%" style="border-collapse: collapse;">
    <thead><tr>
        <th>{{ \Illuminate\Support\Str::ucfirst(__('projects.plot_number', ['noun' => $noun])) }}</th>
        <th>{{ __('projects.admin.fields.area') }}</th>
        @if ($hasPrices)<th>{{ __('projects.price') }}</th>@endif
        <th>{{ __('projects.admin.fields.status') }}</th>
    </tr></thead>
    <tbody>
        @foreach ($plots as $plot)
            <tr>
                <td style="font-weight: bold;">{{ $plot['number'] }}</td>
                <td>{{ $plot['area'] === '—' ? '—' : __('projects.area', ['area' => $plot['area']]) }}</td>
                @if ($hasPrices)<td dir="ltr" style="text-align: {{ $start }};">{!! $plot['status'] === 'sold' ? '—' : $money($plot['price']) !!}</td>@endif
                <td><span style="background-color: {{ $statusFill[$plot['status']] }}; color: {{ $statusText[$plot['status']] }}; font-weight: bold; font-size: 8pt; padding: .6mm 2.5mm; border: .2mm solid {{ $border }};">{{ __('projects.statuses.'.$plot['status']) }}</span></td>
            </tr>
        @endforeach
    </tbody>
</table>

{{-- 5. Getting in touch. --}}
<table width="100%" style="margin-top: 9mm; border-collapse: collapse; page-break-inside: avoid;"><tr><td style="background-color: {{ $primary }}; color: #FFFFFF; padding: 7mm;">
    <div style="font-size: 15pt; font-weight: bold;">{{ __('projects.brochure_pdf.contact') }}</div>
    <div style="margin-top: 2mm; font-size: 9.5pt; color: #C9D6CE;">{{ __('projects.brochure_pdf.contact_body', ['noun' => $noun]) }}</div>
    <table width="100%" style="margin-top: 4mm; font-size: 10pt; color: #FFFFFF;">
        <tr>
            @if ($phone)<td><span style="color: {{ $accent }};">{{ __('projects.brochure_pdf.call') }}</span><br><span dir="ltr">{{ $phone }}</span></td>@endif
            @if ($email)<td><span style="color: {{ $accent }};">{{ __('projects.brochure_pdf.email') }}</span><br><span dir="ltr">{{ $email }}</span></td>@endif
            <td><span style="color: {{ $accent }};">{{ __('projects.brochure_pdf.online') }}</span><br><span dir="ltr" style="font-size: 8.5pt;">{{ $url }}</span></td>
        </tr>
    </table>
    @if ($mapLink)<div style="margin-top: 3mm; font-size: 8.5pt; color: #C9D6CE;">{{ __('projects.location') }}: {{ $location }}</div>@endif
</td></tr>
<tr><td class="small muted" style="padding-top: 4mm;">{{ __('projects.brochure_pdf.note', ['brand' => $brand]) }}</td></tr></table>
</body>
</html>
