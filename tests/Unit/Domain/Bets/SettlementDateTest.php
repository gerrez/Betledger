<?php

namespace Tests\Unit\Domain\Bets;

use App\Domain\Bets\SettlementDate;
use Carbon\CarbonImmutable;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

class SettlementDateTest extends TestCase
{
    private const BEFORE_PLACED = 'The bet can’t be settled before it was placed.';

    private const IN_THE_FUTURE = 'The settled time can’t be in the future.';

    /**
     * @return array<string, array{string, string|null}>
     */
    public static function instants(): array
    {
        return [
            'a minute before the placed minute' => ['2026-10-05 11:59:59', self::BEFORE_PLACED],
            'the start of the minute it was placed in' => ['2026-10-05 12:00:00', null],
            'the moment it was placed' => ['2026-10-05 12:00:30', null],
            'in between' => ['2026-10-06 09:00:00', null],
            'now' => ['2026-10-07 15:00:00', null],
            'a second from now' => ['2026-10-07 15:00:01', self::IN_THE_FUTURE],
        ];
    }

    #[DataProvider('instants')]
    public function test_it_is_not_before_the_bet_was_placed_or_in_the_future(string $settledAt, ?string $problem): void
    {
        $this->assertSame($problem, SettlementDate::problem(
            new CarbonImmutable($settledAt),
            new CarbonImmutable('2026-10-05 12:00:30'),
            new CarbonImmutable('2026-10-07 15:00:00'),
        ));
    }

    public function test_the_future_check_can_be_left_out(): void
    {
        $placedAt = new CarbonImmutable('2026-10-05 12:00:00');

        $this->assertNull(SettlementDate::problem(new CarbonImmutable('2030-01-01 00:00:00'), $placedAt, null));
        $this->assertSame(self::BEFORE_PLACED, SettlementDate::problem(new CarbonImmutable('2026-10-04 00:00:00'), $placedAt, null));
    }
}
