<?php

namespace App\Services\Projects;

use App\Billing\Money;
use App\Branding\Branding;
use App\Branding\Styling;
use App\Models\Project;
use App\Settings\SettingsService;
use App\Support\MobileNumber;
use Illuminate\Support\Facades\App;
use Illuminate\Support\Facades\File;
use Illuminate\Support\Facades\Storage;
use Mpdf\Config\ConfigVariables;
use Mpdf\Config\FontVariables;
use Mpdf\Mpdf;
use Symfony\Component\HttpFoundation\Response;

/**
 * A project's plan PDF made from its own data when staff have not uploaded one: a cover in the
 * site's colours, the story and features, the plan drawn from its template with the status of every
 * plot, the areas, the list of plots or units with their prices, pictures and how to get in touch.
 * Drawn with mPDF in IBM Plex Sans Arabic (and the riyal sign's own font), kept until the project
 * or its plots change.
 */
class ProjectBrochure
{
    /** Bumped when the design changes, so older copies are made again. */
    private const VERSION = 'v2';

    public function __construct(
        private readonly Branding $branding,
        private readonly Styling $styling,
        private readonly SettingsService $settings,
    ) {}

    /** The PDF, from the copy kept for this version of the project, else made now. */
    public function response(Project $project, string $locale): Response
    {
        $locale = in_array($locale, ['ar', 'en'], true) ? $locale : 'ar';
        $project->loadMissing(['plots', 'images']);
        $stamp = md5(implode('|', [self::VERSION, $locale, $project->updated_at?->timestamp, $project->plots->max('updated_at')?->timestamp, $project->plots->count(), $project->images->pluck('id')->implode(',')]));
        $path = 'projects/'.$project->id.'/plan-'.$locale.'-'.$stamp.'.pdf';
        $disk = Storage::disk(Project::DISK);
        if (! $disk->exists($path)) {
            foreach ($disk->files('projects/'.$project->id) as $old) {
                if (str_starts_with(basename($old), 'plan-'.$locale.'-')) {
                    $disk->delete($old);
                }
            }
            $disk->put($path, $this->pdf($project, $locale));
        }

        return $disk->download($path, $project->slug.'-'.$locale.'.pdf', ['Content-Type' => 'application/pdf', 'Cache-Control' => 'public, max-age=3600']);
    }

    /** The PDF's bytes. */
    public function pdf(Project $project, string $locale): string
    {
        $previous = App::getLocale();
        App::setLocale($locale);

        try {
            $html = view('projects.brochure-pdf', $this->details($project->loadMissing(['plots', 'images']), $locale))->render();
            $pdf = $this->mpdf($locale);
            $pdf->SetTitle((string) $project->localized('title', $locale));
            $pdf->SetAuthor($this->branding->name($locale));
            // The cover is a full-bleed page painted in the brand colour. The body pages then get the
            // usual margins and a footer. An @page :first rule would stop mPDF printing the footer
            // after the next page break, so the cover is painted directly instead.
            [$cover, $body] = explode('<!--BODY-->', $html, 2) + [1 => ''];
            $styles = preg_match('/<style>.*?<\/style>/s', $cover, $css) ? $css[0] : '';
            $colour = preg_match('/<!--COVER:#?([0-9a-fA-F]{6})-->/', $cover, $hex) ? $hex[1] : '094F33';
            $pdf->AddPage();
            $pdf->SetFillColor(...array_map('hexdec', str_split($colour, 2)));
            $pdf->Rect(0, 0, $pdf->w, $pdf->h, 'F');
            $pdf->WriteHTML($cover);
            $pdf->AddPageByArray(['margin-left' => 16, 'margin-right' => 16, 'margin-top' => 16, 'margin-bottom' => 20, 'margin-header' => 0, 'margin-footer' => 8]);
            $site = (string) parse_url((string) config('app.url'), PHP_URL_HOST);
            $start = $locale === 'ar' ? 'right' : 'left';
            $end = $locale === 'ar' ? 'left' : 'right';
            $pdf->SetHTMLFooter('<table width="100%" style="border-top: .2mm solid #EBDFCB; font-family: plex; font-size: 7.5pt; color: #5B655F;"><tr>'
                .'<td style="padding-top: 2mm; text-align: '.$start.';">'.e($this->branding->name($locale)).' · '.e((string) $project->localized('title', $locale)).'</td>'
                .'<td style="padding-top: 2mm; text-align: '.$end.';"><span dir="ltr">'.e($site).'</span> · {PAGENO}</td>'
                .'</tr></table>');
            $pdf->WriteHTML($styles.$body);

            return $pdf->Output('', 'S');
        } finally {
            App::setLocale($previous);
        }
    }

