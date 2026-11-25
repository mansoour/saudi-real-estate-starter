<?php

namespace App\Console\Commands;

use App\Services\Blog\ArticleIdeas;
use Illuminate\Console\Attributes\Description;
use Illuminate\Console\Attributes\Signature;
use Illuminate\Console\Command;

#[Signature('saas:blog-ideas')]
#[Description('Find topics for blog articles in the site\'s data (Admin → Blog → Article ideas)')]
class FindBlogIdeasCommand extends Command
{
    public function handle(ArticleIdeas $ideas): int
    {
        $this->info('New article ideas: '.$ideas->find());

        return self::SUCCESS;
    }
}
