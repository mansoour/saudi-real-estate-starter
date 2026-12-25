{{-- The closed verification badge in the hero's main button colours (Admin > Homepage); used in resources/css/app.css. --}}
@php($sealColors = app(\App\Branding\Hero::class)->all()['colors'])
<style data-test="footer-seal-colors">:root { --seal-filter: {{ \App\Branding\SealTint::filter($sealColors['primary_bg'], $sealColors['primary_text']) }}; }</style>
