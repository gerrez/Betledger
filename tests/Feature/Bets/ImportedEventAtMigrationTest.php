<?php

namespace Tests\Feature\Bets;

use App\Models\Bet;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Schema;
use Tests\TestCase;

/**
 * The migration that adds `bets.imported_event_at` moves existing cashed-out bets to the
 * cash out when that was before their event, and rolling back moves them to the event.
 */
class ImportedEventAtMigrationTest extends TestCase
{
    use RefreshDatabase;

    private const EVENT = '2026-12-12 15:00:00';

    public function test_existing_cashed_out_bets_move_to_the_cash_out_and_back(): void
    {
        $before = $this->bet(cashedOutAt: '2026-12-09 15:00:00');
        $during = $this->bet(cashedOutAt: '2026-12-12 15:40:00');
        $beforePlaced = $this->bet(cashedOutAt: '2026-12-07 09:00:00');
        $deleted = $this->bet(cashedOutAt: '2026-12-09 15:00:00');
        $deleted->delete();
        $settled = Bet::factory()->single()->settled()->create(['placed_at' => '2026-12-08 12:00:00']);
        $settled->selections()->update(['event_starts_at' => self::EVENT]);
        $settled->forceFill(['settled_at' => '2026-12-09 15:00:00'])->syncEventAt()->save();
        $imported = $this->bet(cashedOutAt: '2026-12-09 15:00:00', gameDate: '2026-12-09 23:59:00');
        $bets = [$before, $during, $beforePlaced, $deleted, $settled, $imported];
        $migration = require database_path('migrations/2026_12_25_120000_add_imported_event_at_to_bets_table.php');

        $migration->down();
        $this->assertFalse(Schema::hasColumn('bets', 'imported_event_at'));
        $this->assertSame([self::EVENT, self::EVENT, self::EVENT, self::EVENT, self::EVENT, '2026-12-09 23:59:00'], $this->eventDates($bets));

        $migration->up();
        $this->assertSame(['2026-12-09 15:00:00', self::EVENT, '2026-12-08 12:00:00', '2026-12-09 15:00:00', self::EVENT, '2026-12-09 15:00:00'], $this->eventDates($bets));
        $this->assertSame('2026-12-09 23:59:00', $imported->refresh()->imported_event_at?->toDateTimeString());
        $this->assertNull($before->refresh()->imported_event_at);
    }

    /**
     * A bet placed on 8 December and cashed out at the given time: on a match on 12
     * December, or imported with a game date and no start time.
     */
    private function bet(string $cashedOutAt, ?string $gameDate = null): Bet
    {
        $bet = Bet::factory()->single()->cashedOut(1000)->create([
            'placed_at' => '2026-12-08 12:00:00',
            'external_ref' => $gameDate === null ? null : 'sportmarket:123',
            'imported_event_at' => $gameDate,
        ]);
        $bet->selections()->update(['event_starts_at' => $gameDate === null ? self::EVENT : null]);
        $bet->forceFill(['settled_at' => $cashedOutAt])->syncEventAt()->save();

        return $bet;
    }

    /**
     * @param  list<Bet>  $bets
     * @return list<string>
     */
    private function eventDates(array $bets): array
    {
        return array_map(fn (Bet $bet): string => Bet::withTrashed()->findOrFail($bet->id)->event_at->toDateTimeString(), $bets);
    }
}
