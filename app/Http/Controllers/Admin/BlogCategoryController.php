<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\BlogCategory;
use App\Services\Audit\AuditLogger;
use Illuminate\Contracts\View\View;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;

/**
 * Blog sections: name and description in every language, address, order, and whether the
 * section shows on the blog. A section with posts cannot be deleted.
 */
class BlogCategoryController extends Controller
{
    public function __construct(private readonly AuditLogger $audit) {}

    public function index(): View
    {
        return view('admin.blog.categories.index', ['categories' => BlogCategory::query()->withCount('posts')->orderBy('sort_order')->orderBy('id')->get()]);
    }

    public function create(): View
    {
        return view('admin.blog.categories.form', ['category' => new BlogCategory(['is_visible' => true, 'sort_order' => BlogCategory::query()->max('sort_order') + 1])]);
    }

    public function store(Request $request): RedirectResponse
    {
        $category = BlogCategory::query()->create($this->validated($request));
        $this->audit->record('blog.category_created', $category, ['slug' => $category->slug]);

        return redirect()->route('admin.blog.categories.index')->with('status', 'category-saved');
    }

    public function edit(BlogCategory $category): View
    {
        return view('admin.blog.categories.form', ['category' => $category]);
    }

    public function update(Request $request, BlogCategory $category): RedirectResponse
    {
        $category->update($this->validated($request, $category));
        $this->audit->record('blog.category_updated', $category, ['slug' => $category->slug]);

        return redirect()->route('admin.blog.categories.index')->with('status', 'category-saved');
    }

    public function destroy(BlogCategory $category): RedirectResponse
    {
        if ($category->posts()->exists()) {
            return back()->with('status', 'category-in-use');
        }

        $category->delete();
        $this->audit->record('blog.category_deleted', null, ['slug' => $category->slug]);

        return redirect()->route('admin.blog.categories.index')->with('status', 'category-deleted');
    }

    /**
     * @return array<string, mixed>
     */
    private function validated(Request $request, ?BlogCategory $category = null): array
    {
        $data = $request->validate([
            'slug' => ['required', 'string', 'max:60', 'regex:/^[a-z0-9][a-z0-9-]*$/', Rule::unique('blog_categories', 'slug')->ignore($category?->id)],
            ...BlogCategory::localizedRules('name', max: 80),
            ...BlogCategory::localizedRules('description', required: false, max: 300),
            'sort_order' => ['nullable', 'integer', 'min:0', 'max:999'],
            'is_visible' => ['boolean'],
        ], ['slug.regex' => __('admin.blog.sections.slug_hint')]);

        return [...$data, 'sort_order' => (int) ($data['sort_order'] ?? 0), 'is_visible' => $request->boolean('is_visible')];
    }
}
