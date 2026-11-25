<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\AiCall;
use App\Models\User;
use App\Services\Ai\AiPricing;
use App\Services\Ai\GeminiClient;
use Illuminate\Contracts\View\View;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\Rule;

/**
 * Admin → Usage → AI costs: every AI call with its feature, member, model, tokens and cost in
 * USD (failed calls too), totals for today, this month and all time, cost by feature, day and
 * member for the chosen filters, and the prices costs are worked out with. Days are Riyadh days.
 */
class AiCostController extends Controller
{
    public function index(Request $request, AiPricing $pricing, GeminiClient $ai): View
    {
        $filters = $request->validate([
            'from' => ['nullable', 'date'],
            'to' => ['nullable', 'date'],
            'feature' => ['nullable', Rule::in(AiCall::FEATURES)],
            'status' => ['nullable', Rule::in([AiCall::OK, AiCall::FAILED])],
            'model' => ['nullable', 'string', 'max:100'],
            'member' => ['nullable', 'string', 'max:190'],
        ]);
        $zone = config('saas.business_timezone');
        $now = now($zone);
        $filtered = fn (): Builder => $this->filtered($filters, $zone);
        $sum = fn (Builder $query): array => [
            'cost' => (float) (clone $query)->sum('cost_usd'),
            'calls' => (clone $query)->count(),
            'failed' => (clone $query)->where('status', AiCall::FAILED)->count(),
        ];
        // Riyadh is UTC+3 all year, so a Riyadh day is the UTC time plus three hours.
        $day = DB::connection()->getDriverName() === 'sqlite' ? "date(created_at, '+3 hours')" : 'DATE(DATE_ADD(created_at, INTERVAL 3 HOUR))';

        return view('admin.ai-costs.index', [
            'filters' => $filters,
            'totals' => [
                'today' => $sum(AiCall::query()->where('created_at', '>=', $now->copy()->startOfDay()->utc())),
                'month' => $sum(AiCall::query()->where('created_at', '>=', $now->copy()->startOfMonth()->utc())),
                'all' => $sum(AiCall::query()),
            ],
            'selected' => $sum($filtered()),
            'byFeature' => $filtered()->groupBy('feature')
                ->selectRaw('feature, count(*) as calls, sum(case when status = ? then 1 else 0 end) as failed, sum(input_tokens) as input_tokens, sum(output_tokens + thinking_tokens) as output_tokens, sum(cost_usd) as cost', [AiCall::FAILED])
                ->orderByDesc('cost')->get(),
            'byDay' => $filtered()->groupByRaw($day)->selectRaw("{$day} as day, count(*) as calls, sum(cost_usd) as cost")
                ->orderByRaw("{$day} desc")->limit(31)->get(),
            'byMember' => $filtered()->whereNotNull('user_id')->groupBy('user_id')
                ->selectRaw('user_id, count(*) as calls, sum(cost_usd) as cost')->orderByDesc('cost')->limit(10)->with('user')->get(),
            'calls' => $filtered()->with('user')->latest('id')->paginate(50)->withQueryString(),
            'models' => AiCall::query()->distinct()->orderBy('model_version')->pluck('model_version')->filter()->values(),
            'model' => [
                'setting' => $ai->model(),
                'latest' => AiCall::query()->whereNotNull('model_version')->where('operation', '!=', 'embed')->latest('id')->value('model_version'),
                'embedding' => GeminiClient::EMBEDDING_MODEL,
            ],
            'prices' => $pricing->all(),
            'unpriced' => AiCall::query()->where('status', AiCall::OK)->whereNull('cost_usd')->distinct()->pluck('model_version')->filter()->values(),
        ]);
    }

    /** Saves the prices (USD) and works out the cost of earlier calls that had none. */
    public function prices(Request $request, AiPricing $pricing): RedirectResponse
    {
        $data = $request->validate([
            'prices' => ['required', 'array', 'max:30'],
            'prices.*.model' => ['nullable', 'string', 'max:100', 'regex:/^[A-Za-z0-9._\-\/]+$/'],
            'prices.*.input' => ['nullable', 'numeric', 'min:0', 'max:1000'],
            'prices.*.output' => ['nullable', 'numeric', 'min:0', 'max:1000'],
            'prices.*.search' => ['nullable', 'numeric', 'min:0', 'max:1000'],
        ]);
        $prices = collect($data['prices'])->filter(fn (array $row) => filled($row['model'] ?? null))
            ->mapWithKeys(fn (array $row) => [strtolower($row['model']) => ['input' => $row['input'] ?? 0, 'output' => $row['output'] ?? 0, 'search' => $row['search'] ?? 0]])->all();
        $pricing->save($prices, $request->user());

        return redirect()->route('admin.ai-costs.index')->with('status', 'ai-prices-saved');
    }

    /**
     * @param  array<string, string|null>  $filters
     * @return Builder<AiCall>
     */
    private function filtered(array $filters, string $zone): Builder
    {
        $member = trim((string) ($filters['member'] ?? ''));

        return AiCall::query()
            ->when($filters['from'] ?? null, fn (Builder $q, string $from) => $q->where('created_at', '>=', Carbon::parse($from, $zone)->startOfDay()->utc()))
            ->when($filters['to'] ?? null, fn (Builder $q, string $to) => $q->where('created_at', '<=', Carbon::parse($to, $zone)->endOfDay()->utc()))
            ->when($filters['feature'] ?? null, fn (Builder $q, string $feature) => $q->where('feature', $feature))
            ->when($filters['status'] ?? null, fn (Builder $q, string $status) => $q->where('status', $status))
            ->when($filters['model'] ?? null, fn (Builder $q, string $model) => $q->where('model_version', $model))
            ->when($member !== '', fn (Builder $q) => $q->whereIn('user_id', ctype_digit($member)
                ? [(int) $member]
                : User::query()->where('email', 'like', '%'.addcslashes($member, '%_\\').'%')->orWhere('name', 'like', '%'.addcslashes($member, '%_\\').'%')->select('id')));
    }
}
