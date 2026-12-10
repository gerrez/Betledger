<?php

namespace Tests\Feature\Bets;

use App\Domain\Settlement\SelectionResult;
use App\Livewire\Bets\Edit;
use App\Livewire\Bets\Index;
use App\Livewire\Bets\Show;
use App\Livewire\Statistics\Index as StatisticsIndex;
use App\Models\Bet;
use App\Models\Bookmaker;
use App\Models\Selection;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Livewire\Features\SupportLockedProperties\CannotUpdateLockedPropertyException;
use Livewire\Livewire;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\TestCase;

/**
 * Opening a bet from a list, from Statistics or from the edit form and coming back leads
 * to the exact page the user left, and the bets list tells where it was opened from.
 */
class KeepMyPlaceTest extends TestCase
{
    use RefreshDatabase;

    private const LIST = '/bets?status=settled&search=liverpool&bookmaker=3&closing=missing&page=2';

    private User $user;

    private Bookmaker $bookmaker;

    protected function setUp(): void
    {
        parent::setUp();

        $this->travelTo('2026-11-27 15:00:00');
        $this->user = User::factory()->create();
        $this->bookmaker = Bookmaker::factory()->for($this->user)->create();
    }

    public function test_back_returns_to_the_exact_list_the_bet_was_opened_from(): void
    {
        $bet = $this->bet();

        $this->actingAs($this->user)
            ->get(route('bets.show', ['bet' => $bet, 'back' => self::LIST]))
            ->assertOk()
            ->assertSeeHtml('href="'.e(self::LIST).'"')
            ->assertSee('Back to bets');
    }

    public function test_back_goes_to_the_bets_list_without_a_place_to_return_to(): void
    {
        $bet = $this->bet();

        $this->actingAs($this->user)
            ->get(route('bets.show', $bet))
            ->assertSeeHtml('href="'.route('bets.index').'"');
    }

    /**
     * @return array<string, array{string}>
     */
    public static function foreignAddresses(): array
    {
        return [
            'another site' => ['https://evil.example/bets'],
            'protocol-relative' => ['//evil.example'],
            'another page' => ['/settings/profile'],
            'a script' => ['javascript:alert(1)'],
        ];
    }

    #[DataProvider('foreignAddresses')]
    public function test_a_back_address_that_is_not_one_of_our_lists_is_ignored(string $back): void
    {
        $bet = $this->bet();
        $this->actingAs($this->user);

        $this->get(route('bets.show', ['bet' => $bet, 'back' => $back]))
            ->assertOk()
            ->assertSeeHtml('href="'.route('bets.index').'"')
            ->assertDontSee('evil.example');

        Livewire::withQueryParams(['back' => $back])->test(Show::class, ['bet' => $bet])
            ->call('delete')
            ->assertRedirect(route('bets.index'));
    }

    public function test_deleting_a_bet_returns_to_the_list_it_was_opened_from(): void
    {
        $bet = $this->bet();
        $this->actingAs($this->user);

        Livewire::withQueryParams(['back' => self::LIST])->test(Show::class, ['bet' => $bet])
            ->call('delete')
            ->assertRedirect(self::LIST);

        $this->assertSoftDeleted($bet);
    }

    public function test_the_list_back_address_cannot_be_changed_from_the_browser(): void
    {
        $bet = $this->bet();
        $this->actingAs($this->user);

        $this->expectException(CannotUpdateLockedPropertyException::class);

        Livewire::withQueryParams(['back' => self::LIST])->test(Show::class, ['bet' => $bet])
            ->set('back', 'https://evil.example');
    }

    public function test_editing_a_bet_keeps_the_place_through_the_form(): void
    {
        $bet = $this->bet();
        $this->actingAs($this->user);

        $this->get(route('bets.show', ['bet' => $bet, 'back' => self::LIST]))
            ->assertSeeHtml('href="'.e(route('bets.edit', ['bet' => $bet, 'back' => self::LIST])).'"');

        $this->get(route('bets.edit', ['bet' => $bet, 'back' => self::LIST]))
            ->assertOk()
            ->assertSeeHtml('href="'.e(route('bets.show', ['bet' => $bet, 'back' => self::LIST])).'"');

        Livewire::withQueryParams(['back' => self::LIST])->test(Edit::class, ['bet' => $bet])
            ->call('save')
            ->assertHasNoErrors()
            ->assertRedirect(route('bets.show', ['bet' => $bet, 'back' => self::LIST]));
    }

    public function test_the_list_links_each_bet_with_the_list_as_it_is_now(): void
    {
        $bet = $this->bet(['event_name' => 'Liverpool v Everton']);
        $this->actingAs($this->user);

        $component = Livewire::withQueryParams(['status' => 'all', 'search' => 'liverpool', 'closing' => 'missing'])->test(Index::class);

        $list = $component->viewData('listUrl');
        parse_str((string) parse_url($list, PHP_URL_QUERY), $query);
        $this->assertSame('/bets', parse_url($list, PHP_URL_PATH));
        $this->assertSame(['status' => 'all', 'search' => 'liverpool', 'closing' => 'missing'], $query);

        $component->assertSeeHtml('href="'.e(route('bets.show', ['bet' => $bet, 'back' => $list])).'"');

        // A change made on the page is in the next link.
        $component->set('status', 'settled')->set('bookmaker', (string) $this->bookmaker->id);
        parse_str((string) parse_url($component->viewData('listUrl'), PHP_URL_QUERY), $query);
        $this->assertSame(['status' => 'settled', 'search' => 'liverpool', 'bookmaker' => (string) $this->bookmaker->id, 'closing' => 'missing'], $query);
    }

