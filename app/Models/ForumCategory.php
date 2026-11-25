<?php

namespace App\Models;

use App\Support\Countries;
use App\Support\HasLocalizedFields;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

/**
 * A forum category: a main category or one of its subcategories, with who may view it
 * (everyone, signed-in members, or chosen roles) and who may start threads and reply
 * (members, or chosen roles). Moderators can always view and post.
 */
#[Fillable(['parent_id', 'slug', 'title', 'description', 'icon', 'image_path', 'sort_order', 'is_locked', 'view_access', 'view_roles', 'post_access', 'post_roles', 'prefix_type', 'prefixes', 'prefix_required'])]
class ForumCategory extends Model
{
    use HasLocalizedFields;

    public const LOCALIZED = ['title', 'description'];

    public const VIEW_ACCESS = ['public', 'members', 'roles'];

    public const POST_ACCESS = ['members', 'roles'];

    /** What a thread's title may start with: a country (its flag) or one of the category's own labels. */
    public const PREFIX_TYPES = ['country', 'list'];

    /**
     * Categories merged into another: old address => [category, label]. Their addresses
     * redirect, so links shared before the merge keep working.
     *
     * @var array<string, array{0: string, 1: string|null}>
     */
    public const MOVED = [];

    protected function casts(): array
    {
        return [
            'is_locked' => 'boolean',
            'sort_order' => 'integer',
            'view_roles' => 'array',
            'post_roles' => 'array',
            'prefixes' => 'array',
            'prefix_required' => 'boolean',
            'last_post_at' => 'datetime',
        ];
    }

    /**
     * @return BelongsTo<ForumCategory, $this>
     */
    public function parent(): BelongsTo
    {
        return $this->belongsTo(self::class, 'parent_id');
    }

    /**
     * @return HasMany<ForumCategory, $this>
     */
    public function children(): HasMany
    {
        return $this->hasMany(self::class, 'parent_id')->orderBy('sort_order')->orderBy('id');
    }

    /**
     * @return HasMany<ForumThread, $this>
     */
    public function threads(): HasMany
    {
        return $this->hasMany(ForumThread::class, 'category_id');
    }

    /**
     * @return BelongsTo<ForumThread, $this>
     */
    public function lastThread(): BelongsTo
    {
        return $this->belongsTo(ForumThread::class, 'last_thread_id');
    }

    /**
     * @param  Builder<ForumCategory>  $query
     */
    public function scopeOrdered(Builder $query): void
    {
        $query->orderBy('sort_order')->orderBy('id');
    }

    public function getRouteKeyName(): string
    {
        return 'slug';
    }

    public function imageUrl(): ?string
    {
        return $this->image_path ? route('media.forum-category', $this).'?v='.substr(md5($this->image_path), 0, 8) : null;
    }

    /**
     * The prefixes a new thread may take, as [value => label]: country codes, or the category's labels.
     *
     * @return array<string, string>
     */
    public function prefixChoices(): array
    {
        return match ($this->prefix_type) {
            'country' => collect(Countries::options())->mapWithKeys(fn (array $country) => [$country['code'] => $country['name']])->all(),
            'list' => collect($this->prefixes ?? [])->mapWithKeys(fn (array $prefix) => [$prefix['key'] => $this->prefixLabel($prefix)])->all(),
            default => [],
        };
    }

    /**
     * How a thread's prefix shows: a flag and country name, or the label in the reader's language.
     *
     * @return array{flag: string, text: string}|null
     */
    public function prefixFor(?string $value): ?array
    {
        if (! $value) {
            return null;
        }
        if ($this->prefix_type === 'country') {
            return in_array($value, Countries::CODES, true) ? ['flag' => $value, 'text' => Countries::name($value)] : null;
        }
        $prefix = collect($this->prefixes ?? [])->firstWhere('key', $value);

        return $prefix ? ['flag' => '', 'text' => $this->prefixLabel($prefix)] : null;
    }

    /** @param  array{key: string, en?: string, ar?: string}  $prefix */
    private function prefixLabel(array $prefix): string
    {
        $locale = app()->getLocale();

        return filled($prefix[$locale] ?? null) ? $prefix[$locale] : ($prefix['en'] ?? $prefix['ar'] ?? $prefix['key']);
    }
}
