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
        $this->occurred_on = $user->date_format->format($user->localTime()->today());
        $this->note = '';
    }

    public function startEditing(User $user, BankrollTransfer $transfer): void
    {
        $this->resetErrorBag();
        $this->from_id = (string) $transfer->from_bookmaker_id;
        $this->to_id = (string) $transfer->to_bookmaker_id;
        $this->amount_out = Money::fromMinorUnits($transfer->amount_out);
        $this->amount_in = $transfer->currency_in === $transfer->currency_out ? '' : Money::fromMinorUnits($transfer->amount_in);
        $this->occurred_on = $user->date_format->format($transfer->occurred_on);
        $this->note = $transfer->note ?? '';
    }

    /**
     * Record a new transfer between two of the user's active accounts.
     */
    public function store(User $user, RecordTransfer $record): BankrollTransfer
    {
        $accounts = $user->bookmakers()->active()->whereKey(array_filter([$this->from_id, $this->to_id], ctype_digit(...)))->get();
        $from = $accounts->find((int) $this->from_id);
        $to = $accounts->find((int) $this->to_id);
        $twoCurrencies = $from !== null && $to !== null && $from->currency !== $to->currency;

        $this->validateInput($user, $twoCurrencies, $this->accountRules($from, $to));

        // Both are set: validation refused the transfer otherwise.
        assert($from instanceof Bookmaker && $to instanceof Bookmaker);

        $transfer = $record->create(
            $user,
            $from->id,
            $to->id,
            Money::toMinorUnits($this->amount_out),
            $twoCurrencies ? Money::toMinorUnits($this->amount_in) : null,
            $user->date_format->toIso($this->occurred_on),
            $this->noteOrNull(),
        );

        return $transfer->setRelation('fromBookmaker', $from)->setRelation('toBookmaker', $to);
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
            $user->date_format->toIso($this->occurred_on),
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
        $this->occurred_on = $user->date_format->normalize($this->occurred_on);

        $this->validate([...$accountRules, ...$this->entryRules($user, $twoCurrencies)], $this->messages());
    }

    /**
     * Check one field again as it changes, with the rules saving uses.
     */
    public function recheck(User $user, string $field): void
    {
        // All of the user's accounts: an edited transfer's may be inactive.
        $accounts = $user->bookmakers()->whereKey(array_filter([$this->from_id, $this->to_id], ctype_digit(...)))->get();
        $from = $accounts->find((int) $this->from_id);
        $to = $accounts->find((int) $this->to_id);
        $twoCurrencies = $from !== null && $to !== null && $from->currency !== $to->currency;

        $this->validateOnly($field, [
            ...$this->accountRules($from?->is_active ? $from : null, $to?->is_active ? $to : null),
            ...$this->entryRules($user, $twoCurrencies),
        ], $this->messages());
    }

    /**
     * The rules for the accounts of a new transfer, given the ones chosen among the
     * user's active accounts.
     *
     * @return array<string, list<mixed>>
     */
    private function accountRules(?Bookmaker $from, ?Bookmaker $to): array
    {
        return [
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
        ];
    }

    /**
     * @return array<string, list<mixed>>
     */
    private function entryRules(User $user, bool $twoCurrencies): array
    {
        return [
            'amount_out' => EntryRules::amount(),
            'amount_in' => $twoCurrencies ? EntryRules::amount() : [],
            'occurred_on' => EntryRules::occurredOn($user),
            'note' => EntryRules::note(),
        ];
    }

    /**
     * @return array<string, string>
     */
    protected function messages(): array
    {
        return [
            'from_id.required' => 'Choose the account the money comes from.',
            'to_id.required' => 'Choose the account the money goes to.',
            'amount_out.required' => 'Enter the amount.',
            'amount_in.required' => 'Enter the amount the account receives, in its currency.',
            ...EntryRules::messages(),
        ];
    }

    private function noteOrNull(): ?string
    {
        return $this->note === '' ? null : $this->note;
    }
}
