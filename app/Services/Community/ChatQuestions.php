<?php

namespace App\Services\Community;

use App\Branding\Branding;
use App\Jobs\NotifyTelegramQuestionJob;
use App\Models\ForumCategory;
use App\Models\KnowledgeQuestion;
use App\Models\MemberProfile;
use App\Models\User;
use App\Notifications\NotificationCatalog;
use App\Notifications\StaffAlerts;
use App\Services\Ai\GeminiClient;
use App\Settings\SettingsService;
use App\Support\SitePages;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Str;

/**
 * Questions asked in the chats (Telegram, WhatsApp, the app's assistant) become forum threads, so
 * others with the same question find them. They come from the knowledge base, where the same
 * question asked again is one row, so each reaches the forums once. A real question (never small
 * talk, never one about the asker's own account) goes with an answer when staff verified one or
 * someone rated the assistant's answer helpful; otherwise it goes alone after a day, for members
 * and staff to answer. Each kind is off, waits for staff review (Admin → Knowledge → Forum) or
 * publishes, as set in Admin → Settings → Community. The asker is never named, and email
 * addresses, phone numbers, long numbers and @names are taken out.
 */
class ChatQuestions
{
    /** Hours the askers have to rate an answer before a question goes without one. */
    public const RATING_HOURS = 24;

    public const MODES = ['off', 'review', 'direct'];

    /** On its way to the forums: in staff review, posted, or left out (by the settings, or by staff). */
    public const REVIEW = 'review';

    public const PUBLISHED = 'published';

    public const SKIPPED = 'skipped';

    public const DISCARDED = 'discarded';

    /** Asked before questions went from the knowledge base to the forums: each waits for staff review, never published on its own. */
    public const EARLIER = 'earlier';

    /** Questions anyone could ask ("personal" ones are about the asker's own account). */
    private const KINDS = ['general', 'unanswered'];

    /** Sections a question is never put in: they are not for questions. */
    private const NOT_FOR_QUESTIONS = ['announcements'];

    public const FALLBACK = 'help';

    /** The accounts the questions and the answers are posted as. */
    public const ACCOUNTS = ['telegram_questions', 'site_assistant'];

    public function __construct(
        private readonly SettingsService $settings,
        private readonly ForumService $forums,
        private readonly GeminiClient $ai,
    ) {}

    /**
     * Moves on every question ready to: answered by staff, rated helpful, or a day old.
     *
     * @return array{published: int, review: int, skipped: int}
     */
    public function process(): array
    {
        $done = ['published' => 0, 'review' => 0, 'skipped' => 0];
        if (! $this->enabled()) {
            return $done;
        }

        KnowledgeQuestion::query()->whereIn('kind', self::KINDS)->where('status', '!=', KnowledgeQuestion::OFF_TOPIC)
            ->where(fn ($q) => $q->where('forum_status', self::EARLIER)
                ->orWhere(fn ($q) => $q->whereNull('forum_status')
                    ->where(fn ($q) => $q->where('status', KnowledgeQuestion::VERIFIED)->orWhere('up_votes', '>', 0)->orWhere('created_at', '<=', now()->subHours(self::RATING_HOURS)))))
            ->orderBy('id')->limit(50)->get()
            ->each(function (KnowledgeQuestion $question) use (&$done): void {
                $done[$this->route($question)]++;
            });

        return $done;
    }

    /** Publishes a question as a thread, with the answer when it goes with one. */
    public function publish(KnowledgeQuestion $question, ?User $staff = null): void
    {
        $category = $question->forumCategory ?? ForumCategory::query()->where('slug', self::FALLBACK)->firstOrFail();

        DB::transaction(function () use ($question, $category, $staff): void {
            $text = (string) ($question->forum_question ?: $question->question);
            $title = $question->forum_title ?: Str::limit(Str::squish($text), 120, '…');
            $thread = $this->forums->startThread($this->author('telegram_questions', __('community.questions_account_name')), $category, $title, $text, prefix: $question->forum_prefix);
            if ($question->forum_with_answer && filled($question->forum_answer)) {
                $this->forums->reply($this->author('site_assistant', __('community.assistant_name', ['brand' => app(Branding::class)->name()])), $thread, (string) $question->forum_answer);
            }
            $question->forceFill(['forum_status' => self::PUBLISHED, 'forum_thread_id' => $thread->id, 'forum_decided_by' => $staff?->id, 'forum_decided_at' => now()])->save();
        });

        $thread = $question->fresh()->forumThread;
        $kind = $question->forum_with_answer ? 'answered' : 'unanswered';
        StaffAlerts::send("staff_telegram_{$kind}", ['thread' => $thread->title, 'review' => false], $thread->url(), except: $staff);
        NotifyTelegramQuestionJob::dispatch($thread->id, "forum_telegram_{$kind}");
    }

