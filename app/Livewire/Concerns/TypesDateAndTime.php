<?php

namespace App\Livewire\Concerns;

use App\Domain\DateFormat;
use App\Domain\TimeOfDay;
use App\Models\User;
use Carbon\CarbonImmutable;
use Carbon\CarbonInterface;
use Closure;

/**
 * Date and 24-hour time fields typed in the user's format (8.15): their rules and how
 * what was typed is tidied.
 */
trait TypesDateAndTime
{
    /** The format of the 24-hour time fields. */
    protected const TIME = 'H:i';

    abstract protected function user(): User;

    /**
     * How the user's date fields are typed and filled (Settings → Preferences).
     */
    protected function dateFormat(): DateFormat
    {
        return $this->user()->date_format;
    }

    /**
     * The UTC instant of a typed date and time in the user's zone, or null until both are
     * valid.
     */
    protected function typedInstant(string $date, string $time): ?CarbonImmutable
    {
        $date = $this->dateFormat()->parse($date);
        $time = TimeOfDay::fromInput($time);

        return $date === null || $time === null ? null : $this->user()->localTime()->toUtc($date, $time);
    }

    /**
     * A saved instant as the date and time fields show it, in the user's zone.
     *
     * @return array{string, string}
     */
    protected function typedParts(CarbonInterface $instant): array
    {
        $local = $this->user()->localTime()->toLocal($instant);

        return [$this->dateFormat()->format($local), $local->format(self::TIME)];
    }

    /**
     * A date as typed in the user's format (see `DateFormat::parse()`).
     */
    protected function dateRule(): Closure
    {
        $dateFormat = $this->dateFormat();

        return function (string $attribute, mixed $value, Closure $fail) use ($dateFormat): void {
            if (! is_string($value) || $dateFormat->parse($value) === null) {
                $fail("Enter a real date, like {$dateFormat->format($this->user()->localTime()->today())}.");
            }
        };
    }

    /**
     * A 24-hour time as typed: "18:30", "18.30" or "1830" (see `TimeOfDay::fromInput()`).
     */
    protected function timeRule(): Closure
    {
        return function (string $attribute, mixed $value, Closure $fail): void {
            if (! is_string($value) || TimeOfDay::fromInput($value) === null) {
                $fail('Enter a 24-hour time, like 18:30.');
            }
        };
    }

    /**
     * A typed time as "HH:MM" when it is valid ("1830" → "18:30"), else as typed, trimmed,
     * for validation to reject.
     */
    protected function normalizedTime(string $typed): string
    {
        return TimeOfDay::fromInput($typed) ?? trim($typed);
    }
}
