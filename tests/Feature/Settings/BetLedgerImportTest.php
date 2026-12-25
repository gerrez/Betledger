<?php

namespace Tests\Feature\Settings;

use App\Domain\Bets\SettleBet;
use App\Domain\Currency;
use App\Domain\Money;
use App\Domain\Settlement\SelectionResult;
use App\Livewire\Bets\Feedback;
use App\Livewire\Settings\Import;
use App\Models\Bet;
use App\Models\Bookmaker;
use App\Models\Competition;
use App\Models\Market;
use App\Models\Sport;
use App\Models\Tag;
use App\Models\Team;
use App\Models\Tipster;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Carbon;
use Livewire\Features\SupportTesting\Testable;
use Livewire\Livewire;
use Tests\TestCase;

class BetLedgerImportTest extends TestCase
{
    use RefreshDatabase;

    private const SPORTMARKET_FIXTURE = __DIR__.'/../../Fixtures/sportmarket/orders.csv';

    protected function setUp(): void
    {
        parent::setUp();

        $this->travelTo(Carbon::parse('2026-11-23 12:00:00', 'UTC'));
    }

    public function test_an_export_imported_into_another_account_exports_the_same_bets(): void
    {
        $owner = $this->userWithBets();
        $export = $this->export($owner);

        $other = User::factory()->create(['base_currency' => Currency::Eur]);
        Bookmaker::factory()->for($other)->inCurrency(Currency::Dkk, '0.13000000')->create(['name' => 'Danske Spil']);
        Bookmaker::factory()->for($other)->create(['name' => 'Sportmarket']);

        $this->preview($other, $export)
            ->assertHasNoErrors()
            ->assertSee('3 bets: 3 to import, 0 skipped, 0 errors.')
            ->assertSee('payout entered by hand')
            ->call('import')
            ->assertHasNoErrors();

        $this->assertSame(
            $this->withoutBetIds($this->rows($export)),
            $this->withoutBetIds($this->rows($this->export($other))),
        );

        // Not in the export, but kept: the import batch, and the event date of a bet
        // imported from Sportmarket (its settlement date, as when it was first imported).
        $this->assertSame(1, $other->bets()->distinct()->count('import_batch'));
        $this->assertSame('2026-11-21 23:59:00', $other->bets()->where('external_ref', 'sportmarket:123')->sole()->event_at->format('Y-m-d H:i:s'));
    }

    public function test_a_cashed_out_bet_comes_back_cashed_out(): void
    {
        $owner = User::factory()->create(['base_currency' => Currency::Eur]);
        $bookmaker = Bookmaker::factory()->for($owner)->create(['name' => 'Bet365']);
        // A leg settled after the cash out doesn't change what it paid.
        Bet::factory()->forBookmaker($bookmaker)->accumulator(['1.50', '2.00'])->withResults(SelectionResult::Won, null)->cashedOut(21050)->create([
            'placed_at' => Carbon::parse('2026-11-21 09:00:00', 'UTC'),
            'stake' => 10000,
        ]);
        Bet::factory()->forBookmaker($bookmaker)->single()->withResults(SelectionResult::Lost)->cashedOut(4000)->create([
            'placed_at' => Carbon::parse('2026-11-22 09:00:00', 'UTC'),
            'stake' => 10000,
        ]);
        $export = $this->export($owner);

        $other = User::factory()->create(['base_currency' => Currency::Eur]);
        Bookmaker::factory()->for($other)->create(['name' => 'Bet365']);

        $this->preview($other, $export)
            ->assertSee('2 bets: 2 to import, 0 skipped, 0 errors.')
            ->assertSee('Cashed out')
            ->call('import')
            ->assertHasNoErrors();

        $this->assertSame(
            $this->withoutBetIds($this->rows($export)),
            $this->withoutBetIds($this->rows($this->export($other))),
        );
        $this->assertSame([21050, 4000], $other->bets()->orderBy('placed_at')->pluck('cash_out_amount')->all());
    }

    public function test_a_bet_cashed_out_before_its_event_comes_back_with_the_same_event_date(): void
    {
        $owner = User::factory()->create(['base_currency' => Currency::Eur]);
        $bookmaker = Bookmaker::factory()->for($owner)->create(['name' => 'Bet365']);
        $bet = Bet::factory()->forBookmaker($bookmaker)->single()->create([
            'placed_at' => Carbon::parse('2026-11-21 09:00:00', 'UTC'),
            'stake' => 10000,
        ]);
        $bet->selections()->update(['event_starts_at' => '2026-12-24 15:00:00']);
        $this->travelTo('2026-11-22 10:00:00');
        app(SettleBet::class)->cashOut($bet, 4000);
        $this->travelTo('2026-11-23 10:00:00');
        $export = $this->export($owner);
        $other = User::factory()->create(['base_currency' => Currency::Eur]);
        Bookmaker::factory()->for($other)->create(['name' => 'Bet365']);

        $this->preview($other, $export)->call('import')->assertHasNoErrors();

        $this->assertSame('2026-11-22 10:00:00', $bet->refresh()->event_at->toDateTimeString());
        $this->assertSame('2026-11-22 10:00:00', $other->bets()->sole()->event_at->toDateTimeString());
    }

