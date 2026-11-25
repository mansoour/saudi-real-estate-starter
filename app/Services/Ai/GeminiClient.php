<?php

namespace App\Services\Ai;

use App\Models\AiCall;
use App\Models\User;
use App\Notifications\StaffAlerts;
use App\Settings\SecretStore;
use App\Settings\SettingsService;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Http\Client\ConnectionException;
use Illuminate\Http\Client\Response;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Log;
use Throwable;

/**
 * Asks Gemini for a JSON answer. The key is entered in Admin → Integrations; the model
 * is the "ai.model" setting, else a fast default. Returns null when AI is not set up or
 * the call fails, so callers fall back to working without it.
 *
 * Every call is logged (Admin → AI costs): the feature, member and subject named with for()
 * (else "other" and the signed-in member), the model Google answered with, its tokens and cost,
 * failures included. Never the prompt or the answer: the subject's page shows what was saved.
 */
class GeminiClient
{
    public const DEFAULT_MODEL = 'gemini-2.5-flash';

    private const ENDPOINT = 'https://generativelanguage.googleapis.com/v1beta/models/%s:generateContent';

    private string $feature = 'other';

    private ?User $member = null;

    /** What the task works on (a post, an article…), for the link to its result. */
    private ?Model $subject = null;

    public function __construct(
        private readonly SecretStore $secrets,
        private readonly SettingsService $settings,
        private readonly AiPricing $pricing,
    ) {}

    /** The same client, its calls logged under this feature and member, and what they work on. */
    public function for(string $feature, ?User $member = null, ?Model $subject = null): static
    {
        $client = clone $this;
        $client->feature = $feature;
        $client->member = $member;
        $client->subject = $subject;

        return $client;
    }

    /** The model in use: the "ai.model" setting, else the default. */
    public function model(): string
    {
        return $this->settings->get('ai.model') ?: self::DEFAULT_MODEL;
    }

    public function configured(): bool
    {
        return filled($this->secrets->get('gemini_api_key'));
    }

    /**
     * @return array<mixed>|null the decoded JSON answer
     */
    public function json(string $instructions, string $input, float $temperature = 0, int $timeout = 30): ?array
    {
        $decoded = json_decode((string) $this->generate($instructions, $input, true, $temperature, $timeout), true);

        return is_array($decoded) ? $decoded : null;
    }

    /**
     * A plain-text answer, or null when AI is not set up or the call fails.
     */
    public function text(string $instructions, string $input, float $temperature = 0.4): ?string
    {
        $answer = $this->generate($instructions, $input, false, $temperature);

        return filled($answer) ? trim((string) $answer) : null;
    }

    /**
     * A JSON answer researched with Google Search (the model reads the pages it finds), with
     * the pages it used. Search grounding does not take a JSON response type, so the JSON is
     * read from the text.
     *
     * @return array{answer: array<mixed>, sources: list<string>}|null
     */
    public function searchJson(string $instructions, string $input, int $timeout = 90): ?array
    {
        $key = $this->secrets->get('gemini_api_key');
        if (! $key) {
            return null;
        }

        $model = $this->model();
        $started = microtime(true);
        try {
            $response = Http::timeout($timeout)->withHeaders(['x-goog-api-key' => $key])->post(sprintf(self::ENDPOINT, $model), [
                'systemInstruction' => ['parts' => [['text' => $instructions]]],
                'contents' => [['role' => 'user', 'parts' => [['text' => $input]]]],
                'tools' => [['google_search' => (object) []]],
                'generationConfig' => ['temperature' => 0],
            ]);
        } catch (ConnectionException $e) {
            Log::warning('Gemini search request failed', ['error' => $e->getMessage()]);
            $this->log('search', $model, $started, null, 'connection');

            return null;
        }
        if (! $response->successful()) {
            Log::warning('Gemini search request refused', ['status' => $response->status()]);
            $this->log('search', $model, $started, $response, 'http_'.$response->status());

            return null;
        }

        $text = collect($response->json('candidates.0.content.parts', []))->pluck('text')->filter()->implode("\n");
        // The JSON object in the answer, with or without a code fence around it.
        $decoded = preg_match('/\{.*\}/s', $text, $match) ? json_decode($match[0], true) : null;
        $this->log('search', $model, $started, $response, is_array($decoded) ? null : 'unreadable_answer');

        return is_array($decoded) ? [
            'answer' => $decoded,
            'sources' => collect($response->json('candidates.0.groundingMetadata.groundingChunks', []))->pluck('web.uri')->filter()->values()->all(),
        ] : null;
    }

    /** The model and size of the knowledge base's embeddings (ADR-016). */
    public const EMBEDDING_MODEL = 'gemini-embedding-001';

    public const EMBEDDING_SIZE = 768;

    private const EMBED_ENDPOINT = 'https://generativelanguage.googleapis.com/v1beta/models/%s:batchEmbedContents';

