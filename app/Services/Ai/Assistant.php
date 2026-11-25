<?php

namespace App\Services\Ai;

use App\Branding\Branding;

/**
 * The AI help members get in the app: explaining a question or a piece of text, short
 * translations, writing a first draft or improving one, and reviewing a text. Every answer
 * is guidance in the member's language; nothing is invented about the member. Each method
 * returns null when AI is unavailable.
 */
class Assistant
{
    /** Kinds of text the writing and review tools know (labels: app.assistant.kinds.*). */
    public const KINDS = ['email', 'post', 'description', 'summary', 'letter', 'other'];

    /** Longest text the writing and review tools accept, in characters. */
    public const MAX_LENGTH = 10000;

    private const GROUND_RULES = <<<'TEXT'
        You are the writing assistant of {site}, an online service. Be accurate, brief and
        practical. Never invent facts about the member or anyone else; where something is
        missing, say so. Format answers with short headings on their own line starting with
        "## ", lists with lines starting with "- ", and **bold** only for key terms; no tables,
        no other Markdown, no emojis.
        TEXT;

    public function __construct(private readonly GeminiClient $ai, private readonly Branding $branding) {}

    public function available(): bool
    {
        return $this->ai->configured();
    }

    /**
     * What a question or a piece of text means, and how to answer or use it well.
     */
    public function explain(string $question, ?string $context): ?string
    {
        return $this->ai->for('ai_basic')->text($this->rules('Explain what this question or text means, what a good answer or next step includes, and common mistakes. Use short paragraphs or a short list.'), $this->lines([
            'Question or text' => $question,
            'Context' => $context,
        ]));
    }

    /**
     * A short text in the other language.
     */
    public function translate(string $text, string $to): ?string
    {
        $language = $to === 'ar' ? 'Arabic' : 'English';

        return $this->ai->for('ai_basic')->text(
            $this->groundRules()."\nTranslate the text into {$language}, naturally and accurately. Keep names, numbers and dates exactly. Answer with the translation only.",
            $text,
            0,
        );
    }

    /**
     * A first draft from the member's own facts, or an improved version of their draft.
     */
    public function write(string $kind, string $language, string $facts, ?string $draft): ?string
    {
        $written = $language === 'ar' ? 'Arabic' : 'English';

        return $this->ai->for('ai_writing')->text(
            $this->groundRules()."\nWrite in {$written}. ".($draft
                ? 'Improve the member\'s draft: clearer structure, stronger opening and closing, correct language. Keep their voice and every fact; add nothing they did not say.'
                : 'Write a first draft only from the facts the member gives. Where something is missing, leave a bracketed note such as [add an example] instead of inventing it.')
            .' Answer with the text only, no title or commentary.',
            $this->lines(['Kind of text' => str_replace('_', ' ', $kind), 'Member\'s facts and wishes' => $facts, 'Draft' => $draft]),
            0.6,
        );
    }

    /**
     * Feedback on a text.
     *
     * @return array{summary: string, strengths: list<string>, improve: list<string>, fixes: list<array{quote: string, suggestion: string, replacement: string}>}|null
     */
    public function review(string $kind, string $text): ?array
    {
        $answer = $this->ai->for('ai_review')->json($this->rules(
            'Review this text like a careful editor. Be specific and kind. '
            .'Answer as JSON: {"summary": string, "strengths": [string], "improve": [string], "fixes": [{"quote": string, "suggestion": string, "replacement": string}]}; '
            .'"quote" is an exact short phrase from the text (in its own language), "suggestion" how to change it, '
            .'"replacement" the exact new wording for the quote in the text\'s language (empty when the fix is not a rewording).'
        ), $this->lines(['Kind of text' => str_replace('_', ' ', $kind), 'Text' => $text]));

        if (! $answer) {
            return null;
        }

        $fixes = [];
        foreach (array_slice((array) ($answer['fixes'] ?? []), 0, 12) as $fix) {
            if (is_array($fix) && is_string($fix['quote'] ?? null) && is_string($fix['suggestion'] ?? null)) {
                $fixes[] = ['quote' => $fix['quote'], 'suggestion' => $fix['suggestion'], 'replacement' => is_string($fix['replacement'] ?? null) ? $fix['replacement'] : ''];
            }
        }

        return ['summary' => (string) ($answer['summary'] ?? ''), 'strengths' => $this->strings($answer['strengths'] ?? []), 'improve' => $this->strings($answer['improve'] ?? []), 'fixes' => $fixes];
    }

    private function groundRules(): string
    {
        return str_replace('{site}', $this->branding->name('en'), self::GROUND_RULES);
    }

    /** The ground rules, the task, and the language to answer in (the member's). */
    private function rules(string $task): string
    {
        $language = app()->getLocale() === 'ar' ? 'Arabic' : 'English';

        return $this->groundRules()."\n{$task}\nWrite your answer in {$language}.";
    }

    /**
     * @param  array<string, string|null>  $parts
     */
    private function lines(array $parts): string
    {
        return collect($parts)->filter(fn ($value) => filled($value))->map(fn ($value, $label) => "{$label}:\n{$value}")->implode("\n\n");
    }

    /**
     * @return list<string>
     */
    private function strings(mixed $items): array
    {
        return array_values(array_filter(array_map(fn ($item) => is_string($item) ? trim($item) : null, array_slice((array) $items, 0, 12))));
    }
}
