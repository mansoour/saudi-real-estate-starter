<?php

namespace App\Services\Ai;

use App\Models\AiCall;
use App\Models\User;
use App\Services\Audit\AuditLogger;
use Illuminate\Support\Facades\DB;

/**
 * Gemini's prices in USD, to work out what each AI call cost: per million input tokens, per
 * million output tokens (the model's thinking included, as Google bills it) and per thousand
 * Google Search requests. Prefilled from Google's price list (ai.google.dev/gemini-api/docs/
 * pricing, paid tier, checked 31 Oct 2026); staff change them in Admin → AI costs when Google
 * does. A call's cost is fixed when it is made, so a new price never rewrites the past.
 */
class AiPricing
{
    private const KEY = 'ai_prices';

    /** model => [input, output, search per 1,000] (USD). Search: after Google's free allowance. */
    public const DEFAULTS = [
        'gemini-3.8-flash' => ['input' => 0.75, 'output' => 3.75, 'search' => 14.0],
        'gemini-2.5-pro' => ['input' => 1.25, 'output' => 10.0, 'search' => 35.0],
        'gemini-2.5-flash-lite' => ['input' => 0.10, 'output' => 0.40, 'search' => 35.0],
        'gemini-2.5-flash' => ['input' => 0.30, 'output' => 2.50, 'search' => 35.0],
        'gemini-embedding-001' => ['input' => 0.15, 'output' => 0.0, 'search' => 0.0],
    ];

    /** @var array<string, array{input: float, output: float, search: float}>|null */
    private ?array $prices = null;

    public function __construct(private readonly AuditLogger $audit) {}

    /**
     * Every model's prices: the saved ones over the defaults.
     *
     * @return array<string, array{input: float, output: float, search: float}>
     */
    public function all(): array
    {
        if ($this->prices === null) {
            $saved = json_decode((string) DB::table('settings')->where('key', self::KEY)->value('value'), true);
            $this->prices = array_merge(self::DEFAULTS, is_array($saved) ? $saved : []);
            uksort($this->prices, fn (string $a, string $b) => strlen($b) <=> strlen($a) ?: strcmp($a, $b));
        }

        return $this->prices;
    }

    /**
     * The prices for a model: the longest listed name it starts with ("gemini-2.5-flash-001"
     * is priced as gemini-2.5-flash), else null.
     *
     * @return array{input: float, output: float, search: float}|null
     */
    public function for(?string $model): ?array
    {
        foreach ($this->all() as $name => $price) {
            if ($model !== null && str_starts_with($model, $name)) {
                return $price;
            }
        }

        return null;
    }

    /** USD for a call, or null when the model has no price. Output includes the thinking tokens. */
    public function cost(?string $model, int $input, int $output, int $searches = 0): ?float
    {
        $price = $this->for($model);

        return $price === null ? null : round($input * $price['input'] / 1_000_000 + $output * $price['output'] / 1_000_000 + $searches * $price['search'] / 1000, 6);
    }

    /**
     * Saves the prices and works out the cost of earlier calls that had none (a model without a
     * price at the time); calls with a cost keep it.
     *
     * @param  array<string, array{input: float|string, output: float|string, search: float|string}>  $prices
     */
    public function save(array $prices, User $actor): void
    {
        $clean = collect($prices)->mapWithKeys(fn (array $price, string $model) => [$model => [
            'input' => (float) $price['input'], 'output' => (float) $price['output'], 'search' => (float) $price['search'],
        ]])->all();
        DB::table('settings')->updateOrInsert(['key' => self::KEY], [
            'value' => json_encode($clean), 'updated_by' => $actor->id, 'created_at' => now(), 'updated_at' => now(),
        ]);
        $this->prices = null;

        AiCall::query()->whereNull('cost_usd')->where('status', AiCall::OK)->orderBy('id')->chunkById(500, function ($calls) {
            foreach ($calls as $call) {
                $cost = $this->cost($call->model_version ?? $call->model, $call->input_tokens, $call->output_tokens + $call->thinking_tokens, $call->searches);
                if ($cost !== null) {
                    $call->update(['cost_usd' => $cost]);
                }
            }
        });
        $this->audit->record('ai.prices_updated', null, ['models' => array_keys($clean)], actor: $actor);
    }
}
