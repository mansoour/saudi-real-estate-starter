<?php

namespace App\Models;

use Database\Factories\KnowledgeChunkFactory;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Attributes\Hidden;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;

/**
 * A piece of the site's content the chat assistants answer from (ADR-016): from one source (a
 * FAQ, a post, a staff note, a verified answer), in one
 * language, with its page and its embedding. Rebuilt when its source changes; an unchanged
 * text keeps its embedding.
 */
#[Fillable(['source_type', 'source_key', 'position', 'locale', 'title', 'body', 'url', 'checksum', 'embedding', 'embedded_at'])]
#[Hidden(['embedding'])]
class KnowledgeChunk extends Model
{
    /** @use HasFactory<KnowledgeChunkFactory> */
    use HasFactory;

    /** Kinds of source, in the order staff see them. */
    public const SOURCES = ['faq', 'post', 'note', 'answer'];

    protected function casts(): array
    {
        return ['embedded_at' => 'datetime', 'position' => 'integer'];
    }

    /**
     * Numbers as stored: 32-bit floats, packed.
     *
     * @param  list<float>  $vector
     */
    public static function pack(array $vector): string
    {
        return pack('g*', ...$vector);
    }

    /** @return list<float> */
    public static function unpack(string $packed): array
    {
        return array_values(unpack('g*', $packed));
    }
}
