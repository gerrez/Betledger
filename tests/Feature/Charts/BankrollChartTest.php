<?php

namespace Tests\Feature\Charts;

use App\Domain\Currency;
use App\Domain\Settlement\SelectionResult;
use App\Livewire\Bankroll\Index as BankrollIndex;
use App\Livewire\Charts\BankrollChart;
use App\Livewire\Charts\Index;
use App\Models\BankrollTransaction;
use App\Models\Bet;
use App\Models\Bookmaker;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Livewire\Features\SupportTesting\Testable;
use Livewire\Livewire;
use Tests\TestCase;

class BankrollChartTest extends TestCase
{
    use RefreshDatabase;

    private User $user;

    private Bookmaker $bookmaker;

    protected function setUp(): void
    {
        parent::setUp();

        $this->travelTo('2026-10-08 15:00:00');

        $this->user = User::factory()->create(['base_currency' => Currency::Eur, 'timezone' => 'Europe/Copenhagen']);
        $this->bookmaker = Bookmaker::factory()->for($this->user)->create();
        $this->actingAs($this->user);
    }

    public function test_the_money_section_comes_last_with_the_balance_and_its_deposits_and_withdrawals(): void
    {
        $this->deposit(300000, '2026-10-05');
        BankrollTransaction::factory()->forBookmaker($this->bookmaker)->withdrawal(5000)->create(['occurred_on' => '2026-10-07']);
        $this->bet('2026-10-06 12:00', SelectionResult::Won);

        $this->get(route('charts'))
            ->assertOk()
            ->assertSeeInOrder(['Am I improving?', 'Where do I win or lose?', 'How bad do losing runs get?', 'Money', 'Bankroll balance over time', 'On 8 Oct 2026', '€2,960.00', 'Deposits', 'Withdrawals'])
            ->assertSeeInOrder([
                '<th scope="col">Deposits and withdrawals</th>',
                '<th scope="row">5 Oct 2026</th>', '<td>€3,000.00</td>', '<td>Deposited €3,000.00</td>',
                '<th scope="row">6 Oct 2026</th>', '<td>€3,010.00</td>', '<td>None</td>',
                '<th scope="row">7 Oct 2026</th>', '<td>€2,960.00</td>', '<td>Withdrawn €50.00</td>',
                '<th scope="row">8 Oct 2026</th>', '<td>€2,960.00</td>', '<td>None</td>',
            ], escape: false)
            ->assertSee('The past is valued at today’s exchange rates')
            ->assertDontSee('Accounts left out of your total balance');
    }

    public function test_it_ends_on_the_bankroll_pages_total_whatever_the_filters(): void
    {
        $this->deposit(100000, '2026-06-01');
        $this->bet('2026-08-01 12:00', SelectionResult::Won);
        $this->bet('2026-10-06 12:00', SelectionResult::Lost);
        $this->bet('2026-10-07 12:00');
        Bookmaker::factory()->for($this->user)->create(['counts_in_total' => false]);

        $total = Livewire::test(BankrollIndex::class)->assertSeeInOrder(['Total balance · EUR', '€990.00']);
        $this->assertNotNull($total);

        foreach ([[], ['range' => '30d'], ['type' => 'accumulator', 'free' => 'exclude'], ['bookmaker' => '999999']] as $query) {
            $page = Livewire::withQueryParams($query)->test(Index::class)->assertSee('Accounts left out of your total balance');
            $this->assertSame('€990.00', $this->bankroll($page)->last->text);
        }

        $page->assertSee('No settled bets match these filters');
    }

    public function test_a_range_starts_from_the_true_balance_on_a_scale_that_fits_it(): void
    {
        $this->deposit(300000, '2026-01-15');
        $this->bet('2026-10-06 12:00', SelectionResult::Won);

        $chart = $this->bankroll(Livewire::withQueryParams(['range' => 'month'])->test(Index::class)
            ->assertSeeInOrder(['Before 1 Oct 2026', '€3,000.00', 'On 8 Oct 2026', '€3,010.00'])
            ->assertSee('The scale doesn’t start at 0.'));

        $this->assertSame(['3,010', '3,005', '3,000'], array_column($chart->line->ticks, 'value'));
        $this->assertNull($chart->line->area);
        $this->assertStringStartsWith('M0 260 ', $chart->line->line);

        $all = $this->bankroll(Livewire::withQueryParams([])->test(Index::class)->assertDontSee('Before 15 Jan 2026')->assertDontSee('The scale doesn’t start at 0.'));
        $this->assertNull($all->opening);
        $this->assertNotNull($all->line->area);
    }

    public function test_without_money_by_the_end_of_the_range_it_links_to_the_bankroll_page(): void
    {
        $this->bet('2026-10-06 12:00', SelectionResult::Won);

        Livewire::withQueryParams(['range' => 'last-month'])->test(Index::class)
            ->assertViewHas('bankroll', null)
            ->assertSee('No balance to show for this date range')
            ->assertSeeHtml('href="'.route('bankroll.index').'"');
    }

    public function test_another_users_money_does_not_show(): void
    {
        $theirs = Bookmaker::factory()->create();
        BankrollTransaction::factory()->forBookmaker($theirs)->deposit(777700)->create(['occurred_on' => '2026-10-01']);
        $this->deposit(1000, '2026-10-05');
        $this->bet('2026-10-06 12:00');

        $page = Livewire::withQueryParams(['bookmaker' => (string) $theirs->id])->test(Index::class)->assertDontSee('7,777');

        $this->assertSame(['€10.00', '€0.00', '€0.00', '€0.00'], array_column($this->bankroll($page)->line->points, 'value'));
    }

    public function test_the_marks_have_a_shape_of_their_own_and_a_colour_with_a_dark_version(): void
    {
        $this->deposit(1000, '2026-10-05');
        $this->bet('2026-10-06 12:00');

        $html = Livewire::test(Index::class)->assertSeeHtml(['fill-ink', 'M5.5 0 L11 10 H0 Z', 'M5.5 10 L11 0 H0 Z'])->html();

        $this->assertDoesNotMatchRegularExpression('/(?:fill|stroke)="#|style="[^"]*color/', $html);
    }

    /**
     * The label beside a point shows a mark's amount only, as words would run out of the card
     * on a phone; the table has the words.
     */
    public function test_a_marks_label_is_its_amount_and_the_table_says_what_it_was(): void
    {
        $this->deposit(1234500, '2026-10-08');
        $this->bet('2026-10-08 12:00');

        $line = $this->bankroll(Livewire::test(Index::class))->line;

        $this->assertSame([['isUp' => true, 'amount' => '€12,345.00', 'text' => 'Deposited €12,345.00']], $line->points[0]['marks']);
        $this->assertSame(1, substr_count(Livewire::test(Index::class)->html(), 'Deposited €12,345.00'));
    }

    private function bankroll(Testable $page): BankrollChart
    {
        $chart = $page->viewData('bankroll');
        $this->assertInstanceOf(BankrollChart::class, $chart);

        return $chart;
    }

    private function deposit(int $amount, string $day): void
    {
        BankrollTransaction::factory()->forBookmaker($this->bookmaker)->deposit($amount)->create(['occurred_on' => $day]);
    }

    /**
     * A single at 2.00 with a stake of 10.00, placed at the given time (UTC) and decided then.
     */
    private function bet(string $at, ?SelectionResult $result = null): Bet
    {
        $bet = Bet::factory()->forBookmaker($this->bookmaker)->single('2.00');

        return ($result === null ? $bet : $bet->settled($result))->create(['placed_at' => $at, 'stake' => 1000]);
    }
}
