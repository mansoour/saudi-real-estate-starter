<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Http\Requests\Admin\ListAuditLogsRequest;
use App\Models\AuditLog;
use Illuminate\Contracts\View\View;

class AuditLogController extends Controller
{
    public function index(ListAuditLogsRequest $request): View
    {
        $filters = $request->validated();

        $logs = AuditLog::query()
            ->with('actor:id,name,email')
            ->when($filters['action'] ?? null, fn ($q, $action) => $q->where('action', 'like', addcslashes($action, '%_\\').'%'))
            ->when($filters['actor'] ?? null, fn ($q, $actor) => $q->whereHas('actor', fn ($a) => $a->where('email', 'like', '%'.addcslashes($actor, '%_\\').'%')))
            ->when($filters['result'] ?? null, fn ($q, $result) => $q->where('result', $result))
            ->latest('id')
            ->paginate(25)
            ->withQueryString();

        return view('admin.audit.index', [
            'logs' => $logs,
            'filters' => $filters,
            'actions' => AuditLog::query()->distinct()->orderBy('action')->pluck('action')->groupBy(fn ($action) => strtok($action, '.'))->all(),
            'counts' => [
                'today' => AuditLog::query()->where('created_at', '>=', now()->startOfDay())->count(),
                'week' => AuditLog::query()->where('created_at', '>=', now()->subWeek())->count(),
                'failures' => AuditLog::query()->where('result', 'failure')->where('created_at', '>=', now()->subWeek())->count(),
                'staff' => AuditLog::query()->where('created_at', '>=', now()->subWeek())->whereNotNull('actor_id')->distinct()->count('actor_id'),
            ],
        ]);
    }
}
