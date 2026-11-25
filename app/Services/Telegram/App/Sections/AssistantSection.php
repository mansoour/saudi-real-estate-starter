<?php

namespace App\Services\Telegram\App\Sections;

use App\Billing\Entitlements;
use App\Billing\FeatureUsage;
use App\Services\Ai\Assistant;
use App\Services\Ai\MeteredAssistant;
use App\Services\Telegram\App\FormField;
use App\Services\Telegram\App\FormStart;
use App\Services\Telegram\App\Screen;
use App\Services\Telegram\App\Section;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Validator;
use Illuminate\Support\Str;

/**
 * The AI assistant in the chat: explaining, translating, writing and reviewing; each within
 * the plan's monthly allowance, counted only when an answer comes back (MeteredAssistant, as
 * in the app). Asking the assistant is the chat itself: a question typed to the bot is
 * answered from the site's knowledge base.
 */
class AssistantSection extends Section
{
    /** Each tool and the plan feature it uses. */
    private const TOOLS = ['explain' => 'ai_basic', 'translate' => 'ai_basic', 'write' => 'ai_writing', 'review' => 'ai_review'];

    private const ICONS = ['explain' => '❓', 'translate' => '🌐', 'write' => '✍️', 'review' => '🔍'];

    /** How long a form's answers are kept until the answer comes back. */
    private const KEEP_MINUTES = 60;

    public function __construct(
        private readonly MeteredAssistant $metered,
        private readonly Assistant $assistant,
        private readonly Entitlements $entitlements,
        private readonly FeatureUsage $usage,
    ) {}

    public function key(): string
    {
        return 'ai';
    }

    public function feature(): ?string
    {
        return 'ai_basic';
    }

    public function title(string $form): string
    {
        return $this->toolName($form);
    }

    private function toolName(string $tool): string
    {
        return match ($tool) {
            'explain' => __('app.assistant.help.modes.explain'),
            'translate' => __('app.assistant.help.modes.translate'),
            'write' => __('app.assistant.tabs.writing'),
            default => __('app.assistant.tabs.review'),
        };
    }

    public function show(string $action, string $argument): Screen|FormStart
    {
        return match ($action) {
            'explain', 'translate', 'write', 'review' => $this->locked($action) ?? new FormStart($action),
            default => $this->tools(),
        };
    }

    /** A tool outside the member's plan says so, with the plans. */
    private function locked(string $tool): ?Screen
    {
        if ($this->entitlements->allows($this->user, self::TOOLS[$tool])) {
            return null;
        }

        return $this->screen($this->toolName($tool), [e(__('app.assistant.locked'))], [[[__('telegram.bot.buttons.plans_page'), $this->page(route('pricing'))]], $this->nav($this->button(__('telegram.app.buttons.back')))]);
    }

    private function tools(): Screen
    {
        $lines = [e(__('app.assistant.intro')), ''];
        foreach (array_unique(self::TOOLS) as $feature) {
            if (! $this->entitlements->enabled($feature)) {
                continue;
            }
            $lines[] = '• '.e($this->allowance($feature));
        }
        $lines[] = '';
        $lines[] = '💬 <b>'.e(__('app.assistant.tabs.ask')).'</b>: '.e(__('telegram.app.ai.ask_in_chat'));
        $lines[] = '';
        $lines[] = '<i>'.e(__('app.assistant.disclaimer')).'</i>';

        $buttons = [];
        foreach (self::TOOLS as $tool => $feature) {
            if ($this->entitlements->enabled($feature)) {
                $buttons[] = $this->button(self::ICONS[$tool].' '.$this->toolName($tool).($this->entitlements->allows($this->user, $feature) ? '' : ' 🔒'), $tool);
            }
        }

        return $this->screen('✨ '.__('app.assistant.title'), $lines, [...array_chunk($buttons, 2), $this->onWebsite('assistant'), $this->nav()]);
    }

    /** What is left of a feature's allowance this month. */
    private function allowance(string $feature): string
    {
        $name = match ($feature) {
            'ai_writing' => __('app.assistant.tabs.writing'),
            'ai_review' => __('app.assistant.tabs.review'),
            default => __('app.assistant.tabs.help'),
        };
        if (! $this->entitlements->allows($this->user, $feature)) {
            return $name.': 🔒';
        }
        $limit = $this->usage->limit($this->user, $feature);

        return $name.': '.($limit === null ? __('app.assistant.unlimited') : __('app.assistant.remaining', ['remaining' => (int) $this->usage->remaining($this->user, $feature), 'limit' => $limit]));
    }

    /**
     * Runs a tool within the allowance and shows its answer.
     *
     * @param  \Closure(): (array<string, mixed>|null)  $ask
     * @param  list<list<array{0: string, 1: string}>>  $more
     */
    private function answer(string $tool, \Closure $ask, \Closure $render, array $more = []): Screen
    {
        $this->typing();
        $result = $this->metered->run($this->user, self::TOOLS[$tool], $ask);
        $lines = $render($result);
        $lines[] = '';
        $lines[] = '<i>'.e($this->allowance(self::TOOLS[$tool])).'</i>';

        return $this->screen(self::ICONS[$tool].' '.$this->toolName($tool), $lines, [...$more, [$this->button(self::ICONS[$tool].' '.__('telegram.app.ai.again'), $tool)], $this->nav($this->button(__('telegram.app.buttons.back')))]);
    }

