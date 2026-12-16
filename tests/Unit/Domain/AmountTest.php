<?php

namespace Tests\Unit\Domain;

use App\Domain\Amount;
use App\Domain\Currency;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

class AmountTest extends TestCase
{
    /**
     * @return array<string, array{Currency, string, string}>
     */
    public static function currencies(): array
    {
        return [
            'AUD' => [Currency::Aud, '+A$1,234.56', '−A$1,234.56'],
            'CAD' => [Currency::Cad, '+C$1,234.56', '−C$1,234.56'],
            'CHF' => [Currency::Chf, '+CHF 1,234.56', '−CHF 1,234.56'],
            'CZK' => [Currency::Czk, '+1,234.56 Kč', '−1,234.56 Kč'],
            'DKK' => [Currency::Dkk, '+1,234.56 kr', '−1,234.56 kr'],
            'EUR' => [Currency::Eur, '+€1,234.56', '−€1,234.56'],
            'GBP' => [Currency::Gbp, '+£1,234.56', '−£1,234.56'],
            'NOK' => [Currency::Nok, '+1,234.56 kr', '−1,234.56 kr'],
            'NZD' => [Currency::Nzd, '+NZ$1,234.56', '−NZ$1,234.56'],
            'PLN' => [Currency::Pln, '+1,234.56 zł', '−1,234.56 zł'],
            'SEK' => [Currency::Sek, '+1,234.56 kr', '−1,234.56 kr'],
            'USD' => [Currency::Usd, '+$1,234.56', '−$1,234.56'],
        ];
    }

    #[DataProvider('currencies')]
    public function test_every_supported_currency_puts_its_symbol_in_its_own_place(Currency $currency, string $profit, string $loss): void
    {
        $this->assertSame($profit, Amount::of(123456, $currency, signed: true)->text);
        $this->assertSame($loss, Amount::of(-123456, $currency, signed: true)->text);
    }

    public function test_the_symbol_test_covers_every_supported_currency(): void
    {
        $this->assertSame(array_column(Currency::cases(), 'value'), array_keys(self::currencies()));
    }

    public function test_a_signed_amount_has_a_sign_and_the_profit_or_loss_tone(): void
    {
        $this->assertSame(['+€0.01', 'profit'], $this->shown(Amount::of(1, Currency::Eur, signed: true)));
        $this->assertSame(['−€0.01', 'loss'], $this->shown(Amount::of(-1, Currency::Eur, signed: true)));
        $this->assertSame(['€0.00', 'even'], $this->shown(Amount::of(0, Currency::Eur, signed: true)));
    }

    public function test_an_unsigned_amount_has_no_plus_and_no_tone(): void
    {
        $this->assertSame(['€1,492.00', 'even'], $this->shown(Amount::of(149200, Currency::Eur)));
        $this->assertSame(['−€5.00', 'even'], $this->shown(Amount::of(-500, Currency::Eur)));
    }

    public function test_an_amount_can_leave_out_the_symbol(): void
    {
        $this->assertSame(['+1,492.00', 'profit'], $this->shown(Amount::of(149200, Currency::Dkk, signed: true, withSymbol: false)));
        $this->assertSame(['61,240.00', 'even'], $this->shown(Amount::of(6124000, Currency::Dkk, withSymbol: false)));
    }

    public function test_an_amount_in_another_currency_shows_the_base_amount_rounded_half_up(): void
    {
        // 100.00 kr at 0.13405 = €13.405, rounded half up to €13.41.
        $stake = Amount::of(10000, Currency::Dkk)->inBase('0.13405000', Currency::Eur);

        $this->assertSame('100.00 kr', $stake->text);
        $this->assertSame('≈ €13.41', $stake->inBase);
    }

    public function test_a_converted_profit_or_loss_keeps_its_sign_and_rounds_away_from_zero(): void
    {
        $this->assertSame('≈ +€13.41', Amount::of(10000, Currency::Dkk, signed: true)->inBase('0.13405', Currency::Eur)->inBase);
        $this->assertSame('≈ −€13.41', Amount::of(-10000, Currency::Dkk, signed: true)->inBase('0.13405', Currency::Eur)->inBase);
        $this->assertSame('loss', Amount::of(-10000, Currency::Dkk, signed: true)->inBase('0.13405', Currency::Eur)->tone);
    }

    public function test_an_amount_in_the_base_currency_shows_no_base_amount(): void
    {
        $this->assertNull(Amount::of(10000, Currency::Eur)->inBase('1', Currency::Eur)->inBase);
    }

    /**
     * @return array{string, string}
     */
    private function shown(Amount $amount): array
    {
        return [$amount->text, $amount->tone];
    }
}
