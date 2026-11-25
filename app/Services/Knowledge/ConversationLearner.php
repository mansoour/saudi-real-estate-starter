<?php

namespace App\Services\Knowledge;

use App\Branding\Branding;
use App\Models\ChatContact;
use App\Models\ChatMessage;
use App\Models\KnowledgeQuestion;
use App\Models\User;
use App\Services\Ai\GeminiClient;
use App\Services\Audit\AuditLogger;
use Illuminate\Support\Str;

/**
 * Learning from a chat (ADR-016): the questions a person asked that staff answered, drawn out
 * by AI as general questions with reusable answers taken only from what staff wrote, with
 * nothing about the person. Staff check and edit them; those they keep become verified
 * answers, given again to similar questions with no AI call.
 */
class ConversationLearner
{
    /** The latest messages read from a chat. */
    public const MESSAGES = 120;

    /** How alike a question must be to one in the library to be offered as the same (0 to 1). */
    public const SIMILAR = 0.8;

    private const RULES = <<<'TEXT'
        You help the team of {site} turn a chat with one of its members into reusable questions and
        answers for its assistant.
        The input is a chat: "person" lines are what the person wrote, "staff" lines what the team answered,
        "assistant" lines automatic answers (never use those as answers).
        Find each question the person asked that a "staff" line answered. For each one:
        - "question": the question as a general, standalone question, in the language the person used, with no
          names, numbers, documents or details about this person.
        - "answer": the team's answer made general and reusable, in the same language, using ONLY what the staff
          wrote: never add facts, dates, scores, prices or rules. Short lines, lists with "- ", no emojis.
        - "language": "ar" or "en".
        Leave out greetings, thanks, and any question whose answer only concerns this person (their own
        account, plan, payment or documents). If nothing qualifies, return an empty list.
        Reply as JSON: {"pairs": [{"question": "...", "answer": "...", "language": "ar|en"}]}
        TEXT;

    public function __construct(private readonly GeminiClient $gemini, private readonly KnowledgeIndex $index, private readonly KnowledgeLibrary $library, private readonly AuditLogger $audit) {}

    /** The chat has answers written by staff to learn from. */
    public function hasStaffAnswers(ChatContact $contact): bool
    {
        return $contact->messages()->where('direction', ChatMessage::OUT)->whereNotNull('staff_id')->exists();
    }

    /**
     * The questions and answers found in the chat; null when the AI could not be reached.
     *
     * @return list<array{question: string, answer: string, language: string, match: array<string, mixed>|null}>|null
     */
    public function suggest(ChatContact $contact, User $staff): ?array
    {
        $lines = $contact->messages()->latest('id')->limit(self::MESSAGES)->get()->reverse()
            ->filter(fn (ChatMessage $message) => filled($message->body))
            ->map(fn (ChatMessage $message) => [
                'from' => $message->direction === ChatMessage::IN ? 'person' : ($message->staff_id ? 'staff' : 'assistant'),
                'text' => mb_substr((string) $message->body, 0, 2000),
            ])->values()->all();

        $reply = $this->gemini->for('knowledge_learn', null, $contact)->json(str_replace('{site}', app(Branding::class)->name('en'), self::RULES), (string) json_encode(['chat' => $lines], JSON_UNESCAPED_UNICODE), 0.2, 60);
        if (! is_array($reply)) {
            return null;
        }
        $this->audit->record('knowledge.learn_requested', $contact, actor: $staff);

        $pairs = collect($reply['pairs'] ?? [])
            ->filter(fn ($pair) => is_array($pair) && filled($pair['question'] ?? null) && filled($pair['answer'] ?? null))
            ->map(fn (array $pair) => [
                'question' => mb_substr(trim((string) $pair['question']), 0, 1000),
                'answer' => mb_substr(trim((string) $pair['answer']), 0, 4000),
                'language' => ($pair['language'] ?? null) === 'en' ? 'en' : 'ar',
            ])->values()->all();

        return $this->withMatches($pairs);
    }

    /**
     * Each pair with the question already in the library that is like it, if any, and that
     * question's current answer: staff then update it rather than add the same question twice.
     *
     * @param  list<array{question: string, answer: string, language: string}>  $pairs
     * @return list<array{question: string, answer: string, language: string, match: array{id: int, question: string, status: string, answer: string|null, score: float, same: bool}|null}>
     */
    private function withMatches(array $pairs): array
    {
        $vectors = $pairs === [] ? [] : ($this->gemini->for('knowledge_learn')->embed(array_column($pairs, 'question'), 'RETRIEVAL_QUERY') ?? []);

        return array_map(function (array $pair, int $i) use ($vectors): array {
            $found = isset($vectors[$i]) ? $this->library->closestTo($vectors[$i], self::SIMILAR) : null;
            $existing = $found['question'] ?? null;
            $answer = $existing ? ($existing->status === KnowledgeQuestion::VERIFIED ? $existing->verifiedAnswer($pair['language']) : $existing->last_answer) : null;

            return [...$pair, 'match' => $existing ? [
                'id' => $existing->id,
                'question' => $existing->question,
                'status' => $existing->status,
                'answer' => $answer,
                'score' => $found['score'],
                // Already verified with this very answer: nothing to save.
                'same' => $existing->status === KnowledgeQuestion::VERIFIED && Str::squish((string) $answer) === Str::squish($pair['answer']),
            ] : null];
        }, $pairs, array_keys($pairs));
    }

    /**
     * Saves what staff kept as verified answers, ready to be reused at once: as a new question,
     * or as the new answer of the question already in the library ($pair['update'] its id).
     *
     * @param  list<array{question: string, answer: string, language: string, update?: int|null}>  $pairs
     */
    public function keep(array $pairs, User $staff): int
    {
        foreach ($pairs as $pair) {
            $existing = filled($pair['update'] ?? null) ? KnowledgeQuestion::query()->find($pair['update']) : null;
            if ($existing) {
                // Its answer in this language replaced; the other language's kept.
                $this->library->verify(
                    $existing,
                    $pair['language'] === 'ar' ? $pair['answer'] : $existing->answer_ar,
                    $pair['language'] === 'en' ? $pair['answer'] : $existing->answer_en,
                    $staff,
                );

                continue;
            }

            $question = KnowledgeQuestion::query()->create([
                'question' => $pair['question'],
                'locale' => $pair['language'],
                'status' => KnowledgeQuestion::VERIFIED,
                'kind' => 'verified',
                'answer_ar' => $pair['language'] === 'ar' ? $pair['answer'] : null,
                'answer_en' => $pair['language'] === 'en' ? $pair['answer'] : null,
                'last_answer' => $pair['answer'],
                'asked_count' => 1,
                'last_asked_at' => now(),
                'verified_by' => $staff->id,
                'verified_at' => now(),
            ]);
            $this->index->sync('answer', (string) $question->id);
            $this->audit->record('knowledge.question_verified', $question, actor: $staff);
        }
        // Their questions embedded, so similar ones get these answers.
        $this->index->embedVerifiedQuestions();

        return count($pairs);
    }
}
