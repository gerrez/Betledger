<?php

namespace Database\Seeders;

use App\Domain\AccountType;
use App\Domain\Bankroll\RecordTransfer;
use App\Domain\Bets\SettleBet;
use App\Domain\BetStatus;
use App\Domain\BetType;
use App\Domain\BetValue;
use App\Domain\Currency;
use App\Domain\Odds;
use App\Domain\Settlement\Leg;
use App\Domain\Settlement\SelectionResult;
use App\Domain\Settlement\SettlementCalculator;
use App\Domain\TransactionType;
use App\Models\BankrollTransaction;
use App\Models\Bet;
use App\Models\Bookmaker;
use App\Models\Tag;
use App\Models\Tipster;
use App\Models\User;
use Closure;
use Illuminate\Database\Seeder;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;

/**
 * Demo accounts for trying the app locally: `php artisan db:seed`.
 *
 * Every run starts the demo accounts over (their old data is deleted), so changes made
 * while testing are easy to undo. Never runs in production: the passwords are public.
 */
class DemoDataSeeder extends Seeder
{
    public const DEMO_EMAIL = 'demo@example.com';

    public const OTHER_EMAIL = 'other@example.com';

    /** An empty account, to try the setup card a new account sees on Home (8.8). */
    public const NEW_EMAIL = 'new@example.com';

    public const PASSWORD = 'password';

    public function run(): void
    {
        if (app()->isProduction()) {
            $this->command->warn('Skipped: demo accounts are never created in production.');

            return;
        }

        DB::transaction(function (): void {
            User::query()->whereIn('email', [self::DEMO_EMAIL, self::OTHER_EMAIL, self::NEW_EMAIL])->delete();

            // Two time zones side by side: the demo account shows Danish local times.
            $this->seedDemoUser($this->createUser('Demo', self::DEMO_EMAIL, 'Europe/Copenhagen'));
            $this->seedOtherUser($this->createUser('Other User', self::OTHER_EMAIL, 'UTC'));
            $this->createUser('New User', self::NEW_EMAIL, 'UTC', preferencesConfirmed: false);
        });

        $this->command->info('Log in as '.self::DEMO_EMAIL.' (or '.self::OTHER_EMAIL.', or '.self::NEW_EMAIL.' to see a new account) with password "'.self::PASSWORD.'".');
    }

    private function createUser(string $name, string $email, string $timezone, bool $preferencesConfirmed = true): User
    {
        $user = new User;
        $user->forceFill([
            'name' => $name,
            'email' => $email,
            'password' => self::PASSWORD,
            'email_verified_at' => now(),
            'base_currency' => Currency::Eur,
            'timezone' => $timezone,
            'preferences_confirmed_at' => $preferencesConfirmed ? now() : null,
        ])->save();

        return $user;
    }

