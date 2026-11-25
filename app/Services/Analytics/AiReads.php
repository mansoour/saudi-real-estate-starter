<?php

namespace App\Services\Analytics;

use App\Models\AiPageRead;
use Carbon\Carbon;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;

/**
 * Pages AI assistants read on the site, by the name their reader gives itself. "person": it read
 * the page live while answering someone's question (the nearest hint there is of what people
 * ask; the question itself is never sent). "search": it indexed the page for its own search.
 * "training": it collected the page to train its models. Counted per day and page only.
 * Names can be faked and pages served from a cache are not seen: a trend, not an exact count.
 */
class AiReads
{
    public const KINDS = ['person', 'search', 'training'];

    /** The reader's name in its user agent => [assistant, kind]. */
    public const AGENTS = [
        'ChatGPT-User' => ['chatgpt', 'person'],
        'OAI-SearchBot' => ['chatgpt', 'search'],
        'GPTBot' => ['chatgpt', 'training'],
        'Perplexity-User' => ['perplexity', 'person'],
        'PerplexityBot' => ['perplexity', 'search'],
        'Claude-User' => ['claude', 'person'],
        'Claude-SearchBot' => ['claude', 'search'],
        'ClaudeBot' => ['claude', 'training'],
        'MistralAI-User' => ['mistral', 'person'],
        'DuckAssistBot' => ['duckduckgo', 'person'],
    ];

    /** [assistant, kind] of the AI reader making this request, or null for anyone else. */
    public function reader(Request $request): ?array
    {
        $agent = (string) $request->userAgent();
        foreach (self::AGENTS as $name => $reader) {
            if (stripos($agent, $name) !== false) {
                return $reader;
            }
        }

        return null;
    }

    /** Counts the page an AI reader opened (after the page was sent; admin pages never). */
    public function record(Request $request): void
    {
        $reader = $this->reader($request);
        $path = '/'.trim(mb_substr($request->path(), 0, 250), '/');
        if ($reader === null || $path === '/admin' || str_starts_with($path, '/admin/')) {
            return;
        }

        DB::table('ai_page_reads')->upsert(
            [['day' => now(config('saas.business_timezone'))->toDateString(), 'assistant' => $reader[0], 'kind' => $reader[1], 'path' => $path, 'hits' => 1]],
            ['day', 'assistant', 'kind', 'path'],
            ['hits' => DB::raw('hits + 1')],
        );
    }

    /**
     * The period's reads: each assistant's count per kind, and the pages read most for people
     * and for search, with each assistant's count.
     *
     * @return array{assistants: array<string, array<string, int>>, pages: list<array{path: string, total: int, by: array<string, int>}>}
     */
    public function report(?Carbon $from, ?Carbon $to, int $pages = 10): array
    {
        $period = fn () => AiPageRead::query()
            ->when($from, fn ($q) => $q->where('day', '>=', $from->toDateString()))
            ->when($to, fn ($q) => $q->where('day', '<=', $to->toDateString()));

        $assistants = [];
        foreach ($period()->selectRaw('assistant, kind, sum(hits) as total')->groupBy('assistant', 'kind')->get() as $row) {
            $assistants[$row->assistant][$row->kind] = (int) $row->total;
        }

        $top = $period()->whereIn('kind', ['person', 'search'])->selectRaw('path, sum(hits) as total')
            ->groupBy('path')->orderByDesc('total')->orderBy('path')->limit($pages)->pluck('total', 'path');
        $by = $period()->whereIn('kind', ['person', 'search'])->whereIn('path', $top->keys())
            ->selectRaw('path, assistant, sum(hits) as total')->groupBy('path', 'assistant')->get()->groupBy('path');

        return [
            'assistants' => $assistants,
            'pages' => $top->map(fn ($total, $path) => [
                'path' => (string) $path,
                'total' => (int) $total,
                'by' => ($by[$path] ?? collect())->mapWithKeys(fn ($row) => [$row->assistant => (int) $row->total])->all(),
            ])->values()->all(),
        ];
    }
}
