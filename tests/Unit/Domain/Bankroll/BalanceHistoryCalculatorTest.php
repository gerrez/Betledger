<?php

namespace Tests\Unit\Domain\Bankroll;

use App\Domain\Bankroll\BalanceHistory;
use App\Domain\Bankroll\BalanceHistoryCalculator;
use App\Domain\Bankroll\BalancePoint;
use App\Domain\Bankroll\BookmakerAccount;
use App\Domain\Bankroll\DatedBet;
use App\Domain\Bankroll\Movement;
use App\Domain\Bankroll\MovementType;
use App\Domain\Currency;
use App\Domain\Settlement\CashedOut;
use App\Domain\Statistics\Period;
use Carbon\CarbonImmutable;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

/**
 * Today is 10 October 2026. That the last point equals the Bankroll page's total is tested
 * against BankrollCalculator in Tests\Feature\Bankroll\BalanceHistoryTest.
 */
class BalanceHistoryCalculatorTest extends TestCase
{
    private const DEPOSIT = 10000;

    public function test_deposits_and_withdrawals_count_on_their_date_and_are_marked(): void
    {
        $history = $this->history([$this->account(1)], [
            new Movement(1, MovementType::Deposit, '2026-10-05', 50000),
            new Movement(1, MovementType::Withdrawal, '2026-10-07', 12000),
            new Movement(1, MovementType::Deposit, '2026-10-07', 1000),
        ]);

        $this->assertSame(Period::Day, $history?->period);
        $this->assertSame(['05' => 50000, '06' => 50000, '07' => 39000, '08' => 39000, '09' => 39000, '10' => 39000], $this->balances($history));
        $this->assertSame([[50000, 0], [0, 0], [1000, 12000], [0, 0], [0, 0], [0, 0]], array_map(fn (BalancePoint $point): array => [$point->deposits, $point->withdrawals], $history->points));
        $this->assertSame([0, false], [$history->opening, $history->hasEarlier]);
    }

    /**
     * A bet of 20 on an account with 100 deposited on 5 October, placed on the 6th unless
     * the case says otherwise.
     *
     * @return array<string, array{DatedBet, array<string, int>}>
     */
    public static function bets(): array
    {
        $half = fn (string $day): array => ['day' => $day, 'cashedOut' => new CashedOut(1000, 800)];

        return [
            'open: the stake is out' => [self::bet(), ['05' => 10000, '06' => 8000, '07' => 8000, '08' => 8000, '09' => 8000, '10' => 8000]],
            'won, recorded after the event' => [self::bet(3000, '2026-10-08', '2026-10-10'), ['05' => 10000, '06' => 8000, '07' => 8000, '08' => 13000, '09' => 13000, '10' => 13000]],
            'settled before the event, as a cash out' => [self::bet(-500, '2026-10-10', '2026-10-07'), ['05' => 10000, '06' => 8000, '07' => 9500, '08' => 9500, '09' => 9500, '10' => 9500]],
            'lost: nothing comes back' => [self::bet(-2000, '2026-10-08', '2026-10-08'), ['05' => 10000, '06' => 8000, '07' => 8000, '08' => 8000, '09' => 8000, '10' => 8000]],
            'settled before it was placed: back on the day the stake left' => [self::bet(3000, '2026-10-06', '2026-10-05'), ['05' => 10000, '06' => 13000, '07' => 13000, '08' => 13000, '09' => 13000, '10' => 13000]],
            'placed and settled in the future: both today' => [self::bet(3000, '2026-10-20', '2026-10-20', placedOn: '2026-10-15'), ['05' => 10000, '06' => 10000, '07' => 10000, '08' => 10000, '09' => 10000, '10' => 13000]],
            'free bet, open' => [self::bet(isFreeBet: true), ['05' => 10000, '06' => 10000, '07' => 10000, '08' => 10000, '09' => 10000, '10' => 10000]],
            'free bet, won: only what it returned' => [self::bet(3000, '2026-10-08', '2026-10-08', isFreeBet: true), ['05' => 10000, '06' => 10000, '07' => 10000, '08' => 13000, '09' => 13000, '10' => 13000]],
            'half cashed out for 8, the rest open' => [self::bet(partialCashOuts: [$half('2026-10-08')]), ['05' => 10000, '06' => 8000, '07' => 8000, '08' => 8800, '09' => 8800, '10' => 8800]],
            // Won 10 at 2.50 on the rest: 8 + 25 − 20 = +13.
            'half cashed out for 8, the rest won' => [self::bet(1300, '2026-10-09', '2026-10-09', partialCashOuts: [$half('2026-10-07')]), ['05' => 10000, '06' => 8000, '07' => 8800, '08' => 8800, '09' => 11300, '10' => 11300]],
            'half of a free bet cashed out for 8' => [self::bet(isFreeBet: true, partialCashOuts: [$half('2026-10-08')]), ['05' => 10000, '06' => 10000, '07' => 10000, '08' => 10800, '09' => 10800, '10' => 10800]],
            'partly cashed out before it was placed: on the day the stake left' => [self::bet(partialCashOuts: [$half('2026-10-05')]), ['05' => 10000, '06' => 8800, '07' => 8800, '08' => 8800, '09' => 8800, '10' => 8800]],
        ];
    }

