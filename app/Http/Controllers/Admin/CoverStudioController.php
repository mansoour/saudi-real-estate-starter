<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\Post;
use App\Services\Audit\AuditLogger;
use App\Services\Blog\CoverDesigner;
use App\Services\Blog\CoverStudio;
use App\Services\Studio\Templates;
use Illuminate\Contracts\View\View;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Illuminate\Validation\Rule;
use Symfony\Component\HttpFoundation\StreamedResponse;

/**
 * Admin → Blog → Cover studio: upload a picture (with an optional logo) and download a cover in the blog's template, or make it a post's cover.
 * Uploads and covers are temporary and deleted when their time is up.
 */
class CoverStudioController extends Controller
{
    public function index(Request $request, CoverStudio $studio): View
    {
        $studio->prune();

        return view('admin.cover-studio.index', [
            'settings' => $studio->settings(),
            'covers' => $studio->recent(),
            // The cover just designed, or one chosen from the list (to use for a post). It is in the
            // address, not the session: the page's presence ping could use up a flashed value first.
            'latest' => $studio->find((string) $request->query('cover', '')),
            // Picker: every blog post, searchable by title.
            'posts' => Post::query()->latest('updated_at')->get(['id', 'title', 'locale', 'status', 'cover_path'])
                ->map(fn (Post $post) => [
                    'value' => $post->id,
                    'label' => (string) $post->title,
                    'hint' => strtoupper((string) $post->locale).' · '.__('admin.blog.statuses.'.$post->status).($post->cover_path ? ' · '.__('admin.cover_studio.has_cover') : ''),
                    'search' => mb_strtolower($post->title.' '.$post->id),
                ])->all(),
        ]);
    }

    public function store(Request $request, CoverStudio $studio): RedirectResponse
    {
        $data = $request->validate([
            'photo' => ['required', 'image', 'mimes:jpg,jpeg,png,webp', 'max:10240', 'dimensions:min_width=600,min_height=300'],
            'logo_source' => ['required', Rule::in(['none', 'upload'])],
            'logo' => ['required_if:logo_source,upload', 'nullable', 'image', 'mimes:jpg,jpeg,png,webp', 'max:4096', 'dimensions:min_height=64'],
            'locale' => ['required', Rule::in(['ar', 'en'])],
        ]);

        $logo = match ($data['logo_source']) {
            'upload' => ['contents' => $request->file('logo')->getContent(), 'extension' => $request->file('logo')->guessExtension() === 'jpeg' ? 'jpg' : (string) $request->file('logo')->guessExtension()],
            default => null,
        };
        $studio->prune();
        $token = $studio->create($request->file('photo'), $logo, $data['locale'], $request->user());
        if ($token === null) {
            return back()->withInput()->withErrors(['photo' => __('admin.cover_studio.failed')]);
        }

        return to_route('admin.blog.cover-studio.index', ['cover' => $token])->with('status', 'cover-created');
    }

    public function settings(Request $request, CoverStudio $studio): RedirectResponse
    {
        $data = $request->validate([
            'size' => ['required', Rule::in(array_keys(CoverStudio::SIZES))],
            'format' => ['required', Rule::in(CoverDesigner::FORMATS)],
            'keep_hours' => ['required', 'integer', Rule::in(CoverStudio::KEEP_HOURS)],
        ]);
        $studio->saveSettings(['size' => $data['size'], 'format' => $data['format'], 'keep_hours' => (int) $data['keep_hours']], $request->user());

        return to_route('admin.blog.cover-studio.index')->with('status', 'cover-settings-saved');
    }

    /** One file of a set: shown on the page, or downloaded. */
    public function file(Request $request, CoverStudio $studio, string $token, string $file): StreamedResponse
    {
        $set = $studio->find($token);
        abort_unless($set && isset($set['files'][$file]), 404);
        $path = $set['files'][$file];
        $name = 'saas-'.$file.'-'.substr($token, 0, 8).'.'.pathinfo($path, PATHINFO_EXTENSION);

        return $request->boolean('download')
            ? Storage::disk('local')->download($path, $name)
            : Storage::disk('local')->response($path, $name, ['Cache-Control' => 'private, max-age=600']);
    }

