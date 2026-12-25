<?php

namespace App\Livewire\Charts;

use App\Domain\BetStatus;
use App\Domain\Navigation\RememberedFilters;
use App\Domain\Setup\SetupProgress;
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
 * cover settled bets only.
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

    public function render(StatisticsQuery $query, StatisticsCalculator $calculator, RememberedFilters $remembered): View
    {
        $user = $this->user();
        $this->showTypedDates();
        $remembered->remember($user, RememberedFilters::CHARTS, $this->filterQuery());
        $bets = $query->bets($user, $this->filter(BetStatus::Settled));
        $hasBets = $bets !== [] || $user->bets()->exists();

        return view('livewire.charts.index', [
            ...$this->filterViewData($user, count($bets)),
            'currency' => $user->base_currency,
            'hasBets' => $hasBets,
            'setupStep' => $hasBets ? null : SetupProgress::of($user)->nextStep(),
            'hasMatchingBets' => $bets !== [],
            'monthly' => MonthlyChart::fromMonths($calculator->monthly($bets), $user->base_currency, $this->monthLink(...)),
            'drawdown' => DrawdownChart::fromSeries($calculator->drawdownOverTime($bets, ...$this->days()), $user->base_currency),
            'losingRuns' => LosingRunsChart::fromCounts($calculator->losingRuns($bets)),
        ]);
    }

    protected function defaultRange(): DateRange
    {
        return DateRange::AllTime;
    }

    protected function pageUrl(): string
    {
        return route('charts', $this->filterQuery(), absolute: false);
    }
}