    public function test_a_corrected_settlement_date_does_not_move_an_imported_bets_game_date(): void
    {
        [$owner, $bet] = $this->importedBetSettledAt('2026-11-22 08:00:00');
        $export = $this->export($owner);
        $other = User::factory()->create(['base_currency' => Currency::Eur]);
        Bookmaker::factory()->for($other)->create(['name' => 'Sportmarket']);

        $this->preview($other, $export)->call('import')->assertHasNoErrors();

        $restored = $other->bets()->sole();
        $this->assertSame('2026-11-22 08:00:00', $restored->settled_at?->toDateTimeString());
        $this->assertSame('2026-11-21 23:59:00', $restored->imported_event_at?->toDateTimeString());
        $this->assertSame($bet->event_at->toDateTimeString(), $restored->event_at->toDateTimeString());
        $this->assertSame($this->withoutBetIds($this->rows($export)), $this->withoutBetIds($this->rows($this->export($other))));
    }

    public function test_an_older_export_without_the_game_date_takes_it_from_the_settlement_date(): void
    {
        [$owner] = $this->importedBetSettledAt('2026-11-22 08:00:00');
        // The export as it was before the `imported_event_at` column, which is the last one.
        $export = implode("\r\n", array_map(
            fn (string $line): string => substr($line, 0, (int) strrpos($line, ',')),
            explode("\r\n", rtrim($this->export($owner), "\r\n")),
        ))."\r\n";
        $this->assertStringNotContainsString('imported_event_at', $export);
        $other = User::factory()->create(['base_currency' => Currency::Eur]);
        Bookmaker::factory()->for($other)->create(['name' => 'Sportmarket']);

        $this->preview($other, $export)->call('import')->assertHasNoErrors();

        $restored = $other->bets()->sole();
        $this->assertSame('2026-11-22 08:00:00', $restored->imported_event_at?->toDateTimeString());
        $this->assertSame('2026-11-22 08:00:00', $restored->event_at->toDateTimeString());
    }

    public function test_a_partly_cashed_out_bet_comes_back_with_its_partial_cash_outs(): void
    {
        $owner = User::factory()->create(['base_currency' => Currency::Eur]);
        $bookmaker = Bookmaker::factory()->for($owner)->create(['name' => 'Bet365']);
        $placedAt = Carbon::parse('2026-11-21 09:00:00', 'UTC');
        // Open, and settled by its result, with the rest cashed out later.
        Bet::factory()->forBookmaker($bookmaker)->single()->partlyCashedOut(5000, 4000)->partlyCashedOut(1000, 900)->create(['placed_at' => $placedAt, 'stake' => 10000]);
        Bet::factory()->forBookmaker($bookmaker)->single()->partlyCashedOut(5000, 4000)->settled(SelectionResult::Won)->create(['placed_at' => $placedAt->copy()->addDay(), 'stake' => 10000]);
        Bet::factory()->forBookmaker($bookmaker)->single()->partlyCashedOut(5000, 4000)->cashedOut(5500)->create(['placed_at' => $placedAt->copy()->addDays(2), 'stake' => 10000]);
        $export = $this->export($owner);

        $other = User::factory()->create(['base_currency' => Currency::Eur]);
        Bookmaker::factory()->for($other)->create(['name' => 'Bet365']);

        $this->preview($other, $export)
            ->assertSee('3 bets: 3 to import, 0 skipped, 0 errors.')
            ->call('import')
            ->assertHasNoErrors();

        $this->assertSame(
            $this->withoutBetIds($this->rows($export)),
            $this->withoutBetIds($this->rows($this->export($other))),
        );
        $this->assertSame(4, $other->bets()->withCount('partialCashOuts')->get()->sum('partial_cash_outs_count'));
    }

    public function test_the_preview_shows_every_bet_and_saves_nothing(): void
    {
        $owner = $this->userWithBets();

        $this->preview($owner, $this->export($owner))
            ->assertSet('previewing', true)
            ->assertSee('3 bets: 2 to import, 1 skipped, 0 errors.')
            ->assertSee('AGF v Brøndby')
            ->assertSee('AGF @ 1.85')
            ->assertSee('20 Nov 2026 18:30')
            ->assertSee('stake '.Money::format(10000, Currency::Dkk))
            ->assertSee('Won')
            ->assertSeeHtml('text-profit')
            ->assertSee('Open')
            ->assertSee('Imported before (sportmarket:123).')
            ->assertSee('Import 2 bets');

        $this->assertSame(3, Bet::query()->count());
    }

