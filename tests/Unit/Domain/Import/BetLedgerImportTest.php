<?php

namespace Tests\Unit\Domain\Import;

use App\Domain\AccountType;
use App\Domain\Currency;
use App\Domain\Export\BetsCsv;
use App\Domain\Import\BetLedger\BetLedgerImport;
use App\Domain\Import\BetLedger\BetOutcome;
use App\Domain\Import\BetLedger\ImportedBet;
use App\Domain\Import\BetLedger\ImportedEntry;
use App\Domain\Import\BetLedger\ImportedPartialCashOut;
use App\Domain\Import\BetLedger\InvalidBetsFile;
use App\Domain\Settlement\SelectionResult;
use App\Domain\Settlement\SettlementCalculator;
use App\Models\Bookmaker;
use Carbon\CarbonImmutable;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

class BetLedgerImportTest extends TestCase
{
    /**
     * A settled single, as the export writes it; tests override the columns they need.
     */
    private const ROW = [
        'bet_id' => '7',
        'external_ref' => '',
        'type' => 'single',
        'placed_at' => '2026-11-20T18:30:00Z',
        'bookmaker' => 'Bet365',
        'currency' => 'EUR',
        'base_currency' => 'EUR',
        'exchange_rate' => '1',
        'stake' => '100.00',
        'is_free_bet' => 'no',
        'total_odds' => '1.85',
        'probability' => '',
        'bet_value' => '',
        'status' => 'settled',
        'settled_at' => '2026-11-20T21:30:00Z',
        'payout' => '185.00',
        'payout_is_manual' => 'no',
        'profit' => '85.00',
        'tipster' => 'Model',
        'tags' => 'Live | Value',
        'notes' => 'Kampen i Århus',
        'selection_position' => '1',
        'sport' => 'Fodbold',
        'competition' => 'Superliga',
        'market' => '1X2',
        'teams' => 'AGF | Brøndby',
        'event_name' => 'AGF v Brøndby',
        'event_starts_at' => '2026-11-20T19:00:00Z',
        'pick' => 'AGF',
        'odds' => '1.85',
        'closing_odds' => '1.8',
        'result' => 'won',
    ];

    public function test_a_settled_single_with_all_its_details(): void
    {
        $bet = $this->importedBet($this->read([self::ROW]));
        $data = $bet->data;
        $selection = $data->selections[0];

        $this->assertSame(1, $data->bookmakerId);
        $this->assertSame('2026-11-20 18:30:00', $data->placedAt->format('Y-m-d H:i:s'));
        $this->assertSame('UTC', $data->placedAt->getTimezone()->getName());
        $this->assertSame(10000, $data->stake);
        $this->assertFalse($data->isFreeBet);
        $this->assertSame('Model', $data->tipster);
        $this->assertSame(['Live', 'Value'], $data->tags);
        $this->assertSame('Kampen i Århus', $data->notes);
        $this->assertNull($data->probability);
        $this->assertNull($data->betValue);
        $this->assertSame(Currency::Eur, $bet->currency);
        $this->assertNull($bet->externalRef);
        $this->assertSame('2026-11-20 21:30:00', $bet->settledAt?->format('Y-m-d H:i:s'));
        $this->assertNull($bet->manualPayout);
        $this->assertSame(8500, $bet->profit);

        $this->assertSame('Fodbold', $selection->sport);
        $this->assertSame('Superliga', $selection->competition);
        $this->assertSame('1X2', $selection->market);
        $this->assertSame(['AGF', 'Brøndby'], $selection->teams);
        $this->assertSame('AGF v Brøndby', $selection->eventName);
        $this->assertSame('2026-11-20 19:00:00', $selection->eventStartsAt?->format('Y-m-d H:i:s'));
        $this->assertSame('AGF', $selection->pick);
        $this->assertSame('1.85', $selection->odds);
        $this->assertSame('1.8', $selection->closingOdds);
        $this->assertSame(SelectionResult::Won, $selection->result);
    }

    public function test_empty_cells_are_no_value(): void
    {
        $data = $this->importedBet($this->read([[
            ...self::ROW,
            'tipster' => '',
            'tags' => '',
            'notes' => '',
            'competition' => '',
            'market' => '',
            'teams' => '',
            'event_starts_at' => '',
            'closing_odds' => '',
        ]]))->data;
        $selection = $data->selections[0];

        $this->assertNull($data->tipster);
        $this->assertSame([], $data->tags);
        $this->assertNull($data->notes);
        $this->assertNull($selection->competition);
        $this->assertNull($selection->market);
        $this->assertSame([], $selection->teams);
        $this->assertNull($selection->eventStartsAt);
        $this->assertNull($selection->closingOdds);
    }

