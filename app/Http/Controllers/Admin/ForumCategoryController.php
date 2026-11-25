<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\ForumCategory;
use App\Services\Audit\AuditLogger;
use App\Support\OptimizedImage;
use Illuminate\Contracts\View\View;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Illuminate\Validation\Rule;
use Spatie\Permission\Models\Role;
use Symfony\Component\HttpFoundation\Response;

/**
 * Forum categories: main categories and their subcategories, each with its title and
 * description per language, icon, image, order, lock, and who may view and post.
 */
class ForumCategoryController extends Controller
{
    private const DISK = 'media';

    public function __construct(private readonly AuditLogger $audit) {}

    public function index(): View
    {
        return view('admin.forums.index', [
            'categories' => ForumCategory::query()->whereNull('parent_id')->ordered()->with(['children' => fn ($q) => $q->ordered()])->get(),
        ]);
    }

    public function create(Request $request): View
    {
        return view('admin.forums.form', $this->formData(new ForumCategory([
            'parent_id' => $request->integer('parent') ?: null,
            'view_access' => 'public',
            'post_access' => 'members',
        ])));
    }

    public function store(Request $request): RedirectResponse
    {
        $category = new ForumCategory;
        $this->save($request, $category);
        $this->audit->record('forums.category_created', $category, ['slug' => $category->slug]);

        return redirect()->route('admin.forums.index')->with('status', 'saved');
    }

    public function edit(ForumCategory $forum): View
    {
        return view('admin.forums.form', $this->formData($forum));
    }

    public function update(Request $request, ForumCategory $forum): RedirectResponse
    {
        $this->save($request, $forum);
        $this->audit->record('forums.category_updated', $forum, ['slug' => $forum->slug]);

        return redirect()->route('admin.forums.index')->with('status', 'saved');
    }

    /**
     * Only an empty category with no subcategories can be deleted (threads are never lost).
     */
    public function destroy(ForumCategory $forum): RedirectResponse
    {
        if ($forum->threads()->withTrashed()->exists() || $forum->children()->exists()) {
            return redirect()->route('admin.forums.index')->with('status', 'not-empty');
        }

        $this->deleteImage($forum);
        $forum->delete();
        $this->audit->record('forums.category_deleted', $forum, ['slug' => $forum->slug]);

        return redirect()->route('admin.forums.index')->with('status', 'deleted');
    }

    public function image(ForumCategory $category): Response
    {
        $path = $category->image_path;
        abort_unless($path && Storage::disk(self::DISK)->exists($path), 404);

        return app(OptimizedImage::class)->response(Storage::disk(self::DISK), $path, [
            'Content-Type' => ['png' => 'image/png', 'jpg' => 'image/jpeg', 'webp' => 'image/webp'][pathinfo($path, PATHINFO_EXTENSION)] ?? 'application/octet-stream',
            'Cache-Control' => 'public, max-age=31536000, immutable',
            'X-Content-Type-Options' => 'nosniff',
        ]);
    }

    private function save(Request $request, ForumCategory $category): void
    {
        $roles = Role::query()->pluck('name')->all();
        $parents = ForumCategory::query()->whereNull('parent_id')->when($category->exists, fn ($q) => $q->whereKeyNot($category->id))->pluck('id')->all();

        $data = $request->validate([
            ...ForumCategory::localizedRules('title', max: 80),
            ...ForumCategory::localizedRules('description', required: false, max: 300),
            'slug' => ['required', 'string', 'max:80', 'regex:/^[a-z0-9-]+$/', Rule::unique('forum_categories', 'slug')->ignore($category->id)],
            // One level of subcategories: a main category with children cannot become a subcategory.
            'parent_id' => ['nullable', 'integer', Rule::in($parents), Rule::prohibitedIf($category->exists && $category->children()->exists())],
            'icon' => ['nullable', 'string', 'max:40', 'regex:/^[a-z0-9-]+$/'],
            'sort_order' => ['required', 'integer', 'min:0', 'max:1000'],
            'is_locked' => ['boolean'],
            'view_access' => ['required', Rule::in(ForumCategory::VIEW_ACCESS)],
            'view_roles' => ['array', Rule::requiredIf($request->input('view_access') === 'roles')],
            'view_roles.*' => [Rule::in($roles)],
            'post_access' => ['required', Rule::in(ForumCategory::POST_ACCESS)],
            'post_roles' => ['array', Rule::requiredIf($request->input('post_access') === 'roles')],
            'post_roles.*' => [Rule::in($roles)],
            'image' => ['nullable', 'file', 'mimes:png,jpg,jpeg,webp', 'max:1024', 'dimensions:max_width=2400,max_height=1600'],
            'remove_image' => ['boolean'],
            'prefix_type' => ['nullable', Rule::in(ForumCategory::PREFIX_TYPES)],
            'prefix_list' => ['nullable', 'string', 'max:2000', Rule::requiredIf($request->input('prefix_type') === 'list')],
            'prefix_required' => ['boolean'],
        ]);

        $category->fill([
            ...collect($data)->except(['image', 'remove_image', 'prefix_list'])->all(),
            'prefix_type' => $data['prefix_type'] ?? null,
            'prefixes' => ($data['prefix_type'] ?? null) === 'list' ? $this->prefixList($data['prefix_list'] ?? '') : null,
            'prefix_required' => ($data['prefix_type'] ?? null) !== null && $request->boolean('prefix_required'),
            'icon' => $data['icon'] ?? null,
            'is_locked' => $request->boolean('is_locked'),
            'view_roles' => $data['view_access'] === 'roles' ? array_values($data['view_roles'] ?? []) : null,
            'post_roles' => $data['post_access'] === 'roles' ? array_values($data['post_roles'] ?? []) : null,
        ]);

        if ($request->boolean('remove_image') || $request->file('image')) {
            $this->deleteImage($category);
        }

        if ($request->file('image') instanceof UploadedFile) {
            $file = $request->file('image');
            $category->image_path = 'forums/'.$category->slug.'-'.Str::random(8).'.'.($file->guessExtension() === 'jpeg' ? 'jpg' : $file->guessExtension());
            Storage::disk(self::DISK)->put($category->image_path, $file->getContent());
        }

        $category->save();
    }

    /**
     * One label per line, "English | العربية" (either side may be left out), at most 30.
     *
     * @return list<array{key: string, en: string, ar: string}>
     */
    private function prefixList(string $text): array
    {
        return collect(preg_split('/\R/u', $text))
            ->map(fn (string $line) => array_map('trim', explode('|', $line, 2)) + [1 => ''])
            ->filter(fn (array $parts) => $parts[0] !== '' || $parts[1] !== '')
            ->map(fn (array $parts) => ['key' => Str::limit(Str::slug($parts[0] ?: $parts[1]) ?: substr(md5($parts[1]), 0, 8), 40, ''), 'en' => mb_substr($parts[0], 0, 40), 'ar' => mb_substr($parts[1], 0, 40)])
            ->unique('key')->take(30)->values()->all();
    }

    private function deleteImage(ForumCategory $category): void
    {
        if ($category->image_path) {
            Storage::disk(self::DISK)->delete($category->image_path);
            $category->image_path = null;
        }
    }

    /**
     * @return array<string, mixed>
     */
    private function formData(ForumCategory $category): array
    {
        return [
            'category' => $category,
            'parents' => ForumCategory::query()->whereNull('parent_id')->when($category->exists, fn ($q) => $q->whereKeyNot($category->id))->ordered()->get(),
            'roles' => Role::query()->orderBy('name')->pluck('name'),
        ];
    }
}
