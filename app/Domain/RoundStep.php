<?php

namespace App\Domain;

use Closure;

/**
 * The round step between the lines of an axis or the bars of a distribution: 1, 2 or 5 whole
 * units, then 10, 20, 25 or 50 times a power of ten.
 */
final class RoundStep
{
    /** What one whole unit is: 100 minor units of money, or 100 hundredths of a percent. */
    public const UNIT = 100;

    /**
     * The smallest round step that fits, never less than one whole unit.
     *
     * @param  Closure(int): bool  $fits  true from some step on
     */
    public static function smallest(Closure $fits): int
    {
        foreach ([1, 2, 5] as $units) {
            if ($fits($units * self::UNIT)) {
                return $units * self::UNIT;
            }
        }

        for ($magnitude = self::UNIT; ; $magnitude *= 10) {
            foreach ([10, 20, 25, 50] as $factor) {
                if ($fits($factor * $magnitude)) {
                    return $factor * $magnitude;
                }
            }
        }
    }
}
