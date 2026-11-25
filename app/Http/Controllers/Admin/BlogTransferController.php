<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\Post;
use App\Services\Audit\AuditLogger;
use App\Services\Blog\PostTransfer;
use Illuminate\Contracts\View\View;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use RuntimeException;
use Symfony\Component\HttpFoundation\BinaryFileResponse;

/**
 * Moving posts between sites: download posts as a .zip on one (written locally) and
 * import it on the other (the server). Importing never changes a published post.
 */
class BlogTransferController extends Controller
{
    public function __construct(private readonly PostTransfer $transfer, private readonly AuditLogger $audit) {}

    public function show(): View
    {
        return view('admin.blog.transfer', [
            'counts' => ['published' => Post::query()->where('status', 'published')->count(), 'draft' => Post::query()->where('status', 'draft')->count()],
        ]);
    }

    /** The chosen posts (or every post, or every post with a status) as a .zip. */
    public function export(Request $request): BinaryFileResponse
    {
        $data = $request->validate([
            'ids' => ['nullable', 'array', 'max:500'],
            'ids.*' => ['integer'],
            'status' => ['nullable', 'in:all,'.implode(',', Post::STATUSES)],
        ]);

        $posts = Post::query()
            ->when($data['ids'] ?? null, fn ($query, array $ids) => $query->whereKey($ids))
            ->when(($data['status'] ?? 'all') !== 'all', fn ($query) => $query->where('status', $data['status']))
            ->orderBy('id')->limit(500)->get();
        $this->audit->record('blog.exported', null, ['count' => $posts->count()]);

        return response()->download($this->transfer->export($posts), 'saas-blog-'.now()->format('Y-m-d-His').'.zip')->deleteFileAfterSend();
    }

    public function import(Request $request): RedirectResponse
    {
        $data = $request->validate([
            'file' => ['required', 'file', 'mimes:zip', 'max:51200'],
            'as_drafts' => ['boolean'],
            'update_drafts' => ['boolean'],
        ]);

        try {
            $result = $this->transfer->import($data['file']->getRealPath(), $request->user(), $request->boolean('as_drafts'), $request->boolean('update_drafts'));
        } catch (RuntimeException) {
            return back()->withErrors(['file' => __('admin.blog.transfer.invalid')]);
        }

        $this->audit->record('blog.imported', null, ['created' => count($result['created']), 'updated' => count($result['updated']), 'skipped' => count($result['skipped'])]);

        return redirect()->route('admin.blog.transfer')->with('import_result', $result);
    }
}
