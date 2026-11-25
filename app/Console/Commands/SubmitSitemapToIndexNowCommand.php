<?php

namespace App\Console\Commands;

use App\Http\Controllers\SitemapController;
use App\Services\Seo\IndexNow;
use Illuminate\Console\Attributes\Description;
use Illuminate\Console\Attributes\Signature;
use Illuminate\Console\Command;

#[Signature('saas:indexnow-sitemap')]
#[Description('Tell search engines (IndexNow) about every address in the sitemap, e.g. once after a deploy')]
class SubmitSitemapToIndexNowCommand extends Command
{
    public function handle(IndexNow $indexNow): int
    {
        preg_match_all('#<loc>([^<]+)</loc>#', (string) app(SitemapController::class)->sitemap()->getContent(), $matches);
        $urls = array_map(fn (string $url) => html_entity_decode($url, ENT_XML1), $matches[1]);

        if (! $indexNow->enabled()) {
            $this->warn('Only the live site sends to IndexNow; '.count($urls).' addresses found.');

            return self::SUCCESS;
        }

        $accepted = $indexNow->submit($urls);
        $this->line(($accepted ? 'Sent ' : 'Not accepted: ').count($urls).' addresses (key file: '.route('indexnow.key').').');

        return $accepted ? self::SUCCESS : self::FAILURE;
    }
}