    /**
     * A cover drawn with a Studio template (in the browser, so Arabic words are joined right to
     * left): a chosen post's title, section and summary, over a sample photo or one staff
     * upload, at the blog's sizes. Saved straight to that post, or downloaded.
     */
    public function design(Request $request, Templates $templates): View
    {
        $post = $request->integer('post') ? Post::query()->with(['category', 'translation', 'original'])->find($request->integer('post')) : null;
        $sample = $templates->sample();
        $defaults = $sample;
        if ($post) {
            $original = $post->original ?? $post;
            $versions = array_fill_keys(Post::LOCALES, $original->translation ?? $post);
            $versions[$original->locale] = $original;
            $defaults = array_map(function (string $locale) use ($versions, $sample) {
                $article = $versions[$locale];
                $badge = $article->category?->localized('name', $locale) ?? $sample[$locale]['badge'];
                $lines = array_values(array_filter([$article->excerpt ? mb_substr((string) $article->excerpt, 0, 160) : null]));

                return [
                    'badge' => $badge, 'tagline' => __('studio.design.tagline', [], $locale), 'headline' => (string) $article->title, 'number' => '',
                    'lines' => $lines, 'slides' => [['badge' => $badge, 'headline' => (string) $article->title, 'lines' => $lines]],
                    'photo' => $sample[$locale]['photo'], 'logo' => null,
                ];
            }, array_combine(Post::LOCALES, Post::LOCALES));
        }

        return view('admin.studio.design', [
            'idea' => null, 'mode' => 'cover', 'post' => $post, 'defaults' => $defaults, 'brand' => $templates->brand(),
            'templates' => $templates->all(), 'template' => 'classic', 'sizes' => CoverStudio::SIZES,
            'saveUrl' => $post ? route('admin.blog.cover-studio.design.save', $post) : null,
        ]);
    }

    /** The designed picture (PNG, or JPEG when the PNG is too large to upload) as the post's cover (WebP, like the blog's other covers). */
    public function saveDesign(Request $request, Post $post, AuditLogger $audit): JsonResponse
    {
        $request->validate(['image' => ['required', 'file', 'mimes:png,jpg', 'max:12288']]);
        $image = @imagecreatefromstring((string) file_get_contents($request->file('image')->getRealPath()));
        abort_if($image === false, 422);
        ob_start();
        imagewebp($image, null, 86);
        $webp = (string) ob_get_clean();

        $post->deleteCover();
        $post->cover_path = 'blog/'.Str::random(16).'.webp';
        Storage::disk(Post::DISK)->put($post->cover_path, $webp);
        $post->cover_alt = $post->cover_alt ?: Str::limit((string) $post->title, 190, '');
        $post->save();
        $audit->record('cover_studio.designed', $post);
        session()->flash('status', 'cover-designed');

        return response()->json(['saved' => true]);
    }

    /** Copies the cover into the blog and makes it the chosen post's cover. */
    public function useAsCover(Request $request, CoverStudio $studio, string $token): RedirectResponse
    {
        $data = $request->validate(['post_id' => ['required', 'integer', Rule::exists('posts', 'id')]]);
        $post = Post::query()->findOrFail($data['post_id']);

        if (! $studio->useAsCover($token, $post, $request->user())) {
            return to_route('admin.blog.cover-studio.index')->withErrors(['post_id' => __('admin.cover_studio.expired')]);
        }

        return to_route('admin.blog.cover-studio.index', ['cover' => $token])->with('status', 'cover-used')->with('used_post', $post->id);
    }

    public function destroy(CoverStudio $studio, string $token): RedirectResponse
    {
        $studio->delete($token);

        return to_route('admin.blog.cover-studio.index')->with('status', 'cover-deleted');
    }
}
