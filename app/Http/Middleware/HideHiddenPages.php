<?php

namespace App\Http\Middleware;

use App\Enums\Permission;
use App\Support\SitePages;
use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

/**
 * Pages hidden under Admin → Pages answer "not found" to visitors and members. Staff who
 * manage pages still open them, to check one before showing it again.
 */
class HideHiddenPages
{
    public function __construct(private readonly SitePages $pages) {}

    public function handle(Request $request, Closure $next): Response
    {
        if ($this->pages->hiddenFor($request) !== null && ! $request->user()?->can(Permission::PagesManage->value)) {
            abort(404);
        }

        return $next($request);
    }
}
