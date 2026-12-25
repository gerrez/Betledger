<?php

namespace Tests\Unit\Livewire;

use App\Livewire\Charts\ValueAxis;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

class ValueAxisTest extends TestCase
{
    /**
     * @return array<string, array{list<int>, list<string>}>
     */
    public static function axes(): array
    {
        return [
            'gains only, from 0' => [[150, 390], ['4', '3', '2', '1', '0']],
            'losses only, up to 0' => [[-4100], ['0', '−20', '−40', '−60']],
            'both sides, 0 on a step' => [[-12000, 4100], ['50', '0', '−50', '−100', '−150']],
            'thousands' => [[348600], ['4,000', '3,000', '2,000', '1,000', '0']],
            'nothing but 0' => [[0], ['4', '3', '2', '1', '0']],
            'no values' => [[], ['4', '3', '2', '1', '0']],
        ];
    }

    /**
     * @param  list<int>  $values
     * @param  list<string>  $labels
     */
    #[DataProvider('axes')]
    public function test_the_steps_are_round_and_always_include_zero(array $values, array $labels): void
    {
        $ticks = ValueAxis::covering($values)->moneyTicks(200);

        $this->assertSame($labels, array_column($ticks, 'value'));
        $this->assertSame(['0'], array_column(array_filter($ticks, fn (array $tick): bool => $tick['isZero']), 'value'));
        $this->assertSame(['0', '200'], [$ticks[0]['y'], $ticks[count($ticks) - 1]['y']]);
    }

    /**
     * @return array<string, array{non-empty-list<int>, list<string>, bool}>
     */
    public static function fittingAxes(): array
    {
        return [
            'a small change of a large amount' => [[300000, 305000], ['3,060', '3,040', '3,020', '3,000'], false],
            'both below 0' => [[-305000, -300100], ['−3,000', '−3,020', '−3,040', '−3,060'], false],
            'from 0' => [[0, 300000], ['3,000', '2,000', '1,000', '0'], true],
            'both sides' => [[-12000, 4100], ['50', '0', '−50', '−100', '−150'], true],
            'all the same' => [[300000, 300000], ['3,000', '2,000', '1,000', '0'], true],
            'less than a whole unit' => [[300020, 300070], ['3,001', '3,000'], false],
        ];
    }

    /**
     * @param  non-empty-list<int>  $values
     * @param  list<string>  $labels
     */
    #[DataProvider('fittingAxes')]
    public function test_an_axis_that_fits_the_values_may_leave_zero_out(array $values, array $labels, bool $includesZero): void
    {
        $axis = ValueAxis::fitting($values);

        $this->assertSame($labels, array_column($axis->moneyTicks(200), 'value'));
        $this->assertSame($includesZero, $axis->includesZero());
    }

    public function test_percentages_are_labelled_with_their_sign_and_unit(): void
    {
        $ticks = ValueAxis::covering([-1250, 5000])->percentTicks(140);

        $this->assertSame(['60%', '40%', '20%', '0%', '−20%'], array_column($ticks, 'value'));
    }

    public function test_positions_are_shares_of_the_height(): void
    {
        $axis = ValueAxis::covering([-10000, 30000]);

        $this->assertSame([30000, -10000], [$axis->top, $axis->bottom]);
        $this->assertSame(['0.0%', '75.0%', '100.0%'], [$axis->top(30000), $axis->top(0), $axis->top(-10000)]);
        $this->assertSame(['50.0%', '25.0%'], [$axis->height(20000), $axis->height(-10000)]);
        $this->assertSame([true, false], [$axis->isNearTop(20001), $axis->isNearTop(20000)]);
    }
}
