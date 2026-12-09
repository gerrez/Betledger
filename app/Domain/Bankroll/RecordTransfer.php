<?php

namespace App\Domain\Bankroll;

use App\Domain\Currency;
use App\Models\BankrollTransfer;
use App\Models\User;
use Illuminate\Database\Eloquent\ModelNotFoundException;
use InvalidArgumentException;

/**
 * Record or change a transfer between two of the user's accounts (see "Transfers" under
 * "Bankroll" in docs/spec.md): one entry that takes an amount out of one account and puts
 * an amount into the other. Between accounts in the same currency the two amounts are
 * the same; between two currencies the user enters both, as their accounts show them.
 * The form validates the input first; this guards the rules a transfer must keep.
 */
final class RecordTransfer
{
    /**
     * The largest amount, in minor units: the same limit as a stake or a deposit
     * (`Money::isValidStake`, 999,999,999.99).
     */
    public const MAX_AMOUNT = 99_999_999_999;

    /**
     * @param  int  $amountOut  minor units of the first account's currency
     * @param  int|null  $amountIn  minor units of the second account's currency; null when
     *                              the currencies are the same (it is then $amountOut)
     * @param  string  $occurredOn  a calendar date, Y-m-d
     *
     * @throws ModelNotFoundException when either account isn't one of the user's
     * @throws InvalidArgumentException when the accounts are the same or not both active,
     *                                  or the amounts don't fit the rules above
     */
    public function create(User $user, int $fromId, int $toId, int $amountOut, ?int $amountIn, string $occurredOn, ?string $note = null): BankrollTransfer
    {
        $from = $user->bookmakers()->findOrFail($fromId);
        $to = $user->bookmakers()->findOrFail($toId);

        if ($from->is($to)) {
            throw new InvalidArgumentException('A transfer needs two different accounts.');
        }

        if (! $from->is_active || ! $to->is_active) {
            throw new InvalidArgumentException('New transfers can only be between active accounts.');
        }

        return $user->bankrollTransfers()->create([
            'from_bookmaker_id' => $from->id,
            'to_bookmaker_id' => $to->id,
            ...self::amounts($from->currency, $to->currency, $amountOut, $amountIn),
            'occurred_on' => $occurredOn,
            'note' => $note,
        ]);
    }

    /**
     * Change a transfer's amounts, date and note. Its accounts stay the same, also after
     * one of them was deactivated (as a deposit keeps its bookmaker).
     *
     * @throws InvalidArgumentException when the amounts don't fit the rules of create()
     */
    public function update(BankrollTransfer $transfer, int $amountOut, ?int $amountIn, string $occurredOn, ?string $note = null): void
    {
        $transfer->update([
            ...self::amounts($transfer->currency_out, $transfer->currency_in, $amountOut, $amountIn),
            'occurred_on' => $occurredOn,
            'note' => $note,
        ]);
    }

    /**
     * @return array{amount_out: int, currency_out: Currency, amount_in: int, currency_in: Currency}
     */
    private static function amounts(Currency $currencyOut, Currency $currencyIn, int $amountOut, ?int $amountIn): array
    {
        $sameCurrency = $currencyOut === $currencyIn;

        if ($amountIn === null && ! $sameCurrency) {
            throw new InvalidArgumentException('A transfer between two currencies needs the amount received.');
        }

        $amountIn ??= $amountOut;

        foreach ([$amountOut, $amountIn] as $amount) {
            if ($amount < 1 || $amount > self::MAX_AMOUNT) {
                throw new InvalidArgumentException('A transfer amount must be above 0 and at most '.self::MAX_AMOUNT.' minor units.');
            }
        }

        if ($sameCurrency && $amountIn !== $amountOut) {
            throw new InvalidArgumentException('A transfer in one currency takes out the same amount it puts in.');
        }

        return [
            'amount_out' => $amountOut,
            'currency_out' => $currencyOut,
            'amount_in' => $amountIn,
            'currency_in' => $currencyIn,
        ];
    }
}
