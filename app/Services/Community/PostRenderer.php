<?php

namespace App\Services\Community;

use App\Models\MemberProfile;
use League\CommonMark\Environment\Environment;
use League\CommonMark\Extension\CommonMark\CommonMarkCoreExtension;
use League\CommonMark\Extension\CommonMark\Node\Inline\Link;
use League\CommonMark\Extension\ExternalLink\ExternalLinkExtension;
use League\CommonMark\Extension\GithubFlavoredMarkdownExtension;
use League\CommonMark\Extension\Mention\Mention;
use League\CommonMark\Extension\Mention\MentionExtension;
use League\CommonMark\MarkdownConverter;

/**
 * Turns a post's Markdown into safe HTML: raw HTML is shown as text, unsafe links are
 * dropped, outside links open in a new tab with nofollow, images become plain links
 * (no tracking pixels), and @username links to members who exist.
 */
class PostRenderer
{
    public const MENTION_PATTERN = '/(?<![\w@\/])@([a-z0-9_]{3,30})\b/';

    /**
     * Usernames written as @mentions that belong to real members.
     *
     * @return list<string>
     */
    public function mentionedUsernames(string $markdown): array
    {
        preg_match_all(self::MENTION_PATTERN, $markdown, $matches);
        $names = array_values(array_unique($matches[1]));

        return $names === [] ? [] : MemberProfile::query()->whereIn('username', $names)->pluck('username')->all();
    }

    public function html(string $markdown): string
    {
        $known = array_flip($this->mentionedUsernames($markdown));

        $environment = new Environment([
            'html_input' => 'escape',
            'allow_unsafe_links' => false,
            'max_nesting_level' => 20,
            'external_link' => [
                'internal_hosts' => [parse_url((string) config('app.url'), PHP_URL_HOST) ?: 'localhost'],
                'open_in_new_window' => true,
                'nofollow' => 'external',
                'noopener' => 'external',
                'noreferrer' => 'external',
            ],
            'mentions' => [
                'member' => [
                    'prefix' => '@',
                    'pattern' => '[a-z0-9_]{3,30}(?![\w])',
                    'generator' => function (Mention $mention) use ($known): ?Link {
                        if (! isset($known[$mention->getIdentifier()])) {
                            return null;
                        }

                        $mention->setUrl(route('community.members.show', $mention->getIdentifier()));
                        $mention->data->set('attributes/class', 'mention');

                        return $mention;
                    },
                ],
            ],
        ]);
        $environment->addExtension(new CommonMarkCoreExtension);
        $environment->addExtension(new GithubFlavoredMarkdownExtension);
        $environment->addExtension(new ExternalLinkExtension);
        $environment->addExtension(new MentionExtension);

        $html = (string) (new MarkdownConverter($environment))->convert($markdown);

        // Pictures from other sites would tell them who reads the page: link to them instead.
        return (string) preg_replace_callback('/<img src="([^"]*)" alt="([^"]*)"[^>]*>/', fn (array $m) => '<a href="'.$m[1].'" rel="nofollow noopener noreferrer ugc" target="_blank">'.($m[2] !== '' ? $m[2] : $m[1]).'</a>', $html);
    }
}
