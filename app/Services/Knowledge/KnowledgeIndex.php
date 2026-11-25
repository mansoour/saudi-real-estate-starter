<?php

namespace App\Services\Knowledge;

use App\Models\KnowledgeChunk;
use App\Models\KnowledgeQuestion;
use App\Services\Ai\GeminiClient;
use Illuminate\Support\Facades\File;

/**
 * The knowledge base's chunks and their embeddings (ADR-016). A source is synced by building
 * its chunks again: unchanged text keeps its embedding, changed text is embedded again,
 * chunks no longer there are removed. Searching compares a question's embedding with every
 * chunk's, in PHP (MariaDB 10.3 has no vector search), from a file of all embeddings that is
 * rebuilt when the embeddings change.
 */
class KnowledgeIndex
{
    /** Texts embedded per call to Gemini. */
    private const BATCH = 100;

    /** @var array<int, string>|null id => packed embedding, for this request */
    private ?array $vectors = null;

    public function __construct(private readonly KnowledgeSources $sources, private readonly GeminiClient $gemini) {}

    /** Builds one source again; returns whether anything changed. */
    public function sync(string $type, string $key, bool $embed = true): bool
    {
        $existing = KnowledgeChunk::query()->where('source_type', $type)->where('source_key', $key)->get()
            ->keyBy(fn (KnowledgeChunk $chunk) => $chunk->position.':'.$chunk->locale);
        $changed = false;
        $kept = [];

        foreach ($this->sources->chunks($type, $key) as $chunk) {
            $checksum = sha1($chunk['title']."\n".$chunk['body']);
            $id = $chunk['position'].':'.$chunk['locale'];
            $current = $existing->get($id);
            $kept[] = $id;

            if ($current && $current->checksum === $checksum) {
                if ($current->url !== $chunk['url']) {
                    $current->update(['url' => $chunk['url']]);
                }

                continue;
            }

            $changed = true;
            KnowledgeChunk::query()->updateOrCreate(
                ['source_type' => $type, 'source_key' => $key, 'position' => $chunk['position'], 'locale' => $chunk['locale']],
                ['title' => $chunk['title'], 'body' => $chunk['body'], 'url' => $chunk['url'], 'checksum' => $checksum, 'embedding' => null, 'embedded_at' => null],
            );
        }

        // Compared by hand: except() reads "0:ar" as a key pattern and would drop every chunk.
        $gone = $existing->reject(fn (KnowledgeChunk $chunk, string $id) => in_array($id, $kept, true));
        if ($gone->isNotEmpty()) {
            KnowledgeChunk::query()->whereKey($gone->pluck('id'))->delete();
            $changed = true;
        }

        if ($changed) {
            if ($embed) {
                $this->embedPending(fn ($q) => $q->where('source_type', $type)->where('source_key', $key));
            }
            $this->touch();
        }

        return $changed;
    }

    /**
     * Every source again, removing what is no longer there; then embeds what is missing.
     *
     * @return array{chunks: int, changed: int, embedded: int}
     */
    public function syncAll(?callable $progress = null): array
    {
        $changed = 0;
        foreach (KnowledgeChunk::SOURCES as $type) {
            $keys = $this->sources->keys($type);
            foreach ($keys as $key) {
                $changed += $this->sync($type, $key, false) ? 1 : 0;
            }
            $removed = KnowledgeChunk::query()->where('source_type', $type)->whereNotIn('source_key', $keys ?: [''])->delete();
            $changed += $removed > 0 ? 1 : 0;
            $progress && $progress($type, count($keys));
        }

        $embedded = $this->embedPending() + $this->embedVerifiedQuestions();
        if ($changed > 0 || $embedded > 0) {
            $this->touch();
        }

        return ['chunks' => KnowledgeChunk::query()->count(), 'changed' => $changed, 'embedded' => $embedded];
    }

