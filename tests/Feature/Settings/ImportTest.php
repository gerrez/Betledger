<?php

namespace Tests\Feature\Settings;

use App\Domain\BetStatus;
use App\Domain\Currency;
use App\Domain\Money;
use App\Domain\Settlement\SelectionResult;
use App\Livewire\Bets\Feedback;
use App\Livewire\Bets\Index;
use App\Livewire\Settings\DeletedBets;
use App\Livewire\Settings\Import;
use App\Models\Bet;
use App\Models\Bookmaker;
use App\Models\Sport;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Livewire\Features\SupportTesting\Testable;
use Livewire\Livewire;
use Tests\TestCase;

class ImportTest extends TestCase
{
    use RefreshDatabase;

    private const FIXTURE = __DIR__.'/../../Fixtures/sportmarket/orders.csv';

    /**
     * The fixture's 17 orders: 16 settled ones and one whose every fill failed.
     */
    private const IMPORTABLE_ORDERS = 16;

    public function test_the_page_is_linked_from_settings(): void
    {
        $this->actingAs(User::factory()->create());

        $this->get(route('settings.index'))->assertOk()->assertSee(route('settings.import'));
    }

    public function test_the_bookmaker_named_sportmarket_is_preselected(): void
    {
        $user = User::factory()->create();
        Bookmaker::factory()->for($user)->create(['name' => 'Bet365']);
        $sportmarket = Bookmaker::factory()->for($user)->create(['name' => 'sportmarket']);

        $this->actingAs($user);

        Livewire::test(Import::class)->assertSet('bookmaker', (string) $sportmarket->id);
    }

    public function test_a_user_without_active_bookmakers_is_sent_to_the_bookmakers_page(): void
    {
        $user = User::factory()->create();
        Bookmaker::factory()->for($user)->inactive()->create();

        $this->actingAs($user);

        Livewire::test(Import::class)
            ->assertSet('bookmaker', '')
            ->assertSee('Add the bookmaker to import the bets to')
            ->assertSee(route('accounts.index'));
    }

    public function test_the_preview_shows_every_order_and_saves_nothing(): void
    {
        $user = User::factory()->create();
        $sportmarket = Bookmaker::factory()->for($user)->create(['name' => 'Sportmarket']);

        $this->preview($user, $sportmarket)
            ->assertHasNoErrors()
            ->assertSet('previewing', true)
            ->assertSee('17 orders: 16 to import, 1 skipped, 0 errors.')
            ->assertSee('Sporting CP v LASK Linz')
            ->assertSee('AGAINST Under 3.5/4 (Asian) @ 1.441')
            ->assertSee('Order 2379759923')
            ->assertSee('Every fill failed, so no bet was placed.')
            ->assertSee('Import 16 bets');

        $this->assertSame(0, Bet::query()->count());
    }

    public function test_confirming_creates_the_settled_bets(): void
    {
        $user = User::factory()->create();
        $sportmarket = Bookmaker::factory()->for($user)->create(['name' => 'Sportmarket']);

        $component = $this->preview($user, $sportmarket)
            ->call('import')
            ->assertHasNoErrors();

        $batches = $user->bets()->distinct()->pluck('import_batch')->all();
        $this->assertCount(1, $batches);
        $this->assertIsString($batches[0]);
        $component->assertRedirect(route('bets.index', ['status' => 'settled', 'batch' => $batches[0]]));

        $this->assertEquals(Feedback::imported($batches[0], 16, 'To import the file again after undoing it, delete its bets for good in Settings → Deleted bets.'), Feedback::fromSession());
        $this->assertSame(self::IMPORTABLE_ORDERS, $user->bets()->count());
        $this->assertSame(self::IMPORTABLE_ORDERS, $sportmarket->bets()->where('status', BetStatus::Settled)->count());

        $bet = $user->bets()->where('external_ref', 'sportmarket:2384017276')->sole();
        $selection = $bet->selections()->sole();

        $this->assertSame(Currency::Eur, $bet->currency);
        $this->assertSame(14857, $bet->stake);
        $this->assertSame(21409, $bet->payout);
        $this->assertSame(6552, $bet->profit);
        $this->assertFalse($bet->payout_is_manual);
        $this->assertSame('2026-10-21 20:26:44', $bet->placed_at->format('Y-m-d H:i:s'));
        $this->assertSame('2026-10-21 23:59:00', $bet->settled_at?->format('Y-m-d H:i:s'));
        $this->assertSame(['In-play'], $bet->tags->pluck('name')->all());
        $this->assertSame('Sportmarket order 2384017276 · 1 fill: fair', $bet->notes);
        $this->assertSame(SelectionResult::Won, $selection->result);
        $this->assertSame('1.441', $selection->odds);
        $this->assertSame('Football', $selection->sport->name);
        $this->assertSame('UEFA Champions League', $selection->competition?->name);
        $this->assertSame('Asian total goals', $selection->market?->name);
        $this->assertSame(['LASK Linz', 'Sporting CP'], $selection->teams->pluck('name')->sort()->values()->all());
        $this->assertSame('AGAINST Under 3.5/4 (Asian)', $selection->pick);
    }