    public function test_confirming_creates_the_bets_and_shows_the_import(): void
    {
        $owner = $this->userWithBets();

        $component = $this->preview($owner, $this->export($owner))->call('import')->assertHasNoErrors();

        $batch = $owner->bets()->whereNotNull('import_batch')->value('import_batch');
        $this->assertIsString($batch);
        $component->assertRedirect(route('bets.index', ['status' => 'all', 'batch' => $batch]));
        $this->assertEquals(Feedback::imported($batch, 2), Feedback::fromSession());

        // Bets entered by hand have no reference, so importing the file again adds them again.
        $this->assertSame(5, $owner->bets()->count());
        $this->assertSame(1, $owner->bets()->where('external_ref', 'sportmarket:123')->count());
    }

    public function test_bets_go_to_any_of_the_users_bookmakers_even_an_inactive_one(): void
    {
        $owner = $this->userWithBets();
        $export = $this->export($owner);

        $other = User::factory()->create(['base_currency' => Currency::Eur]);
        Bookmaker::factory()->for($other)->inactive()->inCurrency(Currency::Dkk, '0.13000000')->create(['name' => 'Danske Spil']);

        $this->preview($other, $export)
            ->assertSee('3 bets: 2 to import, 0 skipped, 1 error.')
            ->assertSee('you have no bookmaker named Sportmarket. Add it on the Accounts page, then preview the file again.')
            ->call('import')
            ->assertHasNoErrors();

        $this->assertSame(2, $other->bets()->count());
    }

    public function test_another_users_bookmakers_list_entries_and_references_are_never_used(): void
    {
        $owner = $this->userWithBets();
        $export = $this->export($owner);

        $other = User::factory()->create(['base_currency' => Currency::Eur]);
        Bookmaker::factory()->for($other)->create(['name' => 'Sportmarket']);

        $this->preview($other, $export)
            ->assertSee('3 bets: 1 to import, 0 skipped, 2 errors.')
            ->assertSee('you have no bookmaker named Danske Spil.')
            ->call('import');

        $bet = $other->bets()->sole();
        $this->assertSame('sportmarket:123', $bet->external_ref);
        $this->assertSame($other->id, $bet->selections()->sole()->sport->user_id);
        $this->assertSame(1, $other->sports()->count());
        $this->assertSame(3, $owner->bets()->count());
    }

    public function test_the_bookmaker_select_is_only_for_sportmarket(): void
    {
        $user = User::factory()->create();
        Bookmaker::factory()->for($user)->inactive()->create();

        $this->actingAs($user);

        Livewire::test(Import::class)
            ->assertSee('Add the bookmaker to import the bets to')
            ->set('format', Import::BETLEDGER)
            ->assertDontSee('Add the bookmaker to import the bets to')
            ->assertSee('Each bet goes to your bookmaker of the same name and currency');
    }

    public function test_a_file_that_is_not_a_betledger_export_is_refused(): void
    {
        $this->preview(User::factory()->create(), (string) file_get_contents(self::SPORTMARKET_FIXTURE))
            ->assertHasErrors(['file'])
            ->assertSet('previewing', false)
            ->assertSee('This is not a BetLedger export: it has no bet_id');
    }

    public function test_changing_the_format_leaves_the_preview(): void
    {
        $owner = $this->userWithBets();

        $this->preview($owner, $this->export($owner))
            ->assertSet('previewing', true)
            ->set('format', Import::SPORTMARKET)
            ->assertSet('previewing', false);
    }

