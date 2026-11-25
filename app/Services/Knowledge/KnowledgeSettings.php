<?php

namespace App\Services\Knowledge;

use App\Models\User;
use App\Services\Audit\AuditLogger;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;

/**
 * How the chat assistants answer (ADR-016), set in Admin → Knowledge → Settings: whether
 * general and personal answers are on, the anti-spam cap per person per hour, what counts as
 * general and as personal, how close a question must be to reuse a verified answer or to use
 * a piece of knowledge, how long the AI stays quiet in a chat after a staff reply, and the team's own
 * instructions for how it answers (tone, house rules; the built-in starting rules until they write their
 * own), and how often a chat may ask "Was this helpful?".
 */
class KnowledgeSettings
{
    private const KEY = 'knowledge.answering';

    private const CACHE_KEY = 'saas.knowledge.settings.v1';

    public const DEFAULTS = [
        'general_enabled' => true,
        'personal_enabled' => true,
        'hourly_limit' => 20,
        'pause_hours' => 24,
        'feedback_gap_minutes' => 30,
        'verified_match' => 0.9,
        'knowledge_match' => 0.55,
        'general_scope' => null,
        'personal_scope' => null,
        'instructions' => null,
    ];

    public function __construct(private readonly AuditLogger $audit) {}

    /**
     * @return array{general_enabled: bool, personal_enabled: bool, hourly_limit: int, pause_hours: int, feedback_gap_minutes: int, verified_match: float, knowledge_match: float, general_scope: string, personal_scope: string, instructions: string}
     */
    public function all(): array
    {
        $stored = Cache::rememberForever(self::CACHE_KEY, function (): array {
            $json = DB::table('settings')->where('key', self::KEY)->value('value');

            return $json ? (json_decode($json, true) ?: []) : [];
        });
        $settings = array_merge(self::DEFAULTS, array_intersect_key($stored, self::DEFAULTS));

        return [
            'general_enabled' => (bool) $settings['general_enabled'],
            'personal_enabled' => (bool) $settings['personal_enabled'],
            'hourly_limit' => (int) $settings['hourly_limit'],
            'pause_hours' => (int) $settings['pause_hours'],
            'feedback_gap_minutes' => (int) $settings['feedback_gap_minutes'],
            'verified_match' => (float) $settings['verified_match'],
            'knowledge_match' => (float) $settings['knowledge_match'],
            // What counts as each kind of question: staff's words, else the built-in ones.
            'general_scope' => filled($settings['general_scope']) ? (string) $settings['general_scope'] : (string) __('knowledge.scope.general', [], 'en'),
            'personal_scope' => filled($settings['personal_scope']) ? (string) $settings['personal_scope'] : (string) __('knowledge.scope.personal', [], 'en'),
            'instructions' => filled($settings['instructions']) ? trim((string) $settings['instructions']) : self::startingInstructions(),
        ];
    }

    /**
     * @param  array<string, mixed>  $values
     */
    public function save(array $values, User $actor): void
    {
        // Left as the built-in starting rules: stored as such, so they keep up when those are improved.
        if (isset($values['instructions']) && self::normalizeLines((string) $values['instructions']) === self::normalizeLines(self::startingInstructions())) {
            $values['instructions'] = null;
        }
        DB::table('settings')->updateOrInsert(['key' => self::KEY], [
            'value' => json_encode(array_intersect_key($values, self::DEFAULTS), JSON_UNESCAPED_UNICODE), 'updated_by' => $actor->id, 'updated_at' => now(), 'created_at' => now(),
        ]);
        Cache::forget(self::CACHE_KEY);
        $this->audit->record('knowledge.settings_updated', metadata: ['fields' => array_keys($values)], actor: $actor);
    }

    /** The built-in starting rules for the assistants, until staff write their own. */
    public static function startingInstructions(): string
    {
        return (string) __('knowledge.instructions_default', [], 'en');
    }

    private static function normalizeLines(string $text): string
    {
        return trim((string) preg_replace('/\R/u', "\n", $text));
    }

    public function get(string $name): mixed
    {
        return $this->all()[$name];
    }
}
