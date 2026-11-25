@props(['url'])
{{-- The site's logo in the email's language (Admin → Branding: Arabic logo, English logo), else its name,
     above the card where its text starts. --}}
@php($logo = app(\App\Branding\Branding::class)->logoUrl())
@php($start = app(\App\Localization\LocaleRegistry::class)->direction(app()->getLocale()) === 'rtl' ? 'right' : 'left')
<tr>
<td class="header">
<table class="header-inner" align="center" width="100%" cellpadding="0" cellspacing="0" role="presentation" style="max-width: 570px;">
<tr>
<td class="header-cell" align="{{ $start }}">
<a href="{{ $url }}" style="display: inline-block;">
@if ($logo)
<img src="{{ $logo }}" class="logo" height="44" alt="{{ trim(strip_tags($slot)) }}">
@else
{!! $slot !!}
@endif
</a>
</td>
</tr>
</table>
</td>
</tr>
