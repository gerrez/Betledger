<?php

namespace App\Livewire\Charts;

use App\Domain\Bankroll\BankrollQuery;
use App\Domain\BetStatus;
use App\Domain\Navigation\RememberedFilters;
use App\Domain\Setup\SetupProgress;
use App\Domain\Statistics\BetFigures;
use App\Domain\Statistics\StatisticsCalculator;
use App\Domain\Statistics\StatisticsQuery;
use App\Livewire\Statistics\DateRange;
use App\Livewire\Statistics\FiltersStatistics;
use Illuminate\Contracts\View\View;
use Livewire\Attributes\Title;
use Livewire\Attributes\Url;
use Livewire\Component;

/**
 * The charts page: Statistics' date range and filters, remembered apart from Statistics'
 * own, over cards with a chart each, grouped under the question they answer. The charts
 * cover settled bets only, except the bankroll's: it has all bets, whatever the filters.
 */
#[Title('Charts')]
class Index extends Component
{
    use FiltersStatistics;

    /**
     * A DateRange value; an unknown one means the default, all time.
     */
    #[Url]
    public string $range = 'all';

    /**
     * What the heatmap's cells show: "roi", or anything else for profit.
     */
    #[Url(as: 'show')]
    public string $measure = 'profit';

    /**
     * What the form card shows: "strike", or anything else for ROI.
     */
    #[Url]
    public string $form = 'roi';

    /**
     * How many bets the form card looks back: one of RollingChart::WINDOWS; anything else
     * means the default.
     */
    #[Url]
    public string $window = '100';

    public function render(StatisticsQuery $query, StatisticsCalculator $calculator, BankrollQuery $bankroll, RememberedFilters $remembered): View
    {
        $user = $this->user();
        $this->showTypedDates();
        $remembered->remember($user, RememberedFilters::CHARTS, $this->pageQuery());
        $bets = $query->bets($user, $this->filter(BetStatus::Settled));
        $hasBets = $bets !== [] || $user->bets()->exists();
        $months = $calculator->monthly($bets);
        $window = RollingChart::window($this->window);

        return view('livewire.charts.index', [
            ...$this->filterViewData($user, count($bets)),
            'currency' => $user->base_currency,
            'hasBets' => $hasBets,
            'setupStep' => $hasBets ? null : SetupProgress::of($user)->nextStep(),
            'hasMatchingBets' => $bets !== [],
            'monthly' => MonthlyChart::fromMonths($months, $user->base_currency, $this->monthLink(...)),
            'rolling' => RollingChart::fromSeries($calculator->rolling($bets, $window, $bets === [] ? [] : $this->betsBefore($query, $window)), $this->form === 'strike'),
            'heatmap' => SportHeatmap::of($calculator->sportsByMonth($bets), $months, $this->measure === 'roi', $this->heatmapLink(...)),
            'drawdown' => DrawdownChart::fromSeries($calculator->drawdownOverTime($bets, ...$this->days()), $user->base_currency),
            'losingRuns' => LosingRunsChart::fromCounts($calculator->losingRuns($bets)),
            'distribution' => ProfitDistributionChart::fromBins($calculator->profitDistribution($bets), $user->base_currency),
            'bankroll' => $hasBets ? BankrollChart::fromHistory($bankroll->balanceHistory($user, ...$this->days()), $user->base_currency) : null,
        ]);
    }

    protected function defaultRange(): DateRange
    {
        return DateRange::AllTime;
    }

    protected function pageUrl(): string
    {
        return route('charts', $this->pageQuery(), absolute: false);
    }

    /**
     * The URL parameters of the page's range, filters and switches that aren't the
     * defaults: what the page remembers (see RememberedFilters).
     *
     * @return array<string, string>
     */
    private function pageQuery(): array
    {
        $window = RollingChart::window($this->window);

        return [
            ...$this->filterQuery(),
            ...($this->measure === 'roi' ? ['show' => 'roi'] : []),
            ...($this->form === 'strike' ? ['form' => 'strike'] : []),
            ...($window === RollingChart::DEFAULT_WINDOW ? [] : ['window' => (string) $window]),
        ];
    }

    /**
     * The last settled bets before the page's range that pass its filters, for the form over
     * the last bets; none when the range has no first day.
     *
     * @return list<BetFigures>
     */
    private function betsBefore(StatisticsQuery $query, int $limit): array
    {
        [$from] = $this->days();

        return $from === null ? [] : $query->lastSettled($this->user(), $this->filter(BetStatus::Settled, [null, $from->subDay()]), $limit);
    }

    /**
     * The bets of a heatmap cell: a month's, of one sport or (null) of all. No link where
     * the page filters by another sport, which the bets list can't add a second one to.
     */
    private function heatmapLink(string $month, ?int $sportId): ?string
    {
        if ($sportId === null) {
            return $this->monthLink($month);
        }

        $filtered = $this->filter()->sportId;

        return $filtered === null || $filtered === $sportId ? $this->monthLink($month, ['sport' => (string) $sportId]) : null;
    }
}
