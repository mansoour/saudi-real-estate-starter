<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\Project;
use App\Models\ProjectImage;
use App\Models\ProjectPlot;
use App\Services\Audit\AuditLogger;
use App\Support\RealEstateCatalog;
use Illuminate\Contracts\View\View;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Illuminate\Validation\Rule;

/**
 * Admin → Projects: land plans and developments with their details, place, plan picture, brochure and
 * pictures; their plots added in bulk, edited in one table (area, price, available / reserved / sold)
 * and drawn on the plan picture.
 */
class ProjectController extends Controller
{
    private const MAX_IMAGES = 12;

    public function __construct(private readonly AuditLogger $audit) {}

    public function index(): View
    {
        return view('admin.projects.index', [
            'projects' => Project::query()->with('plots:id,project_id,status')->withCount('plots')->orderBy('sort_order')->latest('id')->get(),
        ]);
    }

    public function create(): View
    {
        return view('admin.projects.form', ['project' => new Project(['kind' => 'land', 'status' => 'draft'])]);
    }

    public function store(Request $request): RedirectResponse
    {
        $data = $this->validated($request, null);
        $project = new Project;
        $this->fill($project, $data, $request);
        $project->slug = Project::slugFor((string) ($data['title']['en'] ?? '') ?: (string) ($data['title']['ar'] ?? ''));
        $project->created_by = $request->user()->id;
        $project->save();
        $this->audit->record('projects.created', $project, ['slug' => $project->slug]);

        return redirect()->route('admin.projects.edit', $project)->with('status', 'saved');
    }

    public function edit(Project $project): View
    {
        return view('admin.projects.form', ['project' => $project->load(['plots', 'images'])]);
    }

    public function update(Request $request, Project $project): RedirectResponse
    {
        $data = $this->validated($request, $project);
        $this->fill($project, $data, $request);
        $project->save();
        $this->audit->record('projects.updated', $project, ['slug' => $project->slug]);

        return redirect()->route('admin.projects.edit', $project)->with('status', 'saved');
    }

    public function destroy(Project $project): RedirectResponse
    {
        $disk = Storage::disk(Project::DISK);
        foreach ([$project->plan_path, $project->brochure_path, ...$project->images()->pluck('path')->all()] as $path) {
            if ($path) {
                $disk->delete($path);
            }
        }
        $this->audit->record('projects.deleted', $project, ['slug' => $project->slug]);
        $project->delete();

        return redirect()->route('admin.projects.index')->with('status', 'deleted');
    }

    public function uploadImages(Request $request, Project $project): RedirectResponse
    {
        $room = self::MAX_IMAGES - $project->images()->count();
        $request->validate(['images' => ['required', 'array', 'max:'.max(1, $room)], 'images.*' => ['image', 'mimes:png,jpg,jpeg,webp', 'max:8192']]);
        $order = (int) $project->images()->max('sort_order');
        foreach ($request->file('images', []) as $file) {
            $project->images()->create(['path' => $this->saveFile($file, $project, 'images'), 'sort_order' => ++$order]);
        }

        return redirect()->to(route('admin.projects.edit', $project).'#media')->with('status', 'saved');
    }

    public function deleteImage(Project $project, ProjectImage $image): RedirectResponse
    {
        abort_unless($image->project_id === $project->id, 404);
        Storage::disk(Project::DISK)->delete($image->path);
        $image->delete();

        return redirect()->to(route('admin.projects.edit', $project).'#media')->with('status', 'saved');
    }

