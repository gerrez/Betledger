<?php

namespace Tests\Unit\Domain\Import;

use App\Domain\Currency;
use App\Domain\Import\ImportTotals;
use PHPUnit\Framework\TestCase;

class ImportTotalsTest extends TestCase
{
    public function test_stakes_and_profits_add_up_per_currency(): void
    {
        $totals = ImportTotals::perCurrency([
            $this->bet(Currency::Eur, 1000, 950),
            $this->bet(Currency::Dkk, 5000, null),
            $this->bet(Currency::Eur, 2500, -2500),
        ]);

        $this->assertEquals([
            new ImportTotals(Currency::Eur, 3500, -1550),
            new ImportTotals(Currency::Dkk, 5000, null),
        ], $totals);
    }

    public function test_a_free_bets_stake_is_not_money_staked_but_its_profit_counts(): void
    {
        $totals = ImportTotals::perCurrency([
            $this->bet(Currency::Eur, 1000, 900, isFreeBet: true),
            $this->bet(Currency::Eur, 1000, null),
        ]);

        $this->assertEquals([new ImportTotals(Currency::Eur, 1000, 900)], $totals);
    }

    public function test_nothing_to_import_has_no_totals(): void
    {
        $this->assertSame([], ImportTotals::perCurrency([]));
    }

    /**
     * @return array{currency: Currency, stake: int, isFreeBet: bool, profit: int|null}
     */
    private function bet(Currency $currency, int $stake, ?int $profit, bool $isFreeBet = false): array
    {
        return ['currency' => $currency, 'stake' => $stake, 'isFreeBet' => $isFreeBet, 'profit' => $profit];
    }
}
