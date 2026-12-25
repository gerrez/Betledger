<?php

namespace App\Domain\Import\BetLedger;

use App\Domain\Bets\BetData;
use App\Domain\Currency;
use Carbon\CarbonImmutable;

/**
 * A bet of the file as it will be created: `data` is what the bet form would enter (with
 * the selections' results), at the user's bookmaker of the same name. `settledAt` is the
 * settlement date from the file (null while open), `importedEventAt` the game date of a bet
 * with an `external_ref` (null when the file has none), `manualPayout` the payout from the
 * file when it was entered by hand, `cashOutAmount` what the bookmaker paid when the bet
 * was cashed out, `partialCashOuts` the parts cashed out before (oldest first), and
 * `profit` what the bet makes (null while open). Amounts are minor units of `currency`.
 */
final readonly class ImportedBet
{
    /**
     * @param  list<ImportedPartialCashOut>  $partialCashOuts
     */
    public function __construct(
        public BetData $data,
        public Currency $currency,
        public ?string $externalRef,
        public ?CarbonImmutable $settledAt,
        public ?CarbonImmutable $importedEventAt,
        public ?int $manualPayout,
        public ?int $cashOutAmount,
        public array $partialCashOuts,
        public ?int $profit,
    ) {}
}
