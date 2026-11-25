@props([
    'url',
    'color' => 'primary',
    'align' => null,
])
{{-- The button sits where the text starts (left, or right in Arabic), not in the middle. Only the
     cells are aligned: an aligned table floats in mail apps, and the paragraphs after it (positioned
     by the mail styles) would cover the button and take its clicks. --}}
@php($align ??= app(\App\Localization\LocaleRegistry::class)->direction(app()->getLocale()) === 'rtl' ? 'right' : 'left')
<table class="action" width="100%" cellpadding="0" cellspacing="0" role="presentation">
<tr>
<td align="{{ $align }}">
<table width="100%" border="0" cellpadding="0" cellspacing="0" role="presentation">
<tr>
<td align="{{ $align }}">
<table border="0" cellpadding="0" cellspacing="0" role="presentation">
<tr>
<td>
<a href="{{ $url }}" class="button button-{{ $color }}" target="_blank" rel="noopener">{!! $slot !!}</a>
</td>
</tr>
</table>
</td>
</tr>
</table>
</td>
</tr>
</table>
