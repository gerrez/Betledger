<?php

namespace App\Livewire\Statistics;

use App\Domain\BetStatus;
use App\Domain\BetType;
use App\Domain\Navigation\RememberedFilters;
use App\Domain\Navigation\ReturnTo;
use App\Domain\Setup\SetupProgress;
use App\Domain\Statistics\BreakdownRow;
use App\Domain\Statistics\BreakdownSort;
use App\Domain\Statistics\Dimension;
use App\Domain\Statistics\OddsBandRow;
use App\Domain\Statistics\StatisticsCalculator;
use App\Domain\Statistics\StatisticsFilter;
use App\Domain\Statistics\StatisticsQuery;
use App\Livewire\Bets\Feedback;
use App\Livewire\Bets\Index as BetsIndex;
use App\Livewire\Concerns\OffersUndo;
use App\Livewire\Concerns\TypesDateRange;
use App\Models\Competition;
use App\Models\Team;
use App\Models\User;
use Carbon\CarbonImmutable;
use Illuminate\Contracts\View\View;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Str;
use Livewire\Attributes\Title;
use Livewire\Attributes\Url;
use Livewire\Component;

/**
 * The statistics page: a date range picker and a filters sheet (with the free bets toggle)
 * whose filters in use show as removable chips, as on the bets list; then KPI tiles, the
 * profit-over-time chart, the breakdown table by dimension (sortable by its columns), odds
 * ranges, closing line value and risk figures. Each breakdown row (weekdays excepted) and
 * odds range with settled bets links to those bets on the bets list.
 */
#[Title('Statistics')]
class Index extends Component
{
    use OffersUndo;
    use TypesDateRange;

    /**
     * The breakdown table's dimensions that have their own tab; the others are under "More".
     */
    public const MAIN_DIMENSIONS = [Dimension::Sport, Dimension::Bookmaker, Dimension::Tipster, Dimension::BetType];

    /**
     * The properties the filters sheet sets; each chip removes one of them.
     */
    private const FILTERS = ['bookmaker', 'sport', 'competition', 'team', 'market', 'tipster', 'tag', 'type', 'freeBets'];

    /**
     * A DateRange value; an unknown one means the default, 90 days.
     */
    #[Url]
    public string $range = '90d';

    /**
     * First day of a custom range (Y-m-d); empty for no limit.
     */
    #[Url]
    public string $from = '';

    /**
     * Last day of a custom range (Y-m-d); empty for no limit.
     */
    #[Url]
    public string $to = '';

    /**
     * Ids of the list entries to filter by; empty for all.
     */
    #[Url]
    public string $bookmaker = '';

    #[Url]
    public string $sport = '';

    #[Url]
    public string $competition = '';

    #[Url]
    public string $team = '';

    #[Url]
    public string $market = '';

    #[Url]
    public string $tipster = '';

    #[Url]
    public string $tag = '';

    /**
     * A BetType value; empty for both.
     */
    #[Url]
    public string $type = '';

    /**
     * "exclude" leaves free bets out; anything else includes them.
     */
    #[Url(as: 'free')]
    public string $freeBets = 'include';

    /**
     * The Dimension the breakdown table splits bets by.
     */
    #[Url(as: 'by')]
    public string $dimension = 'sport';

    /**
     * The BreakdownSort column the breakdown table is sorted by; empty (or unknown) for
     * the dimension's own order.
     */
    #[Url]
    public string $sort = '';

    /**
     * "asc" sorts the breakdown lowest first; anything else highest first.
     */
    #[Url(as: 'dir')]
    public string $direction = 'desc';

    /**
     * Sort the breakdown by a column: highest first, then lowest first, then back to the
     * dimension's own order.
     */
    public function sortBreakdown(string $column): void
    {
        $chosen = BreakdownSort::tryFrom($column);

        if ($chosen === null) {
            return;
        }

        if ($chosen !== $this->breakdownSort()) {
            $this->sort = $chosen->value;
            $this->updatedSort();
        } elseif (! $this->sortsAscending()) {
            $this->direction = 'asc';
        } else {
            $this->reset('sort', 'direction');
        }
    }

    /**
     * A newly chosen column sorts highest first, whether picked in the phone's sort picker
     * or by a first click on its header.
     */
    public function updatedSort(): void
    {
        $this->direction = 'desc';
    }

    /**
     * Choose a date range. A custom range starts out as the range shown until then.
     */
    public function useRange(string $range): void
    {
        $chosen = DateRange::tryFrom($range);

        if ($chosen === null) {
            return;
        }

        if ($chosen === DateRange::Custom && $this->dateRange() !== DateRange::Custom) {
            [$from, $to] = $this->days();
            $this->clearTypedDates();
            $this->from = $from?->toDateString() ?? '';
            $this->to = $to?->toDateString() ?? '';
        }

        $this->range = $chosen->value;
    }

