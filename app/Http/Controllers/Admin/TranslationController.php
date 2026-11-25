<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Http\Middleware\SetLocale;
use App\Http\Requests\Admin\ImportTranslationsRequest;
use App\Http\Requests\Admin\SaveTranslationDraftsRequest;
use App\Http\Requests\Admin\TranslationFilterRequest;
use App\Localization\LocaleRegistry;
use App\Localization\PublishedTranslations;
use App\Localization\TranslationInventory;
use App\Models\Locale;
use App\Models\TranslationDraft;
use App\Models\TranslationPublication;
use App\Services\Translations\InvalidDraftsException;
use App\Services\Translations\TranslationWorkflowService;
use Illuminate\Contracts\View\View;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Pagination\LengthAwarePaginator;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;
use InvalidArgumentException;
use Symfony\Component\HttpFoundation\StreamedResponse;

class TranslationController extends Controller
{
    private const PER_PAGE = 50;

    public function __construct(
        private readonly TranslationInventory $inventory,
        private readonly TranslationWorkflowService $workflow,
        private readonly PublishedTranslations $published,
        private readonly LocaleRegistry $locales,
    ) {}

    public function index(): View
    {
        $source = config('app.fallback_locale');
        $drafts = TranslationDraft::query()->selectRaw('locale, count(*) as total')->groupBy('locale')->pluck('total', 'locale');
        $missing = DB::table('missing_translations')->selectRaw('locale, count(*) as total')->groupBy('locale')->pluck('total', 'locale');

        $rows = collect($this->locales->all())->map(fn (array $locale) => [
            ...$locale,
            'is_source' => $locale['code'] === $source,
            'completion' => $locale['code'] === $source ? null : $this->inventory->completion($locale['code']),
            'drafts' => (int) ($drafts[$locale['code']] ?? 0),
            'observed_missing' => (int) ($missing[$locale['code']] ?? 0),
            'version' => $this->published->version($locale['code']),
        ]);

        return view('admin.translations.index', ['locales' => $rows]);
    }

    public function edit(TranslationFilterRequest $request, Locale $locale): View|RedirectResponse
    {
        if ($locale->code === config('app.fallback_locale')) {
            return redirect()->route('admin.translations.index')->with('status', 'source-not-editable');
        }

        $filters = $request->validated();
        $groups = $this->inventory->groups();
        $selectedGroups = isset($filters['group']) ? [$filters['group']] : $groups;
        $search = mb_strtolower(trim($filters['search'] ?? ''));
        $status = $filters['status'] ?? 'all';

        $drafts = TranslationDraft::query()->where('locale', $locale->code)->get()
            ->mapWithKeys(fn (TranslationDraft $d) => ["{$d->group}.{$d->key}" => $d->value]);

        $rows = [];

        foreach ($selectedGroups as $group) {
            $live = $this->inventory->effective($locale->code, $group);

            foreach ($this->inventory->source($group) as $key => $english) {
                $row = [
                    'group' => $group,
                    'key' => $key,
                    'english' => $english,
                    'live' => $live[$key] ?? null,
                    'draft' => $drafts["{$group}.{$key}"] ?? null,
                ];

                if ($status === 'missing' && $row['live'] !== null) {
                    continue;
                }

                if ($status === 'drafts' && $row['draft'] === null) {
                    continue;
                }

                if ($search !== '' && ! str_contains(mb_strtolower("{$group}.{$key} {$english} {$row['live']} {$row['draft']}"), $search)) {
                    continue;
                }

                $rows[] = $row;
            }
        }

        $page = LengthAwarePaginator::resolveCurrentPage();
        $paginator = new LengthAwarePaginator(
            array_slice($rows, ($page - 1) * self::PER_PAGE, self::PER_PAGE),
            count($rows),
            self::PER_PAGE,
            $page,
            ['path' => $request->url(), 'query' => $request->query()],
        );

        return view('admin.translations.edit', [
            'locale' => $locale,
            'rows' => $paginator,
            'groups' => $groups,
            'filters' => $filters,
            'draftCount' => $drafts->count(),
            'completion' => $this->inventory->completion($locale->code),
            'publications' => TranslationPublication::query()->with('publisher:id,name')
                ->where('locale', $locale->code)->orderByDesc('version')->limit(10)
                ->get(['id', 'locale', 'version', 'change_count', 'restored_from_version', 'published_by', 'created_at']),
        ]);
    }

    public function saveDrafts(SaveTranslationDraftsRequest $request, Locale $locale): RedirectResponse
    {
        $result = $this->workflow->saveDrafts($locale->code, $request->validated('drafts'), $request->user());

        if ($result['problems'] !== []) {
            throw ValidationException::withMessages($this->problemMessages($result['problems']));
        }

        return back()->with('status', 'drafts-saved')->with('saved_count', $result['saved']);
    }

    public function publish(Request $request, Locale $locale): RedirectResponse
    {
        try {
            $publication = $this->workflow->publish($locale->code, $request->user());
        } catch (InvalidDraftsException $e) {
            return back()->with('status', 'publish-blocked')->with('blocked_entry', $e->entry);
        } catch (InvalidArgumentException) {
            return back()->with('status', 'nothing-to-publish');
        }

        return back()->with('status', 'published')->with('published_version', $publication->version);
    }

    public function restore(Request $request, Locale $locale, int $version): RedirectResponse
    {
        $publication = $this->workflow->restore($locale->code, $version, $request->user());

        return back()->with('status', 'restored')->with('published_version', $publication->version);
    }

    public function export(Locale $locale): StreamedResponse
    {
        $payload = [
            'locale' => $locale->code,
            'exported_at' => now()->toIso8601String(),
            'groups' => $this->workflow->export($locale->code),
        ];

        return response()->streamDownload(
            fn () => print (json_encode($payload, JSON_PRETTY_PRINT | JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES)),
            "saas-translations-{$locale->code}.json",
            ['Content-Type' => 'application/json; charset=utf-8'],
        );
    }

    public function import(ImportTranslationsRequest $request, Locale $locale): RedirectResponse
    {
        $groups = $request->translationGroups();

        if ($groups === null) {
            throw ValidationException::withMessages(['file' => __('admin.translations.import_invalid')]);
        }

        $result = $this->workflow->saveDrafts($locale->code, $groups, $request->user(), via: 'import');

        return back()
            ->with('status', 'imported')
            ->with('saved_count', $result['saved'])
            ->with('import_problems', $this->problemMessages($result['problems']));
    }

    public function preview(Request $request, Locale $locale): RedirectResponse
    {
        $request->session()->put(SetLocale::PREVIEW_SESSION_KEY, $locale->code);

        return redirect()->route('home');
    }

    public function stopPreview(Request $request): RedirectResponse
    {
        $request->session()->forget(SetLocale::PREVIEW_SESSION_KEY);

        return redirect()->route('admin.translations.index');
    }

    /**
     * @param  array<string, list<string>>  $problems
     * @return array<string, string>
     */
    private function problemMessages(array $problems): array
    {
        $messages = [];

        foreach ($problems as $entry => $codes) {
            [$group, $key] = explode('.', $entry, 2);
            $messages["drafts.{$group}.{$key}"] = collect($codes)
                ->map(fn (string $code) => __("admin.translations.problems.{$code}"))
                ->implode(' ');
        }

        return $messages;
    }
}
