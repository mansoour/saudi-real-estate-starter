<?php

namespace Tests\Unit;

use App\Support\PriceRanges;
use Tests\TestCase;

class PriceRangesTest extends TestCase
{
    public function test_ranges_follow_the_listed_prices_at_round_numbers_with_their_counts(): void
    {
        $prices = [1150000, 1260000, 1850000, 2100000, 2250000, 2750000, 2950000, 3950000, 4600000, 5600000, 6800000, 9500000];
        $ranges = PriceRanges::ranges($prices, 'sale');

        $this->assertNull($ranges[0]['min']);
        $this->assertNull(end($ranges)['max']);
        $this->assertSame(count($prices), array_sum(array_column($ranges, 'count')));
        foreach (array_filter(array_column($ranges, 'max')) as $cut) {
            $this->assertMatchesRegularExpression('/^(1|15|2|25|3|4|5|6|75|8)0*$/', (string) $cut, 'a round number');
        }
    }

    public function test_too_few_listings_fall_back_to_the_shipped_ranges_for_sale_or_rent(): void
    {
        $this->assertSame(500000, PriceRanges::ranges([], 'sale')[0]['max']);
        $this->assertSame(30000, PriceRanges::ranges([85000], 'rent')[0]['max']);
        $this->assertSame(1, PriceRanges::ranges([85000], 'rent')[3]['count']);
    }
}
