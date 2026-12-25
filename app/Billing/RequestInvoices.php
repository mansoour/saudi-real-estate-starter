<?php

namespace App\Billing;

use App\Branding\Branding;
use App\Branding\Footer;
use App\Branding\Styling;
use App\Mail\RequestInvoiceMail;
use App\Models\PropertyRequest;
use App\Settings\SettingsService;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\App;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\File;
use Illuminate\Support\Facades\Mail;
use Mpdf\Config\ConfigVariables;
use Mpdf\Config\FontVariables;
use Mpdf\Mpdf;
use Symfony\Component\HttpFoundation\Response;

/**
 * Invoices for confirmed payments on requests (a valuation's deposit, a listing fee…): a number per
 * year (INV-2026-0001), a PDF in Arabic (right to left) or English drawn with mPDF in IBM Plex Sans
 * Arabic and the riyal sign's own font (resources/fonts/invoice), and an email with its links to the
 * member and to the office's address (Admin → Settings → Contact). Not a tax invoice: no VAT is
 * charged on these fees.
 */
class RequestInvoices
{
    public const LOCALES = ['ar', 'en'];

    public function __construct(
        private readonly Branding $branding,
        private readonly Footer $footer,
        private readonly Styling $styling,
        private readonly SettingsService $settings,
    ) {}

    /**
     * Gives a confirmed payment its invoice (once) and emails it to the member and the office.
     */
    public function issue(PropertyRequest $request): void
    {
        if ($request->invoice_number || $request->payment_status !== 'paid') {
            return;
        }

        DB::transaction(function () use ($request): void {
            $year = now(config('saas.business_timezone'))->year;
            $prefix = 'INV-'.$year.'-';
            $last = PropertyRequest::query()->where('invoice_number', 'like', $prefix.'%')->lockForUpdate()->max('invoice_number');
            $next = $last ? ((int) substr((string) $last, strlen($prefix))) + 1 : 1;
            $request->forceFill(['invoice_number' => $prefix.str_pad((string) $next, 4, '0', STR_PAD_LEFT), 'invoiced_at' => now()])->save();
        });

        $this->send($request);
    }

    /** Emails the invoice: to the member when they gave an email, and a copy to the office. */
    public function send(PropertyRequest $request): void
    {
        if ($request->email) {
            Mail::to($request->email)->locale($this->locale($request->locale))->queue(new RequestInvoiceMail($request, false));
        }
        if ($office = (string) $this->settings->get('contact.email')) {
            Mail::to($office)->locale(config('app.locale'))->queue(new RequestInvoiceMail($request, true));
        }
    }

    /** The PDF's bytes. */
    public function pdf(PropertyRequest $request, string $locale): string
    {
        $locale = $this->locale($locale);
        $previous = App::getLocale();
        App::setLocale($locale);

        try {
            $html = view('invoices.request-pdf', $this->details($request->loadMissing('paymentAccount', 'paidInstalment', 'property'), $locale))->render();
            $pdf = $this->mpdf($locale);
            $pdf->SetTitle(__('invoices.title').' '.$request->invoice_number);
            $pdf->SetAuthor($this->branding->name($locale));
            $pdf->WriteHTML($html);

            return $pdf->Output('', 'S');
        } finally {
            App::setLocale($previous);
        }
    }

    /** Shown in the browser, or saved as a file. */
    public function response(PropertyRequest $request, string $locale, bool $download): Response
    {
        $locale = $this->locale($locale);
        $filename = strtolower((string) $request->invoice_number).'-'.$locale.'.pdf';

        return response($this->pdf($request, $locale), 200, [
            'Content-Type' => 'application/pdf',
            'Content-Disposition' => ($download ? 'attachment' : 'inline').'; filename="'.$filename.'"',
            'Cache-Control' => 'private, no-store',
            'X-Robots-Tag' => 'noindex',
        ]);
    }

    /** The language asked for (?in=ar|en), else the page's. */
    public static function requested(Request $request): string
    {
        return (string) $request->query('in', App::getLocale());
    }

    private function locale(?string $locale): string
    {
        return in_array($locale, self::LOCALES, true) ? $locale : 'ar';
    }

