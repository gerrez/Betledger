<?php

namespace App\Domain\Setup;

use App\Models\User;

/**
 * How far a new account is through the Home setup card (8.8): base currency and time zone
 * confirmed, a bookmaker added, a bet recorded. Setup is complete once there is a
 * bookmaker and a bet, whether or not the first step was ever confirmed.
 */
final readonly class SetupProgress
{
    public function __construct(
        public bool $preferencesConfirmed,
        public bool $hasBookmaker,
        public bool $hasBet,
    ) {}

    public static function of(User $user): self
    {
        return new self(
            preferencesConfirmed: $user->preferences_confirmed_at !== null,
            hasBookmaker: $user->bookmakers()->holdingBets()->exists(),
            hasBet: $user->bets()->exists(),
        );
    }

    public function isComplete(): bool
    {
        return $this->hasBookmaker && $this->hasBet;
    }

    public function isDone(SetupStep $step): bool
    {
        return match ($step) {
            // Once setup is complete the first step no longer asks for anything.
            SetupStep::Preferences => $this->preferencesConfirmed || $this->isComplete(),
            SetupStep::Bookmaker => $this->hasBookmaker,
            SetupStep::FirstBet => $this->hasBet,
        };
    }

    /**
     * The first step that isn't done, which every empty state's button leads to; null once
     * setup is complete.
     */
    public function nextStep(): ?SetupStep
    {
        foreach (SetupStep::cases() as $step) {
            if (! $this->isDone($step)) {
                return $step;
            }
        }

        return null;
    }
}