    /**
     * Embeds verified questions that have none (written by staff or loaded with the base, not
     * asked in a chat), so their answers are reused for questions asked the same way.
     */
    public function embedVerifiedQuestions(): int
    {
        $done = 0;
        $query = KnowledgeQuestion::query()->where('status', KnowledgeQuestion::VERIFIED)->whereNull('embedding')->orderBy('id');

        foreach ($query->lazyById(self::BATCH)->chunk(self::BATCH) as $batch) {
            $vectors = $this->gemini->for('knowledge_index')->embed($batch->map(fn (KnowledgeQuestion $q) => $q->question)->values()->all(), 'RETRIEVAL_QUERY');
            if ($vectors === null) {
                break;
            }
            foreach ($batch->values() as $i => $question) {
                $question->forceFill(['embedding' => KnowledgeChunk::pack($vectors[$i])])->saveQuietly();
                $done++;
            }
        }

        return $done;
    }

    /** Embeds chunks that have no embedding yet; returns how many were embedded. */
    public function embedPending(?callable $scope = null): int
    {
        $done = 0;
        $query = KnowledgeChunk::query()->whereNull('embedded_at')->when($scope, $scope)->orderBy('id');

        foreach ($query->lazyById(self::BATCH)->chunk(self::BATCH) as $batch) {
            $vectors = $this->gemini->for('knowledge_index')->embed($batch->map(fn (KnowledgeChunk $c) => $c->title."\n\n".$c->body)->values()->all());
            if ($vectors === null) {
                break; // AI not set up, or Gemini refused: the next run tries again.
            }
            foreach ($batch->values() as $i => $chunk) {
                $chunk->forceFill(['embedding' => KnowledgeChunk::pack($vectors[$i]), 'embedded_at' => now()])->saveQuietly();
                $done++;
            }
        }

        if ($done > 0) {
            $this->touch();
        }

        return $done;
    }

    /**
     * The chunks closest in meaning to the question's embedding, at least $minimum alike.
     *
     * @param  list<float>  $query
     * @return list<array{chunk: KnowledgeChunk, score: float}>
     */
    public function search(array $query, int $limit = 8, float $minimum = 0.0): array
    {
        $scores = [];
        foreach ($this->vectors() as $id => $packed) {
            $vector = unpack('g*', $packed);
            $dot = 0.0;
            foreach ($query as $i => $value) {
                $dot += $value * ($vector[$i + 1] ?? 0.0);
            }
            if ($dot >= $minimum) {
                $scores[$id] = $dot;
            }
        }
        arsort($scores);
        $scores = array_slice($scores, 0, $limit, true);
        $chunks = KnowledgeChunk::query()->whereKey(array_keys($scores))->get()->keyBy('id');

        return array_values(array_filter(array_map(fn (int $id) => $chunks->has($id) ? ['chunk' => $chunks[$id], 'score' => round($scores[$id], 4)] : null, array_keys($scores))));
    }

    /** Marks the index as changed: the next search reads the embeddings again. */
    public function touch(): void
    {
        $this->vectors = null;
    }

    /**
     * Every chunk's embedding, from the file named after the table's state (how many chunks,
     * the newest, the last embedded), built when missing; older files are removed.
     *
     * @return array<int, string>
     */
    private function vectors(): array
    {
        if ($this->vectors !== null) {
            return $this->vectors;
        }

        $directory = storage_path('app/knowledge');
        $state = KnowledgeChunk::query()->whereNotNull('embedding')->selectRaw('count(*) as total, max(id) as newest, max(embedded_at) as embedded')->first();
        $file = $directory.'/vectors-'.sha1($state->total.'|'.$state->newest.'|'.$state->embedded).'.bin';
        if (is_file($file) && is_array($cached = @unserialize((string) file_get_contents($file), ['allowed_classes' => false]))) {
            return $this->vectors = $cached;
        }

        $vectors = KnowledgeChunk::query()->whereNotNull('embedding')->pluck('embedding', 'id')->all();
        File::ensureDirectoryExists($directory);
        foreach (File::glob($directory.'/vectors-*.bin') as $old) {
            @unlink($old);
        }
        file_put_contents($file, serialize($vectors), LOCK_EX);

        return $this->vectors = $vectors;
    }
}
