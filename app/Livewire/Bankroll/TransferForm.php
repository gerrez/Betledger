<?php

namespace App\Livewire\Bankroll;

use App\Domain\Bankroll\RecordTransfer;
use App\Domain\Decimal;
use App\Domain\Money;
use App\Models\BankrollTransfer;
use App\Models\Bookmaker;
use App\Models\User;
use Closure;
use Livewire\Form;

/**
 * The Bankroll page's form for a transfer between two of the user's accounts (see
 * "Transfers" under "Bankroll" in docs/spec.md). Between two currencies it asks for the
 * amount received as well; in one currency the amount is entered once. A new transfer is
 * between two active accounts; editing changes the amounts, date and note, not the
 * accounts. The page authorizes before it calls store() or update().
 */
class TransferForm extends Form
{
    public string $from_id = '';

    public string $to_id = '';

    public string $amount_out = '';

    public string $amount_in = '';

    public string $occurred_on = '';

    public string $note = '';

    /**
     * Start a new transfer out of the account, dated today in the user's time zone.
     */
    public function startNew(User $user, int $fromId): void
    {
        $this->resetErrorBag();
        $this->from_id = (string) $fromId;
        $this->to_id = '';
        $this->amount_out = '';
        $this->amount_in = '';
        $this->occurred_on = $user->localTime()->today()->toDateString();
        $this->note = '';
    }

    public function startEditing(BankrollTransfer $transfer): void
    {
        $this->resetErrorBag();
        $this->from_id = (string) $transfer->from_bookmaker_id;
        $this->to_id = (string) $transfer->to_bookmaker_id;
        $this->amount_out = Money::fromMinorUnits($transfer->amount_out);
        $this->amount_in = $transfer->currency_in === $transfer->currency_out ? '' : Money::fromMinorUnits($transfer->amount_in);
        $this->occurred_on = $transfer->occurred_on->toDateString();
        $this->note = $transfer->note ?? '';
    }

    /**
     * Record a new transfer between two of the user's active accounts.
     */
    public function store(User $user, RecordTransfer $record): BankrollTransfer
    {
        $from = $this->activeAccount($user, $this->from_id);
        $to = $this->activeAccount($user, $this->to_id);
        $twoCurrencies = $from !== null && $to !== null && $from->currency !== $to->currency;

        $this->validateInput($user, $twoCurrencies, [
            'from_id' => [
                'required',
                function (string $attribute, mixed $value, Closure $fail) use ($from): void {
                    if ($from === null) {
                        $fail('Choose one of your active accounts.');
                    }
                },
            ],
            'to_id' => [
                'required',
                function (string $attribute, mixed $value, Closure $fail) use ($from, $to): void {
                    if ($to === null) {
                        $fail('Choose one of your active accounts.');
                    } elseif ($from !== null && $from->is($to)) {
                        $fail('Choose another account than the one the money comes from.');
                    }
                },
            ],
        ]);

        // Both are set: validation refused the transfer otherwise.
        assert($from instanceof Bookmaker && $to instanceof Bookmaker);

        return $record->create(
            $user,
            $from->id,
            $to->id,
            Money::toMinorUnits($this->amount_out),
            $twoCurrencies ? Money::toMinorUnits($this->amount_in) : null,
            $this->occurred_on,
            $this->noteOrNull(),
        );
    }

    /**
     * Change a transfer's amounts, date and note; its accounts stay the same.
     */
    public function update(User $user, BankrollTransfer $transfer, RecordTransfer $record): void
    {
        $twoCurrencies = $transfer->currency_out !== $transfer->currency_in;

        $this->validateInput($user, $twoCurrencies);

        $record->update(
            $transfer,
            Money::toMinorUnits($this->amount_out),
            $twoCurrencies ? Money::toMinorUnits($this->amount_in) : null,
            $this->occurred_on,
            $this->noteOrNull(),
        );
    }

    /**
     * Validate the amounts, date and note (the same rules as a deposit), plus any rules
     * for the accounts.
     *
     * @param  array<string, list<mixed>>  $accountRules
     */
    private function validateInput(User $user, bool $twoCurrencies, array $accountRules = []): void
    {
        $this->amount_out = Decimal::fromInput($this->amount_out);
        $this->amount_in = $twoCurrencies ? Decimal::fromInput($this->amount_in) : '';
        $this->note = trim($this->note);

        $amount = function (string $attribute, mixed $value, Closure $fail): void {
            if (! is_string($value) || ! Money::isValidStake($value)) {
                $fail('Enter the amount as a number above 0, like 100 or 100.50.');
            }
        };

        $this->validate([
            ...$accountRules,
            'amount_out' => ['required', 'string', $amount],
            'amount_in' => $twoCurrencies ? ['required', 'string', $amount] : [],
            'occurred_on' => ['required', 'date_format:Y-m-d', 'before_or_equal:'.$user->localTime()->today()->toDateString()],
            'note' => ['nullable', 'string', 'max:255'],
        ], [
            'from_id.required' => 'Choose the account the money comes from.',
            'to_id.required' => 'Choose the account the money goes to.',
            'amount_in.required' => 'Enter the amount the account receives, in its currency.',
            'occurred_on.required' => 'Enter the date.',
            'occurred_on.date_format' => 'Enter the date as a calendar date.',
            'occurred_on.before_or_equal' => 'The date can’t be in the future.',
            'note.max' => 'Keep the note to 255 characters.',
        ]);
    }

    private function activeAccount(User $user, string $id): ?Bookmaker
    {
        return ctype_digit($id) ? $user->bookmakers()->whereKey((int) $id)->where('is_active', true)->first() : null;
    }

    private function noteOrNull(): ?string
    {
        return $this->note === '' ? null : $this->note;
    }
}
