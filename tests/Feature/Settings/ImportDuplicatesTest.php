<?php

namespace Tests\Feature\Settings;

use App\Livewire\Settings\Import;
use App\Models\Bet;
use App\Models\Bookmaker;
use App\Models\Selection;
use App\Models\User;
use Carbon\CarbonImmutable;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Livewire\Features\SupportTesting\Testable;
use Livewire\Livewire;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\TestCase;

/**
 * A Sportmarket order that looks like a bet the user entered by hand (roadmap 6.10).
 */
class ImportDuplicatesTest extends TestCase
{
    use RefreshDatabase;

    private const ORDER = '2383987225';

    private const PLACED = '2026-10-21 19:29:11';

    private const STAKE = 15000;

    private const EVENT = 'Brøndby IF v Saint-Étienne';

    private User $user;

    private Bookmaker $bookmaker;

    protected function setUp(): void
    {
        parent::setUp();

        $this->user = User::factory()->create();
        $this->bookmaker = Bookmaker::factory()->for($this->user)->create(['name' => 'Sportmarket']);
    }

    public function test_a_possible_duplicate_is_listed_with_the_existing_bet_and_not_imported(): void
    {
        $existing = $this->enteredByHand();

        $this->preview()
            ->assertSee('2 orders: 1 to import, 1 possible duplicate, 0 skipped, 0 errors.')
            ->assertSee('Possible duplicates · 1')
            ->assertSee('Your bet: Over 2.5 @ 1.90 · 21 Oct 2026 19:29 · open')
            ->assertSeeHtml('href="'.route('bets.show', $existing).'"')
            ->assertSee('Import 1 bet')
            ->call('import')
            ->assertHasNoErrors();

        $this->assertSame(2, $this->user->bets()->count());
        $this->assertFalse($this->user->bets()->where('external_ref', 'sportmarket:'.self::ORDER)->exists());
    }

    public function test_a_ticked_duplicate_is_imported_and_the_existing_bet_is_left_as_it_was(): void
    {
        $existing = $this->enteredByHand();
        $before = $existing->fresh()?->getAttributes();

        $this->preview()
            ->set('includedDuplicates', [self::ORDER])
            ->assertSee('Import 2 bets')
            ->call('import')
            ->assertHasNoErrors();

        $this->assertSame(3, $this->user->bets()->count());
        $this->assertTrue($this->user->bets()->where('external_ref', 'sportmarket:'.self::ORDER)->exists());
        $this->assertSame($before, $existing->fresh()?->getAttributes());
    }

    public function test_nothing_can_be_imported_until_a_duplicate_is_ticked(): void
    {
        $this->enteredByHand();

        $this->preview(orders: [self::ORDER => self::EVENT])
            ->assertSee('1 order: 0 to import, 1 possible duplicate, 0 skipped, 0 errors.')
            ->assertSee('Tick a possible duplicate to import it.')
            ->assertDontSee('There is nothing to import')
            ->set('includedDuplicates', [self::ORDER])
            ->assertSee('Import 1 bet');
    }

    public function test_a_new_preview_starts_with_nothing_ticked(): void
    {
        $this->enteredByHand();

        $this->preview()
            ->set('includedDuplicates', [self::ORDER])
            ->call('preview')
            ->assertSet('includedDuplicates', []);
    }

    /**
     * @return array<string, array{string, int, bool}>
     */
    public static function matchingBets(): array
    {
        return [
            'the name in another case' => ['BRØNDBY IF V SAINT-ÉTIENNE', 0, false],
            'placed 24 hours before' => [self::EVENT, -86400, false],
            'placed 24 hours after' => [self::EVENT, 86400, false],
            'already settled' => [self::EVENT, 0, true],
        ];
    }

    #[DataProvider('matchingBets')]
    public function test_it_is_a_possible_duplicate(string $eventName, int $secondsAfter, bool $settled): void
    {
        $this->enteredByHand($eventName, $secondsAfter, settled: $settled);

        $this->preview()->assertSee('Possible duplicates · 1');
    }

    /**
     * @return array<string, array{array<string, mixed>}>
     */
    public static function nearMisses(): array
    {
        return [
            'another stake' => [['stake' => self::STAKE + 1]],
            'another event' => [['eventName' => 'Brondby IF v Saint-Etienne']],
            'placed more than 24 hours before' => [['secondsAfter' => -86401]],
            'placed more than 24 hours after' => [['secondsAfter' => 86401]],
            'imported from elsewhere' => [['externalRef' => 'sportmarket:1']],
            'deleted' => [['deleted' => true]],
        ];
    }

