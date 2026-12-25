<?php

namespace Tests\Unit\Domain;

use App\Domain\Currency;
use App\Domain\EcbRates;
use InvalidArgumentException;
use PHPUnit\Framework\Attributes\TestWith;
use PHPUnit\Framework\TestCase;

class EcbRatesTest extends TestCase
{
    #[TestWith([Currency::Gbp, Currency::Eur, '1.17647059'], 'to EUR, rounded up')]
    #[TestWith([Currency::Dkk, Currency::Eur, '0.13404826'], 'a small rate to EUR')]
    #[TestWith([Currency::Eur, Currency::Dkk, '7.46000000'], 'from EUR')]
    #[TestWith([Currency::Gbp, Currency::Dkk, '8.77647059'], 'via EUR, rounded up')]
    #[TestWith([Currency::Dkk, Currency::Gbp, '0.11394102'], 'via EUR, rounded down')]
    public function test_it_crosses_the_rates_via_the_euro(Currency $from, Currency $to, string $rate): void
    {
        $this->assertSame($rate, $this->fixture()->crossRate($from, $to));
    }

    public function test_a_half_is_rounded_up_at_the_eighth_decimal(): void
    {
        // 0.00000001 / 2 = 0.000000005, exactly half of the last decimal.
        $rates = $this->rates(['GBP' => '2', 'DKK' => '0.00000001']);

        $this->assertSame('0.00000001', $rates->crossRate(Currency::Gbp, Currency::Dkk));
    }

    public function test_a_rate_that_does_not_fit_the_column_is_not_given(): void
    {
        $rates = $this->rates(['GBP' => '0.00000001', 'DKK' => '9999999999', 'SEK' => '4']);

        // Too large, and so small that it rounds to 0.
        $this->assertNull($rates->crossRate(Currency::Gbp, Currency::Dkk));
        $this->assertNull($this->rates(['GBP' => '4', 'DKK' => '0.00000001'])->crossRate(Currency::Gbp, Currency::Dkk));
    }

    public function test_it_reads_the_date(): void
    {
        $this->assertSame('2026-12-24', $this->fixture()->date);
    }

    public function test_a_currency_the_file_does_not_list_has_no_rate(): void
    {
        $this->assertNull($this->fixture()->crossRate(Currency::Chf, Currency::Eur));
        $this->assertNull($this->fixture()->crossRate(Currency::Gbp, Currency::Nok));
    }

    #[TestWith(['0'])]
    #[TestWith(['-1.5'])]
    #[TestWith(['1e3'])]
    #[TestWith(['7,46'])]
    #[TestWith(['N/A'])]
    #[TestWith(['7.46&#10;'], 'trailing newline')]
    #[TestWith([''])]
    public function test_a_rate_that_is_not_a_positive_decimal_is_skipped(string $rate): void
    {
        $rates = $this->rates(['GBP' => $rate, 'DKK' => '7.46']);

        $this->assertNull($rates->crossRate(Currency::Gbp, Currency::Eur));
        $this->assertSame('7.46000000', $rates->crossRate(Currency::Eur, Currency::Dkk));
    }

    public function test_the_euro_is_always_worth_one_euro(): void
    {
        $rates = $this->rates(['EUR' => '2', 'DKK' => '7.46']);

        $this->assertSame('7.46000000', $rates->crossRate(Currency::Eur, Currency::Dkk));
    }

    #[TestWith([''], 'empty')]
    #[TestWith(['not xml'], 'plain text')]
    #[TestWith(['<html><body>Down for maintenance</body></html>'], 'another page')]
    #[TestWith(['<?xml version="1.0"?><!DOCTYPE x [<!ENTITY a "7.46">]><x xmlns="http://www.ecb.int/vocabulary/2002-08-01/eurofxref"><Cube time="2026-12-24"><Cube currency="DKK" rate="&a;"/></Cube></x>'], 'with a DOCTYPE')]
    #[TestWith(['<x xmlns="http://www.ecb.int/vocabulary/2002-08-01/eurofxref"><Cube currency="DKK" rate="7.46"/></x>'], 'no date')]
    #[TestWith(['<x xmlns="http://www.ecb.int/vocabulary/2002-08-01/eurofxref"><Cube time="2026-02-30"><Cube currency="DKK" rate="7.46"/></Cube></x>'], 'a date that does not exist')]
    #[TestWith(['<x xmlns="http://www.ecb.int/vocabulary/2002-08-01/eurofxref"><Cube time="2026-12-24"><Cube currency="DKK" rate="7.46"/></Cube><Cube time="2026-12-23"/></x>'], 'two days')]
    #[TestWith(['<x xmlns="http://www.ecb.int/vocabulary/2002-08-01/eurofxref"><Cube time="2026-12-24"><Cube currency="JPY" rate="161.45"/></Cube></x>'], 'no supported currency')]
    public function test_it_refuses_anything_that_is_not_the_daily_rates(string $xml): void
    {
        $this->expectException(InvalidArgumentException::class);

        EcbRates::fromXml($xml);
    }

    private function fixture(): EcbRates
    {
        return EcbRates::fromXml((string) file_get_contents(__DIR__.'/../../Fixtures/ecb/eurofxref-daily.xml'));
    }

    /**
     * @param  array<string, string>  $perEuro
     */
    private function rates(array $perEuro): EcbRates
    {
        $cubes = '';

        foreach ($perEuro as $currency => $rate) {
            $cubes .= "<Cube currency=\"{$currency}\" rate=\"{$rate}\"/>";
        }

        return EcbRates::fromXml('<x xmlns="http://www.ecb.int/vocabulary/2002-08-01/eurofxref"><Cube time="2026-12-24">'.$cubes.'</Cube></x>');
    }
}