    /**
     * The account to test with: bookmakers in several currencies (one inactive), every
     * list, and bets that are open and settled, singles and accumulators, cash and free,
     * enough for more than one page of the bets list.
     * Some entries are unused (Ice hockey, Both teams to score, Value hunting, boost) so
     * they can be deleted on the Lists page, and "Barcelona" (on one bet) is a second
     * spelling of "FC Barcelona" to merge into it there.
     */
    private function seedDemoUser(User $user): void
    {
        $unibet = $user->bookmakers()->create(['name' => 'Unibet', 'currency' => Currency::Eur, 'exchange_rate' => '1']);
        // Bet365 shows the date of an automatic rate update, as if it ran yesterday;
        // Danske Spil keeps its typed rate (4.7).
        $bet365 = $user->bookmakers()->create(['name' => 'Bet365', 'currency' => Currency::Gbp, 'exchange_rate' => '1.17', 'rate_updated_on' => today()->subDay()]);
        $danskeSpil = $user->bookmakers()->create(['name' => 'Danske Spil', 'currency' => Currency::Dkk, 'exchange_rate' => '0.1341', 'rate_updates_automatically' => false]);
        $oldBookie = $user->bookmakers()->create(['name' => 'Old Bookie', 'currency' => Currency::Eur, 'exchange_rate' => '1', 'is_active' => false]);
        // One open bet entered by hand (below). Settings → Import fills it from
        // tests/Fixtures/sportmarket/orders.csv, and the bets list's Import filter, Select
        // all and Delete undo that (6.15).
        $sportmarket = $user->bookmakers()->create(['name' => 'Sportmarket', 'currency' => Currency::Eur, 'exchange_rate' => '1']);

        $football = $user->sports()->create(['name' => 'Football']);
        $tennis = $user->sports()->create(['name' => 'Tennis']);
        $basketball = $user->sports()->create(['name' => 'Basketball']);
        $user->sports()->create(['name' => 'Ice hockey']);

        $competitions = [];
        foreach (['Premier League', 'La Liga', 'Champions League'] as $name) {
            $competitions[$name] = $user->competitions()->create(['sport_id' => $football->id, 'name' => $name]);
        }
        foreach (['Wimbledon', 'US Open'] as $name) {
            $competitions[$name] = $user->competitions()->create(['sport_id' => $tennis->id, 'name' => $name]);
        }
        $competitions['NBA'] = $user->competitions()->create(['sport_id' => $basketball->id, 'name' => 'NBA']);

        $teams = [];
        foreach (['Arsenal', 'Chelsea', 'Liverpool', 'Real Madrid', 'FC Barcelona', 'Barcelona'] as $name) {
            $teams[$name] = $user->teams()->create(['sport_id' => $football->id, 'name' => $name]);
        }
        foreach (['Carlos Alcaraz', 'Jannik Sinner'] as $name) {
            $teams[$name] = $user->teams()->create(['sport_id' => $tennis->id, 'name' => $name]);
        }
        foreach (['Boston Celtics', 'Los Angeles Lakers'] as $name) {
            $teams[$name] = $user->teams()->create(['sport_id' => $basketball->id, 'name' => $name]);
        }

        $markets = [];
        foreach (['1X2', 'Asian handicap', 'Over/Under', 'Both teams to score'] as $name) {
            $markets[$name] = $user->markets()->create(['name' => $name]);
        }
        $ownModel = $user->tipsters()->create(['name' => 'Own model']);
        $user->tipsters()->create(['name' => 'Value hunting']);
        $tags = [];
        foreach (['value', 'live', 'boost'] as $name) {
            $tags[$name] = $user->tags()->create(['name' => $name]);
        }

        $leg = fn (string $home, string $away, string $competition, string $market, string $pick, string $odds, ?SelectionResult $result, int $daysAgo, ?string $closingOdds = null): array => [
            'sport_id' => $teams[$home]->sport_id,
            'competition_id' => $competitions[$competition]->id,
            'market_id' => $markets[$market]->id,
            'event_name' => "{$home} v {$away}",
            'event_starts_at' => now()->subDays($daysAgo)->setTime(18, 0),
            'pick' => $pick,
            'odds' => $odds,
            'closing_odds' => $closingOdds,
            'result' => $result,
            'teams' => [$teams[$home], $teams[$away]],
        ];

        $this->placeBet($unibet, 2000, daysAgo: 12, tipster: $ownModel, tags: [$tags['value']], notes: 'Saka back in training; line moved from 2.20.', probability: '55', selections: [
            $leg('Arsenal', 'Chelsea', 'Premier League', '1X2', 'Arsenal', '2.10', SelectionResult::Won, 11, closingOdds: '1.95'),
        ]);
        $this->placeBet($bet365, 1500, daysAgo: 9, betValue: '103.5', selections: [
            $leg('Real Madrid', 'FC Barcelona', 'La Liga', 'Asian handicap', 'Real Madrid −0.25', '1.95', SelectionResult::HalfLost, 8, closingOdds: '2.02'),
        ]);
        $this->placeBet($unibet, 1000, daysAgo: 7, selections: [
            $leg('Liverpool', 'Arsenal', 'Champions League', '1X2', 'Liverpool', '1.50', SelectionResult::Won, 6),
            $leg('Chelsea', 'FC Barcelona', 'Champions League', '1X2', 'Chelsea', '2.00', SelectionResult::Void, 6),
            $leg('Real Madrid', 'Liverpool', 'Champions League', 'Over/Under', 'Over 2.5', '1.80', SelectionResult::Won, 6),
        ]);
        $this->placeBet($bet365, 1000, daysAgo: 5, isFreeBet: true, tags: [$tags['live']], selections: [
            $leg('Boston Celtics', 'Los Angeles Lakers', 'NBA', '1X2', 'Boston Celtics', '3.00', SelectionResult::Won, 5),
        ]);
        $this->placeBet($unibet, 2500, daysAgo: 4, tipster: $ownModel, probability: '52', selections: [
            $leg('Carlos Alcaraz', 'Jannik Sinner', 'Wimbledon', '1X2', 'Carlos Alcaraz', '1.75', SelectionResult::Lost, 3, closingOdds: '1.70'),
        ]);
        // Calculated payout 102.50; the bookmaker paid 100.00, so it was entered by hand.
        $cappedWin = $this->placeBet($oldBookie, 5000, daysAgo: 40, selections: [
            $leg('Chelsea', 'Liverpool', 'Premier League', 'Over/Under', 'Under 2.5', '2.05', SelectionResult::Won, 39),
        ]);
        app(SettleBet::class)->overridePayout($cappedWin, 10000);
        // Half of it cashed out after the first leg won; the other half is still on.
        $partlyCashedOut = $this->placeBet($danskeSpil, 10000, daysAgo: 1, selections: [
            $leg('Liverpool', 'Chelsea', 'Premier League', '1X2', 'Liverpool', '1.65', SelectionResult::Won, 1),
            $leg('Jannik Sinner', 'Carlos Alcaraz', 'US Open', '1X2', 'Jannik Sinner', '2.20', null, -2),
        ]);
        app(SettleBet::class)->partialCashOut($partlyCashedOut, 7850, 5000);
        // Cashed out after the first leg won, for less than the full win would have paid
        // (2.00 × 1.75 = €70.00); the second leg is still to be played.
        $cashedOut = $this->placeBet($unibet, 2000, daysAgo: 2, selections: [
            $leg('Real Madrid', 'Liverpool', 'Champions League', '1X2', 'Real Madrid', '2.00', SelectionResult::Won, 2),
            $leg('Carlos Alcaraz', 'Jannik Sinner', 'US Open', '1X2', 'Carlos Alcaraz', '1.75', null, 0),
        ]);
        app(SettleBet::class)->cashOut($cashedOut, 5240);
        $this->placeBet($unibet, 2000, daysAgo: 0, tags: [$tags['value']], probability: '56.5', selections: [
            $leg('Arsenal', 'Liverpool', 'Premier League', 'Over/Under', 'Over 2.5', '1.90', null, -3),
        ]);
        // Decided last month but only settled now: statistics and Home count it in last
        // month (its event date), the bankroll and "Recently settled" by today.
        $lastMonthDaysAgo = (int) now()->startOfMonth()->subDays(3)->startOfDay()->diffInDays(now()->startOfDay());
        $this->placeBet($bet365, 3000, daysAgo: $lastMonthDaysAgo, notes: 'Result entered late.', settledAt: now(), selections: [
            $leg('Liverpool', 'FC Barcelona', 'Champions League', '1X2', 'Liverpool', '2.40', SelectionResult::Won, $lastMonthDaysAgo),
        ]);

        // Older settled singles, so the bets list has more than one page. Some are written as
        // "Home" or "Away" instead of the team, for the breakdown by pick.
        $history = [
            ['Arsenal', 'Chelsea', 'Premier League', 'Home', '2.25', SelectionResult::Lost],
            ['Liverpool', 'Real Madrid', 'Champions League', 'Home', '2.60', SelectionResult::Won],
            ['Carlos Alcaraz', 'Jannik Sinner', 'US Open', 'Jannik Sinner', '1.85', SelectionResult::Won],
            ['Boston Celtics', 'Los Angeles Lakers', 'NBA', 'Away', '2.35', SelectionResult::Lost],
            ['FC Barcelona', 'Real Madrid', 'La Liga', 'FC Barcelona', '2.05', SelectionResult::Void],
            ['Chelsea', 'Arsenal', 'Premier League', 'Home', '3.10', SelectionResult::Lost],
            ['Jannik Sinner', 'Carlos Alcaraz', 'Wimbledon', 'Carlos Alcaraz', '1.95', SelectionResult::Won],
            ['Liverpool', 'Chelsea', 'Premier League', 'Liverpool', '1.70', SelectionResult::Won],
            ['Los Angeles Lakers', 'Boston Celtics', 'NBA', 'Boston Celtics', '1.60', SelectionResult::Lost],
            ['Real Madrid', 'FC Barcelona', 'La Liga', 'Real Madrid', '2.15', SelectionResult::Won],
            ['Arsenal', 'Liverpool', 'Premier League', 'Away', '2.80', SelectionResult::Lost],
            ['Barcelona', 'Chelsea', 'Champions League', 'Barcelona', '1.90', SelectionResult::Won],
            ['Carlos Alcaraz', 'Jannik Sinner', 'Wimbledon', 'Carlos Alcaraz', '1.75', SelectionResult::Lost],
            ['Chelsea', 'Liverpool', 'Premier League', 'Chelsea', '2.45', SelectionResult::Won],
            ['Boston Celtics', 'Los Angeles Lakers', 'NBA', 'Boston Celtics', '1.80', SelectionResult::Won],
            ['Real Madrid', 'Liverpool', 'Champions League', 'Real Madrid', '2.00', SelectionResult::Lost],
        ];
        foreach ($history as $index => [$home, $away, $competition, $pick, $odds, $result]) {
            $daysAgo = 45 + $index * 6;
            $bookmaker = $index % 3 === 0 ? $bet365 : $unibet;

            $this->placeBet($bookmaker, 1000 + 500 * ($index % 4), daysAgo: $daysAgo, selections: [
                $leg($home, $away, $competition, '1X2', $pick, $odds, $result, $daysAgo - 1),
            ]);
        }

        $this->seedMonthsOfBets($unibet, $leg);

        // A bet deleted two days ago, so Settings → Deleted bets has one to restore. It
        // is left out of every other page and total until it is restored.
        $deleted = $this->placeBet($unibet, 1500, daysAgo: 10, selections: [
            $leg('Liverpool', 'Real Madrid', 'Champions League', '1X2', 'Real Madrid', '3.40', SelectionResult::Lost, 9),
        ]);
        $deleted->forceFill(['deleted_at' => now()->subDays(2)])->save();

        // Typed in by hand while its Sportmarket order was open: importing the fixture lists
        // that order as a possible duplicate (6.10), so its date is the fixture's.
        $orderDaysAgo = (int) Carbon::parse('2026-10-21')->diffInDays(now()->startOfDay());
        $this->placeBet($sportmarket, 15000, daysAgo: $orderDaysAgo, selections: [[
            'sport_id' => $football->id,
            'event_name' => 'Internazionale v FC Shakhtar Donetsk',
            'event_starts_at' => Carbon::parse('2026-10-21 19:00'),
            'pick' => 'Over 2.0',
            'odds' => '1.40',
            'closing_odds' => null,
            'result' => null,
            'teams' => [],
        ]]);

        // Bankroll: Sportmarket has no transactions, only the open bet above.
        // Old Bookie withdrew more than it held (€50 + €50 profit − €150), so its balance
        // is negative; Bet365 and Danske Spil have balances in their own currency.
        $this->addTransaction($unibet, TransactionType::Deposit, 30000, daysAgo: 480, note: 'Bank transfer');
        $this->addTransaction($unibet, TransactionType::Withdrawal, 10000, daysAgo: 20);
        $this->addTransaction($bet365, TransactionType::Deposit, 20000, daysAgo: 140, note: 'Debit card');
        $this->addTransaction($danskeSpil, TransactionType::Deposit, 100000, daysAgo: 3);
        $this->addTransaction($oldBookie, TransactionType::Deposit, 5000, daysAgo: 60);
        $this->addTransaction($oldBookie, TransactionType::Withdrawal, 15000, daysAgo: 35, note: 'Closing the account');

        // Account types (4.10): the Skrill wallet funds Unibet and Bet365 (a transfer
        // between two currencies: €60 sent, £51 received), and €50 of Unibet's money is
        // set aside in a virtual account that isn't in the total, so the Bankroll page
        // marks it "Not in total" and the total is €50 lower than the accounts add up to.
        $skrill = $user->bookmakers()->create(['name' => 'Skrill', 'type' => AccountType::Wallet, 'currency' => Currency::Eur, 'exchange_rate' => '1']);
        $valueStrategy = $user->bookmakers()->create([
            'name' => 'Value strategy',
            'type' => AccountType::Virtual,
            'currency' => Currency::Eur,
            'exchange_rate' => '1',
            'counts_in_total' => AccountType::Virtual->countsInTotalByDefault(),
        ]);
        $this->addTransaction($skrill, TransactionType::Deposit, 25000, daysAgo: 70, note: 'From the bank');
        $this->addTransfer($skrill, $unibet, 10000, null, daysAgo: 60, note: 'Topping up');
        $this->addTransfer($skrill, $bet365, 6000, 5100, daysAgo: 45);
        $this->addTransfer($unibet, $valueStrategy, 5000, null, daysAgo: 15, note: 'Set aside for value bets');
    }

