<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\ForumReport;
use App\Services\Community\ForumService;
use Illuminate\Contracts\View\View;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;

/**
 * Posts members reported, grouped by post: moderators keep the post (dismiss) or remove it.
 */
class ForumReportController extends Controller
{
    public function index(Request $request): View
    {
        $resolved = $request->query('show') === 'resolved';

        return view('admin.forums.reports', [
            'reports' => ForumReport::query()
                ->with(['post.author.memberProfile', 'post.thread', 'comment.author.memberProfile', 'comment.profile', 'reporter'])
                ->when($resolved, fn ($q) => $q->whereNotNull('resolved_at'), fn ($q) => $q->whereNull('resolved_at'))
                ->latest()
                ->paginate(30)
                ->withQueryString(),
            'resolved' => $resolved,
        ]);
    }

    public function resolve(Request $request, ForumReport $report, ForumService $forums): RedirectResponse
    {
        $data = $request->validate(['resolution' => ['required', Rule::in(ForumReport::RESOLUTIONS)]]);
        $forums->resolveReport($request->user(), $report, $data['resolution']);

        return redirect()->route('admin.forums.reports')->with('status', 'resolved');
    }
}
