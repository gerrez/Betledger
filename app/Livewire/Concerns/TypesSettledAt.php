<?php

namespace App\Livewire\Concerns;

use App\Domain\Bets\SettlementDate;
use Carbon\CarbonImmutable;
use Carbon\CarbonInterface;
use Closure;
use Illuminate\Validation\ValidationException;

/**
 * The "Settled" date and time fields (6.18), typed in the user's time zone: optional when
 * settling (empty means now), and on the edit form of a settled bet.
 */
trait TypesSettledAt
{
    use TypesDateAndTime;

    /** The two fields, which are judged together. */
    protected const SETTLED_AT_FIELDS = ['settled_date', 'settled_time'];

    public string $settled_date = '';

    public string $settled_time = '';

    /**
     * When the bet being settled was placed, or null while that isn't known.
     */
    abstract protected function placedAtForSettlement(): ?CarbonInterface;

    /**
     * Both fields or neither, unless required. A problem with the instant they make is
     * reported on the date.
     *
     * @return array<string, list<mixed>>
     */
    protected function settledAtRules(bool $required = false): array
    {
        return [
            'settled_date' => [...($required ? ['required'] : ['nullable', 'required_with:settled_time']), $this->dateRule(), $this->settlementDateRule()],
            'settled_time' => [...($required ? ['required'] : ['nullable', 'required_with:settled_date']), 'string', $this->timeRule()],
        ];
    }

    /**
     * @return array<string, string>
     */
    protected function settledAtMessages(): array
    {
        return [
            'settled_date.required_with' => 'Enter the date too, or clear the time.',
            'settled_time.required_with' => 'Enter the time too, or clear the date.',
        ];
    }

    protected function normalizeSettledAt(): void
    {
        $this->settled_date = $this->dateFormat()->normalize($this->settled_date);
        $this->settled_time = $this->normalizedTime($this->settled_time);
    }

    /**
     * The typed date and time as a UTC instant, or null while they don't make one (both
     * empty, once validated).
     */
    protected function typedSettledAt(): ?CarbonImmutable
    {
        return $this->typedInstant($this->settled_date, $this->settled_time);
    }

    /**
     * Tidy and validate the fields when settling, together with the action's own rules so
     * their errors show at once, and return the instant typed, or null for now.
     *
     * @param  array<string, mixed>  $rules
     *
     * @throws ValidationException
     */
    protected function validatedSettledAt(array $rules = []): ?CarbonImmutable
    {
        $this->normalizeSettledAt();
        $this->validate([...$rules, ...$this->settledAtRules()]);

        return $this->typedSettledAt();
    }

    protected function settledAtProblem(CarbonImmutable $settledAt): ?string
    {
        $placedAt = $this->placedAtForSettlement();

        return $placedAt === null ? null : SettlementDate::problem($settledAt, $placedAt, now());
    }

    protected function resetSettledAt(): void
    {
        $this->reset(self::SETTLED_AT_FIELDS);
        $this->resetValidation(self::SETTLED_AT_FIELDS);
    }

    private function settlementDateRule(): Closure
    {
        return function (string $attribute, mixed $value, Closure $fail): void {
            $settledAt = $this->typedSettledAt();
            $problem = $settledAt === null ? null : $this->settledAtProblem($settledAt);

            if ($problem !== null) {
                $fail($problem);
            }
        };
    }
}
