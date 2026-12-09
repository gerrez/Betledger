<?php

namespace Tests\Feature\Bankroll;

use App\Domain\AccountType;
use App\Domain\Bankroll\BankrollQuery;
use App\Domain\Bankroll\RecordTransfer;
use App\Domain\Currency;
use App\Models\BankrollTransaction;
use App\Models\BankrollTransfer;
use App\Models\Bet;
use App\Models\Bookmaker;
use App\Models\User;
use Illuminate\Database\Eloquent\ModelNotFoundException;
use Illuminate\Foundation\Testing\RefreshDatabase;
use InvalidArgumentException;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\TestCase;

class TransfersTest extends TestCase
{
    use RefreshDatabase;

    private User $user;

    private Bookmaker $unibet;

    private Bookmaker $skrill;

    protected function setUp(): void
    {
        parent::setUp();

        $this->user = User::factory()->create();
        $this->unibet = Bookmaker::factory()->for($this->user)->create(['name' => 'Unibet']);
        $this->skrill = Bookmaker::factory()->for($this->user)->wallet()->create(['name' => 'Skrill']);
    }

    public function test_a_transfer_in_one_currency_takes_out_and_puts_in_the_same_amount(): void
    {
        $transfer = $this->record()->create($this->user, $this->unibet->id, $this->skrill->id, 20000, null, '2026-12-01', 'Cash out');

        $transfer->refresh();
        $this->assertSame($this->user->id, $transfer->user_id);
        $this->assertTrue($transfer->fromBookmaker->is($this->unibet));
        $this->assertTrue($transfer->toBookmaker->is($this->skrill));
        $this->assertSame([20000, Currency::Eur, 20000, Currency::Eur], [$transfer->amount_out, $transfer->currency_out, $transfer->amount_in, $transfer->currency_in]);
        $this->assertSame(['2026-12-01', 'Cash out'], [$transfer->occurred_on->toDateString(), $transfer->note]);
    }

    public function test_a_transfer_between_two_currencies_keeps_both_amounts(): void
    {
        $bet365 = Bookmaker::factory()->for($this->user)->inCurrency(Currency::Gbp, '1.20')->create();

        $transfer = $this->record()->create($this->user, $this->unibet->id, $bet365->id, 10000, 8500, '2026-12-01');

        $this->assertSame([10000, Currency::Eur, 8500, Currency::Gbp], [$transfer->amount_out, $transfer->currency_out, $transfer->amount_in, $transfer->currency_in]);
    }

    public function test_a_transfer_between_two_currencies_needs_the_amount_received(): void
    {
        $bet365 = Bookmaker::factory()->for($this->user)->inCurrency(Currency::Gbp, '1.20')->create();

        $this->expectException(InvalidArgumentException::class);

        $this->record()->create($this->user, $this->unibet->id, $bet365->id, 10000, null, '2026-12-01');
    }

    /**
     * @return array<string, array{int, int|null}>
     */
    public static function invalidAmounts(): array
    {
        return [
            'zero' => [0, null],
            'negative' => [-100, null],
            'above the stake limit' => [100_000_000_000, null],
            'different amounts in one currency' => [10000, 9900],
        ];
    }

    #[DataProvider('invalidAmounts')]
    public function test_invalid_amounts_are_refused(int $amountOut, ?int $amountIn): void
    {
        try {
            $this->record()->create($this->user, $this->unibet->id, $this->skrill->id, $amountOut, $amountIn, '2026-12-01');
            $this->fail('The transfer was recorded.');
        } catch (InvalidArgumentException) {
            $this->assertDatabaseEmpty('bankroll_transfers');
        }
    }

    public function test_the_largest_amount_is_accepted(): void
    {
        $transfer = $this->record()->create($this->user, $this->unibet->id, $this->skrill->id, RecordTransfer::MAX_AMOUNT, null, '2026-12-01');

        $this->assertSame(99_999_999_999, $transfer->refresh()->amount_in);
    }

    public function test_a_transfer_needs_two_different_accounts(): void
    {
        $this->expectException(InvalidArgumentException::class);

        $this->record()->create($this->user, $this->unibet->id, $this->unibet->id, 1000, null, '2026-12-01');
    }

    public function test_a_new_transfer_needs_two_active_accounts(): void
    {
        $inactive = Bookmaker::factory()->for($this->user)->inactive()->create();

        foreach ([[$inactive, $this->unibet], [$this->unibet, $inactive]] as [$from, $to]) {
            try {
                $this->record()->create($this->user, $from->id, $to->id, 1000, null, '2026-12-01');
                $this->fail('The transfer was recorded.');
            } catch (InvalidArgumentException) {
                $this->assertDatabaseEmpty('bankroll_transfers');
            }
        }
    }

