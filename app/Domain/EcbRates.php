<?php

namespace App\Domain;

use DOMDocument;
use InvalidArgumentException;

/**
 * The European Central Bank's daily euro reference rates: how many units of each currency
 * 1 EUR buys, on one date. The file is outside data: only supported currencies with a
 * positive decimal rate are read, and a document with a DOCTYPE (which could declare
 * entities) is refused.
 */
final class EcbRates
{
    private const NAMESPACE = 'http://www.ecb.int/vocabulary/2002-08-01/eurofxref';

    /**
     * @param  string  $date  Y-m-d, the day the rates are for
     * @param  array<string, string>  $perEuro  rate per currency code, EUR included
     */
    private function __construct(
        public readonly string $date,
        private readonly array $perEuro,
    ) {}

    /**
     * Read the ECB's `eurofxref-daily.xml`.
     *
     * @throws InvalidArgumentException when it isn't that file, or holds no usable rate
     */
    public static function fromXml(string $xml): self
    {
        $document = new DOMDocument;
        $previous = libxml_use_internal_errors(true);

        try {
            $loaded = $xml !== '' && $document->loadXML($xml, LIBXML_NONET);
        } finally {
            libxml_clear_errors();
            libxml_use_internal_errors($previous);
        }

        if (! $loaded || $document->doctype !== null) {
            throw new InvalidArgumentException('The ECB rates are not a plain XML document.');
        }

        $dates = [];
        $perEuro = [];

        foreach ($document->getElementsByTagNameNS(self::NAMESPACE, 'Cube') as $cube) {
            if ($cube->hasAttribute('time')) {
                $dates[] = $cube->getAttribute('time');
            }

            $currency = Currency::tryFrom($cube->getAttribute('currency'));
            $rate = $cube->getAttribute('rate');

            if ($currency !== null && ExchangeRate::isValid($rate)) {
                $perEuro[$currency->value] = $rate;
            }
        }

        // The daily file holds one day; more would mix the rates of different days.
        if (count($dates) !== 1 || ! self::isDate($dates[0])) {
            throw new InvalidArgumentException('The ECB rates have no single date.');
        }

        if ($perEuro === []) {
            throw new InvalidArgumentException('The ECB rates list no supported currency.');
        }

        // The euro is what the others are quoted against, so the file doesn't list it.
        $perEuro[Currency::Eur->value] = '1';

        return new self($dates[0], $perEuro);
    }

    /**
     * How many units of `$to` 1 unit of `$from` is worth (the account's exchange rate,
     * when `$to` is the base currency), going via EUR and rounded half up to 8 decimals.
     * Null when either currency isn't listed, or the result doesn't fit a rate column.
     */
    public function crossRate(Currency $from, Currency $to): ?string
    {
        $fromPerEuro = $this->perEuro[$from->value] ?? null;
        $toPerEuro = $this->perEuro[$to->value] ?? null;

        if ($fromPerEuro === null || $toPerEuro === null) {
            return null;
        }

        $rate = Decimal::round(Decimal::divide($toPerEuro, $fromPerEuro), 8);

        return ExchangeRate::isValid($rate) ? $rate : null;
    }

    private static function isDate(string $date): bool
    {
        return preg_match('/^(\d{4})-(\d{2})-(\d{2})$/', $date, $parts) === 1
            && checkdate((int) $parts[2], (int) $parts[3], (int) $parts[1]);
    }
}
