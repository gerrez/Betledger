<?php

namespace App\Livewire\Bets;

use App\Domain\Bets\RecordBet;
use App\Models\Bet;
use Carbon\CarbonInterface;
use Illuminate\Support\Facades\Gate;
use Livewire\Attributes\Locked;
use Livewire\Attributes\Title;

/**
 * The bet form for an existing bet, with result buttons per selection and its placed
 * time. Saving settles the bet again when its stake, odds, results or selections change.
 */
#[Title('Edit bet')]
class Edit extends BetForm
{
    use ReturnsToList;

    #[Locked]
    public Bet $bet;

    public string $placed_date = '';

    public string $placed_time = '';

    public function mount(Bet $bet): void
    {
        Gate::authorize('update', $bet);

        $this->bet = $bet;
        $this->fillFromBet($bet);

        $placedAt = $this->user()->localTime()->toLocal($bet->placed_at);

        $this->placed_date = $this->dateFormat()->format($placedAt);
        $this->placed_time = $placedAt->format(self::TIME);
    }

    /**
     * Livewire reloads the bet without its "not deleted" scope, so a bet deleted in
     * another tab would still be found: this form must not save it.
     */
    public function hydrate(): void
    {
        abort_if($this->bet->trashed(), 404);
    }

    public function save(RecordBet $recordBet): void
    {
        Gate::authorize('update', $this->bet);

        $recordBet->update($this->bet, $this->validatedBetData());

        session()->flash('status', 'Bet updated.');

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
    }

    /**
     * @return array<string, mixed>
     */
    protected function rules(): array
    {
        return [
            ...parent::rules(),
            'placed_date' => ['required', 'string', $this->dateRule()],
            'placed_time' => ['required', 'string', $this->timeRule()],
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
        ];
    }
}