    /** Adds plots in a row of numbers (from 1, 41…), all with the same area, available. */
    public function addPlots(Request $request, Project $project): RedirectResponse
    {
        $data = $request->validate([
            'from' => ['required', 'integer', 'min:1', 'max:99999'],
            'count' => ['required', 'integer', 'min:1', 'max:300'],
            'area' => ['nullable', 'numeric', 'min:1', 'max:10000000'],
        ]);
        $taken = $project->plots()->pluck('number')->all();
        $order = (int) $project->plots()->max('sort_order');
        for ($number = (int) $data['from']; $number < $data['from'] + $data['count']; $number++) {
            if (in_array((string) $number, $taken, true)) {
                continue;
            }
            $project->plots()->create(['number' => (string) $number, 'area' => $data['area'] ?? null, 'status' => 'available', 'sort_order' => ++$order]);
        }

        return redirect()->to(route('admin.projects.edit', $project).'#plots')->with('status', 'plots-added');
    }

    /** Saves the plots table: each plot's number, area, price and status. */
    public function updatePlots(Request $request, Project $project): RedirectResponse
    {
        $data = $request->validate([
            'plots' => ['required', 'array'],
            'plots.*.number' => ['required', 'string', 'max:20'],
            'plots.*.area' => ['nullable', 'numeric', 'min:0', 'max:10000000'],
            'plots.*.price' => ['nullable', 'numeric', 'min:0', 'max:10000000000'],
            'plots.*.status' => ['required', Rule::in(ProjectPlot::STATUSES)],
        ]);
        $plots = $project->plots()->get()->keyBy('id');
        foreach ($data['plots'] as $id => $values) {
            if ($plot = $plots->get((int) $id)) {
                $plot->fill([
                    'number' => trim($values['number']),
                    'area' => $values['area'] ?? null,
                    'price' => $values['price'] ?? null,
                    'status' => $values['status'],
                ])->save();
            }
        }
        $this->audit->record('projects.plots', $project, ['slug' => $project->slug]);

        return redirect()->to(route('admin.projects.edit', $project).'#plots')->with('status', 'plots-saved');
    }

    public function deletePlot(Project $project, ProjectPlot $plot): RedirectResponse
    {
        abort_unless($plot->project_id === $project->id, 404);
        $plot->delete();

        return redirect()->to(route('admin.projects.edit', $project).'#plots')->with('status', 'plots-saved');
    }

    /** A plot's shape on the plan picture: points in percent (an empty list clears it). */
    public function saveShape(Request $request, Project $project, ProjectPlot $plot): JsonResponse
    {
        abort_unless($plot->project_id === $project->id, 404);
        $data = $request->validate([
            'points' => ['present', 'array', 'max:40'],
            'points.*' => ['array', 'size:2'],
            'points.*.*' => ['numeric', 'min:0', 'max:100'],
        ]);
        $points = array_map(fn (array $point) => [round((float) $point[0], 2), round((float) $point[1], 2)], $data['points']);
        abort_if($points !== [] && count($points) < 3, 422);
        $plot->forceFill(['shape' => $points ?: null])->save();

        return response()->json(['saved' => true]);
    }

    /** @return array<string, mixed> */
    private function validated(Request $request, ?Project $project): array
    {
        $catalog = app(RealEstateCatalog::class);

        return $request->validate([
            ...Project::localizedRules('title', true, 150),
            ...Project::localizedRules('description', false, 5000),
            ...Project::localizedRules('features', false, 3000),
            'kind' => ['required', Rule::in(Project::KINDS)],
            'status' => ['required', Rule::in(Project::STATUSES)],
            'published_at' => ['nullable', 'date'],
            'sort_order' => ['nullable', 'integer', 'min:0', 'max:9999'],
            'city' => ['nullable', Rule::in($catalog->allCityCodes())],
            'district' => ['nullable', 'string', 'max:60'],
            'latitude' => ['nullable', 'numeric', 'between:-90,90', 'required_with:longitude'],
            'longitude' => ['nullable', 'numeric', 'between:-180,180', 'required_with:latitude'],
            'plan' => ['nullable', 'image', 'mimes:png,jpg,jpeg,webp', 'max:10240'],
            'remove_plan' => ['nullable', 'boolean'],
            'brochure' => ['nullable', 'file', 'mimes:pdf', 'max:20480'],
            'layout' => ['nullable', 'array'],
            'layout.columns' => ['nullable', 'integer', 'min:1', 'max:6'],
            'layout.rows' => ['nullable', 'integer', 'min:1', 'max:8'],
            'layout.per_row' => ['nullable', 'integer', 'min:2', 'max:8'],
            'layout.commercial' => ['nullable', 'boolean'],
            'layout.streets.*' => ['nullable', Rule::in(Project::STREET_WIDTHS)],
            'layout.blocks' => ['nullable', 'array', 'max:48'],
            'layout.blocks.*.top' => ['nullable', Rule::in(['plots', ...Project::AMENITIES])],
            'layout.blocks.*.bottom' => ['nullable', Rule::in(['plots', ...Project::AMENITIES])],
            'remove_brochure' => ['nullable', 'boolean'],
        ]);
    }