    public function test_an_accumulators_rows_are_grouped_by_bet_id_in_position_order(): void
    {
        $accumulator = ['bet_id' => '9', 'type' => 'accumulator', 'status' => 'open', 'settled_at' => '', 'payout' => '', 'profit' => ''];

        $entries = $this->read([
            [...self::ROW, ...$accumulator, 'selection_position' => '2', 'pick' => 'Second', 'odds' => '2', 'result' => 'void'],
            [...self::ROW, 'bet_id' => '3'],
            [...self::ROW, ...$accumulator, 'selection_position' => '1', 'pick' => 'First', 'odds' => '1.5', 'result' => ''],
        ]);

        $this->assertSame(['9', '3'], array_map(fn (ImportedEntry $entry): string => $entry->betId, $entries));
        $this->assertSame([2, 3], array_map(fn (ImportedEntry $entry): int => $entry->line, $entries));

        $bet = $this->importedBet([$entries[0]]);

        $this->assertSame(['First', 'Second'], array_map(fn ($selection): string => $selection->pick, $bet->data->selections));
        $this->assertSame([null, SelectionResult::Void], array_map(fn ($selection): ?SelectionResult => $selection->result, $bet->data->selections));
        $this->assertNull($bet->settledAt);
        $this->assertNull($bet->profit);
    }

    public function test_what_betledger_works_out_is_worked_out_again(): void
    {
        $bet = $this->importedBet($this->read([[
            ...self::ROW,
            'type' => 'accumulator',
            'total_odds' => '9',
            'status' => 'open',
            'payout' => '1.00',
            'profit' => '999.00',
            'probability' => '60',
            'bet_value' => '500',
            'result' => 'lost',
        ]]));

        $this->assertSame(-10000, $bet->profit);
        $this->assertNull($bet->manualPayout);
        $this->assertSame('60', $bet->data->probability);
        $this->assertNull($bet->data->betValue, 'The bet value is calculated from the probability.');
    }

    public function test_a_bet_value_without_a_probability_is_kept(): void
    {
        $data = $this->importedBet($this->read([[...self::ROW, 'bet_value' => '104.5']]))->data;

        $this->assertNull($data->probability);
        $this->assertSame('104.5', $data->betValue);
    }

    public function test_a_manual_payout_is_kept_and_gives_the_profit(): void
    {
        $bet = $this->importedBet($this->read([[...self::ROW, 'payout' => '180.00', 'payout_is_manual' => 'yes', 'profit' => '80.00']]));

        $this->assertSame(18000, $bet->manualPayout);
        $this->assertSame(8000, $bet->profit);
    }

    public function test_a_cash_out_is_kept_and_gives_the_profit_whatever_the_results(): void
    {
        $open = $this->importedBet($this->read([[...self::ROW, 'result' => '', 'payout' => '142.50', 'profit' => '42.50', 'cash_out_amount' => '142.50']]));

        $this->assertSame(14250, $open->cashOutAmount);
        $this->assertSame(4250, $open->profit);
        $this->assertNull($open->manualPayout);
        $this->assertSame('2026-11-20 21:30:00', $open->settledAt?->format('Y-m-d H:i:s'));

        $lost = $this->importedBet($this->read([[...self::ROW, 'result' => 'lost', 'cash_out_amount' => '60.00']]));

        $this->assertSame(-4000, $lost->profit);
    }

    public function test_partial_cash_outs_are_kept_and_count_in_the_profit(): void
    {
        $bet = $this->importedBet($this->read([[...self::ROW, 'partial_cash_outs' => '40.00 for 50.00 at 2026-11-20T19:15:00Z | 0.00 for 10.00 at 2026-11-20T19:30:00Z']]));

        $this->assertEquals([
            new ImportedPartialCashOut(4000, 5000, CarbonImmutable::parse('2026-11-20 19:15:00', 'UTC')),
            new ImportedPartialCashOut(0, 1000, CarbonImmutable::parse('2026-11-20 19:30:00', 'UTC')),
        ], $bet->partialCashOuts);
        // 40.00 taken, and the 40.00 still on wins at 1.85: 40.00 + 74.00 − the stake of 100.00.
        $this->assertSame(1400, $bet->profit);
    }

