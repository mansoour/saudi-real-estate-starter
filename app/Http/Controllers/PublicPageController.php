<?php

namespace App\Http\Controllers;

use App\Models\Page;
use App\Support\SitePages;
use Illuminate\Contracts\View\View;
use Illuminate\Http\Request;

/**
 * Content pages: a published page edited in administration, else the built-in page with
 * the same address.
 */
class PublicPageController extends Controller
{
    public function __invoke(Request $request, string $slug): View
    {
        // A custom version of a site page shows on that page only, not at /pages/….
        abort_if($request->routeIs('pages.show') && isset(SitePages::PAGES[$slug]), 404);

        $page = Page::query()->published()->where('slug', $slug)->first();

        if ($page) {
            return view('public.page', ['page' => $page]);
        }

        abort_unless(isset(Page::BUILT_IN[$slug]), 404);

        return view(Page::BUILT_IN[$slug]);
    }
}
