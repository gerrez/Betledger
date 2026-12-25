<?php

namespace Tests\Unit\Domain;

use App\Domain\Currency;
use App\Domain\Money;
use InvalidArgumentException;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

class MoneyTest extends TestCase
{
    public function test_parses_entered_amounts_into_minor_units(): void
    {
        $this->assertSame(10000, Money::toMinorUnits('100'));
        $this->assertSame(10050, Money::toMinorUnits('100.5'));
        $this->assertSame(10050, Money::toMinorUnits('100.50'));
        $this->assertSame(1, Money::toMinorUnits('0.01'));
        $this->assertSame(0, Money::toMinorUnits('0'));
    }

    public function test_formats_whole_units_rounded_half_up_away_from_zero(): void
    {
        $this->assertSame('1,492', Money::formatWholeUnits(149249));
        $this->assertSame('+1,493', Money::formatWholeUnits(149250, signed: true));
        $this->assertSame("\u{2212}1,493", Money::formatWholeUnits(-149250, signed: true));
        $this->assertSame('0', Money::formatWholeUnits(49, signed: true));
        $this->assertSame('0', Money::formatWholeUnits(-49, signed: true));
        $this->assertSame("\u{2212}1", Money::formatWholeUnits(-50));
        $this->assertSame('0', Money::formatWholeUnits(0, signed: true));
    }

    /**
     * @return array<string, array{string}>
     */
    public static function invalidAmounts(): array
    {
        return [
            'more than two decimals' => ['100.505'],
            'negative' => ['-5'],
            'comma decimal separator' => ['100,50'],
            'thousands separator' => ['1,000.00'],
            'exponent' => ['1e3'],
            'empty' => [''],
            'trailing point' => ['100.'],
            'too large for an integer' => ['99999999999999999999'],
        ];
    }

    #[DataProvider('invalidAmounts')]
    public function test_rejects_invalid_amounts(string $amount): void
    {
        $this->expectException(InvalidArgumentException::class);

        Money::toMinorUnits($amount);
    }

    public function test_formats_minor_units_with_two_decimals(): void
    {
        $this->assertSame('100.50', Money::fromMinorUnits(10050));
        $this->assertSame('0.05', Money::fromMinorUnits(5));
        $this->assertSame('0.00', Money::fromMinorUnits(0));
        $this->assertSame('-50.00', Money::fromMinorUnits(-5000));
        $this->assertSame('-0.07', Money::fromMinorUnits(-7));
    }

    public function test_converts_to_base_currency_rounding_half_up(): void
    {
        $this->assertSame(9204, Money::convert(1234, '7.4583'));
        $this->assertSame(2, Money::convert(150, '0.01'));
        $this->assertSame(10000, Money::convert(10000, '1'));
    }

    public function test_converts_losses_rounding_half_away_from_zero(): void
    {
        $this->assertSame(-9204, Money::convert(-1234, '7.4583'));
        $this->assertSame(-1, Money::convert(-50, '0.01'));
    }

    public function test_conversion_rejects_a_rate_that_is_not_positive(): void
    {
        $this->expectException(InvalidArgumentException::class);

        Money::convert(10000, '0');
    }

    public function test_formats_amounts_for_display_with_the_currency_symbol(): void
    {
        $this->assertSame('€390.00', Money::format(39000, Currency::Eur));
        $this->assertSame('1,492.00 kr', Money::format(149200, Currency::Dkk));
        $this->assertSame('CHF 1,234,567.89', Money::format(123456789, Currency::Chf));
        $this->assertSame('€0.05', Money::format(5, Currency::Eur));
    }

    public function test_signed_amounts_always_show_plus_or_minus(): void
    {
        $this->assertSame('+€190.00', Money::format(19000, Currency::Eur, signed: true));
        $this->assertSame('−€100.00', Money::format(-10000, Currency::Eur, signed: true));
        $this->assertSame('−50.00 kr', Money::format(-5000, Currency::Dkk));
        $this->assertSame('0.00 kr', Money::format(0, Currency::Dkk, signed: true));
    }

    public function test_formats_amounts_without_the_currency_symbol(): void
    {
        $this->assertSame('1,234,567.89', Money::formatWithoutSymbol(123456789));
        $this->assertSame('+3,486.20', Money::formatWithoutSymbol(348620, signed: true));
        $this->assertSame('−246.50', Money::formatWithoutSymbol(-24650));
        $this->assertSame('0.00', Money::formatWithoutSymbol(0, signed: true));
    }

