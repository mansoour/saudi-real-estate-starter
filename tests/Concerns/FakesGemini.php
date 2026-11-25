<?php

namespace Tests\Concerns;

use Illuminate\Http\Client\Request;
use Illuminate\Support\Facades\Http;

/**
 * Gemini without the network: embeddings are bags of words (texts sharing words are alike,
 * so searching behaves like the real thing), and each answer is the next one given, as JSON
 * for the knowledge base's decision or as text for a personal answer.
 */
trait FakesGemini
{
    /** @var list<array<string, mixed>|string> */
    protected array $geminiReplies = [];

    protected function fakeGemini(array $extra = []): void
    {
        config(['services.gemini.key' => 'fixture-key']);
        Http::fake([
            ...$extra,
            'generativelanguage.googleapis.com/*batchEmbedContents' => fn (Request $request) => Http::response([
                'embeddings' => array_map(fn (array $item) => ['values' => self::bagOfWords($item['content']['parts'][0]['text'])], $request['requests']),
            ]),
            'generativelanguage.googleapis.com/*generateContent' => function () {
                $reply = array_shift($this->geminiReplies) ?? ['type' => 'general', 'found' => false, 'answer' => '', 'used' => []];

                return Http::response(['candidates' => [['content' => ['parts' => [['text' => is_array($reply) ? json_encode($reply, JSON_UNESCAPED_UNICODE) : $reply]]]]]]);
            },
        ]);
    }

    /** The next answers Gemini gives, in order. */
    protected function geminiAnswers(array|string ...$replies): void
    {
        $this->geminiReplies = [...$this->geminiReplies, ...$replies];
    }

    protected function generateCalls(): int
    {
        return collect(Http::recorded())->filter(fn (array $pair) => str_contains($pair[0]->url(), 'generateContent'))->count();
    }

    /** @return list<float> */
    public static function bagOfWords(string $text): array
    {
        $vector = array_fill(0, 768, 0.0);
        foreach (preg_split('/[^\p{L}\p{N}]+/u', mb_strtolower($text)) as $word) {
            if (mb_strlen($word) >= 3) {
                $vector[crc32($word) % 768] += 1.0;
            }
        }

        return $vector;
    }
}
