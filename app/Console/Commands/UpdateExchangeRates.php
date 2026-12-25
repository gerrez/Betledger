<?php

namespace App\Console\Commands;

use App\Domain\Currency;
use App\Domain\EcbRates;
use App\Models\Bookmaker;
use App\Models\User;
use Illuminate\Console\Command;
use Illuminate\Http\Client\HttpClientException;
use Illuminate\Support\Facades\Http;
use InvalidArgumentException;

/**
 * Sets the rate of every account that updates automatically from the European Central
 * Bank's free reference rates (4.7). The request carries no user data: it only fetches the
 * day's file. It runs for all users at once, each account against its owner's base
 * currency; saved bets keep the rate they were saved with.
 */
class UpdateExchangeRates extends Command
{
    public const URL = 'https://www.ecb.europa.eu/stats/eurofxref/eurofxref-daily.xml';

    /**
     * @var string
     */
    protected $signature = 'rates:update';

    /**
     * @var string
     */
    protected $description = 'Update account exchange rates from the European Central Bank';

    public function handle(): int
    {
        try {
            $rates = EcbRates::fromXml(Http::timeout(30)->retry(3, 1000)->get(self::URL)->throw()->body());
        } catch (HttpClientException|InvalidArgumentException $exception) {
            report($exception);
            $this->error('Could not get the rates, so every account keeps the one it has. '.$exception->getMessage());

            return self::FAILURE;
        }

        $updated = 0;

        foreach (Currency::cases() as $base) {
            foreach (Currency::cases() as $currency) {
                // An account in the base currency has the fixed rate of 1.
                $rate = $currency === $base ? null : $rates->crossRate($currency, $base);

                if ($rate === null) {
                    continue;
                }

                // One statement per pair, so an account the user unticks or changes while
                // this runs is not overwritten with a rate read before the change.
                $updated += Bookmaker::query()
                    ->where('rate_updates_automatically', true)
                    ->where('currency', $currency)
                    ->whereIn('user_id', User::query()->select('id')->where('base_currency', $base))
                    ->update(['exchange_rate' => $rate, 'rate_updated_on' => $rates->date]);
            }
        }

        $this->info("Set {$updated} account rate(s) from the ECB rates of {$rates->date}.");

        return self::SUCCESS;
    }
}