    /**
     * @param  list<string>  $items
     * @return list<string>
     */
    private function list(string $title, array $items): array
    {
        return $items === [] ? [] : ['', '<b>'.e($title).'</b>', ...array_map(fn (string $item) => '• '.e($item), $items)];
    }

    private function cacheKey(string $what): string
    {
        return 'telegram.ai.'.$what.'.'.$this->person->id;
    }

    public function fields(string $form, ?int $ref, array $values): array
    {
        $options = fn (array $list, string $prefix) => collect($list)->mapWithKeys(fn (string $value) => [$value => (string) __("{$prefix}.{$value}")])->all();
        $languages = ['ar' => (string) __('telegram.app.languages.ar'), 'en' => (string) __('telegram.app.languages.en')];

        $fields = match ($form) {
            'explain' => [
                new FormField('question', __('app.assistant.help.question'), 'longtext', optional: false),
                new FormField('context', __('app.assistant.help.context'), hint: __('app.assistant.help.context_hint')),
            ],
            'translate' => [
                new FormField('text', __('app.assistant.help.text'), 'longtext', optional: false),
                new FormField('to', __('app.assistant.help.to'), 'choice', $languages, optional: false),
            ],
            'write' => [
                new FormField('kind', __('app.assistant.kind'), 'choice', $options(Assistant::KINDS, 'app.assistant.kinds'), optional: false),
                new FormField('language', __('app.assistant.language'), 'choice', $languages, optional: false),
                new FormField('facts', __('app.assistant.writing.facts'), 'longtext', hint: __('app.assistant.writing.facts_hint'), optional: false),
            ],
            default => [
                new FormField('kind', __('app.assistant.kind'), 'choice', $options(Assistant::KINDS, 'app.assistant.kinds'), optional: false),
                new FormField('text', __('app.assistant.review.paste'), 'longtext', optional: false),
            ],
        };

        return collect($fields)->keyBy('key')->all();
    }

    public function check(string $form, ?int $ref, array $values, string $key): ?string
    {
        $rules = match ($form) {
            'explain' => ['question' => ['required', 'string', 'max:1000'], 'context' => ['nullable', 'string', 'max:300']],
            'translate' => ['text' => ['required', 'string', 'max:500']],
            'write' => ['facts' => ['required', 'string', 'max:4000']],
            default => ['text' => ['required', 'string', 'min:50', 'max:'.Assistant::MAX_LENGTH]],
        };
        if (! isset($rules[$key])) {
            return null;
        }
        $validator = Validator::make([$key => $values[$key] ?? null], [$key => $rules[$key]], [], [$key => $this->fields($form, $ref, $values)[$key]->label ?? $key]);

        return $validator->fails() ? $validator->errors()->first($key) : null;
    }

    public function store(string $form, ?int $ref, array $data, ?string $key): ?int
    {
        // The answer is asked for once all is given (finished), so nothing is saved per answer.
        if ($key === null) {
            Cache::put($this->cacheKey('form'), ['form' => $form, 'data' => $data, 'ref' => $ref], now()->addMinutes(self::KEEP_MINUTES));
        }

        return $ref;
    }

    public function finished(string $form, ?int $ref): Screen
    {
        $kept = Cache::pull($this->cacheKey('form'));
        $data = is_array($kept) && ($kept['form'] ?? null) === $form ? (array) $kept['data'] : [];

        return match ($form) {
            'explain' => $this->answer('explain', fn () => ['text' => $this->assistant->explain((string) $data['question'], $data['context'] ?? null)], fn (array $r) => explode("\n", $this->aiHtml($r['text']))),
            'translate' => $this->answer('translate', fn () => ['text' => $this->assistant->translate((string) $data['text'], (string) $data['to'])], fn (array $r) => [e($r['text'])]),
            'write' => $this->write($data),
            default => $this->review($data),
        };
    }

    /**
     * @param  array<string, mixed>  $data
     */
    private function write(array $data): Screen
    {
        return $this->answer('write', fn () => ['text' => $this->assistant->write((string) $data['kind'], (string) $data['language'], (string) $data['facts'], null)],
            fn (array $result) => ['<i>'.e(__('app.assistant.writing.honesty')).'</i>', '', e(Str::limit($result['text'], 3000))]);
    }

    /**
     * @param  array<string, mixed>  $data
     */
    private function review(array $data): Screen
    {
        $text = (string) ($data['text'] ?? '');

        return $this->answer('review', fn () => $this->assistant->review((string) $data['kind'], $text), fn (array $result) => [
            e($result['summary']),
            ...$this->list(__('app.assistant.strengths'), $result['strengths']),
            ...$this->list(__('app.assistant.improve'), $result['improve']),
            ...$this->list(__('app.assistant.review.fixes'), array_map(fn (array $fix) => '«'.$fix['quote'].'» → '.$fix['replacement'], array_slice($result['fixes'], 0, 6))),
        ]);
    }
}
