<?php

namespace App\Domain\Import\BetLedger;

use App\Domain\Bets\BetData;
use App\Domain\Bets\SelectionData;
use App\Domain\BetValue;
use App\Domain\Currency;
use App\Domain\ExchangeRate;
use App\Domain\Export\BetsCsv;
use App\Domain\ListName;
use App\Domain\Money;
use App\Domain\Odds;
use App\Domain\Settlement\CashedOut;
use App\Domain\Settlement\Leg;
use App\Domain\Settlement\SelectionResult;
use App\Domain\Settlement\SettlementCalculator;
use App\Livewire\Bets\BetForm;
use App\Models\Bookmaker;
use Carbon\CarbonImmutable;
use Carbon\Exceptions\InvalidFormatException;

/**
 * Reads BetLedger's own CSV export ("Import in BetLedger's own format" in docs/spec.md)
 * and works out what happens to each bet in it: created at the user's bookmaker of the
 * same name, skipped because it was imported before, or an error with its reason.
 * Nothing is saved here (that's RecordBets).
 *
 * Only what the user entered is read: what BetLedger works out from it (type, total
 * odds, status, profit, a calculated payout, and the bet value when there is a
 * probability) is worked out again.
 */
final class BetLedgerImport
{
    /** The longest name, event, pick or reference the database holds. */
    private const MAX_LENGTH = 255;

    private const MAX_NOTES_LENGTH = 5000;

    public function __construct(private SettlementCalculator $calculator) {}

    /**
     * @param  iterable<Bookmaker>  $bookmakers  the user's bookmakers, which bets are matched to by name
     * @param  Currency  $baseCurrency  the user's base currency
     * @param  list<string>  $importedRefs  the user's `external_ref`s, deleted bets included
     * @return list<ImportedEntry> one per bet, in the order of the file
     *
     * @throws InvalidBetsFile when the file isn't a BetLedger export
     */
    public function read(string $contents, iterable $bookmakers, Currency $baseCurrency, array $importedRefs): array
    {
        $groups = [];

        foreach (BetsFile::parse($contents) as $row) {
            $groups[$row->value('bet_id')][] = $row;
        }

        $imported = array_flip($importedRefs);
        $seenRefs = [];
        $entries = [];

        foreach ($groups as $betId => $rows) {
            $betId = (string) $betId;
            $line = $rows[0]->line;
            $externalRef = $rows[0]->optional('external_ref');

            if ($externalRef !== null && isset($imported[$externalRef])) {
                $entries[] = ImportedEntry::skipped($betId, $line, "Imported before ({$externalRef}).");

                continue;
            }

            if ($externalRef !== null && isset($seenRefs[$externalRef])) {
                $entries[] = ImportedEntry::error($betId, $line, "Line {$line}: bet {$seenRefs[$externalRef]} has the same external_ref ({$externalRef}).");

                continue;
            }

            try {
                $entries[] = ImportedEntry::bet($betId, $line, $this->bet($rows, $bookmakers, $baseCurrency));
            } catch (InvalidBet $exception) {
                $entries[] = ImportedEntry::error($betId, $line, $exception->getMessage());
            }

            if ($externalRef !== null) {
                $seenRefs[$externalRef] = $betId;
            }
        }

        return $entries;
    }