    /**
     * @param  array<string, mixed>  $difference
     */
    #[DataProvider('nearMisses')]
    public function test_it_is_not_a_possible_duplicate(array $difference): void
    {
        $this->enteredByHand(...$difference);

        $this->preview()
            ->assertSee('2 orders: 2 to import, 0 skipped, 0 errors.')
            ->assertDontSee('Possible duplicates');
    }

    public function test_a_bet_at_another_bookmaker_is_not_a_match(): void
    {
        $this->enteredByHand(bookmaker: Bookmaker::factory()->for($this->user)->create());

        $this->preview()->assertDontSee('Possible duplicates');
    }

    public function test_an_accumulator_with_the_event_is_not_a_match(): void
    {
        $bet = Bet::factory()->forBookmaker($this->bookmaker)->accumulator(['1.50', '2.00'])
            ->create(['stake' => self::STAKE, 'placed_at' => self::PLACED]);
        $bet->selections()->update(['event_name' => self::EVENT]);

        $this->preview()->assertDontSee('Possible duplicates');
    }

    public function test_the_bet_placed_closest_to_the_order_is_linked(): void
    {
        $further = $this->enteredByHand(secondsAfter: -7200);
        $closer = $this->enteredByHand(secondsAfter: 3600);

        $this->preview()
            ->assertSeeHtml('href="'.route('bets.show', $closer).'"')
            ->assertDontSeeHtml('href="'.route('bets.show', $further).'"');
    }

    public function test_another_users_bet_is_never_matched_or_linked(): void
    {
        $others = $this->enteredByHand(bookmaker: Bookmaker::factory()->create(['name' => 'Sportmarket']));

        $this->preview()
            ->assertSee('2 orders: 2 to import, 0 skipped, 0 errors.')
            ->assertDontSee('Possible duplicates')
            ->assertDontSeeHtml('href="'.route('bets.show', $others).'"')
            ->call('import');

        $this->assertSame(2, $this->user->bets()->count());
    }

    /**
     * A single typed in by hand that matches the order unless told otherwise.
     */
    private function enteredByHand(
        string $eventName = self::EVENT,
        int $secondsAfter = 0,
        int $stake = self::STAKE,
        ?string $externalRef = null,
        bool $deleted = false,
        bool $settled = false,
        ?Bookmaker $bookmaker = null,
    ): Bet {
        $factory = Bet::factory()->forBookmaker($bookmaker ?? $this->bookmaker)
            ->has(Selection::factory()->state(['event_name' => $eventName, 'pick' => 'Over 2.5', 'odds' => '1.90']), 'selections');

        $factory = $settled ? $factory->settled() : $factory;

        $bet = $factory->create([
            'stake' => $stake,
            'placed_at' => CarbonImmutable::parse(self::PLACED)->addSeconds($secondsAfter),
            'external_ref' => $externalRef,
        ]);

        if ($deleted) {
            $bet->delete();
        }

        return $bet;
    }

    /**
     * Preview a file with the matching order and, unless told otherwise, one other.
     *
     * @param  array<string, string>  $orders  event name ("Home v Away") by order id
     */
    private function preview(array $orders = [self::ORDER => self::EVENT, '2384017276' => 'Sporting CP v LASK Linz']): Testable
    {
        $rows = ['"Order Id","Order Placed","Game Date",Sport,Competition,Home,Away,"Bet Type","Bet Status",Bookie,"User Currency","Stake (User Currency)",Price,"Reconciled P&L (User Currency)","In Running",Market'];

        foreach ($orders as $id => $event) {
            [$home, $away] = explode(' v ', $event);
            $rows[] = "{$id},\"".self::PLACED."+00:00\",2026-10-21,fb,League,\"{$home}\",\"{$away}\",Over 2.0,settled,pin88,EUR,150.00,1.4080000000,-150.00,No,ou";
        }

        $this->actingAs($this->user);

        return Livewire::test(Import::class)
            ->set('file', UploadedFile::fake()->createWithContent('orders.csv', implode("\n", $rows)."\n"))
            ->call('preview')
            ->assertHasNoErrors();
    }
}