    public function test_currency_symbols_on_their_own(): void
    {
        $this->assertSame('€', Currency::Eur->symbol());
        $this->assertSame('kr', Currency::Dkk->symbol());
        $this->assertSame('CHF', Currency::Chf->symbol());
    }

    public function test_accepts_stakes_above_zero_with_up_to_two_decimals(): void
    {
        $this->assertTrue(Money::isValidStake('25'));
        $this->assertTrue(Money::isValidStake('0.01'));
        $this->assertTrue(Money::isValidStake('999999999.99'));

        $this->assertFalse(Money::isValidStake('0'));
        $this->assertFalse(Money::isValidStake('0.00'));
        $this->assertFalse(Money::isValidStake('-5'));
        $this->assertFalse(Money::isValidStake('25.505'));
        $this->assertFalse(Money::isValidStake('25,50'));
        $this->assertFalse(Money::isValidStake('1000000000'));
        $this->assertFalse(Money::isValidStake(''));
    }

    public function test_the_stake_problem_names_what_is_wrong_and_agrees_with_the_validity_check(): void
    {
        $this->assertNull(Money::stakeProblem('25'));
        $this->assertNull(Money::stakeProblem('0.01'));
        $this->assertNull(Money::stakeProblem('999999999.99'));

        $this->assertSame('The stake must be above 0.', Money::stakeProblem('0'));
        $this->assertSame('The stake must be above 0.', Money::stakeProblem('0.00'));
        $this->assertSame('The stake can have at most 2 decimals, like 25.50.', Money::stakeProblem('10.555'));
        $this->assertSame('The stake can have at most 2 decimals, like 25.50.', Money::stakeProblem('0.001'));
        $this->assertSame('The stake is too large.', Money::stakeProblem('1000000000'));
        $this->assertSame('Enter the stake as a number, like 25 or 25.50.', Money::stakeProblem('-5'));
        $this->assertSame('Enter the stake as a number, like 25 or 25.50.', Money::stakeProblem('25,50'));
        $this->assertSame('Enter the stake as a number, like 25 or 25.50.', Money::stakeProblem(''));

        foreach (['25', '0', '0.00', '10.555', '1000000000', '-5', '25,50', '', '25.5', '.5', '25.'] as $stake) {
            $this->assertSame(Money::isValidStake($stake), Money::stakeProblem($stake) === null, $stake);
        }
    }

    public function test_names_the_problem_with_a_bankroll_amount(): void
    {
        $this->assertNull(Money::amountProblem('100.50'));
        $this->assertSame('The amount must be above 0.', Money::amountProblem('0'));
        $this->assertSame('The amount can have at most 2 decimals, like 100.50.', Money::amountProblem('10.555'));
        $this->assertSame('The amount is too large.', Money::amountProblem('1000000000'));
        $this->assertSame('Enter the amount as a number, like 100 or 100.50.', Money::amountProblem('ten'));
    }

    public function test_names_the_problem_with_an_amount_paid_which_can_be_zero(): void
    {
        $this->assertNull(Money::paidAmountProblem('0', '42.50'));
        $this->assertSame('The amount paid can have at most 2 decimals, like 42.50.', Money::paidAmountProblem('10.555', '42.50'));
        $this->assertSame('The amount paid is too large.', Money::paidAmountProblem('1000000000000', '42.50'));
        $this->assertSame('Enter the amount paid as a number, like 42.50.', Money::paidAmountProblem('-1', '42.50'));

        foreach (['0', '389.50', '10.555', '999999999999.99', '1000000000000', '-1', '', '.5'] as $amount) {
            $this->assertSame(Money::isValidPayout($amount), Money::paidAmountProblem($amount, '42.50') === null, $amount);
        }
    }

    public function test_validates_payouts_entered_by_hand(): void
    {
        foreach (['0', '0.5', '389.50', '999999999999.99'] as $payout) {
            $this->assertTrue(Money::isValidPayout($payout), $payout);
        }

        foreach (['', '-5', '389.505', '1,000.00', '1000000000000', '1e3', '389.'] as $payout) {
            $this->assertFalse(Money::isValidPayout($payout), $payout);
        }
    }
}