    public function test_a_transfer_cannot_use_another_users_account(): void
    {
        $othersAccount = Bookmaker::factory()->create();

        foreach ([[$othersAccount->id, $this->unibet->id], [$this->unibet->id, $othersAccount->id]] as [$fromId, $toId]) {
            try {
                $this->record()->create($this->user, $fromId, $toId, 1000, null, '2026-12-01');
                $this->fail('The transfer was recorded.');
            } catch (ModelNotFoundException) {
                $this->assertDatabaseEmpty('bankroll_transfers');
            }
        }
    }

    public function test_the_database_refuses_a_transfer_to_another_users_account(): void
    {
        $othersAccount = Bookmaker::factory()->create();

        $this->expectConstraintViolation();

        BankrollTransfer::factory()->between($this->unibet, $othersAccount)->create();
    }

    public function test_updating_changes_amounts_date_and_note_but_not_the_accounts(): void
    {
        $transfer = BankrollTransfer::factory()->between($this->unibet, $this->skrill, 5000)->create(['occurred_on' => '2026-11-01']);
        $this->unibet->update(['is_active' => false]);

        $this->record()->update($transfer, 7500, null, '2026-11-02', 'Corrected');

        $transfer->refresh();
        $this->assertSame([7500, 7500], [$transfer->amount_out, $transfer->amount_in]);
        $this->assertSame(['2026-11-02', 'Corrected'], [$transfer->occurred_on->toDateString(), $transfer->note]);
        $this->assertSame([$this->unibet->id, $this->skrill->id], [$transfer->from_bookmaker_id, $transfer->to_bookmaker_id]);
    }

    public function test_updating_keeps_the_amount_rules(): void
    {
        $transfer = BankrollTransfer::factory()->between($this->unibet, $this->skrill, 5000)->create();

        $this->expectException(InvalidArgumentException::class);

        try {
            $this->record()->update($transfer, 5000, 4000, '2026-11-02');
        } finally {
            $this->assertSame(5000, $transfer->refresh()->amount_in);
        }
    }

    /**
     * Deposit €500 at Unibet, move €150 to Skrill and €100 to the virtual "Strategy A",
     * which doesn't count: Unibet 250, Skrill 150, Strategy A 100, total 400.
     */
    public function test_the_bankroll_adds_transfers_to_each_account_and_leaves_uncounted_ones_out_of_the_total(): void
    {
        $strategy = Bookmaker::factory()->for($this->user)->virtual()->create(['name' => 'Strategy A']);
        BankrollTransaction::factory()->forBookmaker($this->unibet)->deposit(50000)->create();
        BankrollTransfer::factory()->between($this->unibet, $this->skrill, 15000)->create();
        BankrollTransfer::factory()->between($this->unibet, $strategy, 10000)->create();
        $other = User::factory()->create();
        BankrollTransfer::factory()->between(Bookmaker::factory()->for($other)->create(), Bookmaker::factory()->for($other)->create())->create();

        $bankroll = app(BankrollQuery::class)->bankroll($this->user);
        $rows = collect($bankroll->rows)->keyBy('name');

        $this->assertSame([0, 25000], [$rows['Unibet']->transfersIn, $rows['Unibet']->transfersOut]);
        $this->assertSame(25000, $rows['Unibet']->figures->balance);
        $this->assertSame([15000, AccountType::Wallet, true], [$rows['Skrill']->figures->balance, $rows['Skrill']->type, $rows['Skrill']->countsInTotal]);
        $this->assertSame([10000, AccountType::Virtual, false], [$rows['Strategy A']->figures->balance, $rows['Strategy A']->type, $rows['Strategy A']->countsInTotal]);
        $this->assertSame(40000, $bankroll->total->balance);
    }

    public function test_an_account_with_transfers_cannot_change_its_currency(): void
    {
        $this->assertTrue($this->unibet->canChangeCurrency());

        BankrollTransfer::factory()->between($this->unibet, $this->skrill)->create();

        $this->assertFalse($this->unibet->canChangeCurrency());
        $this->assertFalse($this->skrill->canChangeCurrency());
    }

    public function test_a_bookmaker_with_bets_cannot_change_its_type(): void
    {
        BankrollTransaction::factory()->forBookmaker($this->unibet)->create();
        $this->assertTrue($this->unibet->canChangeType());

        $bet = Bet::factory()->forBookmaker($this->unibet)->single()->create();
        $this->assertFalse($this->unibet->canChangeType());

        $bet->delete();
        $this->assertFalse($this->unibet->canChangeType());
    }

    public function test_a_new_account_is_a_bookmaker_that_counts_in_the_total(): void
    {
        $bookmaker = $this->user->bookmakers()->create(['name' => 'Bet365', 'currency' => Currency::Eur, 'exchange_rate' => '1']);

        $bookmaker->refresh();
        $this->assertSame(AccountType::Bookmaker, $bookmaker->type);
        $this->assertTrue($bookmaker->counts_in_total);
        $this->assertTrue(AccountType::Wallet->countsInTotalByDefault());
        $this->assertFalse(AccountType::Virtual->countsInTotalByDefault());
    }

    private function record(): RecordTransfer
    {
        return app(RecordTransfer::class);
    }
}
