<?php

namespace App\Http\Controllers;

use App\Branding\Homepage;
use App\Models\Faq;
use App\Models\Page;
use App\Support\SiteStats;
use Illuminate\Contracts\View\View;

/**
 * About us: who the office is, its figures, its story, its services, its promise, how it
 * works and the common questions. A published page edited in administration with the address
 * "about" replaces it.
 */
class AboutPageController extends Controller
{
    public function __invoke(Homepage $homepage): View
    {
        if ($page = Page::query()->published()->where('slug', 'about')->first()) {
            return view('public.page', ['page' => $page]);
        }

        return view('public.about', [
            'homepage' => $homepage,
            'stats' => SiteStats::all(),
            'byCity' => SiteStats::byCity(),
            // The first five questions (the help page has them all, with their search markup).
            'faqs' => Faq::query()->shown()->limit(5)->get(),
        ]);
    }
}