    /**
     * Embeddings of the texts, in order, each scaled to length 1 (so their dot product is the
     * cosine similarity); null when AI is not set up or the call fails. $task is
     * RETRIEVAL_DOCUMENT for what is searched and RETRIEVAL_QUERY for a question.
     *
     * @param  list<string>  $texts  at most 100
     * @return list<list<float>>|null
     */
    public function embed(array $texts, string $task = 'RETRIEVAL_DOCUMENT'): ?array
    {
        $key = $this->secrets->get('gemini_api_key');
        if (! $key || $texts === []) {
            return $texts === [] ? [] : null;
        }

        $sent = array_map(fn (string $text) => mb_substr($text, 0, 8000), array_values($texts));
        // Google does not count embedding tokens in its answer: about 4 characters a token.
        $tokens = (int) ceil(array_sum(array_map('mb_strlen', $sent)) / 4);
        $started = microtime(true);
        try {
            $response = Http::timeout(60)->withHeaders(['x-goog-api-key' => $key])->post(sprintf(self::EMBED_ENDPOINT, self::EMBEDDING_MODEL), [
                'requests' => array_map(fn (string $text) => [
                    'model' => 'models/'.self::EMBEDDING_MODEL,
                    'content' => ['parts' => [['text' => $text]]],
                    'taskType' => $task,
                    'outputDimensionality' => self::EMBEDDING_SIZE,
                ], $sent),
            ]);
        } catch (ConnectionException $e) {
            Log::warning('Gemini embedding failed', ['error' => $e->getMessage()]);
            $this->log('embed', self::EMBEDDING_MODEL, $started, null, 'connection', $tokens);

            return null;
        }

        $vectors = $response->successful() ? $response->json('embeddings.*.values') : null;
        if (! is_array($vectors) || count($vectors) !== count($texts)) {
            Log::warning('Gemini embedding refused', ['status' => $response->status()]);
            $this->log('embed', self::EMBEDDING_MODEL, $started, $response, $response->successful() ? 'unreadable_answer' : 'http_'.$response->status(), $tokens);

            return null;
        }
        $this->log('embed', self::EMBEDDING_MODEL, $started, $response, null, $tokens);

        return array_map(function (array $values): array {
            $length = sqrt(array_sum(array_map(fn ($v) => $v * $v, $values))) ?: 1.0;

            return array_map(fn ($v) => (float) $v / $length, $values);
        }, $vectors);
    }

    private function generate(string $instructions, string $input, bool $json, float $temperature = 0, int $timeout = 30): ?string
    {
        $key = $this->secrets->get('gemini_api_key');

        if (! $key) {
            return null;
        }

        $model = $this->model();
        $operation = $json ? 'json' : 'text';
        $started = microtime(true);

        try {
            $response = Http::timeout($timeout)->withHeaders(['x-goog-api-key' => $key])->post(sprintf(self::ENDPOINT, $model), [
                'systemInstruction' => ['parts' => [['text' => $instructions]]],
                'contents' => [['role' => 'user', 'parts' => [['text' => $input]]]],
                'generationConfig' => ['temperature' => $temperature, ...($json ? ['responseMimeType' => 'application/json'] : [])],
            ]);
        } catch (ConnectionException $e) {
            Log::warning('Gemini request failed', ['error' => $e->getMessage()]);
            $this->log($operation, $model, $started, null, 'connection');

            return null;
        }

        if (! $response->successful()) {
            Log::warning('Gemini request refused', ['status' => $response->status()]);
            $this->log($operation, $model, $started, $response, 'http_'.$response->status());

            return null;
        }

        $answer = $response->json('candidates.0.content.parts.0.text');
        $this->log($operation, $model, $started, $response, filled($answer) ? null : 'empty_answer');

        return $answer;
    }

    /**
     * One row in the AI log. Tokens are Google's own count (usageMetadata); an embedding's are
     * estimated. A failure to log never fails the AI call.
     */
    private function log(string $operation, string $model, float $started, ?Response $response, ?string $error, ?int $estimatedTokens = null): void
    {
        try {
            $usage = $response?->json('usageMetadata') ?? [];
            $input = (int) ($usage['promptTokenCount'] ?? $estimatedTokens ?? 0);
            $output = (int) ($usage['candidatesTokenCount'] ?? 0);
            $thinking = (int) ($usage['thoughtsTokenCount'] ?? 0);
            $version = $response?->json('modelVersion') ?: ($response?->successful() ? $model : null);
            $searches = $operation === 'search' && $response?->json('candidates.0.groundingMetadata.webSearchQueries') ? 1 : 0;
            $billed = $response !== null && ($input > 0 || $output > 0);

            $call = AiCall::query()->create([
                'feature' => in_array($this->feature, AiCall::FEATURES, true) ? $this->feature : 'other',
                'user_id' => ($this->member ?? auth()->user())?->getKey(),
                'subject_type' => $this->subject?->getMorphClass(),
                'subject_id' => $this->subject?->getKey(),
                'operation' => $operation,
                'model' => $model,
                'model_version' => $version,
                'status' => $error === null ? AiCall::OK : AiCall::FAILED,
                'error' => $error,
                'input_tokens' => $input,
                'output_tokens' => $output,
                'thinking_tokens' => $thinking,
                'tokens_estimated' => $estimatedTokens !== null && ! isset($usage['promptTokenCount']),
                'searches' => $searches,
                'cost_usd' => $billed ? $this->pricing->cost($version ?? $model, $input, $output + $thinking, $searches) : 0,
                'duration_ms' => (int) round((microtime(true) - $started) * 1000),
                'created_at' => now(),
            ]);
            // Each task done (not the embeddings behind searches, which run by the hundred); work the
            // team starts itself (drafts, tests, learning from a chat) alerts nobody.
            $by = $this->member ?? auth()->user();
            if ($operation !== 'embed' && ! ($by instanceof User && $by->can('admin.access'))) {
                StaffAlerts::send('staff_ai_task', [
                    'feature' => $call->feature, 'model' => (string) ($version ?? $model), 'tokens' => $input + $output + $thinking,
                    'cost' => number_format((float) $call->cost_usd, 4), 'name' => ($this->member ?? auth()->user())?->name ?? '—',
                ], $call->resultUrl() ?? route('admin.ai-costs.index'));
            }
        } catch (Throwable $e) {
            Log::warning('AI call not logged', ['error' => $e->getMessage()]);
        }
    }
}
