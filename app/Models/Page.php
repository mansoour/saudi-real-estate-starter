<?php

namespace App\Models;

use App\Support\HasLocalizedFields;
use App\Support\SitePages;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use League\CommonMark\GithubFlavoredMarkdownConverter;

/**
 * A content page edited in administration, written in Markdown per language. A published
 * page with the address of a built-in page (BUILT_IN) replaces it.
 */
#[Fillable(['slug', 'title', 'summary', 'body', 'is_published', 'footer_group', 'sort_order', 'updated_by'])]
class Page extends Model
{
    use HasLocalizedFields;

    public const LOCALIZED = ['title', 'summary', 'body'];

    /** Built-in pages a published page can replace: slug => view. */
    public const BUILT_IN = ['about' => 'public.about', 'help' => 'public.help', 'privacy' => 'public.privacy', 'terms' => 'public.terms', 'refunds' => 'public.refunds', 'cookies' => 'public.cookies', 'not-found' => 'errors.404'];

    public const FOOTER_GROUPS = ['product', 'support', 'legal'];

    protected function casts(): array
    {
        return ['is_published' => 'boolean', 'sort_order' => 'integer'];
    }

    /**
     * @param  Builder<Page>  $query
     */
    public function scopePublished(Builder $query): void
    {
        $query->where('is_published', true);
    }

    /**
     * The body as HTML. Raw HTML in the Markdown is shown as text and unsafe links are
     * dropped, so page content cannot run scripts.
     */
    public function html(?string $locale = null): string
    {
        $converter = new GithubFlavoredMarkdownConverter(['html_input' => 'escape', 'allow_unsafe_links' => false]);

        return (string) $converter->convert((string) $this->localized('body', $locale));
    }

    /** Where it shows: the site page it is a custom version of, or /pages/{slug}. */
    public function url(): string
    {
        $route = SitePages::PAGES[$this->slug][0] ?? null;

        return match (true) {
            $route !== null => route($route),
            isset(SitePages::PAGES[$this->slug]) => url('/'.$this->slug),
            default => route('pages.show', $this->slug),
        };
    }
}
