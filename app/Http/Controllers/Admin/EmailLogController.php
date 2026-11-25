<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\EmailLog;
use Illuminate\Contracts\View\View;
use Illuminate\Http\Request;

/**
 * Sent emails with their delivery history, filterable by status, type and recipient.
 */
class EmailLogController extends Controller
{
    public function index(Request $request): View
    {
        $filters = $request->validate([
            'q' => ['nullable', 'string', 'max:100'],
            'status' => ['nullable', 'in:problems,'.implode(',', EmailLog::STATUSES)],
            'kind' => ['nullable', 'string', 'max:100'],
        ]);

        $logs = EmailLog::query()
            ->when($filters['q'] ?? null, fn ($query, $search) => $query->where(fn ($query) => $query->where('to', 'like', "%{$search}%")->orWhere('subject', 'like', "%{$search}%")))
            ->when($filters['status'] ?? null, fn ($query, $status) => $status === 'problems' ? $query->whereIn('status', EmailLog::PROBLEMS) : $query->where('status', $status))
            ->when($filters['kind'] ?? null, fn ($query, $kind) => $query->where('kind', $kind))
            ->latest('sent_at')->latest('id')
            ->paginate(50)->withQueryString();

        return view('admin.emails.index', [
            'logs' => $logs,
            'filters' => $filters,
            'kinds' => EmailLog::query()->whereNotNull('kind')->distinct()->orderBy('kind')->pluck('kind'),
            'counts' => EmailLog::query()->where('sent_at', '>=', now()->subDays(30))->selectRaw('status, count(*) as total')->groupBy('status')->pluck('total', 'status')->all(),
            'webhookConfigured' => filled(config('services.resend.webhook_secret')),
        ]);
    }

    public function show(EmailLog $email): View
    {
        return view('admin.emails.show', ['log' => $email->load('user')]);
    }
}
