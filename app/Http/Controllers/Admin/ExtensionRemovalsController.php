<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\ExtensionRemoval;
use App\Models\ExtensionRemovalReason;
use App\Services\Audit\AuditLogger;
use Illuminate\Contracts\View\View;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Response;
use Illuminate\Support\Str;
use Illuminate\Validation\Rule;

/**
 * Admin → Chrome extension → Removals: why people removed the extension (the page Chrome opens
 * then), each reason counted over the last 30 days and in all, every answer with its note, and
 * the reasons the page offers: their wording and order, added or removed.
 */
class ExtensionRemovalsController extends Controller
{
    public function __construct(private readonly AuditLogger $audit) {}

    public function index(): View
    {
        $reasons = ExtensionRemovalReason::query()->withTrashed()->ordered()->get();
        $count = function (?int $days) use ($reasons): array {
            $counts = $reasons->mapWithKeys(fn (ExtensionRemovalReason $reason) => [$reason->key => 0])->all();
            ExtensionRemoval::query()->when($days, fn ($q) => $q->where('created_at', '>=', now()->subDays($days)))->pluck('reasons')
                ->each(function (array $chosen) use (&$counts): void {
                    foreach ($chosen as $key) {
                        $counts[$key] = ($counts[$key] ?? 0) + 1;
                    }
                });

            return $counts;
        };
        $all = $count(null);

        return view('admin.extension.removals', [
            // Offered now, then removed ones that answers still name.
            'reasons' => $reasons->reject(fn (ExtensionRemovalReason $reason) => $reason->trashed() && ($all[$reason->key] ?? 0) === 0)->sortBy(fn (ExtensionRemovalReason $reason) => $reason->trashed())->values(),
            'names' => $reasons->mapWithKeys(fn (ExtensionRemovalReason $reason) => [$reason->key => $reason->localized('label')])->all(),
            'month' => $count(30),
            'all' => $all,
            'total' => ['month' => ExtensionRemoval::query()->where('created_at', '>=', now()->subDays(30))->count(), 'all' => ExtensionRemoval::query()->count()],
            'answers' => ExtensionRemoval::query()->with('user')->latest('id')->paginate(30),
        ]);
    }

    public function store(Request $request): RedirectResponse
    {
        $data = $request->validate([...ExtensionRemovalReason::localizedRules('label', max: 160), 'sort_order' => ['nullable', 'integer', 'min:0', 'max:999']]);
        $key = Str::slug((string) ($data['label']['en'] ?? ''), '_') ?: 'reason';
        while (ExtensionRemovalReason::query()->withTrashed()->where('key', $key)->exists()) {
            $key = Str::limit($key, 50, '').'_'.Str::lower(Str::random(4));
        }
        $reason = ExtensionRemovalReason::query()->create([
            'key' => $key,
            'label' => array_filter($data['label']),
            'sort_order' => $data['sort_order'] ?? (int) ExtensionRemovalReason::query()->max('sort_order') + 1,
        ]);
        $this->audit->record('extension.removal_reason_added', $reason, ['key' => $key]);

        return redirect()->route('admin.extension.removals')->with('status', 'reason-added');
    }

    public function update(Request $request, ExtensionRemovalReason $reason): RedirectResponse
    {
        $data = $request->validate(ExtensionRemovalReason::localizedRules('label', max: 160));
        $reason->update(['label' => array_filter($data['label'])]);
        $this->audit->record('extension.removal_reason_updated', $reason, ['key' => $reason->key]);

        return redirect()->route('admin.extension.removals')->with('status', 'reason-saved');
    }

    /** The reasons on the page in the order staff dragged them to. */
    public function order(Request $request): Response
    {
        $data = $request->validate([
            'ids' => ['required', 'array', 'min:1'],
            'ids.*' => ['integer', 'distinct', Rule::exists('extension_removal_reasons', 'id')->whereNull('deleted_at')],
        ]);
        foreach (array_values($data['ids']) as $position => $id) {
            ExtensionRemovalReason::query()->whereKey($id)->update(['sort_order' => $position]);
        }
        $this->audit->record('extension.removal_reasons_reordered', metadata: ['ids' => $data['ids']]);

        return response()->noContent();
    }

    /** Off the page; answers that chose it keep its name. */
    public function destroy(ExtensionRemovalReason $reason): RedirectResponse
    {
        $reason->delete();
        $this->audit->record('extension.removal_reason_removed', $reason, ['key' => $reason->key]);

        return redirect()->route('admin.extension.removals')->with('status', 'reason-removed');
    }

    /** Back on the page. */
    public function restore(int $reason): RedirectResponse
    {
        $record = ExtensionRemovalReason::query()->onlyTrashed()->findOrFail($reason);
        $record->restore();
        $this->audit->record('extension.removal_reason_restored', $record, ['key' => $record->key]);

        return redirect()->route('admin.extension.removals')->with('status', 'reason-restored');
    }
}
