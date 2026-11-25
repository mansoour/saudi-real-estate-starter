{{-- Under the card, as wide as it, its text where the email's text starts. --}}
@php($start = app(\App\Localization\LocaleRegistry::class)->direction(app()->getLocale()) === 'rtl' ? 'right' : 'left')
<tr>
<td class="footer-outer">
<table class="footer" align="center" width="100%" cellpadding="0" cellspacing="0" role="presentation" style="max-width: 570px;">
<tr>
<td class="footer-cell" align="{{ $start }}">
{{ Illuminate\Mail\Markdown::parse($slot) }}
</td>
</tr>
</table>
</td>
</tr>