    public function toggleFreeBets(): void
    {
        $this->freeBets = $this->includesFreeBets() ? 'exclude' : 'include';
    }

    public function removeFilter(string $filter): void
    {
        if (in_array($filter, self::FILTERS, true)) {
            $this->reset($filter);
        }
    }

    public function clearFilters(): void
    {
        $this->reset(...self::FILTERS);
    }

    public function render(StatisticsQuery $query, StatisticsCalculator $calculator, RememberedFilters $remembered): View
    {
        $user = $this->user();
        $this->showTypedDates();
        $remembered->remember($user, RememberedFilters::STATISTICS, $this->pageQuery());
        $currency = $user->base_currency;
        $dimension = $this->breakdownDimension();
        $days = $this->days();
        $bets = $query->bets($user, $this->filter(days: $days));
        $settledBetsQuery = [...BetsIndex::queryFor($this->filter(BetStatus::Settled, $days)), ReturnTo::PARAM => $this->pageUrl()];
        $display = function (BreakdownRow|OddsBandRow $row) use ($dimension, $currency, $settledBetsQuery): array {
            $totals = TotalsDisplay::fromTotals($row->totals, $currency, withSymbol: false);

            return [
                'key' => $row instanceof BreakdownRow ? (string) ($row->group->key ?? 'none') : $row->band->value,
                'label' => $row instanceof BreakdownRow ? ($row->group->label ?? $dimension->noneLabel()) : $row->band->label(),
                'isNone' => $row instanceof BreakdownRow && $row->group->isNone(),
                'totals' => $totals,
                'cells' => $this->breakdownCells($totals),
                'breakEven' => $this->breakEvenNote($totals),
                'href' => $row->totals->settledBets === 0 ? null : $this->rowLink($row, $dimension, $settledBetsQuery),
            ];
        };
        $sort = $this->breakdownSort();
        $totals = TotalsDisplay::fromTotals($calculator->totals($bets), $currency);
        $moreDimensions = array_values(array_filter(Dimension::cases(), fn (Dimension $option): bool => ! in_array($option, self::MAIN_DIMENSIONS, true)));
        $lists = [
            'bookmaker' => $user->bookmakers()->holdingBets()->orderBy('name')->get(['id', 'name']),
            'sport' => $user->sports()->orderBy('name')->get(['id', 'name']),
            'competition' => $user->competitions()->with('sport')->get(),
            'team' => $user->teams()->with('sport')->get(),
            'market' => $user->markets()->orderBy('name')->get(['id', 'name']),
            'tipster' => $user->tipsters()->orderBy('name')->get(['id', 'name']),
            'tag' => $user->tags()->orderBy('name')->get(['id', 'name']),
        ];
        $chips = $this->chips($lists);
        $selectedRange = $this->dateRange();

        $hasBets = $bets !== [] || $user->bets()->exists();

        return view('livewire.statistics.index', [
            'dateFormat' => $user->date_format,
            'pageUrl' => $this->pageUrl(),
            'currency' => $currency,
            'hasBets' => $hasBets,
            'setupStep' => $hasBets ? null : SetupProgress::of($user)->nextStep(),
            'hasMatchingBets' => $bets !== [],
            'chips' => $chips,
            'matchCount' => Feedback::betCount(count($bets)),
            'ranges' => DateRange::cases(),
            'selectedRange' => $selectedRange,
            'rangeLabel' => $selectedRange === DateRange::Custom ? 'Custom' : $selectedRange->label(),
            'rangeDates' => DateRange::describe(...$days),
            'isCustomRange' => $selectedRange === DateRange::Custom,
            'includesFreeBets' => $this->includesFreeBets(),
            'totals' => $totals,
            'kpis' => $this->kpis($totals),
            'riskTiles' => RiskDisplay::tiles($calculator->risk($bets), $currency),
            'profitChart' => ProfitChart::fromSeries($calculator->profitOverTime($bets, ...$days), $currency),
            'clvSummary' => $this->clvSummary($totals),
            'breakdownBy' => $dimension,
            'mainDimensions' => self::MAIN_DIMENSIONS,
            'moreDimensions' => $moreDimensions,
            'isMoreDimension' => in_array($dimension, $moreDimensions, true),
            'breakdown' => array_map($display, $calculator->breakdown($bets, $dimension, $sort, $this->sortsAscending())),
            'breakdownColumns' => $this->breakdownColumns($sort),
            'sortDirection' => $sort === null ? null : ($this->sortsAscending() ? 'asc' : 'desc'),
            'breakdownNote' => match (true) {
                $dimension === Dimension::Tag => 'Bets with several tags count under each of them, so rows can add up to more than the total.',
                $dimension->countsBetsMoreThanOnce() => 'Accumulators count under every value their selections include, so rows can add up to more than the total.',
                $dimension->isCalendar() => 'Bets count on their event date: the last selection’s start, or the placed date without one. A bet cashed out before that counts on the day you cashed it out.',
                default => null,
            },
            'oddsBands' => array_map($display, $calculator->oddsBands($bets)),
            'bookmakers' => $lists['bookmaker'],
            'sports' => $lists['sport'],
            'competitions' => $this->bySport($lists['competition']),
            'teams' => $this->bySport($lists['team']),
            'markets' => $lists['market'],
            'tipsters' => $lists['tipster'],
            'tags' => $lists['tag'],
            'types' => BetsIndex::typeLabels(),
        ]);
    }

