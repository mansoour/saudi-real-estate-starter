<!DOCTYPE html PUBLIC "-//W3C//DTD XHTML 1.0 Transitional//EN" "http://www.w3.org/TR/xhtml1/DTD/xhtml1-transitional.dtd">
{{-- Arabic emails read right to left (the .rtl rules of the theme). --}}
@php($rtl = app(\App\Localization\LocaleRegistry::class)->direction(app()->getLocale()) === 'rtl')
<html xmlns="http://www.w3.org/1999/xhtml" lang="{{ str_replace('_', '-', app()->getLocale()) }}" dir="{{ $rtl ? 'rtl' : 'ltr' }}">
<head>
<title>{{ app(\App\Branding\Branding::class)->name() }}</title>
<meta name="viewport" content="width=device-width, initial-scale=1.0" />
<meta http-equiv="Content-Type" content="text/html; charset=UTF-8" />
<meta name="color-scheme" content="light">
<meta name="supported-color-schemes" content="light">
<style>
@media only screen and (max-width: 600px) {
.body, .header, .footer-outer {
padding-left: 12px !important;
padding-right: 12px !important;
}

.content-cell {
padding: 22px 18px !important;
}
}
</style>
{!! $head ?? '' !!}
</head>
<body dir="{{ $rtl ? 'rtl' : 'ltr' }}">

<table class="wrapper{{ $rtl ? ' rtl' : '' }}" dir="{{ $rtl ? 'rtl' : 'ltr' }}" width="100%" cellpadding="0" cellspacing="0" role="presentation">
<tr>
<td align="center">
<table class="content" width="100%" cellpadding="0" cellspacing="0" role="presentation">
{!! $header ?? '' !!}

<!-- Email Body -->
<tr>
<td class="body" width="100%" cellpadding="0" cellspacing="0" style="border: hidden !important;">
<table class="inner-body" align="center" width="100%" cellpadding="0" cellspacing="0" role="presentation" style="max-width: 570px;">
<!-- Body content -->
<tr>
<td class="content-cell">
{!! Illuminate\Mail\Markdown::parse($slot) !!}

{!! $subcopy ?? '' !!}
</td>
</tr>
</table>
</td>
</tr>

{!! $footer ?? '' !!}
</table>
</td>
</tr>
</table>
</body>
</html>
