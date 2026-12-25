<?php

namespace App\Domain\Import\BetLedger;

use App\Domain\Bets\ImportBatch;
use App\Domain\Bets\RecordBet;
use App\Domain\Bets\SettleBet;
use App\Models\User;
use Carbon\CarbonImmutable;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

/**
 * Save the bets of an import read with BetLedgerImport, through the same services as the
 * bet form and settling, in one transaction: either every bet is saved or none is.
 */
final class RecordBets
{
    public function __construct(
        private RecordBet $recordBet,
        private SettleBet $settleBet,
    ) {}

    /**
     * Create every bet to import; skipped bets and errors are left out. Every bet created
     * gets the same new import batch id, so the import can be found (and undone) as a whole.
     *
     * @param  list<ImportedEntry>  $entries  read for this user
     * @return ImportBatch the batch, with the number of bets created
     */
    public function handle(User $user, array $entries): ImportBatch
    {
        $batchId = (string) Str::ulid();

        $created = DB::transaction(function () use ($user, $entries, $batchId): int {
            $created = 0;

            foreach ($entries as $entry) {
                if ($entry->bet === null) {
                    continue;
                }

                $this->record($user, $entry->bet, $batchId);
                $created++;
            }

            return $created;
        });

        return new ImportBatch($batchId, CarbonImmutable::now(), $created);
    }

    /**
     * Record the bet with its results, then give it the file's settlement date and manual
     * payout. A bet with an `external_ref` (one imported from Sportmarket) is decided on
     * its game date when no selection has a start time, as when it was first imported: the
     * file's `imported_event_at`, or in an older file without it the settlement date.
     * The event date is worked out last, since a cash out counts on the file's settlement date.
     */
    private function record(User $user, ImportedBet $imported, string $batchId): void
    {
        $bet = $this->recordBet->handle($user, $imported->data);

        // Directly rather than through SettleBet::cashOut() and partialCashOut(): the bet's
        // results may have settled it since it was cashed out.
        foreach ($imported->partialCashOuts as $part) {
            $bet->partialCashOuts()->create([
                'amount' => $part->amount,
                'stake' => $part->stake,
                'cashed_out_at' => Carbon::instance($part->cashedOutAt),
            ]);
        }

        if ($imported->cashOutAmount !== null || $imported->partialCashOuts !== []) {
            $bet->cash_out_amount = $imported->cashOutAmount;
            $this->settleBet->recalculate($bet);
        }

        $bet->external_ref = $imported->externalRef;
        $bet->import_batch = $batchId;

        if ($imported->settledAt !== null) {
            $bet->settled_at = Carbon::instance($imported->settledAt);
        }

        if ($imported->externalRef !== null) {
            $gameDate = $imported->importedEventAt ?? $imported->settledAt;
            $bet->imported_event_at = $gameDate === null ? null : Carbon::instance($gameDate);
        }

        $bet->syncEventAt()->save();

        if ($imported->manualPayout !== null) {
            $this->settleBet->overridePayout($bet, $imported->manualPayout);
        }
    }
}
