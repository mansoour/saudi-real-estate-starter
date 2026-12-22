<?php

namespace App\Http\Controllers;

use App\Models\Project;
use App\Models\Property;
use App\Support\SharePicture;
use Illuminate\Support\Facades\Storage;
use Symfony\Component\HttpFoundation\Response;

/**
 * The link-preview picture of a property or a project (og:image): its first photo as a
 * 1200 × 630 JPEG. Only for pages visitors can open. The address carries the photo's version,
 * so it is cached for good.
 */
class SharePictureController extends Controller
{
    public function property(Property $property, SharePicture $pictures): Response
    {
        abort_unless($property->isPublic(), 404);

        return $this->respond($pictures, Property::DISK, $property->images()->value('path'));
    }

    public function project(Project $project, SharePicture $pictures): Response
    {
        abort_unless($project->isPublic(), 404);

        return $this->respond($pictures, Project::DISK, $project->images()->value('path'));
    }

    private function respond(SharePicture $pictures, string $disk, ?string $path): Response
    {
        $jpeg = $path ? $pictures->jpeg(Storage::disk($disk), $path) : null;
        abort_if($jpeg === null, 404);

        return response($jpeg, 200, [
            'Content-Type' => 'image/jpeg',
            'Cache-Control' => 'public, max-age=31536000, immutable',
            'X-Content-Type-Options' => 'nosniff',
        ]);
    }
}