    /**
     * @param  array<string, int>  $balances  by day of October
     */
    #[DataProvider('bets')]
    public function test_the_stake_leaves_when_placed_and_the_money_returns_when_decided(DatedBet $bet, array $balances): void
    {
        $this->assertSame($balances, $this->balances($this->history([$this->account(1)], [new Movement(1, MovementType::Deposit, '2026-10-05', self::DEPOSIT)], [$bet])));
    }

    public function test_an_account_left_out_of_the_total_is_left_out_with_its_bets(): void
    {
        $history = $this->history([$this->account(1), $this->account(2, countsInTotal: false)], [
            new Movement(1, MovementType::Deposit, '2026-10-08', 10000),
            new Movement(2, MovementType::Deposit, '2026-10-01', 70000),
            new Movement(1, MovementType::TransferOut, '2026-10-09', 3000),
            new Movement(2, MovementType::TransferIn, '2026-10-09', 3000),
        ], [self::bet(accountId: 2)]);

        $this->assertSame(['08' => 10000, '09' => 7000, '10' => 7000], $this->balances($history));
        $this->assertSame([10000, 0, 0], array_map(fn (BalancePoint $point): int => $point->deposits, $history->points ?? []));
        $this->assertTrue($history?->leavesAccountsOut);
        $this->assertNull($this->history([$this->account(2, countsInTotal: false)], [new Movement(2, MovementType::Deposit, '2026-10-01', 70000)]));
    }

    /**
     * €60 sent, £51 received at 1.17 = €59.67: the total moves by the difference.
     */
    public function test_a_transfer_between_counted_accounts_only_moves_the_line_by_the_exchange_difference(): void
    {
        $history = $this->history([$this->account(1), $this->account(2), $this->account(3, Currency::Gbp, '1.17')], [
            new Movement(1, MovementType::Deposit, '2026-10-07', 10000),
            new Movement(1, MovementType::TransferOut, '2026-10-08', 4000),
            new Movement(2, MovementType::TransferIn, '2026-10-08', 4000),
            new Movement(1, MovementType::TransferOut, '2026-10-09', 6000),
            new Movement(3, MovementType::TransferIn, '2026-10-09', 5100),
        ]);

        $this->assertSame(['07' => 10000, '08' => 10000, '09' => 9967, '10' => 9967], $this->balances($history));
    }

    /**
     * Three deposits of 0.05 kr at 0.1 are 0.15 kr = €0.02 (0.015 half up), where three
     * amounts of €0.01 (0.005 half up) would make €0.03.
     */
    public function test_an_account_is_added_up_in_its_own_currency_and_then_converted(): void
    {
        $history = $this->history([$this->account(1, Currency::Dkk, '0.1')], array_map(fn (string $day): Movement => new Movement(1, MovementType::Deposit, $day, 5), ['2026-10-08', '2026-10-09', '2026-10-10']));

        $this->assertSame(['08' => 1, '09' => 1, '10' => 2], $this->balances($history));
    }

    /**
     * A bet of $20 at its own rate of 0.9 on a DKK account at 0.13: 1,000 kr = €130, less
     * €18, plus €18 + €27.
     */
    public function test_an_account_with_bets_in_another_currency_uses_the_bets_own_rate(): void
    {
        $bet = self::bet(3000, '2026-10-09', '2026-10-09', currency: Currency::Usd, exchangeRate: '0.9');
        $history = $this->history([$this->account(1, Currency::Dkk, '0.13')], [new Movement(1, MovementType::Deposit, '2026-10-05', 100000)], [$bet]);

        $this->assertSame(['05' => 13000, '06' => 11200, '07' => 11200, '08' => 11200, '09' => 15700, '10' => 15700], $this->balances($history));
    }

