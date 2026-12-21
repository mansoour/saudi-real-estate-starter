<?php

namespace App\Http\Controllers;

use App\Models\Page;
use App\Support\SiteStats;
use Illuminate\Contracts\View\View;

/**
 * About us: who the team is and why the product exists, live counts, what it offers, how it
 * works, and what it stands for. A published page edited in administration with the address
 * "about" replaces it.
 */
class AboutPageController extends Controller
{
    public function __invoke(): View
    {
        if ($page = Page::query()->published()->where('slug', 'about')->first()) {
            return view('public.page', ['page' => $page]);
        }

        return view('public.about', ['stats' => SiteStats::all()]);
    }
}