    /**
     * @param  non-empty-list<FileRow>  $rows  the rows of one bet
     * @param  iterable<Bookmaker>  $bookmakers
     *
     * @throws InvalidBet
     */
    private function bet(array $rows, iterable $bookmakers, Currency $baseCurrency): ImportedBet
    {
        $first = $rows[0];
        $this->assertSameBetColumns($rows);
        $rows = $this->inPositionOrder($rows);

        $bookmaker = $this->bookmaker($first, $bookmakers);
        $currency = $this->currency($first, 'currency');

        if ($bookmaker->currency !== $currency) {
            throw $this->invalid($first, "the bet is in {$currency->value}, but {$bookmaker->name} is a {$bookmaker->currency->value} bookmaker.");
        }

        $stake = $first->value('stake');

        if (! Money::isValidStake($stake)) {
            throw $this->invalid($first, 'stake must be an amount above 0, like 25.50.');
        }

        $stake = Money::toMinorUnits($stake);
        $isFreeBet = $this->boolean($first, 'is_free_bet');
        $placedAt = $this->dateTime($first, 'placed_at');
        $selections = array_map(fn (FileRow $row): SelectionData => $this->selection($row), $rows);
        $totalOdds = Odds::total(array_map(fn (SelectionData $selection): string => $selection->odds, $selections));

        if (! Odds::isValidTotal($totalOdds)) {
            throw $this->invalid($first, 'the total odds can’t be above 9,999,999.999.');
        }

        $probability = $first->optional('probability');

        if ($probability !== null && ! BetValue::isValidProbability($probability)) {
            throw $this->invalid($first, 'probability must be a percentage above 0 and at most 100, like 55.5.');
        }

        // Calculated from the probability when there is one, as in the API.
        $betValue = $probability === null ? $first->optional('bet_value') : null;

        if ($betValue !== null && ! BetValue::isValid($betValue)) {
            throw $this->invalid($first, 'bet_value must be a percentage above 0, like 104.5.');
        }

        $cashOutAmount = $this->cashOutAmount($first);
        $partialCashOuts = $this->partialCashOuts($first, $stake);
        $settlement = $this->calculator->settle($stake, $isFreeBet, array_map(
            fn (SelectionData $selection): Leg => new Leg($selection->odds, $selection->result),
            $selections,
        ), $cashOutAmount, new CashedOut(array_sum(array_column($partialCashOuts, 'stake')), array_sum(array_column($partialCashOuts, 'amount'))));
        $manualPayout = $this->manualPayout($first, $settlement !== null, $cashOutAmount !== null);
        $externalRef = $this->limited($first, 'external_ref', self::MAX_LENGTH);

        $data = new BetData(
            bookmakerId: $bookmaker->id,
            placedAt: $placedAt,
            stake: $stake,
            exchangeRate: $this->exchangeRate($first, $bookmaker, $currency, $baseCurrency),
            isFreeBet: $isFreeBet,
            tipster: $this->listName($first, 'tipster'),
            tags: $this->names($first, 'tags'),
            notes: $this->limited($first, 'notes', self::MAX_NOTES_LENGTH),
            selections: $selections,
            probability: $probability,
            betValue: $betValue,
        );

        return new ImportedBet(
            data: $data,
            currency: $currency,
            externalRef: $externalRef,
            settledAt: $settlement === null ? null : $this->dateTime($first, 'settled_at'),
            importedEventAt: $first->optional('imported_event_at') === null ? null : $this->dateTime($first, 'imported_event_at'),
            manualPayout: $manualPayout,
            cashOutAmount: $cashOutAmount,
            partialCashOuts: $partialCashOuts,
            profit: match (true) {
                $settlement === null => null,
                $manualPayout !== null => $this->calculator->profit($stake, $manualPayout, $isFreeBet),
                default => $settlement->profit,
            },
        );
    }

    /**
     * The bet's columns are repeated on every row of the bet, so they must be the same.
     *
     * @param  non-empty-list<FileRow>  $rows
     *
     * @throws InvalidBet
     */
    private function assertSameBetColumns(array $rows): void
    {
        $first = $rows[0];
        $betColumns = array_diff(BetsCsv::COLUMNS, BetsCsv::SELECTION_COLUMNS);

        foreach (array_slice($rows, 1) as $row) {
            foreach ($betColumns as $column) {
                if ($row->value($column) !== $first->value($column)) {
                    throw $this->invalid($row, "{$column} differs from line {$first->line}, but both rows have bet_id {$first->value('bet_id')}.");
                }
            }
        }
    }

    /**
     * The bet's rows by `selection_position`, which must number them 1, 2, … without gaps.
     *
     * @param  non-empty-list<FileRow>  $rows
     * @return non-empty-list<FileRow>
     *
     * @throws InvalidBet
     */
    private function inPositionOrder(array $rows): array
    {
        if (count($rows) > BetForm::MAX_SELECTIONS) {
            throw $this->invalid($rows[0], 'a bet can have at most '.BetForm::MAX_SELECTIONS.' selections.');
        }

        $first = $rows[0];
        usort($rows, fn (FileRow $left, FileRow $right): int => (int) $left->value('selection_position') <=> (int) $right->value('selection_position'));

        foreach ($rows as $index => $row) {
            if ($row->value('selection_position') !== (string) ($index + 1)) {
                throw $this->invalid($first, 'the selections of bet '.$first->value('bet_id').' must have selection_position 1 to '.count($rows).'.');
            }
        }

        return $rows;
    }