    public function test_an_export_from_before_cash_out_can_be_imported(): void
    {
        $columns = array_values(array_diff(BetsCsv::COLUMNS, BetsCsv::ADDED_COLUMNS));

        $bet = $this->importedBet($this->import()->read($this->csv([self::ROW], $columns), $this->bookmakers(), Currency::Eur, []));

        $this->assertNull($bet->cashOutAmount);
        $this->assertSame(8500, $bet->profit);
    }

    public function test_a_free_bet_profit_leaves_out_the_stake(): void
    {
        $bet = $this->importedBet($this->read([[...self::ROW, 'is_free_bet' => 'yes']]));

        $this->assertTrue($bet->data->isFreeBet);
        $this->assertSame(8500, $bet->profit);
    }

    public function test_the_rate_is_kept_when_the_file_has_the_users_base_currency(): void
    {
        $row = [...self::ROW, 'bookmaker' => 'Danske Spil', 'currency' => 'DKK', 'exchange_rate' => '0.134'];

        $this->assertSame('0.134', $this->importedBet($this->read([$row]))->data->exchangeRate);
        $this->assertSame('0.13', $this->importedBet($this->read([[...$row, 'base_currency' => 'GBP']]))->data->exchangeRate, 'Another base currency: the bookmaker’s current rate.');
    }

    public function test_the_bookmaker_is_found_by_name_the_same_spelling_first(): void
    {
        $bookmakers = [
            $this->bookmaker(1, 'BET365'),
            $this->bookmaker(2, 'Bet365'),
            $this->bookmaker(3, 'unibet'),
        ];

        $this->assertSame(2, $this->importedBet($this->read([self::ROW], $bookmakers))->data->bookmakerId);
        $this->assertSame(3, $this->importedBet($this->read([[...self::ROW, 'bookmaker' => 'Unibet']], $bookmakers))->data->bookmakerId);
    }

    public function test_a_bet_imported_before_is_skipped(): void
    {
        $entries = $this->read([[...self::ROW, 'external_ref' => 'sportmarket:123']], importedRefs: ['sportmarket:123']);

        $this->assertSame(BetOutcome::Skip, $entries[0]->outcome);
        $this->assertSame('Imported before (sportmarket:123).', $entries[0]->reason);
    }

    public function test_a_reference_is_kept_and_may_appear_only_once_in_the_file(): void
    {
        $entries = $this->read([
            [...self::ROW, 'external_ref' => 'sportmarket:123'],
            [...self::ROW, 'bet_id' => '8', 'external_ref' => 'sportmarket:123'],
        ]);

        $this->assertSame('sportmarket:123', $this->importedBet([$entries[0]])->externalRef);
        $this->assertSame(BetOutcome::Error, $entries[1]->outcome);
        $this->assertSame('Line 3: bet 7 has the same external_ref (sportmarket:123).', $entries[1]->reason);
    }

    public function test_a_bad_bet_is_an_error_and_the_others_are_still_imported(): void
    {
        $entries = $this->read([
            [...self::ROW, 'bet_id' => '1', 'odds' => '1'],
            [...self::ROW, 'bet_id' => '2'],
        ]);

        $this->assertSame([BetOutcome::Error, BetOutcome::Import], array_map(fn (ImportedEntry $entry): BetOutcome => $entry->outcome, $entries));
        $this->assertSame('Line 2: odds must be above 1, like 1.95 (up to 3 decimals).', $entries[0]->reason);
    }

    /**
     * @param  array<string, string>  $columns
     */
    #[DataProvider('invalidBets')]
    public function test_a_value_that_cant_be_imported_is_an_error_naming_the_line(array $columns, string $reason): void
    {
        $entries = $this->read([[...self::ROW, ...$columns]]);

        $this->assertSame(BetOutcome::Error, $entries[0]->outcome);
        $this->assertSame("Line 2: {$reason}", $entries[0]->reason);
    }

    public function test_a_bet_at_a_wallet_or_virtual_account_is_an_error(): void
    {
        $accounts = [
            $this->bookmaker(1, 'Bet365')->forceFill(['type' => AccountType::Wallet]),
            $this->bookmaker(2, 'Strategy A')->forceFill(['type' => AccountType::Virtual]),
        ];

        $entries = $this->read([self::ROW, [...self::ROW, 'bet_id' => '2', 'bookmaker' => 'strategy a']], $accounts);

        $this->assertSame([BetOutcome::Error, BetOutcome::Error], array_map(fn (ImportedEntry $entry): BetOutcome => $entry->outcome, $entries));
        $this->assertSame('Line 2: Bet365 is a wallet, not a bookmaker, so it can’t hold bets.', $entries[0]->reason);
        $this->assertSame('Line 3: Strategy A is a virtual account, not a bookmaker, so it can’t hold bets.', $entries[1]->reason);
    }

