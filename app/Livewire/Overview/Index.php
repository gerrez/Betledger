<?php

namespace App\Livewire\Overview;

use App\Domain\BetStatus;
use App\Domain\Currency;
use App\Domain\Money;
use App\Domain\Statistics\OpenStake;
use App\Domain\Statistics\Period;
use App\Domain\Statistics\StatisticsCalculator;
use App\Domain\Statistics\StatisticsFilter;
use App\Domain\Statistics\StatisticsQuery;
use App\Domain\Statistics\Totals;
use App\Livewire\Bets\BetSort;
use App\Livewire\Statistics\DateRange;
use App\Livewire\Statistics\ProfitChart;
use App\Livewire\Statistics\TotalsDisplay;
use App\Models\Bet;
use App\Models\User;
use Carbon\CarbonImmutable;
use Illuminate\Contracts\View\View;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Str;
use Livewire\Attributes\Title;
use Livewire\Attributes\Url;
use Livewire\Component;

/**
 * The home page: a month's profit with a sparkline (a link to the month's statistics, with
 * the month before for comparison), KPI tiles, and a preview of the open
 * bets. The month's figures cover the settled bets whose event date (`event_at`) is in it;
 * open stake and open bets are always the ones open now. Months and days are the user's
 * own (in their time zone).
 */
#[Title('Overview')]
class Index extends Component
{
    /** The most open bets the preview shows. */
    public const PREVIEW_SIZE = 3;

    /**
     * The month shown (Y-m); empty, unknown or in the future means the current month.
     */
    #[Url]
    public string $month = '';

    public function render(StatisticsQuery $query, StatisticsCalculator $calculator): View
    {
        $user = $this->user();
        $currency = $user->base_currency;
        $localTime = $user->localTime();
        $today = $localTime->today();
        $month = $this->selectedMonth($today);
        $isCurrentMonth = $month->equalTo($today->startOfMonth());
        $lastDay = $isCurrentMonth ? $today : $month->endOfMonth()->startOfDay();

        $settled = $query->bets($user, new StatisticsFilter($month, $lastDay, status: BetStatus::Settled));
        $monthTotals = $calculator->totals($settled);
        $open = $query->openStake($user);
        $totals = TotalsDisplay::fromTotals($monthTotals, $currency);
        $monthName = $month->format('F Y');
        $previous = $calculator->totals($query->bets($user, new StatisticsFilter($month->subMonthNoOverflow(), $month->subDay(), status: BetStatus::Settled)));

        return view('livewire.overview.index', [
            'hasBets' => $settled !== [] || $open->bets > 0 || $user->bets()->exists(),
            'months' => $this->months($user, $today),
            'monthName' => $monthName,
            'profitLabel' => $isCurrentMonth ? 'Profit this month' : "Profit in {$monthName}",
            'totals' => $totals,
            'statisticsUrl' => route('statistics', $isCurrentMonth
                ? ['range' => DateRange::ThisMonth->value]
                : ['range' => DateRange::Custom->value, 'from' => $month->toDateString(), 'to' => $lastDay->toDateString()]),
            'comparison' => $previous->settledBets === 0 ? null : 'vs '.Money::format($previous->profit, $currency, signed: true)
                .($isCurrentMonth ? ' last month' : ' in '.$month->subMonthNoOverflow()->format('F Y')),
            'sparkline' => ProfitChart::fromSeries($calculator->profitOverTime($settled, $month, $lastDay, Period::Day), $currency),
            'summary' => $monthTotals->settledBets === 0
                ? ($isCurrentMonth ? 'No bets settled this month yet' : "No bets settled in {$monthName}")
                : "{$monthTotals->settledBets} ".Str::plural('bet', $monthTotals->settledBets).' settled · turnover '.Money::format($monthTotals->turnover, $currency),
            'kpis' => $this->kpis($monthTotals, $totals, $open, $currency),
            'openBets' => $open->bets,
            'previews' => BetSort::StartsSoonest->apply($user->bets()->getQuery()->where('status', BetStatus::Open))
                ->with(['bookmaker', 'selections'])
                ->limit(self::PREVIEW_SIZE)
                ->get()
                ->map(fn (Bet $bet): OpenBetRow => OpenBetRow::fromBet($bet, $localTime, $currency)),
        ]);
    }

    /**
     * The KPI tiles: strike rate, average odds and CLV of the month, and the stake of the
     * bets open now.
     *
     * @return list<array{label: string, value: string, tone: 'profit'|'loss'|'even', sub: string}>
     */
    private function kpis(Totals $month, TotalsDisplay $monthDisplay, OpenStake $open, Currency $currency): array
    {
        return [
            ['label' => 'Strike rate', 'value' => $monthDisplay->strikeRate, 'tone' => 'even', 'sub' => "{$month->winningBets} of ".($month->winningBets + $month->losingBets).' decided'],
            ['label' => 'Average odds', 'value' => $monthDisplay->averageOdds, 'tone' => 'even', 'sub' => 'settled bets'],
            ['label' => 'Closing line', 'value' => $monthDisplay->averageClv, 'tone' => $monthDisplay->clvTone, 'sub' => "CLV on {$month->clvBets} ".Str::plural('bet', $month->clvBets)],
            ['label' => 'Open stake', 'value' => Money::format($open->stake, $currency), 'tone' => 'even', 'sub' => "{$open->bets} ".Str::plural('bet', $open->bets).' pending'],
        ];
    }

    /**
     * The months to choose from, newest first: the current month (an empty value) back to
     * the month of the user's first bet, by placed or event date, in the user's zone.
     *
     * @param  CarbonImmutable  $today  the user's today, as a calendar date
     * @return list<array{value: string, label: string}>
     */
    private function months(User $user, CarbonImmutable $today): array
    {
        $localTime = $user->localTime();
        $current = $today->startOfMonth();
        $first = collect([$user->bets()->min('placed_at'), $user->bets()->min('event_at')])
            ->filter()
            ->map(fn (string $instant): CarbonImmutable => $localTime->day(CarbonImmutable::parse($instant, 'UTC'))->startOfMonth())
            ->push($current)
            ->min();
        $months = [];

        for ($month = $current; $month->greaterThanOrEqualTo($first); $month = $month->subMonthNoOverflow()) {
            $months[] = ['value' => $month->equalTo($current) ? '' : $month->format('Y-m'), 'label' => $month->format('F Y')];
        }

        return $months;
    }

    /**
     * The first day of the month shown, as a calendar date.
     *
     * @param  CarbonImmutable  $today  the user's today, as a calendar date
     */
    private function selectedMonth(CarbonImmutable $today): CarbonImmutable
    {
        $current = $today->startOfMonth();

        if (preg_match('/^\d{4}-\d{2}$/', $this->month) !== 1) {
            return $current;
        }

        $month = CarbonImmutable::createFromFormat('!Y-m', $this->month);

        return $month instanceof CarbonImmutable && $month->format('Y-m') === $this->month && $month->lessThan($current) ? $month : $current;
    }

    private function user(): User
    {
        $user = Auth::user();

        abort_unless($user instanceof User, 403);

        return $user;
    }
}
