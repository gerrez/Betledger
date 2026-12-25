<?php

namespace App\Livewire\Bets;

use App\Domain\Bets\RecordBet;
use App\Domain\Bets\SettleBet;
use App\Domain\Decimal;
use App\Domain\Money;
use App\Domain\Navigation\ReturnTo;
use App\Domain\Odds;
use App\Domain\Settlement\SelectionResult;
use App\Domain\Settlement\SettlementCalculator;
use App\Livewire\Concerns\OffersUndo;
use App\Livewire\Concerns\RechecksInvalidFields;
use App\Livewire\Concerns\TypesSettledAt;
use App\Models\Bet;
use App\Models\Selection;
use App\Models\User;
use Carbon\CarbonInterface;
use Closure;
use Illuminate\Contracts\View\View;
use Illuminate\Support\Arr;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Gate;
use Livewire\Attributes\Locked;
use Livewire\Attributes\Title;
use Livewire\Component;

/**
 * One bet in full: its result and profit, the selections with result buttons, closing
 * odds and CLV, a manual payout override, the bet's facts, and deleting it. An open bet
 * can be settled, or cashed out, with an earlier date and time than now.
 */
#[Title('Bet')]
class Show extends Component
{
    use OffersUndo;
    use RechecksInvalidFields;
    use ReturnsToList;
    use TypesSettledAt;

    /**
     * Whether the settled date and time fields for the result buttons are open.
     */
    public bool $editingSettledAt = false;

    #[Locked]
    public Bet $bet;

    /**
     * Whether the form for the amount the bookmaker actually paid is open.
     */
    public bool $editingPayout = false;

    /**
     * The amount actually paid, as typed.
     */
    public string $payout = '';

    /**
     * Whether the cash-out form is open: cashing out an open bet, or changing the amount
     * of a cashed-out one.
     */
    public bool $editingCashOut = false;

    /**
     * The cash-out amount, as typed.
     */
    public string $cashOutAmount = '';

    /**
     * Whether the partial cash-out form is open.
     */
    public bool $editingPartialCashOut = false;

    /**
     * The amount the bookmaker paid for the part cashed out, as typed.
     */
    public string $partialAmount = '';

    /**
     * The stake left on after the partial cash out, as typed.
     */
    public string $remainingStake = '';

    /**
     * The selection whose closing odds form is open, if any. Set only by
     * editClosingOdds(), which checks that the selection is this bet's.
     */
    #[Locked]
    public ?int $editingClosingOddsFor = null;

    /**
     * The closing odds as typed; empty removes them.
     */
    public string $closingOdds = '';

    public function mount(Bet $bet): void
    {
        Gate::authorize('view', $bet);

        $this->bet = $bet;
    }

    /**
     * Livewire reloads the bet without its "not deleted" scope, so a bet deleted in
     * another tab would still be found: this page must not change it.
     */
    public function hydrate(): void
    {
        abort_if($this->bet->trashed(), 404);
    }

    /**
     * Give one of the bet's selections a result, which settles the bet again.
     */
    public function setResult(int $selectionId, string $result, SettleBet $settleBet): void
    {
        $outcome = SelectionResult::tryFrom($result);

        abort_if($outcome === null, 422);

        $selection = $this->selection($selectionId);
        // The date applies when the bet becomes settled, so a settled bet doesn't read it.
        $settledAt = null;

        if (! $this->bet->isSettled()) {
            $this->normalizeSettledAt();
            $this->validate(Arr::only($this->rules(), ['settled_date', 'settled_time']));
            $settledAt = $this->typedSettledAt();
        }

        $settleBet->setResult($selection, $outcome, $settledAt);

        // An accumulator leg that leaves the bet open keeps the date for the next one.
        if ($this->bet->isSettled()) {
            $this->closeSettlementDate();
        }

        $this->editingPayout = false;
        $this->editingCashOut = false;
        $this->editingPartialCashOut = false;
    }

    /**
     * Make one of the bet's selections pending again.
     */
    public function clearResult(int $selectionId, SettleBet $settleBet): void
    {
        $settleBet->setResult($this->selection($selectionId), null);
        $this->editingPayout = false;
        $this->editingCashOut = false;
        $this->editingPartialCashOut = false;
    }

    /**
     * Open the settled date and time fields, which the result buttons then use.
     */
    public function editSettlementDate(): void
    {
        Gate::authorize('update', $this->bet);

        if ($this->bet->isSettled()) {
            return;
        }

        $this->resetSettledAt();
        $this->editingCashOut = false;
        $this->editingSettledAt = true;
    }

    public function closeSettlementDate(): void
    {
        $this->editingSettledAt = false;
        $this->resetSettledAt();
    }

    /**
     * Open the form for the amount the bookmaker actually paid, starting from the
     * current payout.
     */
    public function editPayout(): void
    {
        Gate::authorize('update', $this->bet);

        if (! $this->bet->isSettled() || $this->bet->payout === null || $this->bet->isCashedOut()) {
            return;
        }

        $this->payout = Money::fromMinorUnits($this->bet->payout);
        $this->resetValidation();
        $this->editingPayout = true;
    }