    public function test_a_range_only_sets_what_is_shown(): void
    {
        $movements = [
            new Movement(1, MovementType::Deposit, '2026-10-01', 10000),
            new Movement(1, MovementType::Deposit, '2026-10-05', 2000),
            new Movement(1, MovementType::Withdrawal, '2026-10-08', 500),
        ];

        $history = $this->history([$this->account(1)], $movements, from: '2026-10-05', to: '2026-10-07');
        $this->assertSame([10000, true], [$history?->opening, $history?->hasEarlier]);
        $this->assertSame(['05' => 12000, '06' => 12000, '07' => 12000], $this->balances($history));

        // Not from before the first money, nor beyond today.
        $history = $this->history([$this->account(1)], $movements, from: '2026-01-01', to: '2027-01-01');
        $this->assertSame(['2026-10-01', '2026-10-10', 11500], [$history?->from->toDateString(), $history?->to->toDateString(), $history?->points[9]->balance]);

        $this->assertNull($this->history([$this->account(1)], $movements, to: '2026-09-30'));
        $this->assertNull($this->history([$this->account(1)], $movements, from: '2026-10-11'));
        $this->assertNull($this->history([$this->account(1)]));
    }

    /**
     * From Wednesday 15 July, by week: the first point is the week of Monday 13 July, but
     * what happened on that Monday belongs to the opening balance.
     */
    public function test_longer_ranges_have_a_point_per_week_or_month_with_the_balance_at_its_end(): void
    {
        $movements = [
            new Movement(1, MovementType::Deposit, '2026-03-20', 10000),
            new Movement(1, MovementType::Deposit, '2026-07-13', 1000),
            new Movement(1, MovementType::Deposit, '2026-07-19', 200),
            new Movement(1, MovementType::Withdrawal, '2026-07-20', 30),
        ];

        $weeks = $this->history([$this->account(1)], $movements, from: '2026-07-15', to: '2026-09-01');
        $this->assertSame([Period::Week, 11000], [$weeks?->period, $weeks?->opening]);
        $this->assertSame(['2026-07-13', 11200, 200, 0], $this->point($weeks, 0));
        $this->assertSame(['2026-07-20', 11170, 0, 30], $this->point($weeks, 1));

        $months = $this->history([$this->account(1)], $movements);
        $this->assertSame([Period::Month, 8], [$months?->period, count($months->points ?? [])]);
        $this->assertSame(['2026-03-01', 10000, 10000, 0], $this->point($months, 0));
        $this->assertSame(['2026-07-01', 11170, 1200, 30], $this->point($months, 4));
        $this->assertSame(['2026-10-01', 11170, 0, 0], $this->point($months, 7));
    }

    /**
     * @param  list<BookmakerAccount>  $accounts
     * @param  list<Movement>  $movements
     * @param  list<DatedBet>  $bets
     */
    private function history(array $accounts, array $movements = [], array $bets = [], ?string $from = null, ?string $to = null): ?BalanceHistory
    {
        return (new BalanceHistoryCalculator)->history(
            $accounts,
            $movements,
            $bets,
            CarbonImmutable::parse('2026-10-10'),
            $from === null ? null : CarbonImmutable::parse($from),
            $to === null ? null : CarbonImmutable::parse($to),
        );
    }

    /**
     * @return array<string, int> by day of the month
     */
    private function balances(?BalanceHistory $history): array
    {
        $balances = [];

        foreach ($history->points ?? [] as $point) {
            $balances[$point->start->format('d')] = $point->balance;
        }

        return $balances;
    }

    /**
     * @return array{string, int, int, int}
     */
    private function point(?BalanceHistory $history, int $index): array
    {
        $point = $history->points[$index] ?? null;
        $this->assertNotNull($point);

        return [$point->start->toDateString(), $point->balance, $point->deposits, $point->withdrawals];
    }

    private function account(int $id, Currency $currency = Currency::Eur, string $exchangeRate = '1', bool $countsInTotal = true): BookmakerAccount
    {
        return new BookmakerAccount($id, "Account {$id}", $currency, $exchangeRate, isActive: true, countsInTotal: $countsInTotal);
    }

    /**
     * @param  list<array{day: string, cashedOut: CashedOut}>  $partialCashOuts
     */
    private static function bet(?int $profit = null, string $eventOn = '2026-10-08', ?string $settledOn = null, bool $isFreeBet = false, array $partialCashOuts = [], string $placedOn = '2026-10-06', int $accountId = 1, Currency $currency = Currency::Eur, string $exchangeRate = '1'): DatedBet
    {
        return new DatedBet($accountId, $currency, 2000, $profit, $exchangeRate, $isFreeBet, $placedOn, $eventOn, $settledOn, $partialCashOuts);
    }
}
