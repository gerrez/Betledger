<?php

namespace Tests\Feature\Bankroll;

use App\Domain\Bankroll\Bankroll;
use App\Domain\Currency;
use App\Livewire\Bankroll\Index;
use App\Models\BankrollTransaction;
use App\Models\BankrollTransfer;
use App\Models\Bookmaker;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Livewire\Features\SupportTesting\Testable;
use Livewire\Livewire;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\TestCase;

class ManageTransfersTest extends TestCase
{
    use RefreshDatabase;

    private User $user;

    private Bookmaker $unibet;

    private Bookmaker $skrill;

    private Bookmaker $bet365;

    protected function setUp(): void
    {
        parent::setUp();

        $this->travelTo('2026-11-23 12:00');
        $this->user = User::factory()->create();
        $this->unibet = Bookmaker::factory()->for($this->user)->create(['name' => 'Unibet']);
        $this->skrill = Bookmaker::factory()->for($this->user)->wallet()->create(['name' => 'Skrill']);
        $this->bet365 = Bookmaker::factory()->for($this->user)->inCurrency(Currency::Gbp, '1.17')->create(['name' => 'Bet365']);
        BankrollTransaction::factory()->forBookmaker($this->unibet)->deposit(50000)->create();
        $this->actingAs($this->user);
    }

    public function test_a_transfer_in_one_currency_moves_the_amount_between_the_balances(): void
    {
        $component = Livewire::test(Index::class)
            ->call('addTransfer', $this->unibet->id)
            ->assertSet('showTransferForm', true)
            ->assertSet('transfer.from_id', (string) $this->unibet->id)
            ->assertSet('transfer.to_id', '')
            ->assertSet('transfer.occurred_on', '23/11/2026')
            ->set('transfer.to_id', (string) $this->skrill->id)
            ->assertSee('Amount (EUR)')
            ->assertDontSee('Amount received')
            ->set('transfer.amount_out', '120,50')
            ->set('transfer.note', '  Cash out to wallet  ')
            ->call('saveTransfer')
            ->assertHasNoErrors()
            ->assertSet('showTransferForm', false)
            ->assertSet('status', 'Transfer from Unibet to Skrill added.')
            ->assertSet('bookmaker', (string) $this->unibet->id)
            ->assertSee('Transfer to Skrill')
            ->assertSee('−€120.50');

        $this->assertEquals(['Unibet' => 37950, 'Skrill' => 12050, 'Bet365' => 0], $this->balances($component));

        $transfer = $this->user->bankrollTransfers()->sole();
        $this->assertSame([12050, 12050], [$transfer->amount_out, $transfer->amount_in]);
        $this->assertSame('2026-11-23', $transfer->occurred_on->toDateString());
        $this->assertSame('Cash out to wallet', $transfer->note);
    }

    public function test_a_transfer_between_two_currencies_needs_both_amounts(): void
    {
        $component = Livewire::test(Index::class)
            ->call('addTransfer', $this->unibet->id)
            ->set('transfer.to_id', (string) $this->bet365->id)
            ->assertSee('Amount sent (EUR)')
            ->assertSee('Amount received (GBP)')
            ->set('transfer.amount_out', '100')
            ->call('saveTransfer')
            ->assertHasErrors(['transfer.amount_in' => 'required'])
            ->assertSee('Enter the amount the account receives, in its currency.')
            ->set('transfer.amount_in', '84.10')
            ->call('saveTransfer')
            ->assertHasNoErrors();

        $this->assertEquals(['Unibet' => 40000, 'Skrill' => 0, 'Bet365' => 8410], $this->balances($component));

        $transfer = $this->user->bankrollTransfers()->sole();
        $this->assertSame([10000, Currency::Eur, 8410, Currency::Gbp], [$transfer->amount_out, $transfer->currency_out, $transfer->amount_in, $transfer->currency_in]);
    }

    public function test_the_accounts_are_required_and_must_differ(): void
    {
        Livewire::test(Index::class)
            ->call('addTransfer', $this->unibet->id)
            ->set('transfer.amount_out', '10')
            ->call('saveTransfer')
            ->assertHasErrors(['transfer.to_id' => 'required'])
            ->set('transfer.to_id', (string) $this->unibet->id)
            ->call('saveTransfer')
            ->assertHasErrors(['transfer.to_id'])
            ->assertSee('Choose another account than the one the money comes from.')
            ->set('transfer.from_id', '')
            ->call('saveTransfer')
            ->assertHasErrors(['transfer.from_id' => 'required']);

        $this->assertDatabaseEmpty('bankroll_transfers');
    }

