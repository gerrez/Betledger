<?php

namespace App\Livewire\Statistics;

use App\Domain\BetStatus;
use App\Domain\BetType;
use App\Domain\DateFormat;
use App\Domain\Navigation\ReturnTo;
use App\Domain\Statistics\Dimension;
use App\Domain\Statistics\StatisticsFilter;
use App\Livewire\Bets\Feedback;
use App\Livewire\Bets\Index as BetsIndex;
use App\Livewire\Concerns\TypesDateRange;
use App\Models\Competition;
use App\Models\Team;
use App\Models\User;
use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Facades\Auth;
use Livewire\Attributes\Url;

/**
 * The date range and filters of a page about the user's bets (Statistics, Charts): the
 * properties with their URL parameters, the actions of the range picker, the chips and the
 * filters sheet, and the filter they add up to. The page includes the views
 * `livewire.statistics.filter-bar` and `livewire.statistics.filter-sheet`, which show the
 * data of filterViewData(), and declares `$range` itself, with its own default.
 */
trait FiltersStatistics
{
    use TypesDateRange;

    /**
     * The properties the filters sheet sets; each chip removes one of them.
     */
    private const FILTERS = ['bookmaker', 'sport', 'competition', 'team', 'market', 'tipster', 'tag', 'type', 'freeBets'];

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

    /**
     * What the filter bar and the filters sheet show.
     *
     * @param  int  $matching  how many bets pass the filters, for the sheet's "Show N bets"
     * @return array<string, mixed>
     */
    private function filterViewData(User $user, int $matching): array
    {
        $lists = [
            'bookmaker' => $user->bookmakers()->holdingBets()->orderBy('name')->get(['id', 'name']),
            'sport' => $user->sports()->orderBy('name')->get(['id', 'name']),
            'competition' => $user->competitions()->with('sport')->get(),
            'team' => $user->teams()->with('sport')->get(),
            'market' => $user->markets()->orderBy('name')->get(['id', 'name']),
            'tipster' => $user->tipsters()->orderBy('name')->get(['id', 'name']),
            'tag' => $user->tags()->orderBy('name')->get(['id', 'name']),
        ];
        $selectedRange = $this->dateRange();

        return [
            'dateFormat' => $user->date_format,
            'chips' => $this->chips($lists),
            'matchCount' => Feedback::betCount($matching),
            'ranges' => DateRange::cases(),
            'selectedRange' => $selectedRange,
            'rangeLabel' => $selectedRange === DateRange::Custom ? 'Custom' : $selectedRange->label(),
            'rangeDates' => DateRange::describe(...$this->days()),
            'isCustomRange' => $selectedRange === DateRange::Custom,
            'includesFreeBets' => $this->includesFreeBets(),
            'bookmakers' => $lists['bookmaker'],
            'sports' => $lists['sport'],
            'competitions' => $this->bySport($lists['competition']),
            'teams' => $this->bySport($lists['team']),
            'markets' => $lists['market'],
            'tipsters' => $lists['tipster'],
            'tags' => $lists['tag'],
            'types' => BetsIndex::typeLabels(),
        ];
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
     * The URL parameters of the range and filters that aren't the defaults.
     *
     * @return array<string, string>
     */
    private function filterQuery(): array
    {
        return array_filter([
            'range' => $this->range === $this->defaultRange()->value ? '' : $this->range,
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
        ], fn (string $value): bool => $value !== '');
    }

    /**
     * The bets list's Settled tab with the page's filters and, as its date range, the days
     * of the month ("2026-11") that are in the page's range.
     *
     * @param  array<string, string>  $extra  list parameters to add, such as a sport
     */
    private function monthLink(string $month, array $extra = []): string
    {
        [$from, $to] = $this->days();
        $first = CarbonImmutable::parse("{$month}-01");
        $last = $first->endOfMonth()->startOfDay();

        return route('bets.index', [...BetsIndex::queryFor($this->filter(BetStatus::Settled, [
            $from === null || $first->greaterThan($from) ? $first : $from,
            $to === null || $last->lessThan($to) ? $last : $to,
        ])), ...$extra, ReturnTo::PARAM => $this->pageUrl()]);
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
        return DateRange::tryFrom($this->range) ?? $this->defaultRange();
    }

    private function includesFreeBets(): bool
    {
        return $this->freeBets !== 'exclude';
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

    private function date(string $value): ?CarbonImmutable
    {
        // Only a real date in ISO form, as DateFormat reads one, is a limit.
        if (DateFormat::YearMonthDay->parse($value) !== $value) {
            return null;
        }

        return CarbonImmutable::createFromFormat('!Y-m-d', $value);
    }

    private function entryId(string $value): ?int
    {
        return ctype_digit($value) ? (int) $value : null;
    }

    /**
     * The range the page opens on, and the one an unknown `$range` means.
     */
    abstract protected function defaultRange(): DateRange;

    /**
     * This page as it is now, for the bets opened from it to return to.
     */
    abstract protected function pageUrl(): string;

    protected function user(): User
    {
        $user = Auth::user();

        abort_unless($user instanceof User, 403);

        return $user;
    }
}
