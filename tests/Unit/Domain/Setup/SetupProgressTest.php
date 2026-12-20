<?php

namespace Tests\Unit\Domain\Setup;

use App\Domain\Setup\SetupProgress;
use App\Domain\Setup\SetupStep;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

class SetupProgressTest extends TestCase
{
    /**
     * @return array<string, array{SetupProgress, ?SetupStep, bool}>
     */
    public static function progress(): array
    {
        return [
            'a new account' => [new SetupProgress(false, false, false), SetupStep::Preferences, false],
            'preferences confirmed' => [new SetupProgress(true, false, false), SetupStep::Bookmaker, false],
            'a bookmaker added' => [new SetupProgress(true, true, false), SetupStep::FirstBet, false],
            'a bookmaker without confirming' => [new SetupProgress(false, true, false), SetupStep::Preferences, false],
            'everything done' => [new SetupProgress(true, true, true), null, true],
            'a bookmaker and a bet without confirming' => [new SetupProgress(false, true, true), null, true],
        ];
    }

    #[DataProvider('progress')]
    public function test_the_next_step_is_the_first_that_isnt_done(SetupProgress $progress, ?SetupStep $nextStep, bool $isComplete): void
    {
        $this->assertSame($nextStep, $progress->nextStep());
        $this->assertSame($isComplete, $progress->isComplete());
    }

    public function test_each_step_is_done_by_its_own_flag(): void
    {
        $progress = new SetupProgress(preferencesConfirmed: true, hasBookmaker: false, hasBet: true);

        $this->assertTrue($progress->isDone(SetupStep::Preferences));
        $this->assertFalse($progress->isDone(SetupStep::Bookmaker));
        $this->assertTrue($progress->isDone(SetupStep::FirstBet));
        $this->assertTrue((new SetupProgress(false, true, true))->isDone(SetupStep::Preferences), 'complete without confirming');
    }
}