    public function test_new_transfers_are_refused_to_or_from_an_inactive_account(): void
    {
        $inactive = Bookmaker::factory()->for($this->user)->inactive()->create(['name' => 'Old Book']);

        Livewire::test(Index::class)
            ->call('addTransfer', $this->unibet->id)
            ->set('transfer.to_id', (string) $inactive->id)
            ->set('transfer.amount_out', '10')
            ->call('saveTransfer')
            ->assertHasErrors(['transfer.to_id'])
            ->assertSee('Choose one of your active accounts.')
            ->set('transfer.from_id', (string) $inactive->id)
            ->set('transfer.to_id', (string) $this->unibet->id)
            ->call('saveTransfer')
            ->assertHasErrors(['transfer.from_id']);

        $this->assertDatabaseEmpty('bankroll_transfers');
    }

    /**
     * @return array<string, array{string, string}>
     */
    public static function invalidAmounts(): array
    {
        return [
            'zero' => ['0', 'The amount must be above 0.'],
            'negative' => ['-5', 'Enter the amount as a number, like 100 or 100.50.'],
            'three decimals' => ['1.005', 'The amount can have at most 2 decimals, like 100.50.'],
            'not a number' => ['abc', 'Enter the amount as a number, like 100 or 100.50.'],
        ];
    }

    #[DataProvider('invalidAmounts')]
    public function test_the_amount_must_be_valid(string $amount, string $message): void
    {
        Livewire::test(Index::class)
            ->call('addTransfer', $this->unibet->id)
            ->set('transfer.to_id', (string) $this->skrill->id)
            ->set('transfer.amount_out', $amount)
            ->call('saveTransfer')
            ->assertHasErrors(['transfer.amount_out'])
            ->assertSee($message);

        $this->assertDatabaseEmpty('bankroll_transfers');
    }

    public function test_the_date_and_note_follow_the_transaction_rules_in_the_users_time_zone(): void
    {
        $this->travelTo('2026-11-23 23:30'); // 24 November in Copenhagen
        $this->user->forceFill(['timezone' => 'Europe/Copenhagen'])->save();

        Livewire::test(Index::class)
            ->call('addTransfer', $this->unibet->id)
            ->assertSet('transfer.occurred_on', '24/11/2026')
            ->set('transfer.to_id', (string) $this->skrill->id)
            ->set('transfer.amount_out', '10')
            ->set('transfer.occurred_on', '25/11/2026')
            ->call('saveTransfer')
            ->assertHasErrors(['transfer.occurred_on'])
            ->assertSee('The date can’t be in the future.')
            ->set('transfer.occurred_on', '')
            ->call('saveTransfer')
            ->assertHasErrors(['transfer.occurred_on' => 'required'])
            ->set('transfer.occurred_on', '24/11/2026')
            ->set('transfer.note', str_repeat('a', 256))
            ->call('saveTransfer')
            ->assertHasErrors(['transfer.note' => 'max']);

        $this->assertDatabaseEmpty('bankroll_transfers');
    }

    public function test_a_transfer_can_be_edited_but_keeps_its_accounts_also_after_one_is_deactivated(): void
    {
        $transfer = BankrollTransfer::factory()->between($this->unibet, $this->bet365, 10000, 8410)->create(['occurred_on' => '2026-11-20', 'note' => 'Old note']);
        $this->bet365->update(['is_active' => false]);

        $component = Livewire::test(Index::class, ['bookmaker' => (string) $this->unibet->id])
            ->assertSee('Transfer to Bet365')
            ->call('editTransfer', $transfer->id)
            ->assertSet('transfer.amount_out', '100.00')
            ->assertSet('transfer.amount_in', '84.10')
            ->assertSet('transfer.note', 'Old note')
            ->assertSee('Unibet (EUR)')
            ->assertSee('Bet365 (GBP)')
            ->set('transfer.to_id', (string) $this->skrill->id)
            ->set('transfer.amount_out', '200')
            ->set('transfer.amount_in', '168.20')
            ->set('transfer.occurred_on', '21/11/2026')
            ->set('transfer.note', '')
            ->call('saveTransfer')
            ->assertHasNoErrors()
            ->assertSet('status', 'Transfer saved.');

        $this->assertEquals(['Unibet' => 30000, 'Skrill' => 0, 'Bet365' => 16820], $this->balances($component));

        $transfer->refresh();
        $this->assertSame([$this->unibet->id, $this->bet365->id], [$transfer->from_bookmaker_id, $transfer->to_bookmaker_id]);
        $this->assertSame([20000, 16820], [$transfer->amount_out, $transfer->amount_in]);
        $this->assertSame('2026-11-21', $transfer->occurred_on->toDateString());
        $this->assertNull($transfer->note);
    }

