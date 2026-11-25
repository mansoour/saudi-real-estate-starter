<?php

namespace App\Console\Commands;

use App\Branding\Branding;
use App\Models\ForumCategory;
use App\Models\ForumThread;
use App\Models\User;
use App\Services\Community\CommunityGuides;
use App\Services\Community\ForumService;
use App\Support\SitePages;
use App\Support\TitleCase;
use Illuminate\Console\Attributes\Description;
use Illuminate\Console\Attributes\Signature;
use Illuminate\Console\Command;

#[Signature('saas:seed-community-guides {author : Email of the staff account that posts the guides} {--username=team : Community username to give the author if they have none} {--display-name= : Display name to give the author if they have none (default: the site name and "Team")} {--locale= : Language of the guides (default: the main language of the site)}')]
#[Description('Post the team starter guide threads in the community; threads that already exist are skipped')]
class SeedCommunityGuidesCommand extends Command
{
    public function handle(ForumService $forums): int
    {
        if (! app(SitePages::class)->communityOn()) {
            $this->warn('The community is switched off (Admin > Settings > Community): nothing was posted.');

            return self::SUCCESS;
        }

        $author = User::query()->where('email', $this->argument('author'))->first();

        if (! $author || ! $author->roles()->exists()) {
            $this->error('The author must be an existing staff account (with an administrative role).');

            return self::FAILURE;
        }

        if (! $author->memberProfile?->username) {
            $author->memberProfile()->updateOrCreate([], [
                'username' => (string) $this->option('username'),
                'display_name' => (string) ($this->option('display-name') ?: __('community.team_name', ['brand' => app(Branding::class)->name()])),
                'visibility' => 'public',
            ]);
            $author->unsetRelation('memberProfile');
        }

        $posted = 0;

        foreach (CommunityGuides::all((string) ($this->option('locale') ?: config('saas.default_locale', 'en'))) as $guide) {
            $category = ForumCategory::query()->where('slug', $guide['category'])->first();

            if (! $category || ForumThread::query()->withTrashed()->whereIn('title', array_unique([$guide['title'], TitleCase::english($guide['title'])]))->exists()) {
                continue;
            }

            // The guide's prefix only when the category offers it.
            $prefix = isset($guide['prefix']) && array_key_exists($guide['prefix'], $category->prefixChoices()) ? $guide['prefix'] : null;
            $thread = $forums->startThread($author, $category, $guide['title'], $guide['body'], prefix: $prefix);

            if ($guide['pinned'] ?? false) {
                $thread->forceFill(['is_pinned' => true])->save();
            }

            $posted++;
        }

        $this->info("{$posted} guide thread(s) posted.");

        return self::SUCCESS;
    }
}
