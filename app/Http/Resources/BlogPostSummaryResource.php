<?php

namespace App\Http\Resources;

use App\Models\Post;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/**
 * A published blog post as a link: title, summary, its section, language and date.
 *
 * @mixin Post
 */
class BlogPostSummaryResource extends JsonResource
{
    /**
     * @return array<string, mixed>
     */
    public function toArray(Request $request): array
    {
        return [
            'id' => $this->id,
            'title' => $this->title,
            'excerpt' => $this->excerpt ?: $this->seoDescription(),
            'url' => $this->url(),
            'locale' => $this->locale,
            'section' => $this->category?->localized('name', $this->locale),
            'cover_url' => $this->coverUrl(),
            'published_at' => $this->published_at?->toIso8601String(),
            'reading_minutes' => $this->readingMinutes(),
        ];
    }
}