    /**
     * A user (base currency EUR) with a settled single in DKK with every detail, an open
     * free-bet accumulator, and a bet imported from Sportmarket (no start time) with a
     * manual payout.
     */
    private function userWithBets(): User
    {
        $user = User::factory()->create(['base_currency' => Currency::Eur]);
        $danskeSpil = Bookmaker::factory()->for($user)->inCurrency(Currency::Dkk, '0.13400000')->create(['name' => 'Danske Spil']);
        $sportmarket = Bookmaker::factory()->for($user)->create(['name' => 'Sportmarket']);
        $football = Sport::factory()->for($user)->create(['name' => 'Fodbold']);

        $single = Bet::factory()->forBookmaker($danskeSpil)->single('1.850')->settled(SelectionResult::Won)->create([
            'placed_at' => Carbon::parse('2026-11-20 18:30:00', 'UTC'),
            'stake' => 10000,
            'tipster_id' => Tipster::factory()->for($user)->create(['name' => 'Model Æ'])->id,
            'probability' => '60.00',
            'bet_value' => '111.00',
            'notes' => "Kampen i Århus,\n\"derby\"",
        ]);
        $single->tags()->attach([
            Tag::factory()->for($user)->create(['name' => 'Value'])->id,
            Tag::factory()->for($user)->create(['name' => 'Live'])->id,
        ]);
        $selection = $single->selections[0];
        $selection->update([
            'sport_id' => $football->id,
            'competition_id' => Competition::factory()->forSport($football)->create(['name' => 'Superliga'])->id,
            'market_id' => Market::factory()->for($user)->create(['name' => '1X2'])->id,
            'event_name' => 'AGF v Brøndby',
            'event_starts_at' => Carbon::parse('2026-11-20 19:00:00', 'UTC'),
            'pick' => 'AGF',
            'closing_odds' => '1.800',
        ]);
        $selection->teams()->attach([
            Team::factory()->forSport($football)->create(['name' => 'Brøndby'])->id,
            Team::factory()->forSport($football)->create(['name' => 'AGF'])->id,
        ]);

        Bet::factory()->forBookmaker($danskeSpil)->freeBet()->accumulator(['1.50', '2.00', '1.80'])->withResults(SelectionResult::Won, SelectionResult::Void, null)->create([
            'placed_at' => Carbon::parse('2026-11-21 09:00:00', 'UTC'),
            'stake' => 5000,
            'bet_value' => '104.50',
        ]);

        $imported = Bet::factory()->forBookmaker($sportmarket)->single('2.000')->settled(SelectionResult::HalfWon)->create([
            'placed_at' => Carbon::parse('2026-11-21 10:00:00', 'UTC'),
            'external_ref' => 'sportmarket:123',
        ]);
        $imported->selections()->update(['event_starts_at' => null]);
        $imported->forceFill([
            'settled_at' => Carbon::parse('2026-11-21 23:59:00', 'UTC'),
            'imported_event_at' => Carbon::parse('2026-11-21 23:59:00', 'UTC'),
        ])->syncEventAt()->save();
        app(SettleBet::class)->overridePayout($imported, $imported->stake + 4999);

        return $user;
    }

    /**
     * A bet imported from Sportmarket with the game date 21 November, settled by its
     * result, whose settlement date was corrected since.
     *
     * @return array{User, Bet}
     */
    private function importedBetSettledAt(string $settledAt): array
    {
        $owner = User::factory()->create(['base_currency' => Currency::Eur]);
        $bookmaker = Bookmaker::factory()->for($owner)->create(['name' => 'Sportmarket']);
        $bet = Bet::factory()->forBookmaker($bookmaker)->single('2.000')->settled(SelectionResult::Won)->create([
            'placed_at' => Carbon::parse('2026-11-21 10:00:00', 'UTC'),
            'external_ref' => 'sportmarket:456',
        ]);
        $bet->selections()->update(['event_starts_at' => null]);
        $gameDate = Carbon::parse('2026-11-21 23:59:00', 'UTC');
        $bet->forceFill(['settled_at' => $gameDate, 'imported_event_at' => $gameDate])->syncEventAt()->save();
        app(SettleBet::class)->changeSettledAt($bet, Carbon::parse($settledAt, 'UTC'));

        return [$owner, $bet];
    }

    /**
     * The user's CSV export, as downloaded from Settings → Export.
     */
    private function export(User $user): string
    {
        $this->actingAs($user);

        return (string) $this->get(route('settings.export.download'))->assertOk()->streamedContent();
    }

    /**
     * Upload the file as a BetLedger export and preview it.
     */
    private function preview(User $user, string $contents): Testable
    {
        $this->actingAs($user);

        return Livewire::test(Import::class)
            ->set('format', Import::BETLEDGER)
            ->set('file', UploadedFile::fake()->createWithContent('betledger-bets.csv', $contents))
            ->call('preview');
    }

    /**
     * The export's rows (header included), parsed as RFC 4180.
     *
     * @return list<list<string|null>>
     */
    private function rows(string $csv): array
    {
        $stream = fopen('php://memory', 'r+');
        $this->assertNotFalse($stream);
        fwrite($stream, $csv);
        rewind($stream);

        $rows = [];

        while (($row = fgetcsv($stream, null, ',', '"', '')) !== false) {
            $rows[] = $row;
        }

        fclose($stream);

        return $rows;
    }

    /**
     * The rows without their first column, `bet_id`, which is a database id.
     *
     * @param  list<list<string|null>>  $rows
     * @return list<list<string|null>>
     */
    private function withoutBetIds(array $rows): array
    {
        return array_map(fn (array $row): array => array_slice($row, 1), $rows);
    }
}
