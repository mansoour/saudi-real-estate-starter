<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\SiteNotice;
use App\Services\Audit\AuditLogger;
use Illuminate\Contracts\View\View;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Carbon;
use Illuminate\Validation\Rule;

/**
 * Site notices: the bar above or below the site header. Add, edit, schedule, switch
 * off and delete them.
 */
class SiteNoticeController extends Controller
{
    public function __construct(private readonly AuditLogger $audit) {}

    public function index(): View
    {
        return view('admin.site-notices.index', ['notices' => SiteNotice::query()->orderBy('sort_order')->latest('id')->get()]);
    }

    public function create(): View
    {
        return view('admin.site-notices.form', ['notice' => new SiteNotice(['tone' => 'info', 'position' => 'above', 'is_active' => true, 'dismissible' => true, 'sort_order' => 0])]);
    }

    public function store(Request $request): RedirectResponse
    {
        $notice = new SiteNotice;
        $this->save($request, $notice);
        $this->audit->record('site_notices.created', $notice);

        return redirect()->route('admin.site-notices.index')->with('status', 'saved');
    }

    public function edit(SiteNotice $siteNotice): View
    {
        return view('admin.site-notices.form', ['notice' => $siteNotice]);
    }

    public function update(Request $request, SiteNotice $siteNotice): RedirectResponse
    {
        $this->save($request, $siteNotice);
        $this->audit->record('site_notices.updated', $siteNotice);

        return redirect()->route('admin.site-notices.index')->with('status', 'saved');
    }

    public function destroy(SiteNotice $siteNotice): RedirectResponse
    {
        $siteNotice->delete();
        $this->audit->record('site_notices.deleted', $siteNotice);

        return redirect()->route('admin.site-notices.index')->with('status', 'deleted');
    }

    private function save(Request $request, SiteNotice $notice): void
    {
        $data = $request->validate([
            ...SiteNotice::localizedRules('message', max: 300),
            ...SiteNotice::localizedRules('link_label', required: false, max: 40),
            'link_url' => ['nullable', 'url:https,http', 'max:500'],
            'tone' => ['required', Rule::in(SiteNotice::TONES)],
            'position' => ['required', Rule::in(SiteNotice::POSITIONS)],
            'starts_at' => ['nullable', 'date'],
            'ends_at' => ['nullable', 'date', 'after:starts_at'],
            'is_active' => ['boolean'],
            'dismissible' => ['boolean'],
            'sort_order' => ['nullable', 'integer', 'min:0', 'max:1000'],
        ]);

        // Staff enter times in Riyadh time; they are stored in UTC.
        $zone = config('saas.business_timezone');
        foreach (['starts_at', 'ends_at'] as $field) {
            $data[$field] = filled($data[$field] ?? null) ? Carbon::parse($data[$field], $zone)->utc() : null;
        }

        $notice->fill([
            ...$data,
            'is_active' => $request->boolean('is_active'),
            'dismissible' => $request->boolean('dismissible'),
            'sort_order' => (int) ($data['sort_order'] ?? 0),
            'updated_by' => $request->user()->id,
        ])->save();
    }
}