    /**
     * A removable chip for each filter in use, naming the entry, as on the bets list. An id
     * that isn't one of the user's entries still filters (so no bets match) and shows as
     * "unknown".
     *
     * @param  array<string, Collection<int, covariant Model>>  $lists  the entries each filter offers
     * @return list<array{filter: string, label: string}>
     */
    private function chips(array $lists): array
    {
        $chips = [];

        foreach ($lists as $filter => $entries) {
            $id = $this->entryId($this->{$filter});

            if ($id !== null) {
                $name = $entries->find($id)?->getAttribute('name');
                $chips[] = ['filter' => $filter, 'label' => Dimension::from($filter)->label().': '.(is_string($name) ? $name : 'unknown')];
            }
        }

        $type = BetType::tryFrom($this->type);

        if ($type !== null) {
            $chips[] = ['filter' => 'type', 'label' => BetsIndex::typeLabels()[$type->value]];
        }

        if (! $this->includesFreeBets()) {
            $chips[] = ['filter' => 'freeBets', 'label' => 'No free bets'];
        }

        return $chips;
    }

    /**
     * The KPI tiles: profit, turnover, ROI, strike rate, average odds and open bets.
     *
     * @return list<array{label: string, value: string, tone: 'profit'|'loss'|'even', sub: string}>
     */
    private function kpis(TotalsDisplay $totals): array
    {
        return [
            ['label' => 'Profit', 'value' => $totals->profit->text, 'tone' => $totals->profit->tone, 'sub' => "{$totals->settledBets} settled ".Str::plural('bet', $totals->settledBets)],
            ['label' => 'Turnover', 'value' => $totals->turnover->text, 'tone' => 'even', 'sub' => 'cash stakes only'],
            ['label' => 'ROI', 'value' => $totals->roi, 'tone' => $totals->roiTone, 'sub' => 'profit ÷ turnover'],
            ['label' => 'Strike rate', 'value' => $totals->strikeRate, 'tone' => 'even', 'sub' => $this->breakEvenNote($totals, ' to break even') ?? 'pushes excluded'],
            ['label' => 'Average odds', 'value' => $totals->averageOdds, 'tone' => 'even', 'sub' => $totals->medianOdds === TotalsDisplay::NONE ? 'settled bets' : "median {$totals->medianOdds}"],
            ['label' => 'Open', 'value' => (string) $totals->openBets, 'tone' => 'even', 'sub' => "{$totals->openStake->text} at stake"],
        ];
    }

    /**
     * The breakdown's value columns in order, for the table and the phone's opened rows;
     * `key` picks the row's cell (see breakdownCells()). All but "Break-even" sort the
     * table and are the options of the sort picker that phones show instead of headers.
     *
     * @return list<array{key: string, label: string, sort: string|null, ariaSort: 'ascending'|'descending'|'none', style: 'strong'|'muted'|'plain'}>
     */
    private function breakdownColumns(?BreakdownSort $sort): array
    {
        $column = fn (BreakdownSort $column, string $style = 'plain'): array => [
            'key' => $column->value,
            'label' => $column->label(),
            'sort' => $column->value,
            'ariaSort' => match (true) {
                $column !== $sort => 'none',
                $this->sortsAscending() => 'ascending',
                default => 'descending',
            },
            'style' => $style,
        ];

        return [
            $column(BreakdownSort::Profit, 'strong'),
            $column(BreakdownSort::Roi, 'strong'),
            $column(BreakdownSort::Bets),
            $column(BreakdownSort::Turnover),
            $column(BreakdownSort::StrikeRate),
            ['key' => 'break-even', 'label' => 'Break-even', 'sort' => null, 'ariaSort' => 'none', 'style' => 'muted'],
            $column(BreakdownSort::Clv),
        ];
    }

