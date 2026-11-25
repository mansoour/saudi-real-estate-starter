<?php

namespace App\Http\Controllers;

use App\Branding\Hero;
use App\Branding\Homepage;
use App\Models\ForumThread;
use App\Models\Plan;
use App\Models\Post;
use App\Models\Testimonial;
use App\Models\User;
use Illuminate\Contracts\View\View;
use Illuminate\Support\Facades\Cache;

/**
 * The home page: the animated hero (or the plain introduction when it is off), what the
 * product does, live counts, how it works, plans, reviews, the community and common
 * questions. Each section can be switched off and reworded in Admin -> Homepage.
 */
class HomePageController extends Controller
{
    /** How long the counts are kept, in seconds. */
    private const STATS_SECONDS = 600;

    public function __invoke(Hero $hero, Homepage $homepage): View
    {
        return view('public.home', [
            'homepage' => $homepage,
            'hero' => $hero->forPage(app()->getLocale()),
            'heroLogo' => $hero->all()['logo'],
            'banner' => $homepage->enabled('banner') ? $homepage->banner(app()->getLocale()) : null,
            'plans' => $homepage->enabled('pricing') ? Plan::query()->where('is_public', true)->ordered()->with('features')->get() : collect(),
            'testimonials' => $homepage->enabled('testimonials') ? Testimonial::query()->onHome()->with('user.memberProfile')->limit(Testimonial::HOME_LIMIT)->get() : collect(),
            'stats' => $homepage->enabled('stats') ? Cache::remember('saas.home.stats.v1', self::STATS_SECONDS, fn (): array => [
                'members' => User::query()->whereDoesntHave('roles')->count(),
                'threads' => ForumThread::query()->count(),
                'posts' => Post::query()->published()->count(),
                'plans' => Plan::query()->where('is_public', true)->count(),
            ]) : [],
        ]);
    }
}
