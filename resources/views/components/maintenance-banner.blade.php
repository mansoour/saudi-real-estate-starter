{{-- Reminds staff, who can still use the site, that visitors see the maintenance page. --}}
@if (app(\App\Settings\SettingsService::class)->get('maintenance.enabled'))
    <div role="status" class="flex items-center justify-center gap-2 bg-amber-100 px-4 py-1.5 text-center text-sm font-medium text-amber-900" data-test="maintenance-banner">
        @svg('lucide-construction', 'h-4 w-4', ['aria-hidden' => 'true'])
        {{ __('ui.maintenance.banner') }}
    </div>
@endif
