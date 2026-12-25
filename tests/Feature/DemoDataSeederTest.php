<?php

namespace Tests\Feature;

use App\Domain\AccountType;
use App\Domain\Bankroll\BalancePoint;
use App\Domain\Bankroll\BankrollQuery;
use App\Domain\BetStatus;
use App\Domain\BetType;
use App\Domain\Currency;
use App\Domain\Lists\MergeListEntry;
use App\Models\Bet;
use App\Models\User;
use Database\Seeders\DatabaseSeeder;
use Database\Seeders\DemoDataSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Auth;
use Tests\TestCase;

class DemoDataSeederTest extends TestCase
{
    use RefreshDatabase;

    public function test_it_creates_a_demo_account_that_can_log_in_with_its_own_data(): void
    {
        $this->seed(DatabaseSeeder::class);

        $this->assertTrue(Auth::attempt(['email' => DemoDataSeeder::DEMO_EMAIL, 'password' => DemoDataSeeder::PASSWORD]));

        $demo = User::query()->where('email', DemoDataSeeder::DEMO_EMAIL)->sole();
        $this->assertNotNull($demo->email_verified_at);
        $this->assertSame('Europe/Copenhagen', $demo->timezone);
        $this->assertSame(7, $demo->bookmakers()->count());
        $this->assertSame(5, $demo->bookmakers()->holdingBets()->count());
        $this->assertSame(1, $demo->bookmakers()->where('is_active', false)->count());
        $this->assertSame(4, $demo->sports()->count());
        $this->assertSame(6, $demo->competitions()->count());
        $this->assertSame(10, $demo->teams()->count());
        $this->assertSame(1, MergeListEntry::betsUsing($demo->teams()->where('name', 'Barcelona')->sole())->count());
        $this->assertSame(4, $demo->markets()->count());
        $this->assertSame(2, $demo->tipsters()->count());
        $this->assertSame(3, $demo->tags()->count());
        $this->assertSame(160, $demo->bets()->count());
        // Over a year of history and more than 100 settled bets, for the Charts page.
        $this->assertSame(157, $demo->bets()->where('status', BetStatus::Settled)->count());
        $this->assertTrue($demo->bets()->oldest('event_at')->firstOrFail()->event_at->lessThan(now()->subYear()));
        $this->assertSame(1, $demo->bets()->onlyTrashed()->count());
        $decidedBeforeTheMonthItWasSettled = $demo->bets()->where('status', BetStatus::Settled)->get()
            ->filter(fn (Bet $bet): bool => $bet->event_at->format('Y-m') < $bet->settled_at?->format('Y-m'));
        $this->assertCount(1, $decidedBeforeTheMonthItWasSettled);
        $this->assertTrue($decidedBeforeTheMonthItWasSettled->sole()->settled_at?->isCurrentMonth());
        $this->assertSame(3, $demo->bets()->where('status', BetStatus::Open)->count());
        $this->assertSame(3, $demo->bets()->where('type', BetType::Accumulator)->count());
        $this->assertSame(1, $demo->bets()->where('is_free_bet', true)->count());
        $this->assertSame([3, 2], [$demo->selections()->where('pick', 'Home')->count(), $demo->selections()->where('pick', 'Away')->count()]);
        $this->assertSame(1, $demo->bets()->where('payout_is_manual', true)->count());
        $this->assertSame(1, $demo->bets()->whereNotNull('cash_out_amount')->where('status', BetStatus::Settled)->count());
        $this->assertSame(1, $demo->bets()->where('status', BetStatus::Open)->whereHas('partialCashOuts')->count());
        $this->assertSame(3, $demo->bets()->whereNotNull('probability')->count());
        $this->assertSame(4, $demo->bets()->whereNotNull('bet_value')->count());
        $this->assertFalse($demo->canChangeBaseCurrency());
        // One rate shows an automatic update, one is kept by hand (4.7).
        $this->assertNotNull($demo->bookmakers()->where('name', 'Bet365')->sole()->rate_updated_on);
        $this->assertFalse($demo->bookmakers()->where('name', 'Danske Spil')->sole()->rate_updates_automatically);
        $this->assertSame(7, $demo->bankrollTransactions()->count());
        $this->assertSame(3, $demo->bankrollTransfers()->count());

        $bankroll = app(BankrollQuery::class)->bankroll($demo);
        $rows = collect($bankroll->rows)->keyBy('name');
        $this->assertSame(['Bet365', 'Danske Spil', 'Skrill', 'Sportmarket', 'Unibet', 'Value strategy', 'Old Bookie'], $rows->keys()->all());
        $this->assertSame([AccountType::Bookmaker, AccountType::Wallet, AccountType::Virtual], array_column($bankroll->byType(), 'type'));
        $this->assertSame(-5000, $rows['Old Bookie']->figures->balance);
        $this->assertSame(Currency::Gbp, $rows['Bet365']->figures->currency);
        $this->assertGreaterThan(0, $rows['Bet365']->figures->balance);
        $this->assertSame(5100, $rows['Bet365']->transfersIn);
        $this->assertSame(25000 - 10000 - 6000, $rows['Skrill']->figures->balance);
        $this->assertFalse($rows['Value strategy']->countsInTotal);
        $this->assertSame(5000, $rows['Value strategy']->figures->balance);
        $this->assertSame(15000, $rows['Sportmarket']->figures->openStake);

        // Enough to see on the Charts page: over a year of balances, with marks (9.7).
        $points = app(BankrollQuery::class)->balanceHistory($demo)->points ?? [];
        $this->assertGreaterThan(12, count($points));
        $this->assertSame($bankroll->total->balance, $points[count($points) - 1]->balance);
        $this->assertGreaterThan(2, count(array_filter($points, fn (BalancePoint $point): bool => $point->deposits > 0)));
        $this->assertGreaterThan(0, count(array_filter($points, fn (BalancePoint $point): bool => $point->withdrawals > 0)));

        $other = User::query()->where('email', DemoDataSeeder::OTHER_EMAIL)->sole();
        $this->assertSame('UTC', $other->timezone);
        $this->assertSame(1, $other->sports()->count());
        $this->assertSame(1, $other->tags()->count());
        $this->assertSame(1, $other->bets()->count());
        $this->assertSame(2, $other->bankrollTransactions()->count());
        $this->assertSame(1, $other->bankrollTransfers()->count());

        $new = User::query()->where('email', DemoDataSeeder::NEW_EMAIL)->sole();
        $this->assertNull($new->preferences_confirmed_at);
        $this->assertFalse($new->bookmakers()->exists());
        $this->assertFalse($new->bets()->exists());
        $this->assertNotNull($demo->preferences_confirmed_at);
    }

    public function test_running_it_again_starts_the_demo_accounts_over(): void
    {
        $this->seed(DemoDataSeeder::class);
        $demo = User::query()->where('email', DemoDataSeeder::DEMO_EMAIL)->sole();
        $demo->tags()->where('name', 'boost')->delete();
        $demo->markets()->create(['name' => 'Added while testing']);
        $someoneElse = User::factory()->create();

        $this->seed(DemoDataSeeder::class);

        $demo = User::query()->where('email', DemoDataSeeder::DEMO_EMAIL)->sole();
        $this->assertSame(3, $demo->tags()->count());
        $this->assertFalse($demo->markets()->where('name', 'Added while testing')->exists());
        $this->assertSame(4, User::query()->count());
        $this->assertModelExists($someoneElse);
    }

    public function test_it_does_nothing_in_production(): void
    {
        $this->app['env'] = 'production';

        $this->artisan('db:seed', ['--class' => DemoDataSeeder::class, '--force' => true])
            ->expectsOutputToContain('Skipped: demo accounts are never created in production.')
            ->assertSuccessful();

        $this->assertDatabaseEmpty('users');
    }
}