    /**
     * The user's bookmaker with the row's bookmaker name, the same spelling first, else
     * ignoring case. A wallet or virtual account with that name is refused: only
     * bookmakers hold bets.
     *
     * @param  iterable<Bookmaker>  $bookmakers  the user's accounts of every type
     *
     * @throws InvalidBet
     */
    private function bookmaker(FileRow $row, iterable $bookmakers): Bookmaker
    {
        $name = $row->value('bookmaker');
        $match = null;

        foreach ($bookmakers as $bookmaker) {
            if ($bookmaker->name === $name) {
                $match = $bookmaker;

                break;
            }

            if ($match === null && mb_strtolower($bookmaker->name) === mb_strtolower($name)) {
                $match = $bookmaker;
            }
        }

        if ($match === null) {
            throw $this->invalid($row, $name === ''
                ? 'bookmaker is empty.'
                : "you have no bookmaker named {$name}. Add it on the Accounts page, then preview the file again.");
        }

        if (! $match->type->holdsBets()) {
            throw $this->invalid($row, "{$match->name} is a ".mb_strtolower($match->type->label()).', not a bookmaker, so it can’t hold bets.');
        }

        return $match;
    }

    /**
     * The rate the bet keeps: the file's when it converts to the user's base currency,
     * else the bookmaker's current rate, as in the bet form. RecordBet makes it 1 when the
     * bet is in the base currency.
     *
     * @throws InvalidBet
     */
    private function exchangeRate(FileRow $row, Bookmaker $bookmaker, Currency $currency, Currency $baseCurrency): string
    {
        if ($currency === $baseCurrency || $this->currency($row, 'base_currency') !== $baseCurrency) {
            return $bookmaker->formattedExchangeRate();
        }

        $rate = $row->value('exchange_rate');

        if (! ExchangeRate::isValid($rate)) {
            throw $this->invalid($row, 'exchange_rate must be a number above 0, like 7.46 (up to 8 decimals).');
        }

        return $rate;
    }

    /**
     * What the bookmaker paid when the bet was cashed out, or null when it wasn't.
     *
     * @throws InvalidBet
     */
    private function cashOutAmount(FileRow $row): ?int
    {
        $amount = $row->optional('cash_out_amount');

        if ($amount === null) {
            return null;
        }

        if (! Money::isValidPayout($amount)) {
            throw $this->invalid($row, 'cash_out_amount must be an amount of 0 or more, like 42.50.');
        }

        return Money::toMinorUnits($amount);
    }

    /**
     * The payout the file says was entered by hand, or null when it was calculated.
     *
     * @throws InvalidBet
     */
    private function manualPayout(FileRow $row, bool $isSettled, bool $isCashedOut): ?int
    {
        if (! $this->boolean($row, 'payout_is_manual')) {
            return null;
        }

        if ($isCashedOut) {
            throw $this->invalid($row, 'payout_is_manual is yes, but the bet was cashed out (its payout is cash_out_amount).');
        }

        if (! $isSettled) {
            throw $this->invalid($row, 'payout_is_manual is yes, but the bet has no result.');
        }

        $payout = $row->value('payout');

        if (! Money::isValidPayout($payout)) {
            throw $this->invalid($row, 'payout must be an amount of 0 or more, like 47.50.');
        }

        return Money::toMinorUnits($payout);
    }

    /**
     * @throws InvalidBet
     */
    private function selection(FileRow $row): SelectionData
    {
        $sport = $this->listName($row, 'sport') ?? throw $this->invalid($row, 'sport is empty.');
        $odds = $row->value('odds');
        $closingOdds = $row->optional('closing_odds');
        $result = $row->optional('result');
        $eventStartsAt = $row->optional('event_starts_at');

        if (! Odds::isValidSelectionOdds($odds)) {
            throw $this->invalid($row, 'odds must be above 1, like 1.95 (up to 3 decimals).');
        }

        if ($closingOdds !== null && ! Odds::isValidSelectionOdds($closingOdds)) {
            throw $this->invalid($row, 'closing_odds must be above 1, like 1.95 (up to 3 decimals).');
        }

        return new SelectionData(
            sport: $sport,
            competition: $this->listName($row, 'competition'),
            market: $this->listName($row, 'market'),
            teams: $this->names($row, 'teams'),
            eventName: $this->text($row, 'event_name'),
            eventStartsAt: $eventStartsAt === null ? null : $this->dateTime($row, 'event_starts_at'),
            pick: $this->text($row, 'pick'),
            odds: $odds,
            closingOdds: $closingOdds,
            result: $result === null ? null : (SelectionResult::tryFrom($result)
                ?? throw $this->invalid($row, 'result must be empty, won, lost, void, half_won or half_lost.')),
        );
    }

    /**
     * A required text of at most 255 characters (event name, pick).
     *
     * @throws InvalidBet
     */
    private function text(FileRow $row, string $column): string
    {
        return $this->limited($row, $column, self::MAX_LENGTH) ?? throw $this->invalid($row, "{$column} is empty.");
    }

    /**
     * An optional text of at most `$maxLength` characters, or null when empty.
     *
     * @throws InvalidBet
     */
    private function limited(FileRow $row, string $column, int $maxLength): ?string
    {
        $value = $row->optional($column);

        if ($value !== null && mb_strlen($value) > $maxLength) {
            throw $this->invalid($row, "{$column} can be at most {$maxLength} characters.");
        }

        return $value;
    }