    public function test_a_transfer_can_be_deleted_with_the_shared_confirmation(): void
    {
        $transfer = BankrollTransfer::factory()->between($this->unibet, $this->skrill, 10000)->create();

        $component = Livewire::test(Index::class, ['bookmaker' => (string) $this->skrill->id])
            ->assertSee('Transfer from Unibet')
            ->assertSee('+€100.00')
            ->assertSeeHtml('data-confirm-title="Delete this transfer?"')
            ->call('deleteTransfer', $transfer->id)
            ->assertSet('status', 'Transfer deleted.')
            ->assertSee('No deposits, withdrawals or transfers yet.');

        $this->assertDatabaseEmpty('bankroll_transfers');
        $this->assertEquals(['Unibet' => 50000, 'Skrill' => 0, 'Bet365' => 0], $this->balances($component));
    }

    public function test_an_accounts_entries_mix_transactions_and_transfers_newest_first(): void
    {
        BankrollTransaction::factory()->forBookmaker($this->skrill)->withdrawal(2000)->create(['occurred_on' => '2026-11-22']);
        BankrollTransfer::factory()->between($this->unibet, $this->skrill, 10000)->create(['occurred_on' => '2026-11-21']);
        BankrollTransfer::factory()->between($this->skrill, $this->bet365, 5000, 4200)->create(['occurred_on' => '2026-11-23']);

        Livewire::test(Index::class, ['bookmaker' => (string) $this->skrill->id])
            ->assertSeeInOrder([
                'Transfer to Bet365', '23 Nov 2026', '−€50.00',
                'Withdrawal', '22 Nov 2026', '−€20.00',
                'Transfer from Unibet', '21 Nov 2026', '+€100.00',
            ]);
    }

    public function test_transfer_is_offered_only_from_an_active_account_when_there_is_another(): void
    {
        $this->skrill->update(['is_active' => false]);
        $this->bet365->update(['is_active' => false]);
        BankrollTransaction::factory()->forBookmaker($this->skrill)->deposit()->create();

        Livewire::test(Index::class)->assertDontSeeHtml('addTransfer(');

        $this->bet365->update(['is_active' => true]);

        Livewire::test(Index::class)
            ->assertSeeHtml('addTransfer('.$this->unibet->id.')')
            ->assertSeeHtml('addTransfer('.$this->bet365->id.')')
            ->assertDontSeeHtml('addTransfer('.$this->skrill->id.')');
    }

    public function test_a_transfer_to_an_account_left_out_of_the_total_lowers_the_total(): void
    {
        $strategy = Bookmaker::factory()->for($this->user)->virtual()->create(['name' => 'Strategy A']);

        $component = Livewire::test(Index::class)
            ->call('addTransfer', $this->unibet->id)
            ->set('transfer.to_id', (string) $strategy->id)
            ->set('transfer.amount_out', '100')
            ->call('saveTransfer')
            ->assertHasNoErrors();

        $bankroll = $component->viewData('bankroll');
        $this->assertInstanceOf(Bankroll::class, $bankroll);
        $this->assertSame(40000, $bankroll->total->balance);
        $this->assertSame(10000, $this->balances($component)['Strategy A']);
    }

    /**
     * Each listed account's balance by name.
     *
     * @return array<string, int>
     */
    private function balances(Testable $component): array
    {
        $bankroll = $component->viewData('bankroll');
        $this->assertInstanceOf(Bankroll::class, $bankroll);

        $balances = [];

        foreach ($bankroll->rows as $row) {
            $balances[$row->name] = $row->figures->balance;
        }

        return $balances;
    }
}