    /** @return array<string, mixed> */
    private function details(Project $project, string $locale): array
    {
        $number = fn ($value) => number_format((float) $value, floor((float) $value) === (float) $value ? 0 : 2);
        $currency = (string) config('saas.currency', 'SAR');
        $plots = $project->plots;
        $areas = $plots->groupBy(fn ($plot) => $plot->area !== null ? (string) (float) $plot->area : '—')
            ->map(function ($group, $area) use ($number, $currency) {
                $from = $group->where('status', '!=', 'sold')->whereNotNull('price')->min('price');

                return ['area' => $area, 'count' => $group->count(), 'available' => $group->where('status', 'available')->count(),
                    'from' => $from !== null ? $number($from)."\u{00A0}".Money::symbol($currency) : null];
            })
            ->sortBy('area')->values()->all();
        $phone = (string) $this->settings->get('contact.phone');

        return [
            'project' => $project,
            'rtl' => $locale === 'ar',
            'colors' => $this->styling->all()['light'],
            'brand' => $this->branding->name($locale),
            'logo' => $this->svg('images/brand/'.($locale === 'en' ? 'full-color-en.svg' : 'full-color.svg')),
            'logoReverse' => $this->svg('images/brand/'.($locale === 'en' ? 'full-reverse-en.svg' : 'full-reverse.svg')),
            'title' => (string) $project->localized('title', $locale),
            'kind' => __('projects.kinds.'.$project->kind),
            'noun' => __('projects.nouns.'.$project->kind),
            'nounMany' => __('projects.nouns_many.'.$project->kind),
            'location' => $project->locationLabel(),
            'description' => (string) $project->localized('description', $locale),
            'features' => $project->featureList(),
            'counts' => $project->counts(),
            'total' => $plots->count(),
            'smallest' => $project->smallestAvailableArea(),
            'areas' => $areas,
            'table' => $project->planTable(),
            'layout' => $project->planLayout(),
            'plots' => $plots->map(fn ($plot) => [
                'number' => $plot->number,
                'area' => $plot->area !== null ? $number($plot->area) : '—',
                'price' => $plot->price !== null ? $number($plot->price)."\u{00A0}".Money::symbol($currency) : null,
                'status' => $plot->status,
            ])->all(),
            'hasPrices' => $plots->whereNotNull('price')->isNotEmpty(),
            'images' => $project->images->take(5)->map(fn ($image) => $this->jpeg($image->path))->filter()->values()->all(),
            'phone' => $phone !== '' ? MobileNumber::local($phone) : null,
            'whatsapp' => $this->settings->get('contact.whatsapp'),
            'email' => $this->settings->get('contact.email'),
            'fal' => $this->settings->get('contact.fal_licence'),
            'url' => $project->url(),
            'site' => parse_url((string) config('app.url'), PHP_URL_HOST),
            'mapLink' => $project->mapLink(),
            'number' => $number,
            'date' => now(config('saas.business_timezone'))->locale($locale)->translatedFormat('j F Y'),
        ];
    }

    /** A picture as a JPEG data address (mPDF does not read WebP), at most 1600 pixels wide. */
    private function jpeg(string $path): ?string
    {
        $bytes = Storage::disk(Project::DISK)->get($path);
        $image = $bytes ? @imagecreatefromstring($bytes) : false;
        if (! $image) {
            return null;
        }
        if (imagesx($image) > 1600) {
            $image = imagescale($image, 1600);
        }
        ob_start();
        imagejpeg($image, null, 82);

        return 'data:image/jpeg;base64,'.base64_encode((string) ob_get_clean());
    }

    private function svg(string $file): ?string
    {
        $path = public_path($file);

        return is_file($path) ? 'data:image/svg+xml;base64,'.base64_encode((string) file_get_contents($path)) : null;
    }

    private function mpdf(string $locale): Mpdf
    {
        $temp = storage_path('app/mpdf');
        File::ensureDirectoryExists($temp);

        return new Mpdf([
            'mode' => 'utf-8',
            'format' => 'A4',
            'margin_left' => 0, 'margin_right' => 0, 'margin_top' => 0, 'margin_bottom' => 0, 'margin_header' => 0, 'margin_footer' => 0,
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