    public function test_a_payout_that_differs_from_the_calculated_one_is_kept_as_manual(): void
    {
        $user = User::factory()->create();
        $sportmarket = Bookmaker::factory()->for($user)->create();

        $this->preview($user, $sportmarket)->call('import');

        $bet = $user->bets()->where('external_ref', 'sportmarket:2355359715')->sole();

        $this->assertTrue($bet->payout_is_manual);
        $this->assertSame(22450, $bet->payout);
        $this->assertSame(SelectionResult::Won, $bet->selections()->sole()->result);
    }

    public function test_a_loss_larger_than_the_stake_is_imported_as_lost(): void
    {
        $user = User::factory()->create();
        $sportmarket = Bookmaker::factory()->for($user)->create();
        $fixture = (string) file_get_contents(self::FIXTURE);
        $contents = (string) preg_replace('/^(2383987225,.*),-150\.00,/m', '$1,-150.02,', $fixture);
        $warning = 'Sportmarket reported a P&L of −150.02 on a stake of 150.00; recorded as lost.';

        $this->assertNotSame($fixture, $contents);

        $this->preview($user, $sportmarket, $contents)
            ->assertSee('17 orders: 16 to import, 1 skipped, 0 errors.')
            ->assertSee($warning)
            ->call('import');

        $bet = $user->bets()->where('external_ref', 'sportmarket:2383987225')->sole();

        $this->assertSame(SelectionResult::Lost, $bet->selections()->sole()->result);
        $this->assertSame(0, $bet->payout);
        $this->assertSame(-15000, $bet->profit);
        $this->assertFalse($bet->payout_is_manual);
        $this->assertStringEndsWith(' · '.$warning, (string) $bet->notes);
    }

    public function test_bets_in_another_currency_than_the_base_get_the_bookmakers_rate(): void
    {
        $user = User::factory()->create(['base_currency' => Currency::Dkk]);
        $sportmarket = Bookmaker::factory()->for($user)->inCurrency(Currency::Eur, '7.46')->create();

        $this->preview($user, $sportmarket)->call('import');

        $this->assertSame(['7.46000000'], $user->bets()->distinct()->pluck('exchange_rate')->all());
    }

    public function test_importing_the_same_file_again_creates_nothing(): void
    {
        $user = User::factory()->create();
        $sportmarket = Bookmaker::factory()->for($user)->create();

        $this->preview($user, $sportmarket)->call('import');

        $this->preview($user, $sportmarket)
            ->assertSee('17 orders: 0 to import, 17 skipped, 0 errors.')
            ->assertSee('Imported before.')
            ->assertDontSee('Import 0 bets')
            ->call('import')
            ->assertHasErrors(['file'])
            ->assertNoRedirect();

        $this->assertSame(self::IMPORTABLE_ORDERS, $user->bets()->count());
    }

