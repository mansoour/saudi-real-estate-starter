<?php

namespace App\Models;

use App\Support\HasLocalizedFields;
use App\Support\TitleCase;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;

/**
 * A blog section (news, guides, articles…), named and described in
 * every language. The description is the section page's search description.
 */
#[Fillable(['slug', 'name', 'description', 'sort_order', 'is_visible'])]
class BlogCategory extends Model
{
    use HasLocalizedFields;

    public const LOCALIZED = ['name', 'description'];

    protected static function booted(): void
    {
        static::saving(function (BlogCategory $category): void {
            $names = $category->name ?? [];
            foreach ($names as $locale => $name) {
                if (str_starts_with((string) $locale, 'en') && is_string($name)) {
                    $names[$locale] = TitleCase::english($name);
                }
            }
            $category->name = $names;
        });
    }

    protected function casts(): array
    {
        return ['sort_order' => 'integer', 'is_visible' => 'boolean'];
    }

    public function posts(): HasMany
    {
        return $this->hasMany(Post::class, 'category_id');
    }

    /**
     * @param  Builder<BlogCategory>  $query
     */
    public function scopeShown(Builder $query): void
    {
        $query->where('is_visible', true)->orderBy('sort_order')->orderBy('id');
    }

    public function url(): string
    {
        return route('blog.category', $this->slug);
    }
}