    /**
     * Settled singles over the 15 months before this one, for the Charts page (9.3): a poor
     * start that gets better, a month without bets, and a quiet month in which a long shot
     * won, so its ROI is far above the others.
     *
     * @param  Closure(string, string, string, string, string, string, ?SelectionResult, int): array<string, mixed>  $leg
     */
    private function seedMonthsOfBets(Bookmaker $bookmaker, Closure $leg): void
    {
        // Results per month, the oldest first: Won, Lost, Void, or a long shot (X) that won.
        $months = ['LWLLWLWLLWLL', 'LLWLWVLLWLWL', 'WLLWLWLLWLVW', 'WLWLLWWLLWLWLL', 'LX', '', 'WLWLWLWVLWLW', 'WLLWWLWLLWWL', 'LWWLWLWWLLW', 'WLWWLLWLWWL', 'WLLW', 'WWLWLWVWLWLW', 'WLWWL', 'WWLWLW', 'WLWWLWWL'];
        $events = [
            ['Liverpool', 'Arsenal', 'Premier League', '1.95'],
            ['Boston Celtics', 'Los Angeles Lakers', 'NBA', '1.90'],
            ['Real Madrid', 'FC Barcelona', 'La Liga', '2.10'],
            ['Carlos Alcaraz', 'Jannik Sinner', 'US Open', '2.05'],
            ['Chelsea', 'Liverpool', 'Premier League', '2.20'],
        ];
        $placed = 0;

        foreach ($months as $index => $results) {
            $month = now()->startOfMonth()->subMonths(count($months) - $index);

            foreach (str_split($results) as $number => $result) {
                [$home, $away, $competition, $odds] = $events[$placed % count($events)];
                $daysAgo = (int) $month->copy()->addDays(1 + 2 * $number % 27)->diffInDays(now()->startOfDay());

                $this->placeBet($bookmaker, 1000 + 250 * ($placed % 3), daysAgo: $daysAgo, selections: [
                    $leg($home, $away, $competition, '1X2', $home, $result === 'X' ? '6.50' : $odds, match ($result) {
                        'L' => SelectionResult::Lost,
                        'V' => SelectionResult::Void,
                        default => SelectionResult::Won,
                    }, $daysAgo),
                ]);
                $placed++;
            }
        }
    }

