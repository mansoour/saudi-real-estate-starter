{{-- The REGA brokerage (FAL) licence number (Admin → Settings → Contact), when set. --}}
@props(['dark' => false])
@if ($falLicence = app(\App\Settings\SettingsService::class)->get('contact.fal_licence'))
    <p {{ $attributes->merge(['class' => 'inline-flex items-center gap-2 rounded-full px-3 py-1 text-xs font-medium '.($dark ? 'bg-white/10 text-white ring-1 ring-white/15' : 'bg-sage text-brand-800')]) }} data-test="fal-licence">
        @svg('lucide-badge-check', 'h-4 w-4 shrink-0 '.($dark ? 'text-accent' : 'text-brand-700'), ['aria-hidden' => 'true'])
        <span>{{ __('ui.fal.label') }} <span class="font-semibold" dir="ltr">{{ $falLicence }}</span></span>
    </p>
@endif