    /**
     * A list entry's name (sport, competition, market, tipster), or null when empty.
     *
     * @throws InvalidBet
     */
    private function listName(FileRow $row, string $column): ?string
    {
        $name = $row->optional($column);

        if ($name !== null) {
            $this->assertValidName($row, $column, $name);
        }

        return $name;
    }

    /**
     * The names of a list column (tags, teams), split on " | ".
     *
     * @return list<string>
     *
     * @throws InvalidBet
     */
    private function names(FileRow $row, string $column): array
    {
        $value = $row->value($column);

        if ($value === '') {
            return [];
        }

        $names = array_map(trim(...), explode(BetsCsv::LIST_SEPARATOR, $value));

        foreach ($names as $name) {
            if ($name === '') {
                throw $this->invalid($row, "{$column} has an empty name.");
            }

            $this->assertValidName($row, $column, $name);
        }

        return $names;
    }

    /**
     * @throws InvalidBet
     */
    private function assertValidName(FileRow $row, string $column, string $name): void
    {
        if (! ListName::isValid($name)) {
            throw $this->invalid($row, "{$column}: names can’t contain “|”; separate names with “ | ”.");
        }

        if (mb_strlen($name) > self::MAX_LENGTH) {
            throw $this->invalid($row, "{$column}: a name can be at most ".self::MAX_LENGTH.' characters.');
        }
    }

    /**
     * @throws InvalidBet
     */
    private function currency(FileRow $row, string $column): Currency
    {
        return Currency::tryFrom($row->value($column))
            ?? throw $this->invalid($row, "{$column} must be a currency BetLedger supports, like EUR.");
    }

    /**
     * @throws InvalidBet
     */
    private function boolean(FileRow $row, string $column): bool
    {
        return match ($row->value($column)) {
            BetsCsv::YES => true,
            BetsCsv::NO => false,
            default => throw $this->invalid($row, "{$column} must be yes or no."),
        };
    }

    /**
     * An instant written as the export writes it, in UTC to the second.
     *
     * @throws InvalidBet
     */
    private function dateTime(FileRow $row, string $column): CarbonImmutable
    {
        return $this->instant($row->value($column))
            ?? throw $this->invalid($row, "{$column} must be a date and time in UTC, like 2026-11-23T14:05:00Z.");
    }

    /**
     * An instant in the export's format, or null when the text isn't one.
     */
    private function instant(string $value): ?CarbonImmutable
    {
        try {
            $parsed = CarbonImmutable::createFromFormat('!'.BetsCsv::DATE_TIME_FORMAT, $value, 'UTC');
        } catch (InvalidFormatException) {
            return null;
        }

        // Formatting it again refuses dates that roll over, like 2026-02-30.
        return $parsed instanceof CarbonImmutable && $parsed->format(BetsCsv::DATE_TIME_FORMAT) === $value ? $parsed : null;
    }

    /**
     * The bet's partial cash outs, as BetsCsv::partialCashOut() writes them, in the order
     * of the file. They must leave part of the stake on.
     *
     * @param  int  $stake  minor units
     * @return list<ImportedPartialCashOut>
     *
     * @throws InvalidBet
     */
    private function partialCashOuts(FileRow $row, int $stake): array
    {
        $value = $row->optional('partial_cash_outs');

        if ($value === null) {
            return [];
        }

        $parts = [];

        foreach (explode(BetsCsv::LIST_SEPARATOR, $value) as $text) {
            $cashedOutAt = preg_match('/^(\S+) for (\S+) at (\S+)$/', $text, $match) === 1 ? $this->instant($match[3]) : null;

            if ($cashedOutAt === null || ! Money::isValidPayout($match[1]) || ! Money::isValidStake($match[2])) {
                throw $this->invalid($row, 'partial_cash_outs must list each partial cash out like "40.00 for 50.00 at 2026-11-23T14:05:00Z" (amount paid, stake cashed out, when), separated by " | ".');
            }

            $parts[] = new ImportedPartialCashOut(Money::toMinorUnits($match[1]), Money::toMinorUnits($match[2]), $cashedOutAt);
        }

        if (array_sum(array_column($parts, 'stake')) >= $stake) {
            throw $this->invalid($row, 'partial_cash_outs cash out the whole stake; part of it must stay on (a cash out of the rest is cash_out_amount).');
        }

        return $parts;
    }

    private function invalid(FileRow $row, string $problem): InvalidBet
    {
        return new InvalidBet("Line {$row->line}: {$problem}");
    }
}