    public function test_an_import_is_undone_from_the_bets_list_and_can_then_be_imported_again(): void
    {
        $user = User::factory()->create();
        $sportmarket = Bookmaker::factory()->for($user)->create();
        $enteredByHand = Bet::factory()->forBookmaker($sportmarket)->settled()->create();

        $this->preview($user, $sportmarket)->call('import');
        $batch = $user->bets()->whereNotNull('import_batch')->value('import_batch');
        $this->assertNull($enteredByHand->fresh()?->import_batch);

        Livewire::withQueryParams(['status' => 'settled', 'batch' => $batch])
            ->test(Index::class)
            ->assertSee('16 bets')
            ->call('startSelecting')
            ->call('selectAllMatching')
            ->call('deleteSelected')
            ->assertSee('16 bets deleted.');

        $this->assertSame([$enteredByHand->id], $user->bets()->pluck('id')->all());

        // The deleted bets still count as imported, until they are deleted for good.
        $this->preview($user, $sportmarket)->assertSee('17 orders: 0 to import, 17 skipped, 0 errors.');

        Livewire::test(DeletedBets::class)
            ->call('forceDeleteAll')
            ->assertSee('16 bets deleted for good.');

        $this->preview($user, $sportmarket)
            ->assertSee('17 orders: 16 to import, 1 skipped, 0 errors.')
            ->call('import')
            ->assertHasNoErrors();

        $this->assertSame(self::IMPORTABLE_ORDERS + 1, $user->bets()->count());
        $this->assertNotSame($batch, $user->bets()->whereNotNull('import_batch')->value('import_batch'));
    }

    public function test_a_file_in_another_currency_is_rejected(): void
    {
        $user = User::factory()->create();
        $sportmarket = Bookmaker::factory()->for($user)->inCurrency(Currency::Dkk, '0.1341')->create();

        $this->preview($user, $sportmarket)
            ->assertSee('17 orders: 0 to import, 1 skipped, 16 errors.')
            ->assertSee('the order is in EUR, but the bookmaker is in DKK.')
            ->call('import')
            ->assertHasErrors(['file']);

        $this->assertSame(0, Bet::query()->count());
    }

    public function test_a_file_that_is_not_an_orders_export_is_refused(): void
    {
        $user = User::factory()->create();
        $sportmarket = Bookmaker::factory()->for($user)->create();

        $this->preview($user, $sportmarket, "Date,Amount\n2026-10-21,10.00\n")
            ->assertHasErrors(['file'])
            ->assertSet('previewing', false);
    }

    public function test_the_file_must_be_a_csv(): void
    {
        $user = User::factory()->create();
        $sportmarket = Bookmaker::factory()->for($user)->create();

        $this->actingAs($user);

        Livewire::test(Import::class)
            ->set('bookmaker', (string) $sportmarket->id)
            ->set('file', UploadedFile::fake()->create('orders.pdf', 10))
            ->call('preview')
            ->assertHasErrors(['file' => 'extensions'])
            ->assertSet('previewing', false);
    }

    public function test_changing_the_bookmaker_leaves_the_preview(): void
    {
        $user = User::factory()->create();
        $sportmarket = Bookmaker::factory()->for($user)->create();
        $other = Bookmaker::factory()->for($user)->create();

        $this->preview($user, $sportmarket)
            ->set('bookmaker', (string) $other->id)
            ->assertSet('previewing', false);
    }

    public function test_bets_cannot_be_imported_to_another_users_bookmaker(): void
    {
        $user = User::factory()->create();
        Bookmaker::factory()->for($user)->create();
        $othersBookmaker = Bookmaker::factory()->create();

        $this->preview($user, $othersBookmaker)
            ->assertHasErrors(['bookmaker' => 'exists'])
            ->call('import')
            ->assertHasErrors(['bookmaker' => 'exists']);

        $this->assertSame(0, Bet::query()->count());
    }

    public function test_bets_cannot_be_imported_to_an_inactive_bookmaker(): void
    {
        $user = User::factory()->create();
        $inactive = Bookmaker::factory()->for($user)->inactive()->create();

        $this->preview($user, $inactive)->assertHasErrors(['bookmaker' => 'exists']);
    }

