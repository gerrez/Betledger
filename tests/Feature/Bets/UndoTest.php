<?php

namespace Tests\Feature\Bets;

use App\Domain\Currency;
use App\Livewire\Bets\Create;
use App\Livewire\Bets\Feedback;
use App\Livewire\Bets\Index;
use App\Livewire\Bets\Show;
use App\Livewire\Statistics\Index as StatisticsIndex;
use App\Models\Bet;
use App\Models\Bookmaker;
use App\Models\Selection;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Livewire\Features\SupportLockedProperties\CannotUpdateLockedPropertyException;
use Livewire\Features\SupportTesting\Testable;
use Livewire\Livewire;
use Tests\TestCase;

/**
 * The feedback banner's Undo (8.5): after deleting one bet or several, saving a bet and
 * importing, on the page the change leads to.
 */
class UndoTest extends TestCase
{
    use RefreshDatabase;

    private const BATCH = '01JIMPORT00000000000000000';

    private User $user;

    private Bookmaker $bookmaker;

    protected function setUp(): void
    {
        parent::setUp();

        $this->travelTo('2026-11-27 15:00:00');
        $this->user = User::factory()->create(['timezone' => 'Europe/Copenhagen']);
        $this->bookmaker = Bookmaker::factory()->for($this->user)->create(['currency' => Currency::Eur, 'exchange_rate' => '1']);
        $this->actingAs($this->user);
    }

    public function test_undoing_a_delete_from_the_bet_page_restores_the_bet_and_keeps_the_list(): void
    {
        $bet = $this->bet('Arsenal v Chelsea');
        $list = route('bets.index', ['status' => 'all', 'search' => 'Arsenal'], absolute: false);

        Livewire::withQueryParams(['back' => $list])
            ->test(Show::class, ['bet' => $bet])
            ->call('delete')
            ->assertRedirect($list);

        $this->assertSoftDeleted($bet);

        Livewire::withQueryParams(['status' => 'all', 'search' => 'Arsenal'])
            ->test(Index::class)
            ->assertSee(['Bet deleted.', 'It stays in Settings → Deleted bets for 30 days.', 'Undo'])
            ->assertDontSee('Arsenal v Chelsea')
            ->call('undoFeedback')
            ->assertSee(['Bet restored.', 'Arsenal v Chelsea'])
            ->assertDontSee('Undo')
            ->assertSet('status', 'all')
            ->assertSet('search', 'Arsenal');

        $this->assertNotSoftDeleted($bet);
    }

    public function test_undoing_a_delete_of_a_bet_opened_from_statistics_restores_it_there(): void
    {
        $bet = $this->bet('Arsenal v Chelsea');

        Livewire::withQueryParams(['back' => '/statistics'])
            ->test(Show::class, ['bet' => $bet])
            ->call('delete')
            ->assertRedirect('/statistics');

        Livewire::test(StatisticsIndex::class)
            ->assertSee(['Bet deleted.', 'Undo'])
            ->call('undoFeedback')
            ->assertSee('Bet restored.');

        $this->assertNotSoftDeleted($bet);
    }

    public function test_undoing_a_bulk_delete_restores_exactly_those_bets(): void
    {
        $first = $this->bet('Arsenal v Chelsea');
        $second = $this->bet('Celtic v Rangers');
        $deletedBefore = $this->bet('Deleted before');
        $deletedBefore->delete();

        Livewire::test(Index::class)
            ->call('startSelecting')
            ->set('selected', [(string) $first->id, (string) $second->id])
            ->call('deleteSelected')
            ->assertSee(['2 bets deleted.', 'They stay in Settings → Deleted bets for 30 days.'])
            ->call('undoFeedback')
            ->assertSee(['2 bets restored.', 'Arsenal v Chelsea', 'Celtic v Rangers']);

        $this->assertNotSoftDeleted($first);
        $this->assertNotSoftDeleted($second);
        $this->assertSoftDeleted($deletedBefore);
    }

