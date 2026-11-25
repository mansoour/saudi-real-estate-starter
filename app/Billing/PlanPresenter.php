<?php

namespace App\Billing;

use App\Models\Feature;
use App\Models\Plan;
use Illuminate\Support\Collection;
use NumberFormatter;

/**
 * How a plan's prices read in the current locale: "Free", "Price not set yet", or one
 * offer per billing period with the discount applied, what it comes to per month, and
 * how much it saves against paying monthly.
 */
class PlanPresenter
{
    /**
     * Every offered billing period that has a price.
     *
     * @return array<string, array{line: string, amount: string, period: string, original: string|null, per_month: string|null, saving: int|null}>
     */
    public static function offers(Plan $plan): array
    {
        $prices = array_filter($plan->offeredPrices(), fn (?float $price) => $price !== null);
        $percent = $plan->activeDiscount()['percent'] ?? 0;
        $final = fn (float $price) => round($price * (100 - $percent) / 100, 2);
        $monthly = isset($prices['month']) ? $final($prices['month']) : null;
        $offers = [];

        foreach ($prices as $period => $price) {
            $months = Plan::PERIODS[$period];
            $total = $final($price);

            $offers[$period] = [
                'line' => __("public.pricing.per_{$period}", ['price' => self::money($total, $plan)]),
                // The amount and its period apart, for a large price with a small "/ month" beside it.
                'amount' => self::money($total, $plan),
                'period' => __("public.pricing.period.{$period}"),
                'original' => $percent > 0 ? self::money($price, $plan) : null,
                'per_month' => $months > 1 ? self::money(round($total / $months, 2), $plan) : null,
                // Against paying monthly for the same months, when there is a monthly price.
                'saving' => $months > 1 && $monthly ? (int) round((1 - $total / ($monthly * $months)) * 100) : null,
            ];
        }

        return $offers;
    }

    /**
     * Every offered billing period with its price, e.g. ['month' => 'SAR 49 / month'].
     *
     * @return array<string, string>
     */
    public static function prices(Plan $plan): array
    {
        return array_map(fn (array $offer) => $offer['line'], self::offers($plan));
    }

    /**
     * One line for lists: free, not set, or the prices joined.
     */
    public static function price(Plan $plan): string
    {
        if ($plan->is_free) {
            return __('public.pricing.price_free');
        }

        return implode(' · ', self::prices($plan)) ?: __('public.pricing.price_not_set');
    }

    /**
     * The largest saving against paying monthly that any of these plans gives for paying for
     * $period at once, for the billing toggle's "Save n%" badge; null when none does.
     *
     * @param  Collection<int, Plan>  $plans
     */
    public static function bestSaving(Collection $plans, string $period): ?int
    {
        $best = $plans->map(fn (Plan $plan) => self::offers($plan)[$period]['saving'] ?? null)->filter()->max();

        return $best > 0 ? (int) $best : null;
    }

    /**
     * The billing periods the plans are offered for, in order (monthly, 6 months, yearly).
     *
     * @return list<string>
     */
    public static function periods(Collection $plans): array
    {
        $offered = $plans->flatMap(fn (Plan $plan) => array_keys(self::offers($plan)))->unique();

        return array_values(array_filter(array_keys(Plan::PERIODS), fn (string $period) => $offered->contains($period)));
    }

    /**
     * The features a plan card lists: switched on, not part of another feature's allowance,
     * and not one of the basics every account has. The example feature (tasks) leads.
     *
     * @return Collection<int, Feature>
     */
    public static function listedFeatures(Plan $plan): Collection
    {
        return $plan->features
            ->where('is_enabled', true)
            ->filter(fn (Feature $feature) => FeatureCatalog::allowanceOf($feature->code) === $feature->code && ! in_array($feature->code, FeatureCatalog::NOT_ON_PLAN_CARDS, true))
            ->sortBy(fn (Feature $feature) => $feature->code === 'tasks' ? 0 : 1)
            ->values();
    }

    /**
     * What a plan card lists. The first plan lists everything it includes; each later plan
     * reads "Everything in <previous plan>, plus:" and lists only what it adds: features the
     * previous plan lacks, and larger allowances (no allowance meaning unlimited).
     *
     * @param  Collection<int, Plan>  $plans  in display order
     * @return list<array{plan: Plan, base: Plan|null, features: Collection<int, Feature>, unlimited: list<string>}>
     */
    public static function cards(Collection $plans): array
    {
        $cards = [];
        $base = null;
        foreach ($plans->values() as $plan) {
            $before = $base ? self::listedFeatures($base)->mapWithKeys(fn (Feature $feature) => [$feature->code => $feature->pivot->allowance]) : collect();
            $features = self::listedFeatures($plan)->filter(function (Feature $feature) use ($base, $before): bool {
                if ($base === null || ! $before->has($feature->code)) {
                    return true;
                }
                $was = $before->get($feature->code);
                $now = $feature->pivot->allowance;

                return $was !== null && ($now === null || $now > $was);
            })->values();

            $cards[] = [
                'plan' => $plan,
                'base' => $base,
                'features' => $features,
                // Limited before, unlimited now: say so, since no allowance reads as "included".
                'unlimited' => $features->filter(fn (Feature $feature) => $feature->pivot->allowance === null && $before->get($feature->code) !== null)->pluck('code')->all(),
            ];
            $base = $plan;
        }

        return $cards;
    }

    private static function money(float $amount, Plan $plan): string
    {
        return self::amount($amount, $plan->currency);
    }

    /** An amount in the current locale, e.g. "SAR 49" or "SAR 24.50". */
    public static function amount(float $amount, string $currency): string
    {
        $formatter = new NumberFormatter(app()->getLocale(), NumberFormatter::CURRENCY);

        // Whole amounts without decimals ("SAR 49", not "SAR 49.00").
        if (floor($amount) === $amount) {
            $formatter->setAttribute(NumberFormatter::FRACTION_DIGITS, 0);
        }

        return (string) $formatter->formatCurrency($amount, $currency);
    }
}
