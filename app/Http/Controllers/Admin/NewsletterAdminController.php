<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\NewsletterSubscriber;
use App\Services\Audit\AuditLogger;
use App\Support\CsvCell;
use Illuminate\Contracts\View\View;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\StreamedResponse;

/**
 * Everyone on the newsletter list in one place: members and visitors, active, waiting for
 * confirmation or unsubscribed, with where they subscribed. Exportable as CSV.
 */
class NewsletterAdminController extends Controller
{
    public function index(Request $request): View
    {
        $filters = $request->validate(['kind' => ['nullable', 'in:members,visitors'], 'status' => ['nullable', 'in:active,pending,unsubscribed'], 'q' => ['nullable', 'string', 'max:100']]);

        return view('admin.newsletter.index', [
            'subscribers' => $this->filtered($filters)->with('user')->latest()->paginate(50)->withQueryString(),
            'filters' => $filters,
            'counts' => [
                'active' => NewsletterSubscriber::query()->active()->count(),
                'members' => NewsletterSubscriber::query()->active()->whereNotNull('user_id')->count(),
                'visitors' => NewsletterSubscriber::query()->active()->whereNull('user_id')->count(),
                'pending' => NewsletterSubscriber::query()->whereNull('confirmed_at')->whereNull('unsubscribed_at')->count(),
                'unsubscribed' => NewsletterSubscriber::query()->whereNotNull('unsubscribed_at')->count(),
                'last_30_days' => NewsletterSubscriber::query()->active()->where('confirmed_at', '>=', now()->subDays(30))->count(),
            ],
        ]);
    }

    public function export(Request $request, AuditLogger $audit): StreamedResponse
    {
        $filters = $request->validate(['kind' => ['nullable', 'in:members,visitors'], 'status' => ['nullable', 'in:active,pending,unsubscribed'], 'q' => ['nullable', 'string', 'max:100']]);
        $rows = $this->filtered($filters)->with('user')->oldest()->get();
        $audit->record('newsletter.exported', metadata: ['rows' => $rows->count(), 'filters' => $filters]);

        return response()->streamDownload(function () use ($rows): void {
            $out = fopen('php://output', 'w');
            fwrite($out, "\xEF\xBB\xBF"); // so spreadsheet apps read Arabic names correctly
            fputcsv($out, ['email', 'name', 'kind', 'status', 'source', 'language', 'subscribed_at', 'unsubscribed_at']);
            foreach ($rows as $row) {
                fputcsv($out, [CsvCell::safe($row->email), CsvCell::safe($row->user?->name), $row->user_id ? 'member' : 'visitor', $row->status(), $row->source, $row->locale,
                    $row->confirmed_at?->toIso8601String(), $row->unsubscribed_at?->toIso8601String()]);
            }
            fclose($out);
        }, 'saas-newsletter-'.now(config('saas.business_timezone'))->format('Y-m-d').'.csv', ['Content-Type' => 'text/csv; charset=UTF-8']);
    }

    /**
     * @param  array<string, string|null>  $filters
     * @return Builder<NewsletterSubscriber>
     */
    private function filtered(array $filters): Builder
    {
        return NewsletterSubscriber::query()
            ->when(($filters['kind'] ?? null) === 'members', fn ($q) => $q->whereNotNull('user_id'))
            ->when(($filters['kind'] ?? null) === 'visitors', fn ($q) => $q->whereNull('user_id'))
            ->when(($filters['status'] ?? null) === 'active', fn ($q) => $q->active())
            ->when(($filters['status'] ?? null) === 'pending', fn ($q) => $q->whereNull('confirmed_at')->whereNull('unsubscribed_at'))
            ->when(($filters['status'] ?? null) === 'unsubscribed', fn ($q) => $q->whereNotNull('unsubscribed_at'))
            ->when($filters['q'] ?? null, fn ($q, string $term) => $q->where('email', 'like', '%'.$term.'%'));
    }
}