    public function test_undoing_a_save_deletes_the_bet_and_that_can_be_undone_too(): void
    {
        $this->fillForm(Livewire::test(Create::class))
            ->call('save')
            ->assertRedirect(route('bets.index'));

        $bet = $this->user->bets()->sole();

        Livewire::test(Index::class)
            ->assertSee(['Saved Arsenal −0.25 @ 1.95 · €10.00', 'Undo'])
            ->assertSeeHtml('href="'.route('bets.show', $bet).'"')
            ->call('undoFeedback')
            ->assertSee(['Bet deleted.', 'Undo'])
            ->assertDontSee('Saved Arsenal');

        $this->assertSoftDeleted($bet);
    }

    public function test_undoing_save_and_add_another_deletes_the_saved_bet_and_keeps_the_form(): void
    {
        $component = $this->fillForm(Livewire::test(Create::class))
            ->call('saveAndAddAnother')
            ->assertSee(['Saved Arsenal −0.25 @ 1.95 · €10.00', 'View', 'Undo']);

        $bet = $this->user->bets()->sole();

        $component->call('undoFeedback')
            ->assertSee('Bet deleted.')
            ->assertSet('bookmaker_id', (string) $this->bookmaker->id)
            ->call('undoFeedback')
            ->assertSee('Bet restored.');

        $this->assertNotSoftDeleted($bet);
    }

    public function test_undoing_an_import_asks_then_deletes_its_bets_and_can_be_undone(): void
    {
        $imported = $this->bet('Imported bet', ['import_batch' => self::BATCH]);
        $byHand = $this->bet('Entered by hand');
        Feedback::imported(self::BATCH, 1)->flash();

        $component = Livewire::withQueryParams(['status' => 'all', 'batch' => self::BATCH])
            ->test(Index::class)
            ->assertSee(['Imported 1 bet.', 'Undo this import'])
            ->assertSeeHtml(['data-confirm-title="Delete 1 bet?"', 'data-confirm-button="Delete 1 bet"', 'data-confirm-danger'])
            ->call('undoFeedback')
            ->assertSee(['Bet deleted.', 'Entered by hand'])
            ->assertSet('importBatch', '');

        $this->assertSoftDeleted($imported);
        $this->assertNotSoftDeleted($byHand);

        $component->call('undoFeedback')->assertSee('Bet restored.');
        $this->assertNotSoftDeleted($imported);
    }

    public function test_undo_never_reaches_another_users_bets(): void
    {
        $other = User::factory()->create();
        $theirDeleted = Bet::factory()->for($other)->create();
        $theirDeleted->delete();
        $theirs = Bet::factory()->for($other)->create(['import_batch' => self::BATCH]);

        Feedback::deleted([$theirDeleted->id])->flash();
        Livewire::test(Index::class)->call('undoFeedback')->assertSee('Nothing was restored.');

        Feedback::saved($theirs)->flash();
        Livewire::test(Index::class)->call('undoFeedback')->assertSee('Nothing was deleted.');

        Feedback::imported(self::BATCH, 1)->flash();
        Livewire::test(Index::class)->call('undoFeedback')->assertSee('Nothing was deleted.');

        $this->assertSoftDeleted($theirDeleted);
        $this->assertNotSoftDeleted($theirs);
    }

    public function test_the_browser_cannot_change_what_undo_does(): void
    {
        $this->expectException(CannotUpdateLockedPropertyException::class);

        Livewire::test(Index::class)->set('feedback', null);
    }

    /**
     * An open single at the user's bookmaker.
     *
     * @param  array<string, mixed>  $bet
     */
    private function bet(string $eventName, array $bet = []): Bet
    {
        return Bet::factory()
            ->forBookmaker($this->bookmaker)
            ->has(Selection::factory()->state(['position' => 1, 'event_name' => $eventName, 'pick' => 'Home']), 'selections')
            ->create($bet);
    }

    /**
     * A single on Arsenal −0.25 at 1.95 for €10.
     */
    private function fillForm(Testable $component): Testable
    {
        return $component
            ->set('bookmaker_id', (string) $this->bookmaker->id)
            ->set('stake', '10')
            ->set('selections.0.sport', 'Football')
            ->set('selections.0.event_name', 'Arsenal v Chelsea')
            ->set('selections.0.pick', 'Arsenal −0.25')
            ->set('selections.0.odds', '1.95');
    }
}
