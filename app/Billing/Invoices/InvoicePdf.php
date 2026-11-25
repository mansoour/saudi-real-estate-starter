<?php

namespace App\Billing\Invoices;

use App\Branding\Branding;
use App\Branding\Footer;
use App\Branding\Styling;
use App\Models\Payment;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\App;
use Illuminate\Support\Facades\File;
use Mpdf\Config\ConfigVariables;
use Mpdf\Config\FontVariables;
use Mpdf\Mpdf;
use Symfony\Component\HttpFoundation\Response;

/**
 * A paid payment's invoice as a PDF, in Arabic (right to left) or English: the site's details from
 * Branding → Footer (registration and contact lines, never made up), the member's details as they
 * paid, the payment and what was bought. Not a tax invoice: the site does not charge VAT. Drawn with
 * mPDF in the site's IBM Plex Sans Arabic (resources/fonts/invoice), which joins Arabic letters.
 */
class InvoicePdf
{
    public const LOCALES = ['ar', 'en'];

    public function __construct(private readonly Branding $branding, private readonly Footer $footer, private readonly Styling $styling) {}

    /** The PDF's bytes. */
    public function render(Payment $payment, string $locale): string
    {
        $locale = in_array($locale, self::LOCALES, true) ? $locale : 'ar';
        $previous = App::getLocale();
        App::setLocale($locale);

        try {
            $html = view('billing.invoice-pdf', $this->details($payment->loadMissing('plan', 'usagePack', 'subscription', 'promoCode'), $locale))->render();
            $pdf = $this->mpdf($locale);
            $pdf->SetTitle(__('billing.invoice.title').' '.$payment->invoice_number);
            $pdf->SetAuthor($this->branding->name($locale));
            $pdf->WriteHTML($html);

            return $pdf->Output('', 'S');
        } finally {
            App::setLocale($previous);
        }
    }

    /** The language asked for (?in=ar|en), else the page's. */
    public static function locale(Request $request): string
    {
        $locale = (string) $request->query('in', App::getLocale());

        return in_array($locale, self::LOCALES, true) ? $locale : 'ar';
    }

    public function filename(Payment $payment, string $locale): string
    {
        return 'saas-'.strtolower((string) $payment->invoice_number).'-'.$locale.'.pdf';
    }

    /** Shown in the browser, or saved as a file. */
    public function response(Payment $payment, string $locale, bool $download): Response
    {
        $disposition = ($download ? 'attachment' : 'inline').'; filename="'.$this->filename($payment, $locale).'"';

        return response($this->render($payment, $locale), 200, [
            'Content-Type' => 'application/pdf',
            'Content-Disposition' => $disposition,
            'Cache-Control' => 'private, no-store',
            'X-Robots-Tag' => 'noindex',
        ]);
    }

    /** @return array<string, mixed> */
    private function details(Payment $payment, string $locale): array
    {
        $tz = config('saas.business_timezone');
        $date = fn ($at) => $at?->timezone($tz)->locale($locale)->translatedFormat('j F Y');
        $money = fn (float $amount) => $this->money($amount, $payment->currency, $locale);
        $settings = $this->footer->all();
        $lines = fn (array $texts) => array_values(array_filter(array_map('trim', explode('|', $this->footer->localized($texts)))));

        if ($payment->isPack()) {
            $items = array_map(fn (array $line) => [
                'name' => trans_choice('billing.packs.items.'.$line['feature'], $line['amount'], ['count' => number_format($line['amount'])]),
                'detail' => null,
                'amount' => $money((float) $line['price']),
            ], $payment->packLines());
            $subtotal = (float) array_sum(array_column($payment->packLines(), 'price')) ?: (float) $payment->amount;
        } else {
            $subscription = $payment->subscription;
            $items = [[
                'name' => $payment->itemLabel($locale),
                'detail' => $subscription ? __('billing.invoice.period', ['from' => $date($subscription->starts_at), 'to' => $date($subscription->ends_at)]) : null,
                'amount' => $money((float) ($payment->original_amount ?? $payment->amount)),
            ]];
            $subtotal = (float) ($payment->original_amount ?? $payment->amount);
        }
        $discount = round($subtotal - (float) $payment->amount, 2);

        return [
            'payment' => $payment,
            'rtl' => $locale === 'ar',
            'colors' => $this->styling->all()['light'],
            'logo' => $this->logo($locale),
            'brand' => $this->branding->name($locale),
            'site' => parse_url((string) config('app.url'), PHP_URL_HOST),
            'legal' => $lines($settings['legal_text']),
            'contact' => $lines($settings['contact_text']),
            'issued' => $date($payment->paid_at),
            'refunded' => $payment->status === Payment::REFUNDED ? ($date($payment->refunded_at) ?? '—') : null,
            'method' => $payment->payment_method ? __('billing.methods.'.strtolower($payment->payment_method)) : ($payment->isTransfer() ? __('billing.invoice.transfer') : null),
            'items' => $items,
            'subtotal' => $money($subtotal),
            'discount' => $discount > 0 ? $money($discount) : null,
            'discountLabel' => $payment->promoCode ? __('billing.invoice.promo', ['code' => $payment->promoCode->code]) : __('billing.invoice.discount'),
            'saleNote' => $payment->discount_percent ? __('public.pricing.discount', ['percent' => $payment->discount_percent]) : null,
            'total' => $money((float) $payment->amount),
        ];
    }

    /**
     * An amount in Western digits on both invoices, like their numbers and dates: "49 ر.س" (read
     * right to left) or "SAR 49"; other currencies by their code.
     */
    private function money(float $amount, string $currency, string $locale): string
    {
        $number = number_format($amount, floor($amount) === $amount ? 0 : 2);

        return $locale === 'ar' ? $number.' '.($currency === 'SAR' ? 'ر.س' : $currency) : $currency.' '.$number;
    }

    /** The site's logo in this language, inlined so the PDF needs nothing from outside. */
    private function logo(string $locale): ?string
    {
        $path = ($locale === 'en' ? $this->branding->path('logo_en') : null) ?? $this->branding->path('logo');
        $disk = Branding::disk();
        if (! $path || ! $disk->exists($path)) {
            return null;
        }
        $type = match (strtolower(pathinfo($path, PATHINFO_EXTENSION))) {
            'jpg', 'jpeg' => 'image/jpeg',
            'svg' => 'image/svg+xml',
            default => 'image/png',
        };

        return 'data:'.$type.';base64,'.base64_encode((string) $disk->get($path));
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
                'plexsemi' => ['R' => 'IBMPlexSansArabic-SemiBold.ttf', 'useOTL' => 0xFF],
            ],
            'default_font' => 'plex',
            'directionality' => $locale === 'ar' ? 'rtl' : 'ltr',
        ]);
    }
}