    /**
     * @return array<string, array{array<string, string>, string}>
     */
    public static function invalidBets(): array
    {
        $partialCashOutFormat = 'partial_cash_outs must list each partial cash out like "40.00 for 50.00 at 2026-11-23T14:05:00Z" (amount paid, stake cashed out, when), separated by " | ".';

        return [
            'partial cash out without a date' => [['partial_cash_outs' => '40.00 for 50.00'], $partialCashOutFormat],
            'partial cash out in local time' => [['partial_cash_outs' => '40.00 for 50.00 at 2026-11-20 19:15'], $partialCashOutFormat],
            'partial cash out of no stake' => [['partial_cash_outs' => '40.00 for 0.00 at 2026-11-20T19:15:00Z'], $partialCashOutFormat],
            'partial cash outs of the whole stake' => [['partial_cash_outs' => '40.00 for 50.00 at 2026-11-20T19:15:00Z | 40.00 for 50.00 at 2026-11-20T19:30:00Z'], 'partial_cash_outs cash out the whole stake; part of it must stay on (a cash out of the rest is cash_out_amount).'],
            'unknown bookmaker' => [['bookmaker' => 'Pinnacle'], 'you have no bookmaker named Pinnacle. Add it on the Bookmakers page, then preview the file again.'],
            'no bookmaker' => [['bookmaker' => ''], 'bookmaker is empty.'],
            'another currency than the bookmaker' => [['currency' => 'DKK'], 'the bet is in DKK, but Bet365 is a EUR bookmaker.'],
            'unknown currency' => [['currency' => 'XYZ'], 'currency must be a currency BetLedger supports, like EUR.'],
            'unknown base currency' => [['base_currency' => 'XYZ', 'bookmaker' => 'Danske Spil', 'currency' => 'DKK'], 'base_currency must be a currency BetLedger supports, like EUR.'],
            'bad rate' => [['bookmaker' => 'Danske Spil', 'currency' => 'DKK', 'exchange_rate' => '0'], 'exchange_rate must be a number above 0, like 7.46 (up to 8 decimals).'],
            'zero stake' => [['stake' => '0.00'], 'stake must be an amount above 0, like 25.50.'],
            'stake with a comma' => [['stake' => '1,000.00'], 'stake must be an amount above 0, like 25.50.'],
            'free bet not yes or no' => [['is_free_bet' => 'true'], 'is_free_bet must be yes or no.'],
            'placed in local time' => [['placed_at' => '2026-11-20 18:30'], 'placed_at must be a date and time in UTC, like 2026-11-23T14:05:00Z.'],
            'placed on a day that does not exist' => [['placed_at' => '2026-02-30T18:30:00Z'], 'placed_at must be a date and time in UTC, like 2026-11-23T14:05:00Z.'],
            'settled without a date' => [['settled_at' => ''], 'settled_at must be a date and time in UTC, like 2026-11-23T14:05:00Z.'],
            'bad start time' => [['event_starts_at' => 'tomorrow'], 'event_starts_at must be a date and time in UTC, like 2026-11-23T14:05:00Z.'],
            'odds of 1' => [['odds' => '1'], 'odds must be above 1, like 1.95 (up to 3 decimals).'],
            'odds with 4 decimals' => [['odds' => '1.8505'], 'odds must be above 1, like 1.95 (up to 3 decimals).'],
            'bad closing odds' => [['closing_odds' => 'x'], 'closing_odds must be above 1, like 1.95 (up to 3 decimals).'],
            'unknown result' => [['result' => 'push'], 'result must be empty, won, lost, void, half_won or half_lost.'],
            'bad probability' => [['probability' => '101'], 'probability must be a percentage above 0 and at most 100, like 55.5.'],
            'bad bet value' => [['bet_value' => '-5'], 'bet_value must be a percentage above 0, like 104.5.'],
            'manual payout on an open bet' => [['result' => '', 'payout_is_manual' => 'yes'], 'payout_is_manual is yes, but the bet has no result.'],
            'bad manual payout' => [['payout' => '-1.00', 'payout_is_manual' => 'yes'], 'payout must be an amount of 0 or more, like 47.50.'],
            'bad cash out' => [['cash_out_amount' => '-1.00'], 'cash_out_amount must be an amount of 0 or more, like 42.50.'],
            'cash out with a comma' => [['cash_out_amount' => '1,000.00'], 'cash_out_amount must be an amount of 0 or more, like 42.50.'],
            'cash out with a manual payout' => [['cash_out_amount' => '50.00', 'payout_is_manual' => 'yes'], 'payout_is_manual is yes, but the bet was cashed out (its payout is cash_out_amount).'],
            'cash out without a date' => [['result' => '', 'cash_out_amount' => '50.00', 'settled_at' => ''], 'settled_at must be a date and time in UTC, like 2026-11-23T14:05:00Z.'],
            'no sport' => [['sport' => ''], 'sport is empty.'],
            'no event' => [['event_name' => ''], 'event_name is empty.'],
            'no pick' => [['pick' => ''], 'pick is empty.'],
            'long pick' => [['pick' => str_repeat('a', 256)], 'pick can be at most 255 characters.'],
            'long notes' => [['notes' => str_repeat('a', 5001)], 'notes can be at most 5000 characters.'],
            'long reference' => [['external_ref' => str_repeat('a', 256)], 'external_ref can be at most 255 characters.'],
            'bar in a name' => [['market' => 'Over|Under'], 'market: names can’t contain “|”; separate names with “ | ”.'],
            'bar without spaces between tags' => [['tags' => 'Live|Value'], 'tags: names can’t contain “|”; separate names with “ | ”.'],
            'empty team' => [['teams' => 'AGF |  | Brøndby'], 'teams has an empty name.'],
            'long team' => [['teams' => str_repeat('a', 256)], 'teams: a name can be at most 255 characters.'],
            'position 2 alone' => [['selection_position' => '2'], 'the selections of bet 7 must have selection_position 1 to 1.'],
        ];
    }