    /** Staff verified an answer for a question already posted without one: it becomes the thread's reply. */
    public function answerLater(KnowledgeQuestion $question): void
    {
        if (! app(SitePages::class)->communityOn()) {
            return;
        }
        $answer = $this->answerFor($question);
        if ($question->forum_status !== self::PUBLISHED || $question->forum_with_answer || ! $question->forumThread || $answer === null) {
            return;
        }
        $this->forums->reply($this->author('site_assistant', __('community.assistant_name', ['brand' => app(Branding::class)->name()])), $question->forumThread, $answer);
        $question->forceFill(['forum_with_answer' => true, 'forum_answer' => $answer])->save();
    }

    /** Whether either kind of question may reach the forums (never while the community is off). */
    public function enabled(): bool
    {
        return app(SitePages::class)->communityOn() && ($this->mode(true) !== 'off' || $this->mode(false) !== 'off');
    }

    /** Off, review or direct, for questions with a helpful answer or without one. */
    public function mode(bool $answered): string
    {
        $mode = $this->settings->get($answered ? 'community.telegram_answered' : 'community.telegram_unanswered');

        return in_array($mode, self::MODES, true) ? $mode : 'off';
    }

    /** Takes out what could name the asker: email addresses, phone numbers and other long numbers, @names. */
    public static function anonymize(string $text): string
    {
        $text = preg_replace('/[^\s@]+@[^\s@]+\.[^\s@]+/u', '[…]', $text) ?? $text;
        // Phone and ID numbers: nine digits or more (years and scores stay).
        $text = preg_replace_callback('/\+?\d[\d\s\-().]{6,}\d/u', fn (array $m) => preg_match_all('/\d/', $m[0]) >= 9 ? '[…]' : $m[0], $text) ?? $text;
        $text = preg_replace('/(?<![\w.])@\w{3,}/u', '[…]', $text) ?? $text;

        return trim($text);
    }

    /**
     * The sections a question may go in, with their labels (or "country code" where a country is asked).
     *
     * @return array<string, array{title: string, labels: list<string>|null, country: bool, required: bool}>
     */
    public function sections(): array
    {
        return ForumCategory::query()->whereNotIn('slug', self::NOT_FOR_QUESTIONS)->where('is_locked', false)->where('post_access', 'members')
            ->whereDoesntHave('children')->with('parent')->ordered()->get()
            ->mapWithKeys(fn (ForumCategory $category) => [$category->slug => [
                'title' => trim(($category->parent ? $category->parent->localized('title', 'en').' › ' : '').$category->localized('title', 'en')),
                'labels' => $category->prefix_type === 'list' ? array_keys($category->prefixChoices()) : null,
                'country' => $category->prefix_type === 'country',
                'required' => (bool) $category->prefix_required,
            ]])->all();
    }

    /**
     * The answer that goes with a question: the one staff verified, else the assistant's when
     * someone rated it helpful (and nobody rated it wrong). None otherwise.
     */
    public function answerFor(KnowledgeQuestion $question): ?string
    {
        $verified = $question->status === KnowledgeQuestion::VERIFIED
            ? ($question->locale === 'en' ? ($question->answer_en ?: $question->answer_ar) : ($question->answer_ar ?: $question->answer_en))
            : null;
        $helpful = $question->status === KnowledgeQuestion::AI && $question->up_votes > 0 ? $question->last_answer : null;
        $answer = trim((string) ($verified ?? $helpful));

        return $answer === '' ? null : self::anonymize($answer);
    }