    /**
     * @param  int  $amountOut  minor units of the first account's currency
     * @param  int|null  $amountIn  minor units of the second account's currency; null when it is the same
     */
    private function addTransfer(Bookmaker $from, Bookmaker $to, int $amountOut, ?int $amountIn, int $daysAgo, ?string $note = null): void
    {
        app(RecordTransfer::class)->create($from->user, $from->id, $to->id, $amountOut, $amountIn, now()->subDays($daysAgo)->toDateString(), $note);
    }

    /**
     * @param  int  $amount  minor units of the bookmaker's currency
     */
    private function addTransaction(Bookmaker $bookmaker, TransactionType $type, int $amount, int $daysAgo, ?string $note = null): void
    {
        $transaction = new BankrollTransaction([
            'bookmaker_id' => $bookmaker->id,
            'type' => $type,
            'amount' => $amount,
            'currency' => $bookmaker->currency,
            'occurred_on' => now()->subDays($daysAgo)->toDateString(),
            'note' => $note,
        ]);
        $transaction->user()->associate($bookmaker->user_id);
        $transaction->save();
    }

    /**
     * A second account whose data must never show up for the demo user.
     */
    private function seedOtherUser(User $user): void
    {
        $bookmaker = $user->bookmakers()->create(['name' => 'Other Users Bookie', 'currency' => Currency::Eur, 'exchange_rate' => '1']);

        $sport = $user->sports()->create(['name' => 'Other Users Sport']);
        $competition = $user->competitions()->create(['sport_id' => $sport->id, 'name' => 'Other Users Competition']);
        $team = $user->teams()->create(['sport_id' => $sport->id, 'name' => 'Other Users Team']);
        $market = $user->markets()->create(['name' => 'Other Users Market']);
        $tipster = $user->tipsters()->create(['name' => 'Other Users Tipster']);
        $tag = $user->tags()->create(['name' => 'Other Users Tag']);

        $this->placeBet($bookmaker, 5000, daysAgo: 2, tipster: $tipster, tags: [$tag], selections: [[
            'sport_id' => $sport->id,
            'competition_id' => $competition->id,
            'market_id' => $market->id,
            'event_name' => 'Other Users Event',
            'event_starts_at' => now()->subDay(),
            'pick' => 'Other Users Pick',
            'odds' => '2.50',
            'result' => SelectionResult::Won,
            'teams' => [$team],
        ]]);

        $this->addTransaction($bookmaker, TransactionType::Deposit, 10000, daysAgo: 10, note: 'Other Users Deposit');
        $this->addTransaction($bookmaker, TransactionType::Withdrawal, 2000, daysAgo: 1);

        $wallet = $user->bookmakers()->create(['name' => 'Other Users Wallet', 'type' => AccountType::Wallet, 'currency' => Currency::Eur, 'exchange_rate' => '1']);
        $this->addTransfer($bookmaker, $wallet, 3000, null, daysAgo: 1, note: 'Other Users Transfer');
    }