    public function test_the_bets_columns_must_be_the_same_on_each_of_its_rows(): void
    {
        $entries = $this->read([
            self::ROW,
            [...self::ROW, 'selection_position' => '2', 'stake' => '50.00'],
        ]);

        $this->assertSame(BetOutcome::Error, $entries[0]->outcome);
        $this->assertSame('Line 3: stake differs from line 2, but both rows have bet_id 7.', $entries[0]->reason);
    }

    public function test_the_cash_out_must_be_the_same_on_each_of_the_bets_rows(): void
    {
        $entries = $this->read([
            [...self::ROW, 'cash_out_amount' => '50.00'],
            [...self::ROW, 'selection_position' => '2', 'cash_out_amount' => '60.00'],
        ]);

        $this->assertSame('Line 3: cash_out_amount differs from line 2, but both rows have bet_id 7.', $entries[0]->reason);
    }

    public function test_two_rows_of_a_bet_cant_have_the_same_position(): void
    {
        $entries = $this->read([self::ROW, self::ROW]);

        $this->assertSame('Line 2: the selections of bet 7 must have selection_position 1 to 2.', $entries[0]->reason);
    }

    public function test_a_bet_has_at_most_20_selections(): void
    {
        $rows = array_map(fn (int $position): array => [...self::ROW, 'selection_position' => (string) $position, 'odds' => '1.01'], range(1, 21));

        $this->assertSame('Line 2: a bet can have at most 20 selections.', $this->read($rows)[0]->reason);
    }

    public function test_the_total_odds_must_fit(): void
    {
        $rows = array_map(fn (int $position): array => [...self::ROW, 'selection_position' => (string) $position, 'odds' => '1000'], range(1, 3));

        $this->assertSame('Line 2: the total odds can’t be above 9,999,999.999.', $this->read($rows)[0]->reason);
    }

    public function test_columns_are_found_by_name_and_unknown_ones_are_ignored(): void
    {
        $columns = [...array_reverse(BetsCsv::COLUMNS), 'added_later'];
        $row = [...array_reverse(self::ROW), 'added_later' => 'x'];

        $entries = $this->import()->read($this->csv([$row], $columns, byteOrderMark: false), $this->bookmakers(), Currency::Eur, []);

        $this->assertSame(BetOutcome::Import, $entries[0]->outcome);
    }

    public function test_line_numbers_count_line_breaks_in_notes(): void
    {
        $entries = $this->read([
            [...self::ROW, 'bet_id' => '1', 'notes' => "First line\r\nSecond line\r\nThird line"],
            [...self::ROW, 'bet_id' => '2', 'odds' => '1'],
        ]);

        $this->assertSame("First line\r\nSecond line\r\nThird line", $this->importedBet([$entries[0]])->data->notes);
        $this->assertSame('Line 5: odds must be above 1, like 1.95 (up to 3 decimals).', $entries[1]->reason);
    }

