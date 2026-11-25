<?php

namespace App\Services\Ai;

use App\Billing\Entitlements;
use App\Billing\FeatureUsage;
use App\Exceptions\ApiException;
use App\Models\User;
use Closure;

/**
 * AI help within the plan, the same from the app and from Telegram: the allowance is checked
 * first, and a use counts only when an answer came back.
 */
class MeteredAssistant
{
    public function __construct(
        private readonly Assistant $assistant,
        private readonly Entitlements $entitlements,
        private readonly FeatureUsage $usage,
    ) {}

    /**
     * The answer, without Markdown asterisks, with what is left of the allowance.
     *
     * @param  Closure(): (array<string, mixed>|null)  $ask
     * @return array<string, mixed>
     */
    public function run(User $user, string $feature, Closure $ask): array
    {
        if (! $this->usage->canUse($user, $feature)) {
            throw $this->entitlements->allows($user, $feature)
                ? new ApiException('plan_limit_reached', 403, $this->usage->limitParams($user, $feature))
                : new ApiException('feature_unavailable', 403, ['feature' => $feature]);
        }

        $result = $this->assistant->available() ? $ask() : null;

        if ($result === null || in_array(null, $result, true)) {
            throw new ApiException('ai_unavailable', 503);
        }

        $this->usage->record($user, $feature);

        return [
            ...$this->withoutAsterisks($result),
            'allowance' => ['used' => $this->usage->used($user, $feature), 'limit' => $this->usage->limit($user, $feature), 'remaining' => $this->usage->remaining($user, $feature)],
        ];
    }

    /**
     * Answers carry no Markdown asterisks: list markers become dashes and the rest go.
     *
     * @param  array<string, mixed>  $value
     * @return array<string, mixed>
     */
    private function withoutAsterisks(array $value): array
    {
        array_walk_recursive($value, function (mixed &$item): void {
            if (is_string($item)) {
                $item = str_replace('*', '', (string) preg_replace('/^(\s*)\*\s+/m', '$1- ', $item));
            }
        });

        return $value;
    }
}
