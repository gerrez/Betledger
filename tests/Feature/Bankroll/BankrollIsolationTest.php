<?php

namespace Tests\Feature\Bankroll;

use App\Domain\Bankroll\BankrollQuery;
use App\Domain\Bankroll\RecordTransfer;
use App\Domain\TransactionType;
use App\Livewire\Bankroll\Index;
use App\Models\BankrollTransaction;
use App\Models\BankrollTransfer;
use App\Models\Bet;
use App\Models\Bookmaker;
use App\Models\User;
use Illuminate\Database\Eloquent\ModelNotFoundException;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Livewire\Livewire;
use Tests\TestCase;

class BankrollIsolationTest extends TestCase
{
    use RefreshDatabase;

    private User $alice;

    private Bookmaker $alicesBookmaker;

    private BankrollTransaction $alicesTransaction;

    private User $bob;

    protected function setUp(): void
    {
        parent::setUp();

        $this->alice = User::factory()->create();
        $this->alicesBookmaker = Bookmaker::factory()->for($this->alice)->create(['name' => 'Alices Book']);
        $this->alicesTransaction = BankrollTransaction::factory()->forBookmaker($this->alicesBookmaker)->deposit(123456)->create(['note' => 'Alices note']);
        Bet::factory()->forBookmaker($this->alicesBookmaker)->single()->create(['stake' => 4321]);

        $this->bob = User::factory()->create();
        Bookmaker::factory()->for($this->bob)->create(['name' => 'Bobs Book']);
        $this->actingAs($this->bob);
    }

    public function test_another_users_bookmakers_transactions_and_figures_are_not_shown(): void
    {
        $this->get(route('bankroll.index', ['bookmaker' => $this->alicesBookmaker->id]))
            ->assertOk()
            ->assertSee('Bobs Book')
            ->assertDontSee('Alices Book')
            ->assertDontSee('Alices note')
            ->assertDontSee('1,234.56')
            ->assertDontSee('43.21')
            ->assertSeeInOrder(['Total balance · EUR', '€0.00']);
    }

    public function test_another_users_transaction_cannot_be_edited_by_id(): void
    {
        Livewire::test(Index::class)
            ->call('editTransaction', $this->alicesTransaction->id)
            ->assertNotFound();
    }

    public function test_another_users_transaction_cannot_be_saved_by_id(): void
    {
        Livewire::test(Index::class)
            ->set('editingId', $this->alicesTransaction->id)
            ->set('type', 'withdrawal')
            ->set('amount', '1')
            ->set('occurred_on', now()->toDateString())
            ->call('save')
            ->assertNotFound();

        $this->assertSame(TransactionType::Deposit, $this->alicesTransaction->refresh()->type);
    }

    public function test_another_users_transaction_cannot_be_deleted_by_id(): void
    {
        Livewire::test(Index::class)
            ->call('deleteTransaction', $this->alicesTransaction->id)
            ->assertNotFound();

        $this->assertModelExists($this->alicesTransaction);
    }

    public function test_a_transaction_cannot_be_added_to_another_users_bookmaker_by_id(): void
    {
        Livewire::test(Index::class)
            ->call('addTransaction', $this->alicesBookmaker->id, 'deposit')
            ->set('amount', '10')
            ->call('save')
            ->assertHasErrors('bookmaker_id');

        $this->assertSame(1, BankrollTransaction::query()->count());
    }

    public function test_the_database_refuses_a_transaction_at_another_users_bookmaker(): void
    {
        $this->expectConstraintViolation();

        $transaction = new BankrollTransaction([
            'bookmaker_id' => $this->alicesBookmaker->id,
            'type' => TransactionType::Deposit,
            'amount' => 1000,
            'currency' => $this->alicesBookmaker->currency,
            'occurred_on' => '2026-11-01',
        ]);
        $transaction->user()->associate($this->bob);
        $transaction->save();
    }

    public function test_another_users_transfer_cannot_be_edited_or_deleted(): void
    {
        $alicesWallet = Bookmaker::factory()->for($this->alice)->wallet()->create();
        $alicesTransfer = BankrollTransfer::factory()->between($this->alicesBookmaker, $alicesWallet)->create();

        $this->assertFalse($this->bob->can('update', $alicesTransfer));
        $this->assertFalse($this->bob->can('delete', $alicesTransfer));
        $this->assertTrue($this->alice->can('update', $alicesTransfer));
        $this->assertTrue($this->alice->can('delete', $alicesTransfer));
    }

    public function test_another_users_transfer_cannot_be_opened_saved_or_deleted_on_the_page(): void
    {
        $alicesWallet = Bookmaker::factory()->for($this->alice)->wallet()->create();
        $alicesTransfer = BankrollTransfer::factory()->between($this->alicesBookmaker, $alicesWallet, 5000)->create();

        Livewire::test(Index::class)
            ->call('editTransfer', $alicesTransfer->id)
            ->assertNotFound();

        Livewire::test(Index::class)
            ->set('editingTransferId', $alicesTransfer->id)
            ->set('transfer.amount_out', '1')
            ->set('transfer.occurred_on', now()->toDateString())
            ->call('saveTransfer')
            ->assertNotFound();

        Livewire::test(Index::class)
            ->call('deleteTransfer', $alicesTransfer->id)
            ->assertNotFound();

        $this->assertSame(5000, $alicesTransfer->refresh()->amount_out);
    }

    public function test_a_transfer_cannot_be_added_to_or_from_another_users_account_on_the_page(): void
    {
        $bobsBook = $this->bob->bookmakers()->sole();

        Livewire::test(Index::class)
            ->call('addTransfer', $bobsBook->id)
            ->set('transfer.to_id', (string) $this->alicesBookmaker->id)
            ->set('transfer.amount_out', '10')
            ->call('saveTransfer')
            ->assertHasErrors('transfer.to_id')
            ->set('transfer.from_id', (string) $this->alicesBookmaker->id)
            ->set('transfer.to_id', (string) $bobsBook->id)
            ->call('saveTransfer')
            ->assertHasErrors('transfer.from_id');

        $this->assertDatabaseEmpty('bankroll_transfers');
    }

    public function test_another_users_transfers_never_reach_the_bankroll(): void
    {
        $bobsBook = $this->bob->bookmakers()->sole();
        $alicesWallet = Bookmaker::factory()->for($this->alice)->wallet()->create(['name' => 'Alices Wallet']);
        BankrollTransfer::factory()->between($this->alicesBookmaker, $alicesWallet, 98765)->create();

        $bankroll = app(BankrollQuery::class)->bankroll($this->bob);

        $this->assertSame([$bobsBook->id], array_map(fn ($row): int => $row->bookmakerId, $bankroll->rows));
        $this->assertSame([0, 0, 0], [$bankroll->rows[0]->transfersIn, $bankroll->rows[0]->transfersOut, $bankroll->total->balance]);

        $this->get(route('bankroll.index'))
            ->assertOk()
            ->assertDontSee('Alices Wallet')
            ->assertDontSee('987.65');
    }

    public function test_a_transfer_cannot_move_money_to_or_from_another_users_account(): void
    {
        $bobsBook = $this->bob->bookmakers()->sole();

        foreach ([[$bobsBook->id, $this->alicesBookmaker->id], [$this->alicesBookmaker->id, $bobsBook->id]] as [$fromId, $toId]) {
            try {
                app(RecordTransfer::class)->create($this->bob, $fromId, $toId, 1000, null, '2026-11-01');
                $this->fail('The transfer was recorded.');
            } catch (ModelNotFoundException) {
                $this->assertDatabaseEmpty('bankroll_transfers');
            }
        }
    }
}
