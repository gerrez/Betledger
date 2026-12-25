<?php

namespace App\Livewire\Bets;

use App\Domain\Bets\RecordBet;
use App\Domain\Bets\SettlementDate;
use App\Livewire\Concerns\TypesSettledAt;
use App\Models\Bet;
use Carbon\CarbonImmutable;
use Carbon\CarbonInterface;
use Illuminate\Support\Facades\Gate;
use Livewire\Attributes\Locked;
use Livewire\Attributes\Title;

/**
 * The bet form for an existing bet, with result buttons per selection, its placed time
 * and, while it is settled, its settlement time. Saving settles the bet again when its
 * stake, odds, results or selections change.
 */
#[Title('Edit bet')]
class Edit extends BetForm
{
    use ReturnsToList;
    use TypesSettledAt;

    #[Locked]
    public Bet $bet;

    /**
     * Whether the settled date and time fields have had the saved bet's values.
     */
    #[Locked]
    public bool $showsSettledAt = false;

    public string $placed_date = '';

    public string $placed_time = '';

    public function mount(Bet $bet): void
    {
        Gate::authorize('update', $bet);

        $this->bet = $bet;
        $this->fillFromBet($bet);

        [$this->placed_date, $this->placed_time] = $this->typedParts($bet->placed_at);
        $this->fillSettledAt();
    }

    /**
     * Livewire reloads the bet without its "not deleted" scope, so a bet deleted in
     * another tab would still be found: this form must not save it.
     */
    public function hydrate(): void
    {
        abort_if($this->bet->trashed(), 404);

        // Settled elsewhere since the form was opened: its fields appear filled.
        if (! $this->showsSettledAt) {
            $this->fillSettledAt();
        }
    }

    public function save(RecordBet $recordBet): void
    {
        Gate::authorize('update', $this->bet);

        $data = $this->validatedBetData();

        // Only a changed date is applied, so the saved instant keeps its seconds.
        $recordBet->update($this->bet, $data, $this->settledAtIsAsSaved() ? null : $this->typedSettledAt());

        Feedback::plain('Bet updated.')->flash();

        $this->redirectRoute('bets.show', ['bet' => $this->bet, ...$this->backQuery()], navigate: true);
    }

    protected function closeUrl(): string
    {
        return route('bets.show', ['bet' => $this->bet, ...$this->backQuery()]);
    }

    protected function editedBet(): Bet
    {
        return $this->bet;
    }

    /**
     * Placed as typed, in the user's time zone. While the date and time still show the
     * saved minute, the saved instant is kept with its seconds, so saving other changes
     * doesn't move it.
     */
    protected function placedAt(): CarbonInterface
    {
        $typed = $this->user()->localTime()->toUtc($this->dateFormat()->toIso($this->placed_date), $this->placed_time);

        return $typed->equalTo($this->bet->placed_at->copy()->startOfMinute()) ? $this->bet->placed_at : $typed;
    }

    protected function normalizeInput(): void
    {
        parent::normalizeInput();

        $this->placed_date = $this->dateFormat()->normalize($this->placed_date);
        $this->placed_time = $this->normalizedTime($this->placed_time);
        $this->normalizeSettledAt();
    }

    /**
     * @return array<string, mixed>
     */
    protected function rules(): array
    {
        return [
            ...parent::rules(),
            'placed_date' => ['required', $this->dateRule()],
            'placed_time' => ['required', 'string', $this->timeRule()],
            ...($this->bet->isSettled() ? $this->settledAtRules(required: true) : []),
        ];
    }

    /**
     * @return array<string, string>
     */
    protected function messages(): array
    {
        return [
            ...parent::messages(),
            'placed_date.required' => 'Enter the date.',
            'placed_time.required' => 'Enter the time.',
            'settled_date.required' => 'Enter the date.',
            'settled_time.required' => 'Enter the time.',
        ];
    }

    /**
     * The settled date is checked against the placed time, so a change to either
     * re-checks it.
     *
     * @return list<string>
     */
    protected function fieldsToRecheck(string $name): array
    {
        return match ($name) {
            'placed_date', 'placed_time', 'settled_time' => [$name, 'settled_date'],
            default => parent::fieldsToRecheck($name),
        };
    }

    protected function placedAtForSettlement(): ?CarbonInterface
    {
        return $this->typedInstant($this->placed_date, $this->placed_time) === null ? null : $this->placedAt();
    }

    /**
     * A saved date left as it is may be in the future (an import's game date, 23:59 on
     * the day itself), and is only checked against a placed time that was changed.
     */
    protected function settledAtProblem(CarbonImmutable $settledAt): ?string
    {
        $placedAt = $this->placedAtForSettlement();
        $isAsSaved = $this->settledAtIsAsSaved();

        if ($placedAt === null || ($isAsSaved && $placedAt->equalTo($this->bet->placed_at))) {
            return null;
        }

        return SettlementDate::problem($settledAt, $placedAt, $isAsSaved ? null : now());
    }

    private function fillSettledAt(): void
    {
        [$this->settled_date, $this->settled_time] = $this->savedSettledAt();
        $this->showsSettledAt = $this->bet->isSettled();
    }

    /**
     * Whether the fields still show the saved settlement date and time.
     */
    private function settledAtIsAsSaved(): bool
    {
        return [$this->dateFormat()->normalize($this->settled_date), $this->normalizedTime($this->settled_time)] === $this->savedSettledAt();
    }

    /**
     * The saved settlement date and time as the fields show them, empty while open.
     *
     * @return array{string, string}
     */
    private function savedSettledAt(): array
    {
        return $this->bet->settled_at === null ? ['', ''] : $this->typedParts($this->bet->settled_at);
    }
}
