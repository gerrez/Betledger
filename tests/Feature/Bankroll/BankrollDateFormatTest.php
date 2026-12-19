<?php

namespace Tests\Feature\Bankroll;

use App\Domain\Currency;
use App\Domain\DateFormat;
use App\Livewire\Bankroll\Index;
use App\Models\BankrollTransaction;
use App\Models\Bookmaker;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Livewire\Livewire;
use Tests\TestCase;

/**
 * The date of a deposit, withdrawal or transfer is typed in the user's date format
 * (8.15) and saved as the same calendar date whatever the format.
 */
class BankrollDateFormatTest extends TestCase
{
    use RefreshDatabase;

    private User $user;

    private Bookmaker $unibet;

    private Bookmaker $skrill;

    protected function setUp(): void
    {
        parent::setUp();

        $this->travelTo('2026-11-23 12:00');
        $this->user = User::factory()->create(['date_format' => DateFormat::YearMonthDay]);
        $this->unibet = Bookmaker::factory()->for($this->user)->create(['name' => 'Unibet']);
        $this->skrill = Bookmaker::factory()->for($this->user)->wallet()->create(['name' => 'Skrill']);
        $this->actingAs($this->user);
    }

    public function test_a_transaction_date_is_shown_and_typed_in_the_users_format(): void
    {
        $component = Livewire::test(Index::class)
            ->call('addTransaction', $this->unibet->id, 'deposit')
            ->assertSet('occurred_on', '2026-11-23')
            ->set('amount', '50')
            ->set('occurred_on', '2026-11-1')
            ->call('save')
            ->assertHasNoErrors();

        $transaction = $this->user->bankrollTransactions()->sole();
        $this->assertSame('2026-11-01', $transaction->occurred_on->toDateString());

        $component->call('editTransaction', $transaction->id)
            ->assertSet('occurred_on', '2026-11-01');

        $this->user->forceFill(['date_format' => DateFormat::MonthDayYear])->save();

        Livewire::test(Index::class)
            ->call('editTransaction', $transaction->id)
            ->assertSet('occurred_on', '11/01/2026')
            ->set('occurred_on', '11/30/2026')
            ->call('save')
            ->assertHasErrors(['occurred_on'])
            ->assertSee('The date can’t be in the future.')
            ->set('occurred_on', '13/01/2026')
            ->call('save')
            ->assertHasErrors(['occurred_on'])
            ->assertSee('Enter a real date, like 11/23/2026.')
            ->set('occurred_on', '11/23/2026')
            ->call('save')
            ->assertHasNoErrors();

        $this->assertSame('2026-11-23', $transaction->refresh()->occurred_on->toDateString());
    }

    public function test_a_transfer_date_is_typed_in_the_users_format_and_limited_to_today(): void
    {
        $this->user->forceFill(['date_format' => DateFormat::DayMonthYear])->save();
        $this->unibet->update(['currency' => Currency::Eur]);

        Livewire::test(Index::class)
            ->call('addTransfer', $this->unibet->id)
            ->assertSet('transfer.occurred_on', '23/11/2026')
            ->set('transfer.to_id', (string) $this->skrill->id)
            ->set('transfer.amount_out', '100')
            ->set('transfer.occurred_on', '24/11/2026')
            ->call('saveTransfer')
            ->assertHasErrors(['transfer.occurred_on'])
            ->set('transfer.occurred_on', '2/11/2026')
            ->call('saveTransfer')
            ->assertHasNoErrors();

        $this->assertSame('2026-11-02', $this->user->bankrollTransfers()->sole()->occurred_on->toDateString());
    }

    public function test_another_users_transaction_is_still_not_found(): void
    {
        $other = BankrollTransaction::factory()->forBookmaker(Bookmaker::factory()->create())->deposit(1000)->create();

        Livewire::test(Index::class)
            ->call('editTransaction', $other->id)
            ->assertNotFound();
    }
}
