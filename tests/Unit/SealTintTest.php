<?php

namespace Tests\Unit;

use App\Branding\SealTint;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

class SealTintTest extends TestCase
{
    /** @return array<string, array{string, string, string}> */
    public static function colours(): array
    {
        return [
            'red with white text' => ['#B3261E', '#FFFFFF', '#FFFFFF'],
            'green with cream text' => ['#0F5C3A', '#FFF4E8', '#FFFFFF'],
            'amber with dark text' => ['#F2A541', '#2B1210', '#000000'],
            'darker than the navy' => ['#2B1210', '#FFFFFF', '#FFFFFF'],
            'black' => ['#000000', '#FFFFFF', '#FFFFFF'],
            'grey' => ['#777777', '#FFFFFF', '#FFFFFF'],
        ];
    }

    #[DataProvider('colours')]
    public function test_the_filter_turns_the_navy_into_the_colour_and_keeps_the_text_readable(string $ground, string $text, string $expectedText): void
    {
        $filter = SealTint::filter($ground, $text);

        $this->assertColour($ground, $this->apply($filter, '#091D4E'));
        $this->assertColour($expectedText, $this->apply($filter, '#FFFFFF'));
    }

    /** @param list<float> $actual */
    private function assertColour(string $expected, array $actual): void
    {
        foreach ($this->rgb($expected) as $channel => $value) {
            $this->assertEqualsWithDelta($value, $actual[$channel], 0.02);
        }
    }

    /** @return list<float> */
    private function rgb(string $hex): array
    {
        return array_map(fn (string $pair): float => hexdec($pair) / 255, str_split(ltrim($hex, '#'), 2));
    }

    /**
     * Runs the filter the way a browser does (Filter Effects specification), clamping after every step.
     *
     * @return list<float>
     */
    private function apply(string $filter, string $hex): array
    {
        $rgb = $this->rgb($hex);
        preg_match_all('/([a-z-]+)\((-?[\d.]+)(?:deg)?\)/', $filter, $steps, PREG_SET_ORDER);
        foreach ($steps as [, $name, $value]) {
            $grey = 0.213 * $rgb[0] + 0.715 * $rgb[1] + 0.072 * $rgb[2];
            $amount = (float) $value;
            [$red, $green, $blue] = $rgb;
            $cosine = cos(deg2rad($amount));
            $sine = sin(deg2rad($amount));
            $rgb = match ($name) {
                'invert' => array_map(fn (float $channel): float => 1 - $channel, $rgb),
                'brightness' => array_map(fn (float $channel): float => $channel * $amount, $rgb),
                'contrast' => array_map(fn (float $channel): float => ($channel - 0.5) * $amount + 0.5, $rgb),
                'saturate' => array_map(fn (float $channel): float => $grey + ($channel - $grey) * $amount, $rgb),
                'hue-rotate' => [
                    $grey + $cosine * ($red - $grey) + $sine * (-0.213 * $red - 0.715 * $green + 0.928 * $blue),
                    $grey + $cosine * ($green - $grey) + $sine * (0.143 * $red + 0.140 * $green - 0.283 * $blue),
                    $grey + $cosine * ($blue - $grey) + $sine * (-0.787 * $red + 0.715 * $green + 0.072 * $blue),
                ],
            };
            $rgb = array_map(fn (float $channel): float => max(0.0, min(1.0, $channel)), $rgb);
        }

        return $rgb;
    }
}
