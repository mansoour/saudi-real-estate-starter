<?php

namespace App\Http\Controllers;

use App\Models\Project;
use App\Models\ProjectImage;
use App\Services\Projects\ProjectBrochure;
use App\Support\OptimizedImage;
use Illuminate\Contracts\View\View;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Storage;
use Symfony\Component\HttpFoundation\Response;

/**
 * Projects on the website: the list, each project's page (its counts, interactive plan, pictures,
 * features, brochure and map), and its files (plan picture, brochure, pictures). A draft is open to
 * staff who manage properties only.
 */
class ProjectController extends Controller
{
    public function index(): View
    {
        return view('projects.index', [
            'projects' => Project::query()->published()->with(['images', 'plots'])->orderBy('sort_order')->latest('published_at')->get(),
        ]);
    }

    public function show(Request $request, Project $project): View
    {
        abort_unless($project->isPublic() || $request->user()?->can('properties.manage'), 404);

        return view('projects.show', [
            'project' => $project->load(['images', 'plots']),
            'mapsKey' => config('services.google_maps.key'),
        ]);
    }

    public function image(Request $request, ProjectImage $image, string $file): Response
    {
        abort_unless(basename($image->path) === $file && Storage::disk(Project::DISK)->exists($image->path), 404);
        abort_unless($image->project?->isPublic() || $request->user()?->can('properties.manage'), 404);
        $width = in_array((int) $request->query('w'), [480, 800], true) ? (int) $request->query('w') : null;

        return app(OptimizedImage::class)->response(Storage::disk(Project::DISK), $image->path, ['Cache-Control' => 'public, max-age=604800'], $width);
    }

    /** The plan picture, or the brochure (a PDF, saved under the project's name). */
    public function file(Request $request, Project $project, string $file, string $name): Response
    {
        abort_unless($project->isPublic() || $request->user()?->can('properties.manage'), 404);
        // No uploaded plan PDF: one made from the project, in the page's language.
        if ($file === 'brochure' && ! $project->brochure_path) {
            abort_unless($name === $project->slug.'.pdf', 404);

            return app(ProjectBrochure::class)->response($project, (string) $request->query('in', app()->getLocale()));
        }
        $path = match ($file) {
            'plan' => $project->plan_path,
            'brochure' => $project->brochure_path,
            default => null,
        };
        abort_unless($path && basename($path) === $name && Storage::disk(Project::DISK)->exists($path), 404);

        if ($file === 'plan') {
            return app(OptimizedImage::class)->response(Storage::disk(Project::DISK), $path, ['Cache-Control' => 'public, max-age=604800']);
        }

        return Storage::disk(Project::DISK)->download($path, $project->slug.'-brochure.pdf', ['Content-Type' => 'application/pdf', 'Cache-Control' => 'public, max-age=86400']);
    }
}
