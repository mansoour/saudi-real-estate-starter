<?php

namespace App\Http\Middleware;

use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

/**
 * www.example.com sends every request to the same address on the main host (APP_URL), with a
 * permanent redirect, so search engines and visitors see one site. Cloudflare can do the same
 * before the request arrives; this covers it when it does not.
 */
class RedirectWwwToMainHost
{
    public function handle(Request $request, Closure $next): Response
    {
        $main = (string) parse_url((string) config('app.url'), PHP_URL_HOST);

        if ($main !== '' && strtolower($request->getHost()) === 'www.'.strtolower($main)) {
            $target = rtrim((string) config('app.url'), '/').$request->getRequestUri();

            // A form sent to www keeps its method and body (308); a page is moved for good (301).
            return redirect()->away($target, $request->isMethodSafe() ? 301 : 308);
        }

        return $next($request);
    }
}