    /** @param array<string, mixed> $data */
    private function fill(Project $project, array $data, Request $request): void
    {
        $catalog = app(RealEstateCatalog::class);
        $project->fill([
            'title' => array_filter($data['title']),
            'description' => array_filter($data['description'] ?? []) ?: null,
            'features' => array_filter($data['features'] ?? []) ?: null,
            'kind' => $data['kind'],
            'status' => $data['status'],
            'sort_order' => (int) ($data['sort_order'] ?? 0),
            'city' => $data['city'] ?? null,
            'district' => isset($data['district'], $data['city']) && in_array($data['district'], $catalog->allDistrictCodes($data['city']), true) ? $data['district'] : null,
            'latitude' => $data['latitude'] ?? null,
            'longitude' => $data['longitude'] ?? null,
        ]);
        if (isset($data['layout'])) {
            $plan = $data['layout'];
            $project->plan_layout = [
                'columns' => (int) ($plan['columns'] ?? 3), 'rows' => (int) ($plan['rows'] ?? 1), 'per_row' => (int) ($plan['per_row'] ?? 4),
                'commercial' => (bool) ($plan['commercial'] ?? false),
                'streets' => array_map('intval', array_intersect_key((array) ($plan['streets'] ?? []), array_flip(['top', 'middle', 'side', 'bottom']))),
                'blocks' => array_values(array_slice((array) ($plan['blocks'] ?? []), 0, (int) ($plan['columns'] ?? 3) * (int) ($plan['rows'] ?? 1))),
            ];
        }
        // Publishing sets the date (now, unless one is given); a draft keeps it for later.
        $project->published_at = $data['status'] === 'published' ? ($data['published_at'] ?? $project->published_at ?? now()) : ($data['published_at'] ?? null);

        $disk = Storage::disk(Project::DISK);
        if (($request->boolean('remove_plan') || $request->file('plan')) && $project->plan_path) {
            $disk->delete($project->plan_path);
            $project->plan_path = null;
        }
        if ($request->file('plan') instanceof UploadedFile) {
            $project->plan_path = $this->saveFile($request->file('plan'), $project, 'plan');
        }
        if (($request->boolean('remove_brochure') || $request->file('brochure')) && $project->brochure_path) {
            $disk->delete($project->brochure_path);
            $project->brochure_path = null;
            $project->brochure_size = null;
        }
        if ($request->file('brochure') instanceof UploadedFile) {
            $project->brochure_path = $this->saveFile($request->file('brochure'), $project, 'brochure');
            $project->brochure_size = $request->file('brochure')->getSize();
        }
    }

    private function saveFile(UploadedFile $file, Project $project, string $kind): string
    {
        $extension = $file->guessExtension() === 'jpeg' ? 'jpg' : ($file->guessExtension() ?: 'bin');
        $path = 'projects/'.($project->id ?: 'new').'/'.$kind.'-'.Str::lower(Str::random(20)).'.'.$extension;
        Storage::disk(Project::DISK)->put($path, $file->getContent());

        return $path;
    }
}