    /**
     * A breakdown row's value for each column, by the column's key, with the profit or
     * loss tone and a note under the value ("+2 open").
     *
     * @return array<string, array{value: string, tone: 'profit'|'loss'|'even', note: string|null}>
     */
    private function breakdownCells(TotalsDisplay $totals): array
    {
        $cell = fn (string $value, string $tone = 'even', ?string $note = null): array => ['value' => $value, 'tone' => $tone, 'note' => $note];

        return [
            BreakdownSort::Profit->value => $cell($totals->profit->text, $totals->profit->tone),
            BreakdownSort::Roi->value => $cell($totals->roi, $totals->roiTone),
            BreakdownSort::Bets->value => $cell((string) $totals->settledBets, note: $totals->openBets > 0 ? "+{$totals->openBets} open" : null),
            BreakdownSort::Turnover->value => $cell($totals->turnover->text),
            BreakdownSort::StrikeRate->value => $cell($totals->strikeRate),
            'break-even' => $cell($totals->breakEvenStrikeRate),
            BreakdownSort::Clv->value => $cell($totals->averageClv),
        ];
    }

    /**
     * Where a row with settled bets links to: the bets list showing exactly those bets.
     * Null where the list can't: a weekday (the list has no such filter) or a value of a
     * dimension the page already filters by another value (see settledBetsLink()).
     *
     * @param  array<string, string>  $settledBetsQuery  the list's URL parameters for the page's filters
     */
    private function rowLink(BreakdownRow|OddsBandRow $row, Dimension $dimension, array $settledBetsQuery): ?string
    {
        if ($row instanceof OddsBandRow) {
            return $this->settledBetsLink($settledBetsQuery, ['odds' => $row->band->value]);
        }

        return match ($dimension) {
            Dimension::Month => $this->monthLink((string) $row->group->key),
            Dimension::Weekday => null,
            default => $this->settledBetsLink($settledBetsQuery, [$dimension->value => $row->group->isNone() ? BetsIndex::NONE : (string) $row->group->key]),
        };
    }

    /**
     * This page as it is now (range, filters, breakdown and order), for the bets opened
     * from it to return to.
     */
    private function pageUrl(): string
    {
        return route('statistics', $this->pageQuery(), absolute: false);
    }

    /**
     * The URL parameters of the page's range, filters, breakdown and order that aren't the
     * defaults: what the page remembers (see RememberedFilters).
     *
     * @return array<string, string>
     */
    private function pageQuery(): array
    {
        return array_filter([
            'range' => $this->range === '90d' ? '' : $this->range,
            'from' => $this->from,
            'to' => $this->to,
            'bookmaker' => $this->bookmaker,
            'sport' => $this->sport,
            'competition' => $this->competition,
            'team' => $this->team,
            'market' => $this->market,
            'tipster' => $this->tipster,
            'tag' => $this->tag,
            'type' => $this->type,
            'free' => $this->freeBets === 'include' ? '' : $this->freeBets,
            'by' => $this->dimension === 'sport' ? '' : $this->dimension,
            'sort' => $this->sort,
            'dir' => $this->direction === 'desc' ? '' : $this->direction,
        ], fn (string $value): bool => $value !== '');
    }

    /**
     * The bets list's Settled tab with the page's filters and, as its date range, the days
     * of the month ("2026-11") that are in the page's range.
     */
    private function monthLink(string $month): string
    {
        [$from, $to] = $this->days();
        $first = CarbonImmutable::parse("{$month}-01");
        $last = $first->endOfMonth()->startOfDay();

        return route('bets.index', [...BetsIndex::queryFor($this->filter(BetStatus::Settled, [
            $from === null || $first->greaterThan($from) ? $first : $from,
            $to === null || $last->lessThan($to) ? $last : $to,
        ])), ReturnTo::PARAM => $this->pageUrl()]);
    }

    /**
     * The bets list's Settled tab with the page's filters plus a row's value, so it shows
     * the row's settled bets. Null when the page already filters that dimension by another
     * value: an accumulator can count under both, and the list filters by one value.
     *
     * @param  array<string, string>  $pageQuery  the list's URL parameters for the page's filters
     * @param  array<string, string>  $rowQuery  the row's own parameter
     */
    private function settledBetsLink(array $pageQuery, array $rowQuery): ?string
    {
        foreach ($rowQuery as $parameter => $value) {
            if (($pageQuery[$parameter] ?? $value) !== $value) {
                return null;
            }
        }

        return route('bets.index', [...$pageQuery, ...$rowQuery]);
    }

