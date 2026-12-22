<?php

namespace App\Support;

use App\Models\Property;
use Illuminate\Support\Facades\Cache;

/**
 * The price ranges the home search offers, worked out from the listed properties: for all of them,
 * for sale or for rent. The prices are split into up to five groups holding about as many
 * properties each, at round numbers (500,000, 1,500,000, 75,000…), each with how many properties it
 * holds. With fewer than four listings the shipped ranges are used (config/real_estate.php).
 */
final class PriceRanges
{
    private const SECONDS = 600;

    private const MAX_RANGES = 5;

    /**
     * @return list<array{min: int|null, max: int|null, count: int}>
     */
    public static function for(?string $purpose): array
    {
        $purpose = in_array($purpose, ['sale', 'rent'], true) ? $purpose : null;

        return Cache::remember('saas.home.price-ranges.'.($purpose ?? 'all'), self::SECONDS, function () use ($purpose): array {
            $prices = Property::query()->listed()->when($purpose, fn ($query) => $query->where('purpose', $purpose))
                ->where('price', '>', 0)->orderBy('price')->pluck('price')->map(fn ($price) => (int) $price)->all();

            return self::ranges($prices, $purpose);
        });
    }

    /**
     * @param  list<int>  $prices  sorted, lowest first
     * @return list<array{min: int|null, max: int|null, count: int}>
     */
    public static function ranges(array $prices, ?string $purpose): array
    {
        if (count($prices) < 4) {
            $shipped = config($purpose === 'rent' ? 'real_estate.rent_price_ranges' : 'real_estate.price_ranges');

            return array_map(fn (array $range) => ['min' => $range[0], 'max' => $range[1], 'count' => self::count($prices, $range[0], $range[1])], $shipped);
        }

        $groups = min(self::MAX_RANGES, intdiv(count($prices), 2));
        $cuts = [];
        for ($i = 1; $i < $groups; $i++) {
            $cut = self::round($prices[(int) floor($i * count($prices) / $groups)]);
            if ($cut > reset($prices) && $cut <= end($prices) && ! in_array($cut, $cuts, true) && ($cuts === [] || $cut > end($cuts))) {
                $cuts[] = $cut;
            }
        }
        if ($cuts === []) {
            $cuts[] = self::round($prices[intdiv(count($prices), 2)]);
        }

        $bounds = [null, ...$cuts, null];
        $ranges = [];
        for ($i = 0; $i < count($bounds) - 1; $i++) {
            $ranges[] = ['min' => $bounds[$i], 'max' => $bounds[$i + 1], 'count' => self::count($prices, $bounds[$i], $bounds[$i + 1])];
        }

        return array_values(array_filter($ranges, fn (array $range) => $range['count'] > 0));
    }

    /** How many prices fall in the range as the search reads it: at least min, at most max. */
    private static function count(array $prices, ?int $min, ?int $max): int
    {
        return count(array_filter($prices, fn (int $price) => ($min === null || $price >= $min) && ($max === null || $price <= $max)));
    }

    /** A round number near the price: 1, 1.5, 2, 2.5, 3, 4, 5, 6, 7.5 or 8 times a power of ten. */
    private static function round(int $price): int
    {
        if ($price < 10) {
            return max(1, $price);
        }
        $scale = 10 ** (int) floor(log10($price));
        $best = $scale;
        foreach ([1, 1.5, 2, 2.5, 3, 4, 5, 6, 7.5, 8, 10] as $step) {
            if (abs($step * $scale - $price) < abs($best - $price)) {
                $best = (int) ($step * $scale);
            }
        }

        return (int) $best;
    }
}
