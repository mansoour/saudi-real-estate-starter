<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\CampaignLink;
use App\Services\Analytics\CampaignReport;
use App\Services\Analytics\VisitTracker;
use App\Services\Audit\AuditLogger;
use Illuminate\Contracts\View\View;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;

/**
 * Members → Campaign links: tracked links for each platform and campaign, each with a short address
 * (example.com/go/{slug}), and what they brought in the period chosen: clicks, visits, visitors, sign-ups,
 * checkouts, payments and revenue, by link and by platform (other tagged visits included).
 */
class CampaignLinkController extends Controller
{
    /** Days the page can look back. */
    public const DAYS = [7, 30, 90, 365];

    public function __construct(private readonly AuditLogger $audit) {}

    public function index(Request $request, CampaignReport $report): View
    {
        $filters = $request->validate([
            'days' => ['nullable', 'integer', Rule::in(self::DAYS)],
            'source' => ['nullable', 'string', 'max:40'],
            'search' => ['nullable', 'string', 'max:100'],
        ]);
        $days = (int) ($filters['days'] ?? 30);
        $search = trim((string) ($filters['search'] ?? ''));
        $byTags = $report->byTags(now()->subDays($days));

        $links = CampaignLink::query()
            ->when($filters['source'] ?? null, fn ($q, string $source) => $q->where('source', $source))
            ->when($search !== '', fn ($q) => $q->where(fn ($w) => $w->where('name', 'like', '%'.addcslashes($search, '%_\\').'%')->orWhere('campaign', 'like', '%'.addcslashes($search, '%_\\').'%')->orWhere('slug', 'like', '%'.addcslashes($search, '%_\\').'%')))
            ->orderByDesc('is_active')->orderBy('source')->orderBy('name')->get();
        $empty = ['visits' => 0, 'visitors' => 0, 'signups' => 0, 'checkouts' => 0, 'paid' => 0, 'revenue' => 0.0];
        $stats = $links->mapWithKeys(fn (CampaignLink $link) => [$link->id => $byTags[$link->key()] ?? $empty])->all();
        $totals = $empty;
        foreach ($stats as $row) {
            foreach ($row as $name => $value) {
                $totals[$name] += $value;
            }
        }
        $keys = CampaignLink::query()->get()->map->key()->all();

        return view('admin.campaign-links.index', [
            'links' => $links,
            'stats' => $stats,
            'totals' => $totals + ['clicks' => (int) $links->sum('clicks')],
            'sources' => $report->bySource($byTags),
            // Tagged visits no link here made (tags typed by hand, apps' own tags).
            'others' => array_diff_key($byTags, array_flip($keys)),
            'filters' => ['days' => $days, 'source' => $filters['source'] ?? null, 'search' => $search],
        ]);
    }

    public function store(Request $request): RedirectResponse
    {
        $link = CampaignLink::query()->create([...$this->validated($request), 'created_by' => $request->user()->id]);
        $this->audit->record('campaign_link.created', $link);

        return redirect()->route('admin.campaign-links.index')->with('status', 'campaign-link-created');
    }

    public function update(Request $request, CampaignLink $campaignLink): RedirectResponse
    {
        $campaignLink->update($this->validated($request, $campaignLink));
        $this->audit->record('campaign_link.updated', $campaignLink);

        return back()->with('status', 'campaign-link-saved');
    }

    public function destroy(CampaignLink $campaignLink): RedirectResponse
    {
        $campaignLink->delete();
        $this->audit->record('campaign_link.deleted', metadata: ['slug' => $campaignLink->slug]);

        return back()->with('status', 'campaign-link-deleted');
    }

    /** The short address: counts the click (not robots') and opens its page with its tags. */
    public function go(Request $request, string $slug): RedirectResponse
    {
        $link = CampaignLink::query()->where('slug', $slug)->where('is_active', true)->first();
        if (! $link) {
            return redirect()->route('home');
        }
        if (! preg_match(VisitTracker::BOTS, (string) $request->userAgent())) {
            CampaignLink::query()->whereKey($link->id)->increment('clicks', 1, ['last_clicked_at' => now()]);
        }

        return redirect()->to($link->trackedUrl());
    }

    /**
     * Tags in lower case (as visits are matched); the page a path on the site.
     *
     * @return array<string, mixed>
     */
    private function validated(Request $request, ?CampaignLink $link = null): array
    {
        $tag = ['required', 'string', 'regex:/^[a-z0-9][a-z0-9_.-]*$/'];
        $request->merge(array_map(fn ($value) => is_string($value) ? strtolower(trim($value)) : $value, $request->only(['slug', 'source', 'medium', 'campaign'])));
        $data = $request->validate([
            'name' => ['required', 'string', 'max:120'],
            'slug' => [...$tag, 'max:40', Rule::unique('campaign_links', 'slug')->ignore($link?->id)],
            'source' => [...$tag, 'max:40'],
            'medium' => [...$tag, 'max:40'],
            'campaign' => [...$tag, 'max:60'],
            'destination' => ['required', 'string', 'max:250', 'regex:#^/(?!/)[^\s<>"\']*$#'],
            'note' => ['nullable', 'string', 'max:500'],
        ]);

        return $data + ['is_active' => $request->boolean('is_active', true)];
    }
}