    /**
     * "needs 51.3%" (plus the suffix): the strike rate the bets need to break even; null
     * while none of them is a win or a loss.
     */
    private function breakEvenNote(TotalsDisplay $totals, string $suffix = ''): ?string
    {
        return $totals->breakEvenStrikeRate === TotalsDisplay::NONE ? null : "needs {$totals->breakEvenStrikeRate}{$suffix}";
    }

    /**
     * How many settled bets the CLV covers, and how many of them beat the closing line.
     */
    private function clvSummary(TotalsDisplay $totals): string
    {
        $withoutClosingOdds = $totals->settledBets - $totals->clvBets;

        if ($totals->clvBets === 0) {
            return $totals->settledBets === 0
                ? 'CLV shows once bets with closing odds are settled.'
                : 'None of these settled bets have closing odds yet. Add closing odds to a bet to see its CLV.';
        }

        return "{$totals->beatCloseBets} of {$totals->clvBets} ".Str::plural('bet', $totals->clvBets).' with closing odds beat the closing line.'
            .($withoutClosingOdds === 0 ? '' : " {$withoutClosingOdds} settled ".($withoutClosingOdds === 1 ? 'bet has' : 'bets have').' no closing odds.');
    }

    /**
     * Competitions or teams grouped by sport name, both in alphabetical order, for the
     * filter's option groups (names repeat across sports).
     *
     * @template TEntry of Competition|Team
     *
     * @param  Collection<int, TEntry>  $entries
     * @return array<string, list<TEntry>>
     */
    private function bySport(Collection $entries): array
    {
        $grouped = [];

        foreach ($entries->sortBy([fn ($a, $b): int => strcasecmp($a->sport->name, $b->sport->name), fn ($a, $b): int => strcasecmp($a->name, $b->name)]) as $entry) {
            $grouped[$entry->sport->name][] = $entry;
        }

        return $grouped;
    }

    /**
     * The page's filters, limited to bets with the status if one is given, and to other
     * days than the page's range if they are given.
     *
     * @param  array{CarbonImmutable|null, CarbonImmutable|null}|null  $days
     */
    private function filter(?BetStatus $status = null, ?array $days = null): StatisticsFilter
    {
        [$from, $to] = $days ?? $this->days();

        return new StatisticsFilter(
            from: $from,
            to: $to,
            bookmakerId: $this->entryId($this->bookmaker),
            sportId: $this->entryId($this->sport),
            competitionId: $this->entryId($this->competition),
            teamId: $this->entryId($this->team),
            marketId: $this->entryId($this->market),
            tipsterId: $this->entryId($this->tipster),
            tagId: $this->entryId($this->tag),
            type: BetType::tryFrom($this->type),
            includeFreeBets: $this->includesFreeBets(),
            status: $status,
        );
    }

    /**
     * The first and last day of the chosen range (null: no limit). A custom range whose
     * dates were entered the wrong way round is read the right way round.
     *
     * @return array{CarbonImmutable|null, CarbonImmutable|null}
     */
    private function days(): array
    {
        $range = $this->dateRange();

        if ($range !== DateRange::Custom) {
            return $range->days($this->user()->localTime()->today());
        }

        $from = $this->date($this->from);
        $to = $this->date($this->to);

        return $from !== null && $to !== null && $from->greaterThan($to) ? [$to, $from] : [$from, $to];
    }

    private function dateRange(): DateRange
    {
        return DateRange::tryFrom($this->range) ?? DateRange::Last90Days;
    }

    private function breakdownDimension(): Dimension
    {
        return Dimension::tryFrom($this->dimension) ?? Dimension::Sport;
    }

    private function breakdownSort(): ?BreakdownSort
    {
        return BreakdownSort::tryFrom($this->sort);
    }

    private function sortsAscending(): bool
    {
        return $this->direction === 'asc';
    }

    private function includesFreeBets(): bool
    {
        return $this->freeBets !== 'exclude';
    }

    private function date(string $value): ?CarbonImmutable
    {
        if (preg_match('/^\d{4}-\d{2}-\d{2}$/', $value) !== 1) {
            return null;
        }

        $date = CarbonImmutable::createFromFormat('!Y-m-d', $value);

        return $date instanceof CarbonImmutable && $date->toDateString() === $value ? $date : null;
    }

    private function entryId(string $value): ?int
    {
        return ctype_digit($value) ? (int) $value : null;
    }

    protected function user(): User
    {
        $user = Auth::user();

        abort_unless($user instanceof User, 403);

        return $user;
    }
}