    /** Where a ready question goes now: left out, to review, or published. */
    private function route(KnowledgeQuestion $question): string
    {
        $answer = $this->answerFor($question);
        $earlier = $question->forum_status === self::EARLIER;
        $mode = $this->mode($answer !== null);
        // Questions from before: to staff review, whatever the setting says (unless it is off).
        $mode = $earlier && $mode !== 'off' ? 'review' : $mode;
        $text = self::anonymize((string) $question->question);

        if ($mode === 'off' || mb_strlen($text) < 12) {
            $question->forceFill(['forum_status' => self::SKIPPED, 'forum_question' => $text, 'forum_decided_at' => now()])->save();

            return 'skipped';
        }

        [$slug, $prefix, $title] = $this->place($text, $question);
        $question->forceFill([
            'forum_question' => $text,
            'forum_answer' => $answer,
            'forum_with_answer' => $answer !== null,
            'forum_title' => $title,
            'forum_category_id' => ForumCategory::query()->where('slug', $slug)->value('id'),
            'forum_prefix' => $prefix,
            'forum_status' => self::REVIEW,
        ])->save();

        if ($mode === 'review') {
            if ($earlier) {
                return 'review'; // many at once: no alert for each
            }
            StaffAlerts::send('staff_telegram_'.($answer !== null ? 'answered' : 'unanswered'), ['thread' => $title ?? Str::limit(Str::squish($text), 120, '…'), 'review' => true], route('admin.knowledge.forum'));

            return 'review';
        }
        $this->publish($question->fresh());

        return 'published';
    }

    /**
     * The section, label and a short title, chosen by the AI from the sections that exist; the
     * general section and the question itself when the AI is not set up or picks something else.
     *
     * @return array{0: string, 1: string|null, 2: string|null}
     */
    private function place(string $text, KnowledgeQuestion $question): array
    {
        $sections = $this->sections();
        $fallback = [self::FALLBACK, null, null];
        if (! $this->ai->configured() || ! isset($sections[self::FALLBACK])) {
            return $fallback;
        }

        $list = collect($sections)->map(fn (array $s, string $slug) => "- {$slug}: {$s['title']}".($s['labels'] ? ' (labels: '.implode(', ', $s['labels']).')' : '').($s['country'] ? ' (label: the ISO country code the question is about)' : ''))->implode("\n");
        $picked = $this->ai->for('forum_questions', subject: $question)->json(
            "You file a member's question in the forum section that fits it best. Sections:\n{$list}\n"
            .'Answer as JSON: {"section": slug, "label": label or null, "title": string}. Use "'.self::FALLBACK.'" when no other section fits. '
            .'"title" is a short, clear forum title for the question (at most 90 characters) in the language of the question, with nothing that names the person.',
            $text,
        );

        $slug = is_string($picked['section'] ?? null) ? $picked['section'] : '';
        if (! isset($sections[$slug])) {
            return $fallback;
        }
        $label = is_string($picked['label'] ?? null) ? $picked['label'] : null;
        $section = $sections[$slug];
        $valid = $label !== null && ($section['country']
            ? array_key_exists(strtoupper($label), ForumCategory::query()->where('slug', $slug)->first()?->prefixChoices() ?? [])
            : in_array($label, $section['labels'] ?? [], true));
        $label = $valid ? ($section['country'] ? strtoupper((string) $label) : $label) : null;
        if ($label === null && $section['required']) {
            return $fallback;
        }
        $title = is_string($picked['title'] ?? null) && mb_strlen(trim($picked['title'])) >= 8 ? Str::limit(self::anonymize(trim($picked['title'])), 120, '…') : null;

        return [$slug, $label, $title];
    }

    /** The account a question or the assistant's answer is posted as (made the first time). */
    private function author(string $username, string $name): User
    {
        $profile = MemberProfile::query()->where('username', $username)->first();
        if ($profile) {
            return $profile->user;
        }

        // No one reads its notifications, and its address receives no mail: every one is off.
        $user = User::query()->forceCreate([
            'name' => $name,
            'email' => $username.'@accounts.saas.invalid',
            'password' => Hash::make(Str::random(64)),
            'email_verified_at' => now(),
            'notification_preferences' => array_fill_keys(array_keys(NotificationCatalog::TYPES), array_fill_keys(NotificationCatalog::CHANNELS, false)),
        ]);
        MemberProfile::query()->forceCreate(['user_id' => $user->id, 'username' => $username, 'display_name' => $name]);

        return $user;
    }
}
