<?php

namespace App\Support;

use App\Branding\Branding;
use App\Models\Page;
use App\Models\Post;
use App\Models\Property;
use Illuminate\Http\Request;
use Illuminate\Routing\Route;
use Illuminate\Support\Facades\Route as Router;
use Throwable;

/**
 * A visited page's title for staff, from its path ("/blog/getting-started" → the post's
 * title, "/app/tasks" → "Tasks"), in the current language. The site's own pages use their (admin-edited) titles; a path it does not know
 * is shown as itself. Remembered per path for the request.
 */
class PageTitles
{
    /** App pages (/app/…) by their first segment => translation key: the names in the app's own menu (resources/app/src/router). */
    private const APP_PAGES = [
        '' => 'app.tabs.home', 'start' => 'app.onboarding.title', 'tasks' => 'app.tabs.tasks',
        'devices' => 'app.tabs.devices', 'assistant' => 'app.tabs.assistant',
    ];

    /** @var array<string, string> */
    private array $titles = [];

    public function __construct(private readonly SitePages $pages) {}

    public function for(?string $path): string
    {
        $path = '/'.ltrim((string) parse_url((string) $path, PHP_URL_PATH), '/');

        return $this->titles[$path] ??= $this->resolve($path) ?: $path;
    }

    private function resolve(string $path): ?string
    {
        try {
            $route = Router::getRoutes()->match(Request::create($path, 'GET'));
        } catch (Throwable) {
            return null;
        }

        $name = (string) $route->getName();

        return match ($name) {
            'login' => __('auth.login.title'),
            'register' => __('auth.register.title'),
            'properties.show' => ($route->parameter('property') instanceof Property ? $route->parameter('property') : Property::query()->where('slug', (string) $route->parameter('property'))->first())?->localized('title'),
            'blog.show' => Post::query()->where('slug', urldecode((string) $route->parameter('slug')))->value('title'),
            'pages.show' => Page::query()->where('slug', $route->parameter('slug'))->first()?->localized('title'),
            'dashboard' => $this->appPage((string) $route->parameter('path')),
            default => $this->sitePage($name, $route),
        };
    }

    /** A page of the app, by its section. */
    private function appPage(string $path): ?string
    {
        $segments = explode('/', trim($path, '/'));
        $key = self::APP_PAGES[$segments[0]] ?? null;

        return $key ? __($key) : null;
    }

    /** One of the site's own pages, by its title in administration or its built-in one. */
    private function sitePage(string $name, Route $route): ?string
    {
        if ($name === 'home') {
            return __('ui.nav.home');
        }
        foreach (SitePages::PAGES as $key => [$routeName, $prefix]) {
            if ($routeName === $name || ($key === 'about' && $name === 'how-it-works')) {
                $builtIn = __($prefix.'title', ['brand' => app(Branding::class)->name()]);

                $fallback = __('ui.nav.'.$key);

                // A page without a title of its own or a menu name shows as its address.
                return $this->pages->title($key, is_string($builtIn) && $builtIn !== $prefix.'title' ? $builtIn : ($fallback !== 'ui.nav.'.$key ? (string) $fallback : ''));
            }
        }

        return null;
    }
}
