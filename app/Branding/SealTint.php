<?php

namespace App\Branding;

/**
 * The CSS filter that repaints the official verification badge's navy in one of the site's colours.
 * The badge is another site's frame: its own styles are out of reach, and browsers ignore SVG
 * filters on it, so the colour is reached with filter functions alone. They keep white white
 * (or, after invert, black black), so the badge's text stays readable.
 */
class SealTint
{
    /** The middle of the official badge's navy gradient (#0A1F63 to #081B38). */
    private const NAVY = '#091D4E';

    /** The luminance weights the CSS filter functions use. */
    private const WEIGHTS = [0.213, 0.715, 0.072];

    /** The sine part of the CSS hue-rotate() matrix. */
    private const HUE_SINE = [[-0.213, -0.715, 0.928], [0.143, 0.140, -0.283], [-0.787, 0.715, 0.072]];

    /** Colour is muted first, so no step in between runs out of range. */
    private const MUTED = 0.3;

    /** The badge's text is white, or black when the given text colour is a dark one. */
    public static function filter(string $ground, string $text): string
    {
        $steps = [];
        $start = self::rgb(self::NAVY);
        if (self::luminance(self::rgb($text)) < 0.5) {
            $steps[] = 'invert(1)';
            $start = array_map(fn (float $channel): float => 1 - $channel, $start);
        }

        $target = self::rgb($ground);
        $from = self::luminance($start);
        $to = self::luminance($target);
        $steps[] = 'saturate('.self::MUTED.')';

        // Every way keeps the text's end of the scale in place, so the emblem's detail survives.
        if ($steps[0] === 'invert(1)') {
            $scale = $to / $from;
            $steps[] = 'brightness('.round($scale, 4).')';
        } elseif ($to < $from) {
            $scale = (0.5 - $to) / (0.5 - $from);
            $steps[] = 'contrast('.round($scale, 4).')';
        } else {
            // Lighter than the navy: flatten towards grey, then brighten until white is white again.
            $contrast = 0.5 * (1 - $to) / (0.5 + 0.5 * $to - $from);
            $brightness = 1 / (0.5 + 0.5 * $contrast);
            $scale = $contrast * $brightness;
            $steps[] = 'contrast('.round($contrast, 4).') brightness('.round($brightness, 4).')';
        }

        // What is left is colour without lightness: a turn (hue-rotate) and a stretch (saturate).
        $colour = array_map(fn (float $channel): float => ($channel - $from) * self::MUTED * $scale, $start);
        $turned = array_map(fn (array $row): float => self::dot($row, $colour), self::HUE_SINE);
        $wanted = array_map(fn (float $channel): float => $channel - $to, $target);

        $determinant = self::dot($colour, $colour) * self::dot($turned, $turned) - self::dot($colour, $turned) ** 2;
        if ($determinant < 1e-12) {
            return implode(' ', [...$steps, 'saturate(0)']);
        }
        $cosine = (self::dot($wanted, $colour) * self::dot($turned, $turned) - self::dot($wanted, $turned) * self::dot($colour, $turned)) / $determinant;
        $sine = (self::dot($wanted, $turned) * self::dot($colour, $colour) - self::dot($wanted, $colour) * self::dot($colour, $turned)) / $determinant;

        $steps[] = 'hue-rotate('.round(rad2deg(atan2($sine, $cosine)), 2).'deg)';
        $steps[] = 'saturate('.round(hypot($sine, $cosine), 4).')';

        return implode(' ', $steps);
    }

    /** @return list<float> */
    private static function rgb(string $hex): array
    {
        return array_map(fn (string $pair): float => hexdec($pair) / 255, str_split(ltrim($hex, '#'), 2));
    }

    /** @param list<float> $rgb */
    private static function luminance(array $rgb): float
    {
        return self::dot(self::WEIGHTS, $rgb);
    }

    /**
     * @param  list<float>  $a
     * @param  list<float>  $b
     */
    private static function dot(array $a, array $b): float
    {
        return $a[0] * $b[0] + $a[1] * $b[1] + $a[2] * $b[2];
    }
}