    /**
     * Record a bet with its selections in the bookmaker's currency and rate, and settle
     * it when its results say so.
     *
     * @param  int  $stake  minor units
     * @param  list<Tag>  $tags
     * @param  list<array<string, mixed>>  $selections  selection attributes plus `teams` (list<Team>)
     * @param  string|null  $probability  percentage; the bet value is calculated from it
     * @param  string|null  $betValue  percentage, for a bet without a probability
     * @param  Carbon|null  $settledAt  when the result was recorded; by default 2 hours after the last start
     */
    private function placeBet(Bookmaker $bookmaker, int $stake, int $daysAgo, array $selections, bool $isFreeBet = false, ?Tipster $tipster = null, array $tags = [], ?string $notes = null, ?string $probability = null, ?string $betValue = null, ?Carbon $settledAt = null): Bet
    {
        $totalOdds = Odds::total(array_column($selections, 'odds'));

        $bet = new Bet([
            'bookmaker_id' => $bookmaker->id,
            'tipster_id' => $tipster?->id,
            'type' => BetType::forSelectionCount(count($selections)),
            'placed_at' => now()->subDays($daysAgo)->setTime(12, 0),
            'stake' => $stake,
            'currency' => $bookmaker->currency,
            'exchange_rate' => $bookmaker->exchange_rate,
            'is_free_bet' => $isFreeBet,
            'total_odds' => $totalOdds,
            'probability' => $probability,
            'bet_value' => BetValue::forBet($totalOdds, $probability, $betValue),
            'notes' => $notes,
        ]);
        $bet->user()->associate($bookmaker->user_id);
        $bet->event_at = $bet->placed_at; // until the selections give it its event date
        $bet->save();
        $bet->tags()->attach($tags);

        $legs = [];
        foreach ($selections as $position => $attributes) {
            $teams = $attributes['teams'];
            unset($attributes['teams']);

            $selection = $bet->selections()->create(['position' => $position + 1, ...$attributes]);
            $selection->teams()->attach($teams);
            $legs[] = new Leg($selection->odds, $selection->result);
        }

        $bet->syncEventAt()->save();
        $settlement = (new SettlementCalculator)->settle($stake, $isFreeBet, $legs);

        if ($settlement !== null) {
            $bet->forceFill([
                'status' => BetStatus::Settled,
                'settled_at' => $settledAt ?? $bet->selections->max('event_starts_at')?->copy()->addHours(2),
                'payout' => $settlement->payout,
                'profit' => $settlement->profit,
            ])->save();
        }

        return $bet;
    }
}
