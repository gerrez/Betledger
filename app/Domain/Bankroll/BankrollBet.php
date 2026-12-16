<?php

namespace App\Domain\Bankroll;

use App\Domain\BetType;
use App\Domain\Currency;
use App\Domain\ExchangeRate;
use App\Domain\Money;
use App\Domain\Settlement\CashedOut;
use App\Domain\Statistics\BetFigures;

/**
 * A bet as far as the bankroll is concerned: its figures in its own currency (for the
 * bookmaker's row) and in the base currency with the bet's own rate (for the total, as
 * statistics count it). An open bet that was partly cashed out has only the stake still
 * on in its figures ("In open bets"), and what the cashed-out part made is already in
 * the balance.
 */
final readonly class BankrollBet
{
    public BetFigures $inOwnCurrency;

    public BetFigures $inBaseCurrency;

    /** What the cashed-out part of an open bet adds to the balance, minor units of the bet's currency. */
    public int $cashedOutProfitInOwnCurrency;

    /** The same in the base currency, at the bet's own rate. */
    public int $cashedOutProfitInBaseCurrency;

    /**
     * @param  int  $stake  minor units of the bet's currency
     * @param  int|null  $profit  minor units of the bet's currency (the stored profit), null while open
     * @param  string|null  $factor  the bet factor by the settlement rules, null while open
     * @param  string  $exchangeRate  the bet's own rate to the base currency
     * @param  CashedOut  $cashedOut  what partial cash outs took out of the bet
     */
    public function __construct(
        public int $bookmakerId,
        public Currency $currency,
        int $stake,
        ?int $profit,
        ?string $factor,
        string $exchangeRate,
        BetType $type,
        bool $isFreeBet,
        string $totalOdds,
        CashedOut $cashedOut = new CashedOut,
    ) {
        // A settled bet's profit already has the cashed-out part in it.
        $isOpen = $profit === null;
        $stake = $isOpen ? $cashedOut->stakeOn($stake) : $stake;
        $this->cashedOutProfitInOwnCurrency = $isOpen ? $cashedOut->profit($isFreeBet) : 0;
        $this->cashedOutProfitInBaseCurrency = Money::convert($this->cashedOutProfitInOwnCurrency, $exchangeRate);
        $this->inOwnCurrency = new BetFigures($stake, $profit, $factor, ExchangeRate::SAME_CURRENCY, $type, $isFreeBet, $totalOdds);
        $this->inBaseCurrency = new BetFigures($stake, $profit, $factor, $exchangeRate, $type, $isFreeBet, $totalOdds);
    }
}
