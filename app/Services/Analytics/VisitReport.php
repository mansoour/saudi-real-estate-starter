<?php

namespace App\Services\Analytics;

use App\Models\AnalyticsPageView;
use App\Models\AnalyticsSession;
use Illuminate\Contracts\Pagination\LengthAwarePaginator;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\Request;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\Rule;

/**
 * Admin → Visits: the visits of a period (today, a range, a month, all time…), narrowed by
 * country, device, source, language or new/returning visitors — totals, a day-by-day
 * series, where they came from, what they used and the pages they opened.
 */
class VisitReport
{
    public const PERIODS = ['today', 'yesterday', '7d', '30d', '90d', 'this_month', 'last_month', 'this_year', 'all', 'custom'];

    /** What each breakdown groups the visits by. */
    public const BREAKDOWNS = ['country', 'source', 'referrer', 'utm_campaign', 'device', 'browser', 'os', 'locale', 'browser_language', 'landing_path', 'exit_path'];

    /**
     * @return array{period: string, from: ?string, to: ?string, country: ?string, device: ?string, source: ?string, locale: ?string, visitor: ?string}
     */
    public function filters(Request $request): array
    {
        $data = $request->validate([
            'period' => ['nullable', Rule::in(self::PERIODS)],
            'from' => ['nullable', 'date_format:Y-m-d', 'required_if:period,custom'],
            'to' => ['nullable', 'date_format:Y-m-d', 'after_or_equal:from'],
            'country' => ['nullable', 'string', 'size:2', 'alpha'],
            'device' => ['nullable', Rule::in(AnalyticsSession::DEVICES)],
            'source' => ['nullable', Rule::in(AnalyticsSession::SOURCES)],
            'locale' => ['nullable', 'string', 'max:10', 'alpha_dash'],
            'visitor' => ['nullable', Rule::in(['new', 'returning'])],
        ]);

        return [
            'period' => $data['period'] ?? '30d',
            'from' => $data['from'] ?? null,
            'to' => $data['to'] ?? null,
            'country' => isset($data['country']) ? strtoupper($data['country']) : null,
            'device' => $data['device'] ?? null,
            'source' => $data['source'] ?? null,
            'locale' => $data['locale'] ?? null,
            'visitor' => $data['visitor'] ?? null,
        ];
    }

    /**
     * The period's first and last day (Riyadh), or nulls for all time.
     *
     * @param  array<string, mixed>  $filters
     * @return array{0: ?Carbon, 1: ?Carbon}
     */
    public function days(array $filters): array
    {
        $today = now(config('saas.business_timezone'))->startOfDay();

        return match ($filters['period']) {
            'today' => [$today, $today],
            'yesterday' => [$today->copy()->subDay(), $today->copy()->subDay()],
            '7d' => [$today->copy()->subDays(6), $today],
            '90d' => [$today->copy()->subDays(89), $today],
            'this_month' => [$today->copy()->startOfMonth(), $today],
            'last_month' => [$today->copy()->subMonthNoOverflow()->startOfMonth(), $today->copy()->subMonthNoOverflow()->endOfMonth()->startOfDay()],
            'this_year' => [$today->copy()->startOfYear(), $today],
            'all' => [null, null],
            'custom' => [Carbon::parse($filters['from'], config('saas.business_timezone')), Carbon::parse($filters['to'] ?? $filters['from'], config('saas.business_timezone'))],
            default => [$today->copy()->subDays(29), $today],
        };
    }

    /**
     * The period's visits with the filters applied.
     *
     * @param  array<string, mixed>  $filters
     * @return Builder<AnalyticsSession>
     */
    public function visits(array $filters): Builder
    {
        [$from, $to] = $this->days($filters);

        return AnalyticsSession::query()
            ->when($from, fn (Builder $q) => $q->where('day', '>=', $from->toDateString()))
            ->when($to, fn (Builder $q) => $q->where('day', '<=', $to->toDateString()))
            ->when($filters['country'], fn (Builder $q, string $country) => $q->where('country', $country))
            ->when($filters['device'], fn (Builder $q, string $device) => $q->where('device', $device))
            ->when($filters['source'], fn (Builder $q, string $source) => $q->where('source', $source))
            ->when($filters['locale'], fn (Builder $q, string $locale) => $q->where('locale', $locale))
            ->when($filters['visitor'], fn (Builder $q, string $visitor) => $q->where('returning', $visitor === 'returning'));
    }