    public function test_notes_are_kept_exactly_and_other_cells_are_trimmed(): void
    {
        $data = $this->importedBet($this->read([[...self::ROW, 'notes' => "  Indented\n", 'pick' => ' AGF ']]))->data;

        $this->assertSame("  Indented\n", $data->notes);
        $this->assertSame('AGF', $data->selections[0]->pick);
    }

    public function test_a_file_without_a_column_is_refused(): void
    {
        $columns = array_values(array_diff(BetsCsv::COLUMNS, ['odds', 'pick']));

        $this->expectException(InvalidBetsFile::class);
        $this->expectExceptionMessage('This is not a BetLedger export: it has no pick, odds columns.');

        $this->import()->read($this->csv([self::ROW], $columns), $this->bookmakers(), Currency::Eur, []);
    }

    public function test_a_row_with_the_wrong_number_of_columns_is_refused(): void
    {
        $this->expectException(InvalidBetsFile::class);
        $this->expectExceptionMessage('Line 3 has 2 columns, but the header has 34.');

        $this->import()->read($this->csv([self::ROW])."a,b\r\n", $this->bookmakers(), Currency::Eur, []);
    }

    public function test_a_row_without_a_bet_id_is_refused(): void
    {
        $this->expectException(InvalidBetsFile::class);
        $this->expectExceptionMessage('Line 2 has no bet_id.');

        $this->read([[...self::ROW, 'bet_id' => '']]);
    }

    public function test_an_empty_file_is_refused(): void
    {
        $this->expectException(InvalidBetsFile::class);
        $this->expectExceptionMessage('The file is empty.');

        $this->import()->read('', $this->bookmakers(), Currency::Eur, []);
    }

    public function test_a_file_with_only_the_header_is_refused(): void
    {
        $this->expectException(InvalidBetsFile::class);
        $this->expectExceptionMessage('The file has no bets.');

        $this->read([]);
    }

    /**
     * @param  list<array<string, string>>  $rows
     * @param  list<Bookmaker>|null  $bookmakers
     * @param  list<string>  $importedRefs
     * @return list<ImportedEntry>
     */
    private function read(array $rows, ?array $bookmakers = null, array $importedRefs = []): array
    {
        return $this->import()->read($this->csv($rows), $bookmakers ?? $this->bookmakers(), Currency::Eur, $importedRefs);
    }

    /**
     * The bet of the only entry, which must be imported.
     *
     * @param  list<ImportedEntry>  $entries
     */
    private function importedBet(array $entries): ImportedBet
    {
        $this->assertCount(1, $entries);
        $this->assertSame(BetOutcome::Import, $entries[0]->outcome, (string) $entries[0]->reason);
        $this->assertNotNull($entries[0]->bet);

        return $entries[0]->bet;
    }

    private function import(): BetLedgerImport
    {
        return new BetLedgerImport(new SettlementCalculator);
    }

    /**
     * @return list<Bookmaker>
     */
    private function bookmakers(): array
    {
        return [
            $this->bookmaker(1, 'Bet365'),
            $this->bookmaker(2, 'Danske Spil', Currency::Dkk, '0.13000000'),
        ];
    }

    private function bookmaker(int $id, string $name, Currency $currency = Currency::Eur, string $rate = '1.00000000'): Bookmaker
    {
        return (new Bookmaker)->forceFill(['id' => $id, 'name' => $name, 'currency' => $currency, 'exchange_rate' => $rate]);
    }

    /**
     * The rows as the export writes them: a byte order mark, the header, CRLF line ends
     * and RFC 4180 quoting.
     *
     * @param  list<array<string, string>>  $rows
     * @param  list<string>  $columns
     */
    private function csv(array $rows, array $columns = BetsCsv::COLUMNS, bool $byteOrderMark = true): string
    {
        $stream = fopen('php://temp', 'r+');
        $this->assertNotFalse($stream);

        fputcsv($stream, $columns, ',', '"', '', "\r\n");

        foreach ($rows as $row) {
            fputcsv($stream, array_map(fn (string $column): string => $row[$column] ?? '', $columns), ',', '"', '', "\r\n");
        }

        rewind($stream);
        $csv = (string) stream_get_contents($stream);
        fclose($stream);

        return ($byteOrderMark ? "\u{FEFF}" : '').$csv;
    }
}