    /** @return array<string, mixed> */
    private function details(PropertyRequest $request, string $locale): array
    {
        $tz = config('saas.business_timezone');
        $currency = (string) config('saas.currency', 'SAR');
        $date = fn ($at) => $at?->timezone($tz)->locale($locale)->translatedFormat('j F Y');
        $money = fn (float $amount) => $this->money($amount, $currency);
        $paid = (float) ($request->paid_amount ?? $request->payment_amount);
        $total = $request->payment_total !== null ? (float) $request->payment_total : null;
        $refunded = (float) $request->refunded_amount;
        $legal = array_values(array_filter(array_map('trim', explode('|', $this->footer->localized($this->footer->all()['legal_text'])))));
        $address = $this->settings->get('contact.address');

        return [
            'request' => $request,
            'rtl' => $locale === 'ar',
            'colors' => $this->styling->all()['light'],
            'logo' => $this->logo($locale),
            'brand' => $this->branding->name($locale),
            'site' => parse_url((string) config('app.url'), PHP_URL_HOST),
            'legal' => $legal,
            'fal' => $this->settings->get('contact.fal_licence'),
            'email' => $this->settings->get('contact.email'),
            'phone' => $this->settings->get('contact.phone'),
            'address' => is_array($address) ? ($address[$locale] ?? reset($address) ?: null) : $address,
            'issued' => $date($request->invoiced_at ?? $request->paid_at),
            'paidOn' => $date($request->paid_at),
            'service' => $request->kindLabel(),
            'summary' => collect($request->describedDetails())->take(3)->map(fn (array $detail) => $detail[0].': '.$detail[1])->implode(' · ') ?: null,
            'property' => $request->property ? (string) $request->property->localized('title', $locale) : null,
            'mode' => __('requests.payment.modes.'.$request->payment_mode),
            'amount' => $money($paid),
            'total' => $total !== null && $request->payment_mode === 'deposit' ? $money($total) : null,
            'remaining' => $total !== null && $request->payment_mode === 'deposit' ? $money(max(0, $total - $paid)) : null,
            'refunded' => $refunded > 0 ? $money($refunded) : null,
            'refundedOn' => $refunded > 0 ? $date($request->refunded_at) : null,
            'status' => in_array($request->payment_status, ['refunded', 'partly_refunded'], true) ? $request->payment_status : 'paid',
            'method' => $request->paidInstalment?->providerName() ?? __('invoices.transfer'),
            'account' => $request->paidInstalment ? null : $request->paymentAccount?->name(),
            'reference' => $request->payment_reference,
        ];
    }

    /** "2,000 ⃁" in Western digits; the sign is drawn by its own font in the template. */
    private function money(float $amount, string $currency): string
    {
        return number_format($amount, floor($amount) === $amount ? 0 : 2).' '.Money::symbol($currency);
    }

    /** The site's logo in this language, inlined so the PDF needs nothing from outside. */
    private function logo(string $locale): ?string
    {
        $path = ($locale === 'en' ? $this->branding->path('logo_en') : null) ?? $this->branding->path('logo');
        $disk = Branding::disk();
        if ($path && $disk->exists($path)) {
            $type = match (strtolower(pathinfo($path, PATHINFO_EXTENSION))) {
                'jpg', 'jpeg' => 'image/jpeg',
                'svg' => 'image/svg+xml',
                default => 'image/png',
            };

            return 'data:'.$type.';base64,'.base64_encode((string) $disk->get($path));
        }
        // The shipped logo package.
        $file = public_path('images/brand/'.($locale === 'en' ? 'full-color-en.svg' : 'full-color.svg'));

        return is_file($file) ? 'data:image/svg+xml;base64,'.base64_encode((string) file_get_contents($file)) : null;
    }

    private function mpdf(string $locale): Mpdf
    {
        $temp = storage_path('app/mpdf');
        File::ensureDirectoryExists($temp);

        return new Mpdf([
            'mode' => 'utf-8',
            'format' => 'A4',
            'margin_left' => 0, 'margin_right' => 0, 'margin_top' => 0, 'margin_bottom' => 0,
            'tempDir' => $temp,
            'fontDir' => [...(new ConfigVariables)->getDefaults()['fontDir'], resource_path('fonts/invoice')],
            'fontdata' => (new FontVariables)->getDefaults()['fontdata'] + [
                'plex' => ['R' => 'IBMPlexSansArabic-Regular.ttf', 'B' => 'IBMPlexSansArabic-Bold.ttf', 'useOTL' => 0xFF, 'useKashida' => 75],
                'riyal' => ['R' => 'SaudiRiyal.ttf', 'B' => 'SaudiRiyal.ttf'],
            ],
            'default_font' => 'plex',
            'directionality' => $locale === 'ar' ? 'rtl' : 'ltr',
        ]);
    }
}