    public function cancelPayout(): void
    {
        $this->editingPayout = false;
        $this->resetValidation();
    }

    /**
     * Replace the calculated payout with the amount the bookmaker actually paid.
     */
    public function savePayout(SettleBet $settleBet): void
    {
        Gate::authorize('update', $this->bet);

        $this->normalizeField('payout');

        $this->validate(Arr::only($this->rules(), 'payout'));

        if (! $this->bet->isSettled() || $this->bet->isCashedOut()) {
            $this->editingPayout = false;

            return;
        }

        $settleBet->overridePayout($this->bet, Money::toMinorUnits($this->payout));
        $this->editingPayout = false;
    }

    /**
     * Go back from the amount entered by hand to the calculated payout.
     */
    public function useCalculatedPayout(SettleBet $settleBet): void
    {
        Gate::authorize('update', $this->bet);

        $settleBet->discardManualPayout($this->bet);
    }

    /**
     * Open the cash-out form: empty for an open bet, starting from the amount for a
     * cashed-out one.
     */
    public function editCashOut(): void
    {
        Gate::authorize('update', $this->bet);

        if (! $this->bet->canBeCashedOut()) {
            return;
        }

        $this->cashOutAmount = $this->bet->cash_out_amount === null ? '' : Money::fromMinorUnits($this->bet->cash_out_amount);
        $this->resetValidation();
        $this->closeSettlementDate();
        $this->editingPartialCashOut = false;
        $this->editingCashOut = true;
    }

    public function cancelCashOut(): void
    {
        $this->editingCashOut = false;
        $this->resetSettledAt();
        $this->resetValidation();
    }

    /**
     * Cash the bet out for the amount typed, or change the amount of a cashed-out bet.
     */
    public function saveCashOut(SettleBet $settleBet): void
    {
        Gate::authorize('update', $this->bet);

        $this->normalizeField('cashOutAmount');

        // A cashed-out bet keeps its date: only cashing out an open one takes it.
        $settledAt = null;

        if ($this->bet->isSettled()) {
            $this->resetSettledAt();
            $this->validate(Arr::only($this->rules(), 'cashOutAmount'));
        } else {
            $this->normalizeSettledAt();
            $this->validate(Arr::only($this->rules(), ['cashOutAmount', 'settled_date', 'settled_time']));
            $settledAt = $this->typedSettledAt();
        }

        $this->editingCashOut = false;

        if (! $this->bet->canBeCashedOut()) {
            return;
        }

        $settleBet->cashOut($this->bet, Money::toMinorUnits($this->cashOutAmount), $settledAt);
        $this->resetSettledAt();
    }

    /**
     * Undo the cash out: the bet is settled by its selections' results again.
     */
    public function undoCashOut(SettleBet $settleBet): void
    {
        Gate::authorize('update', $this->bet);

        $settleBet->undoCashOut($this->bet);
        $this->editingCashOut = false;
    }

    /**
     * Open the partial cash-out form of an open bet.
     */
    public function editPartialCashOut(): void
    {
        Gate::authorize('update', $this->bet);

        if (! $this->bet->canBePartlyCashedOut()) {
            return;
        }

        $this->partialAmount = '';
        $this->remainingStake = '';
        $this->resetValidation();
        $this->editingCashOut = false;
        $this->closeSettlementDate();
        $this->editingPartialCashOut = true;
    }

    public function cancelPartialCashOut(): void
    {
        $this->editingPartialCashOut = false;
        $this->resetValidation();
    }

    /**
     * Cash out part of the bet: the amount the bookmaker paid, and the stake it leaves on.
     */
    public function savePartialCashOut(SettleBet $settleBet): void
    {
        Gate::authorize('update', $this->bet);

        $this->normalizeField('partialAmount');
        $this->normalizeField('remainingStake');

        $this->validate(Arr::only($this->rules(), ['partialAmount', 'remainingStake']));

        $this->editingPartialCashOut = false;

        if (! $this->bet->canBePartlyCashedOut()) {
            return;
        }

        $settleBet->partialCashOut($this->bet, Money::toMinorUnits($this->partialAmount), Money::toMinorUnits($this->remainingStake));
    }

    /**
     * Undo the latest partial cash out: its stake is on again.
     */
    public function undoPartialCashOut(SettleBet $settleBet): void
    {
        Gate::authorize('update', $this->bet);

        if ($this->bet->isCashedOut()) {
            return;
        }

        $settleBet->undoPartialCashOut($this->bet);
    }

    /**
     * Open the closing odds form of one of the bet's selections, starting from its
     * current closing odds.
     */
    public function editClosingOdds(int $selectionId): void
    {
        $selection = $this->selection($selectionId);

        $this->closingOdds = $selection->closing_odds === null ? '' : Odds::format($selection->closing_odds);
        $this->resetValidation();
        $this->editingClosingOddsFor = $selection->id;
    }

    public function cancelClosingOdds(): void
    {
        $this->editingClosingOddsFor = null;
        $this->resetValidation();
    }