    public function test_bets_cannot_be_imported_to_a_wallet_or_virtual_account(): void
    {
        $user = User::factory()->create();
        Bookmaker::factory()->for($user)->create(['name' => 'Unibet']);
        $wallet = Bookmaker::factory()->for($user)->wallet()->create(['name' => 'Skrill']);
        $virtual = Bookmaker::factory()->for($user)->virtual()->create(['name' => 'Strategy A']);

        $this->actingAs($user);

        Livewire::test(Import::class)
            ->assertSee('Unibet')
            ->assertDontSee('Skrill')
            ->assertDontSee('Strategy A');

        $this->preview($user, $wallet)->assertHasErrors(['bookmaker' => 'exists']);
        $this->preview($user, $virtual)
            ->assertHasErrors(['bookmaker' => 'exists'])
            ->call('import')
            ->assertHasErrors(['bookmaker' => 'exists']);

        $this->assertSame(0, Bet::query()->count());
    }

    public function test_list_entries_and_imported_orders_are_per_user(): void
    {
        $other = User::factory()->create();
        $othersFootball = Sport::factory()->for($other)->create(['name' => 'Football']);
        Bet::factory()->for($other)->forBookmaker(Bookmaker::factory()->for($other)->create())
            ->create(['external_ref' => 'sportmarket:2384017276']);

        $othersSports = $other->sports()->pluck('id')->all();
        $othersTeams = $other->teams()->pluck('id')->all();

        $user = User::factory()->create();
        $ownFootball = Sport::factory()->for($user)->create(['name' => 'football']);
        $sportmarket = Bookmaker::factory()->for($user)->create();

        $this->preview($user, $sportmarket)
            ->assertSee('17 orders: 16 to import, 1 skipped, 0 errors.')
            ->call('import');

        $this->assertSame(self::IMPORTABLE_ORDERS, $user->bets()->count());
        $this->assertTrue($user->bets()->where('external_ref', 'sportmarket:2384017276')->exists());
        $this->assertSame([$ownFootball->id], $user->sports()->pluck('id')->all());
        $this->assertContains($othersFootball->id, $othersSports);
        $this->assertSame($othersSports, $other->sports()->pluck('id')->all());
        $this->assertSame($othersTeams, $other->teams()->pluck('id')->all());
        $this->assertSame(1, $other->bets()->count());
    }

    public function test_imported_bets_are_settled_at_the_end_of_the_game_date_in_the_users_zone(): void
    {
        $user = User::factory()->create(['timezone' => 'Europe/Copenhagen']);
        $sportmarket = Bookmaker::factory()->for($user)->create(['name' => 'Sportmarket']);

        $this->preview($user, $sportmarket)
            // Placed 2026-10-21 20:26:44 UTC, shown in summer time.
            ->assertSee('21 Oct 2026 22:26')
            ->assertDontSee('21 Oct 2026 20:26')
            ->call('import')
            ->assertHasNoErrors();

        $bet = $user->bets()->where('external_ref', 'sportmarket:2384017276')->sole();
        $this->assertSame('2026-10-21 20:26:44', $bet->getRawOriginal('placed_at'));
        $this->assertSame('2026-10-21 21:59:00', $bet->getRawOriginal('settled_at'));
        $this->assertSame('2026-10-21 21:59:00', $bet->getRawOriginal('event_at'));
    }

    /**
     * Upload a file (the fixture unless given) for the bookmaker and preview it.
     */
    private function preview(User $user, Bookmaker $bookmaker, ?string $contents = null): Testable
    {
        $this->actingAs($user);

        return Livewire::test(Import::class)
            ->set('bookmaker', (string) $bookmaker->id)
            ->set('file', UploadedFile::fake()->createWithContent('orders.csv', $contents ?? (string) file_get_contents(self::FIXTURE)))
            ->call('preview');
    }

    public function test_the_preview_adds_up_the_stake_and_profit_of_what_import_saves(): void
    {
        $user = User::factory()->create(['base_currency' => Currency::Eur]);
        $bookmaker = Bookmaker::factory()->for($user)->create(['name' => 'sportmarket']);

        $preview = $this->preview($user, $bookmaker);
        $preview->call('import');

        $stake = Money::format((int) $user->bets()->sum('stake'), Currency::Eur);
        $profit = Money::format((int) $user->bets()->sum('profit'), Currency::Eur, signed: true);

        $this->assertSame(16, $user->bets()->count());
        $this->preview($user, $bookmaker)->assertDontSee('To import:');

        $user->bets()->forceDelete();
        $this->preview($user, $bookmaker)->assertSee("To import: 16 bets · stake {$stake} · profit {$profit}");
    }
}
