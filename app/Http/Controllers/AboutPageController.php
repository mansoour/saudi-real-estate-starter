<?php

namespace App\Http\Controllers;

use App\Models\ForumThread;
use App\Models\Page;
use App\Models\Plan;
use App\Models\Post;
use App\Models\User;
use Illuminate\Contracts\View\View;
use Illuminate\Support\Facades\Cache;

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

        return view('public.about', ['stats' => Cache::remember('saas.home.stats.v1', 600, fn (): array => [
            'members' => User::query()->whereDoesntHave('roles')->count(),
            'threads' => ForumThread::query()->count(),
            'posts' => Post::query()->published()->count(),
            'plans' => Plan::query()->where('is_public', true)->count(),
        ])]);
    }
}