    /**
     * Totals, the series, the breakdowns and the pages opened.
     *
     * @param  array<string, mixed>  $filters
     * @return array<string, mixed>
     */
    public function overview(array $filters): array
    {
        $visits = fn () => $this->visits($filters);
        $total = $visits()->count();
        [$from, $to] = $this->days($filters);
        $monthly = $from === null || $from->diffInDays($to) > 92;
        $bucket = $monthly ? DB::raw('substr(day, 1, 7) as bucket') : DB::raw('day as bucket');

        return [
            'totals' => [
                'visits' => $total,
                'visitors' => $visits()->distinct()->count('visitor_id'),
                'new' => $visits()->where('returning', false)->count(),
                'returning' => $visits()->where('returning', true)->count(),
                'page_views' => (int) $visits()->sum('page_views'),
                'duration' => (int) round((float) $visits()->avg('duration')),
                'pages_per_visit' => $total ? round($visits()->sum('page_views') / $total, 1) : 0,
                'bounce' => $total ? (int) round($visits()->where('page_views', '<=', 1)->count() * 100 / $total) : 0,
                'members' => $visits()->whereNotNull('user_id')->distinct()->count('user_id'),
            ],
            'monthly' => $monthly,
            'series' => $visits()->select($bucket)->selectRaw('count(*) as visits, count(distinct visitor_id) as visitors')
                ->groupBy('bucket')->orderBy('bucket')->get()
                ->map(fn ($row) => ['bucket' => (string) $row->bucket, 'visits' => (int) $row->visits, 'visitors' => (int) $row->visitors])->all(),
            'breakdowns' => collect(self::BREAKDOWNS)->mapWithKeys(fn (string $column) => [$column => $visits()->whereNotNull($column)
                ->select($column)->selectRaw('count(*) as total')->groupBy($column)->orderByDesc('total')->limit(10)->get()
                ->map(fn ($row) => ['value' => (string) $row->{$column}, 'total' => (int) $row->total, 'share' => $total ? (int) round($row->total * 100 / $total) : 0])->all()])->all(),
            'pages' => $this->pagesQuery($filters)->limit(10)->get()
                ->map(fn ($row) => ['path' => $row->path, 'total' => (int) $row->total, 'seconds' => (int) round((float) $row->seconds)])->all(),
            // How many different values each list has, for its "View all".
            'counts' => [
                ...collect(self::BREAKDOWNS)->mapWithKeys(fn (string $column) => [$column => $visits()->whereNotNull($column)->distinct()->count($column)])->all(),
                'pages' => AnalyticsPageView::query()->whereIn('session_id', $visits()->select('id'))->distinct()->count('path'),
            ],
        ];
    }

    /**
     * Every value of one list (a breakdown, or the pages), most visits first, a page at a time.
     *
     * @param  array<string, mixed>  $filters
     * @return LengthAwarePaginator<int, array{value: string, total: int, share: int, seconds?: int}>
     */
    public function breakdown(array $filters, string $breakdown, int $perPage = 50): LengthAwarePaginator
    {
        if ($breakdown === 'pages') {
            $views = AnalyticsPageView::query()->whereIn('session_id', $this->visits($filters)->select('id'))->count();
            $page = $this->pagesQuery($filters)->paginate($perPage);
            $page->setCollection($page->getCollection()->map(fn ($row) => [
                'value' => $row->path, 'total' => (int) $row->total, 'share' => $views ? (int) round($row->total * 100 / $views) : 0, 'seconds' => (int) round((float) $row->seconds),
            ]));

            return $page;
        }

        $total = $this->visits($filters)->count();
        $page = $this->visits($filters)->whereNotNull($breakdown)->select($breakdown)->selectRaw('count(*) as total')
            ->groupBy($breakdown)->orderByDesc('total')->orderBy($breakdown)->paginate($perPage);
        $page->setCollection($page->getCollection()->map(fn ($row) => [
            'value' => (string) $row->{$breakdown}, 'total' => (int) $row->total, 'share' => $total ? (int) round($row->total * 100 / $total) : 0,
        ]));

        return $page;
    }

    /**
     * The pages the period's visits opened, most viewed first, with their average time.
     *
     * @param  array<string, mixed>  $filters
     * @return Builder<AnalyticsPageView>
     */
    private function pagesQuery(array $filters): Builder
    {
        return AnalyticsPageView::query()->whereIn('session_id', $this->visits($filters)->select('id'))
            ->select('path')->selectRaw('count(*) as total, avg(seconds) as seconds')->groupBy('path')->orderByDesc('total')->orderBy('path');
    }
}