    public function test_the_list_remembers_its_page_and_shows_the_last_page_when_the_page_is_gone(): void
    {
        Bet::factory()->count(Index::PER_PAGE + 1)->forBookmaker($this->bookmaker)->single('2.00')->create();
        $this->actingAs($this->user);

        $second = Livewire::withQueryParams(['status' => 'all', 'page' => 2])->test(Index::class);
        $this->assertStringContainsString('page=2', $second->viewData('listUrl'));

        // Delete the one bet on page 2, then come back to it.
        $second->viewData('bets')->first()->delete();

        $back = Livewire::withQueryParams(['status' => 'all', 'page' => 2])->test(Index::class);
        $this->assertSame(Index::PER_PAGE, $back->viewData('cards')->count());
        $this->assertStringNotContainsString('page=', $back->viewData('listUrl'));
    }

    public function test_a_list_opened_from_statistics_offers_a_way_back(): void
    {
        $this->bet();
        $this->actingAs($this->user);
        $statistics = '/statistics?range=30d&by=bookmaker';

        $component = Livewire::withQueryParams(['status' => 'settled', 'back' => $statistics])->test(Index::class);

        $component->assertSee('Back to statistics')
            ->assertSeeHtml('href="'.e($statistics).'"');

        // A bet opened from that list comes back to the list, which still offers the way back.
        parse_str((string) parse_url($component->viewData('listUrl'), PHP_URL_QUERY), $query);
        $this->assertSame($statistics, $query['back']);

        Livewire::withQueryParams(['status' => 'settled'])->test(Index::class)->assertDontSee('Back to statistics');
        Livewire::withQueryParams(['back' => 'https://evil.example/statistics'])->test(Index::class)
            ->assertDontSee('Back to statistics')
            ->assertDontSee('evil.example');
    }

    public function test_statistics_rows_and_bet_tiles_link_back_to_statistics_as_it_was(): void
    {
        $this->bet(bet: ['stake' => 10000], settled: true);
        $this->actingAs($this->user);

        $component = Livewire::withQueryParams(['range' => 'all', 'by' => 'bookmaker', 'free' => 'exclude'])->test(StatisticsIndex::class);

        $pageUrl = $component->viewData('pageUrl');
        parse_str((string) parse_url($pageUrl, PHP_URL_QUERY), $page);
        $this->assertSame('/statistics', parse_url($pageUrl, PHP_URL_PATH));
        $this->assertSame(['range' => 'all', 'free' => 'exclude', 'by' => 'bookmaker'], $page);

        $href = $component->viewData('breakdown')[0]['href'];
        parse_str((string) parse_url($href, PHP_URL_QUERY), $query);
        $this->assertSame($pageUrl, $query['back']);
        $this->assertSame('settled', $query['status']);

        // The list that the row opens shows the chip and the bets of the row.
        $list = Livewire::withQueryParams($query)->test(Index::class);
        $list->assertSee('Back to statistics')->assertSeeHtml('href="'.e($pageUrl).'"');
        $this->assertSame(1, $list->viewData('bets')->total());
    }

    public function test_a_bet_opened_from_statistics_goes_back_to_statistics(): void
    {
        $bet = $this->bet();

        $this->actingAs($this->user)
            ->get(route('bets.show', ['bet' => $bet, 'back' => '/statistics?range=30d']))
            ->assertSeeHtml('href="/statistics?range=30d"')
            ->assertSee('Back to statistics');
    }

    public function test_in_select_mode_a_card_is_not_a_link_and_toggles_the_bet(): void
    {
        $bet = $this->bet();
        $this->actingAs($this->user);
        $link = 'href="'.e(route('bets.show', ['bet' => $bet, 'back' => '/bets?status=open'])).'"';

        Livewire::test(Index::class)
            ->assertSeeHtml($link)
            ->call('startSelecting')
            ->assertDontSeeHtml(route('bets.show', $bet))
            ->assertSeeHtml(['value="'.$bet->id.'"', 'x-on:click='])
            ->set('selected', [(string) $bet->id])
            ->assertSeeHtml('border-accent')
            ->call('stopSelecting')
            ->assertSeeHtml($link);
    }

    public function test_only_the_owner_can_use_a_back_address_to_open_a_bet(): void
    {
        $bet = $this->bet();

        $this->actingAs(User::factory()->create())
            ->get(route('bets.show', ['bet' => $bet, 'back' => self::LIST]))
            ->assertForbidden();
    }

    /**
     * @param  array<string, mixed>  $selection
     * @param  array<string, mixed>  $bet
     */
    private function bet(array $selection = [], array $bet = [], bool $settled = false): Bet
    {
        $factory = Bet::factory()
            ->forBookmaker($this->bookmaker)
            ->has(Selection::factory()->state(['position' => 1, 'odds' => '2.00', 'pick' => 'Home', ...$selection]), 'selections');

        return $settled
            ? $factory->settled(SelectionResult::Won)->create($bet)
            : $factory->create($bet);
    }
}
