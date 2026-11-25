<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\Locale;
use App\Models\Page;
use App\Services\Audit\AuditLogger;
use App\Settings\SettingsService;
use App\Support\SitePages;
use Illuminate\Contracts\View\View;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Cache;
use Illuminate\Validation\Rule;

/**
 * Content pages per language. A published page with a built-in page's address replaces
 * it; deleting the page brings the built-in one back. Every other site page is listed too,
 * with a link to its wording in Localization.
 */
class PageController extends Controller
{
    public function __construct(private readonly AuditLogger $audit, private readonly SettingsService $settings) {}

    public function index(): View
    {
        $pages = Page::query()->orderBy('sort_order')->orderBy('slug')->get()->keyBy('slug');

        // The language whose wording staff edit (English is the source, kept in the code).
        $locale = Locale::query()->where('code', '!=', config('app.fallback_locale'))->where('is_active', true)->orderBy('sort_order')->orderBy('code')->first();

        return view('admin.pages.index', [
            'pages' => $pages->except(array_keys(SitePages::PAGES)),
            'custom' => $pages->only(array_keys(SitePages::PAGES)),
            'hidden' => (array) $this->settings->get('pages.hidden'),
            'textLocale' => $locale,
        ]);
    }

    /** Hides a site page from visitors, or shows it again. */
    public function visibility(Request $request, string $key): RedirectResponse
    {
        abort_unless(in_array($key, SitePages::hideable(), true), 404);

        $hidden = (array) $this->settings->get('pages.hidden');
        $hide = ! in_array($key, $hidden, true);
        $this->settings->update(['pages.hidden' => $hide ? [...$hidden, $key] : array_values(array_diff($hidden, [$key]))], $request->user());
        Cache::forget('seo.sitemap');
        $this->audit->record('pages.'.($hide ? 'hidden' : 'shown'), metadata: ['page' => $key]);

        return redirect()->route('admin.pages.index')->with('status', $hide ? 'page-hidden' : 'page-shown');
    }

    /** Publishes a page, or takes it back to a draft. */
    public function publish(Request $request, Page $page): RedirectResponse
    {
        $page->update(['is_published' => ! $page->is_published, 'updated_by' => $request->user()->id]);
        $this->audit->record('pages.'.($page->is_published ? 'published' : 'unpublished'), $page, ['slug' => $page->slug]);

        return redirect()->route('admin.pages.index')->with('status', $page->is_published ? 'page-published' : 'page-unpublished');
    }

    public function create(Request $request): View
    {
        $slug = (string) $request->query('slug', '');

        return view('admin.pages.form', ['page' => new Page(['slug' => preg_match('/^[a-z0-9-]+$/', $slug) ? $slug : null, 'is_published' => false])]);
    }

    public function store(Request $request): RedirectResponse
    {
        $page = Page::query()->create([...$this->validated($request), 'updated_by' => $request->user()->id]);
        $this->audit->record('pages.created', $page, ['slug' => $page->slug, 'published' => $page->is_published]);

        return redirect()->route('admin.pages.index')->with('status', 'page-saved');
    }

    public function edit(Page $page): View
    {
        return view('admin.pages.form', ['page' => $page]);
    }

    public function update(Request $request, Page $page): RedirectResponse
    {
        $page->update([...$this->validated($request, $page), 'updated_by' => $request->user()->id]);
        $this->audit->record('pages.updated', $page, ['slug' => $page->slug, 'published' => $page->is_published]);

        return redirect()->route('admin.pages.index')->with('status', 'page-saved');
    }

    public function destroy(Page $page): RedirectResponse
    {
        $page->delete();
        $this->audit->record('pages.deleted', null, ['slug' => $page->slug]);

        return redirect()->route('admin.pages.index')->with('status', 'page-deleted');
    }

    /**
     * @return array<string, mixed>
     */
    private function validated(Request $request, ?Page $page = null): array
    {
        $data = $request->validate([
            // Site pages that work as they are (sign-in, checkout, the account pages) have no custom version.
            'slug' => ['required', 'string', 'max:80', 'regex:/^[a-z0-9][a-z0-9-]*$/', Rule::notIn(['admin', 'app', 'api', 'pages', 'media', 'login', 'register', ...array_diff(array_keys(SitePages::PAGES), SitePages::customisable())]), Rule::unique('pages', 'slug')->ignore($page?->id)],
            ...Page::localizedRules('title'),
            ...Page::localizedRules('summary', required: false, max: 300),
            // A page whose live parts stay may change only its title and intro.
            ...Page::localizedRules('body', required: ! in_array($request->input('slug'), SitePages::customisable('text'), true), max: 60000),
            'is_published' => ['boolean'],
            'footer_group' => ['nullable', Rule::in(Page::FOOTER_GROUPS)],
            'sort_order' => ['nullable', 'integer', 'min:0', 'max:999'],
        ], ['slug.regex' => __('admin.pages.slug_hint')]);

        $data['is_published'] = $request->boolean('is_published');
        $data['sort_order'] = (int) ($data['sort_order'] ?? 0);

        return $data;
    }
}