    /**
     * Save the closing odds typed for the selection whose form is open, or remove them
     * when the field is empty. Results and payout stay as they are.
     */
    public function saveClosingOdds(RecordBet $recordBet): void
    {
        if ($this->editingClosingOddsFor === null) {
            return;
        }

        $this->normalizeField('closingOdds');
        $this->validate(Arr::only($this->rules(), 'closingOdds'));

        $recordBet->setClosingOdds($this->selection($this->editingClosingOddsFor), $this->closingOdds === '' ? null : $this->closingOdds);
        $this->editingClosingOddsFor = null;
    }

    /**
     * Remove the closing odds of the selection whose form is open.
     */
    public function clearClosingOdds(RecordBet $recordBet): void
    {
        if ($this->editingClosingOddsFor === null) {
            return;
        }

        $recordBet->setClosingOdds($this->selection($this->editingClosingOddsFor), null);
        $this->cancelClosingOdds();
    }

    public function delete(): void
    {
        Gate::authorize('delete', $this->bet);

        $this->bet->delete();

        Feedback::deleted([$this->bet->id])->flash();

        $this->redirect($this->listUrl(), navigate: true);
    }

    /**
     * @return array<string, list<mixed>>
     */
    protected function rules(): array
    {
        return [
            'payout' => ['required', 'string', self::amountPaidRule('389.50')],
            'cashOutAmount' => ['required', 'string', self::amountPaidRule('42.50')],
            'partialAmount' => ['required', 'string', self::amountPaidRule('42.50')],
            'remainingStake' => ['required', 'string', function (string $attribute, mixed $value, Closure $fail): void {
                if (! is_string($value)) {
                    return; // The string rule reports it.
                }

                $problem = Money::stakeProblem($value);

                if ($problem !== null) {
                    $fail($problem);

                    return;
                }

                $stakeOn = $this->bet->load('partialCashOuts')->remainingStake();

                if (Money::toMinorUnits($value) >= $stakeOn) {
                    $fail('The stake still on must be below '.Money::fromMinorUnits($stakeOn).'.');
                }
            }],
            'closingOdds' => ['nullable', BetForm::oddsRule()],
            ...$this->settledAtRules(),
        ];
    }

    /**
     * @return array<string, string>
     */
    protected function messages(): array
    {
        return [
            'payout.required' => 'Enter the amount the bookmaker paid.',
            'cashOutAmount.required' => 'Enter the amount the bookmaker paid for the cash out.',
            'partialAmount.required' => 'Enter the amount the bookmaker paid for the part you cashed out.',
            'remainingStake.required' => 'Enter the stake still on, as the bookmaker shows it.',
            ...$this->settledAtMessages(),
        ];
    }

    /**
     * The settled date and time are judged together.
     *
     * @return list<string>
     */
    protected function fieldsToRecheck(string $name): array
    {
        return in_array($name, ['settled_date', 'settled_time'], true) ? ['settled_date', 'settled_time'] : [$name];
    }

    protected function placedAtForSettlement(): CarbonInterface
    {
        return $this->bet->placed_at;
    }

    protected function normalizeField(string $name): void
    {
        if (in_array($name, ['payout', 'cashOutAmount', 'partialAmount', 'remainingStake', 'closingOdds'], true)) {
            $this->{$name} = Decimal::fromInput($this->{$name});
        }
    }

    public function render(SettlementCalculator $calculator): View
    {
        $this->bet->load(['bookmaker', 'tipster', 'tags', 'selections.sport', 'selections.competition', 'selections.market', 'partialCashOuts']);

        return view('livewire.bets.show', [
            'detail' => BetDetail::fromBet($this->bet, $this->user()->base_currency, $calculator, $this->user()->localTime()),
            'dateFormat' => $this->user()->date_format,
            'backUrl' => $this->listUrl(),
            'backLabel' => ReturnTo::isStatistics($this->back) ? 'Back to statistics' : 'Back to bets',
            'editUrl' => route('bets.edit', ['bet' => $this->bet, ...$this->backQuery()]),
        ]);
    }

    /**
     * An amount the bookmaker paid (a manual payout or a cash out): 0 or more, two
     * decimals at most.
     *
     * @param  string  $example  shown in the message, like "42.50"
     */
    private static function amountPaidRule(string $example): Closure
    {
        return function (string $attribute, mixed $value, Closure $fail) use ($example): void {
            $problem = is_string($value) ? Money::paidAmountProblem($value, $example) : null;

            if ($problem !== null) {
                $fail($problem);
            }
        };
    }

    /**
     * One of this bet's selections, once the user may change the bet. It refers to this
     * page's bet, so settling it updates the bet shown.
     */
    private function selection(int $selectionId): Selection
    {
        Gate::authorize('update', $this->bet);

        return $this->bet->selections()->findOrFail($selectionId)->setRelation('bet', $this->bet);
    }

    protected function user(): User
    {
        $user = Auth::user();

        abort_unless($user instanceof User, 403);

        return $user;
    }
}
