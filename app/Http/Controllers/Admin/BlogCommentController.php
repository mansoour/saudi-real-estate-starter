<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\BlogComment;
use App\Services\Audit\AuditLogger;
use Illuminate\Contracts\View\View;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;

/**
 * Comments on blog posts: those waiting for review first; approve, hide or delete them,
 * one at a time or several together.
 */
class BlogCommentController extends Controller
{
    public function __construct(private readonly AuditLogger $audit) {}

    public function index(Request $request): View
    {
        $status = $request->validate(['status' => ['nullable', Rule::in(BlogComment::STATUSES)]])['status'] ?? 'pending';

        return view('admin.blog.comments.index', [
            'status' => $status,
            'comments' => BlogComment::query()->where('status', $status)->with(['post:id,title,slug,locale', 'user:id,name,email'])->latest()->paginate(30)->withQueryString(),
            'counts' => BlogComment::query()->selectRaw('status, count(*) as total')->groupBy('status')->pluck('total', 'status'),
        ]);
    }

    public function bulk(Request $request): RedirectResponse
    {
        $data = $request->validate([
            'action' => ['required', Rule::in(['approved', 'hidden', 'delete'])],
            'ids' => ['required', 'array', 'max:200'],
            'ids.*' => ['integer'],
        ]);

        $query = BlogComment::query()->whereKey($data['ids']);
        $count = $data['action'] === 'delete' ? $query->delete() : $query->update(['status' => $data['action']]);
        $this->audit->record('blog.comments_'.$data['action'], null, ['count' => $count]);

        return back()->with('status', 'comments-'.$data['action'])->with('count', $count);
    }
}
