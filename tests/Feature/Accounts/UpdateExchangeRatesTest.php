<?php

namespace Tests\Feature\Accounts;

use App\Console\Commands\UpdateExchangeRates;
use App\Domain\Currency;
use App\Models\Bet;
use App\Models\Bookmaker;
use App\Models\User;
use Illuminate\Console\Scheduling\Event;
use Illuminate\Console\Scheduling\Schedule;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\Client\Request;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Sleep;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\TestCase;

class UpdateExchangeRatesTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();

        Http::preventStrayRequests();
        Sleep::fake();
    }

    public function test_it_sets_each_accounts_rate_in_its_owners_base_currency(): void
    {
        $this->fakeRates();
        $euroUser = User::factory()->create();
        $danishUser = User::factory()->create(['base_currency' => Currency::Dkk]);

        $british = Bookmaker::factory()->for($euroUser)->inCurrency(Currency::Gbp, '1.1')->create();
        $inactive = Bookmaker::factory()->for($euroUser)->inactive()->inCurrency(Currency::Dkk, '0.1')->create();
        $wallet = Bookmaker::factory()->for($euroUser)->wallet()->inCurrency(Currency::Usd, '1')->create();
        $euros = Bookmaker::factory()->for($euroUser)->create();
        $britishInDenmark = Bookmaker::factory()->for($danishUser)->inCurrency(Currency::Gbp, '8')->create();
        $eurosInDenmark = Bookmaker::factory()->for($danishUser)->inCurrency(Currency::Eur, '7')->create();

        $this->artisan('rates:update')->assertSuccessful();

        $this->assertRate('1.17647059', '2026-12-24', $british);
        $this->assertRate('0.13404826', '2026-12-24', $inactive);
        $this->assertRate('0.92319055', '2026-12-24', $wallet);
        $this->assertRate('1.00000000', null, $euros);
        $this->assertRate('8.77647059', '2026-12-24', $britishInDenmark);
        $this->assertRate('7.46000000', '2026-12-24', $eurosInDenmark);
    }

    public function test_the_request_only_asks_for_the_days_file(): void
    {
        $this->fakeRates();

        $this->artisan('rates:update')->assertSuccessful();

        Http::assertSentCount(1);
        Http::assertSent(fn (Request $request): bool => $request->method() === 'GET'
            && $request->url() === UpdateExchangeRates::URL
            && $request->body() === ''
            && ! $request->hasHeader('Authorization')
            && ! $request->hasHeader('Cookie'));
    }

    public function test_an_unticked_account_keeps_its_typed_rate(): void
    {
        $this->fakeRates();
        $account = Bookmaker::factory()->inCurrency(Currency::Gbp, '1.1')->create(['rate_updates_automatically' => false]);

        $this->artisan('rates:update')->assertSuccessful();

        $this->assertRate('1.10000000', null, $account);
    }

    public function test_a_currency_the_ecb_does_not_list_keeps_its_typed_rate(): void
    {
        $this->fakeRates();
        // The fixture lists neither CHF nor NOK: unlisted as the account's currency, and
        // as the base currency.
        $swiss = Bookmaker::factory()->inCurrency(Currency::Chf, '1.05')->create();
        $norwegianUser = User::factory()->create(['base_currency' => Currency::Nok]);
        $british = Bookmaker::factory()->for($norwegianUser)->inCurrency(Currency::Gbp, '13.5')->create();

        $this->artisan('rates:update')->assertSuccessful();

        $this->assertRate('1.05000000', null, $swiss);
        $this->assertRate('13.50000000', null, $british);
    }

    /**
     * @return array<string, array{string, int}>
     */
    public static function failedFetches(): array
    {
        return [
            'a server error' => ['Server error', 500],
            'not found' => ['Not found', 404],
            'a page that is not the rates' => ['<html><body>Maintenance</body></html>', 200],
            'an empty answer' => ['', 200],
        ];
    }

    #[DataProvider('failedFetches')]
    public function test_a_failed_fetch_keeps_the_last_rate(string $body, int $status): void
    {
        Http::fake([UpdateExchangeRates::URL => Http::response($body, $status)]);
        $account = Bookmaker::factory()->inCurrency(Currency::Gbp, '1.1')->create(['rate_updated_on' => '2026-12-23']);

        $this->artisan('rates:update')->assertFailed();

        $this->assertRate('1.10000000', '2026-12-23', $account);
    }

    public function test_a_connection_that_fails_keeps_the_last_rate(): void
    {
        Http::fake([UpdateExchangeRates::URL => Http::failedConnection()]);
        $account = Bookmaker::factory()->inCurrency(Currency::Gbp, '1.1')->create();

        $this->artisan('rates:update')->assertFailed();

        $this->assertRate('1.10000000', null, $account);
    }

    public function test_a_day_without_a_new_rate_keeps_the_rate_and_its_date(): void
    {
        $this->fakeRates();
        $account = Bookmaker::factory()->inCurrency(Currency::Gbp, '1.1')->create();

        $this->artisan('rates:update')->assertSuccessful();
        $this->travel(1)->days();
        $this->artisan('rates:update')->assertSuccessful();

        $this->assertRate('1.17647059', '2026-12-24', $account);
    }

    public function test_saved_bets_keep_the_rate_they_were_saved_with(): void
    {
        $this->fakeRates();
        $account = Bookmaker::factory()->inCurrency(Currency::Gbp, '1.1')->create();
        $bet = Bet::factory()->forBookmaker($account)->create();
        $before = $bet->refresh()->getAttributes();

        $this->artisan('rates:update')->assertSuccessful();

        $this->assertSame($before, $bet->refresh()->getAttributes());
        $this->assertSame('1.10000000', $bet->exchange_rate);
    }

    public function test_it_runs_once_a_day_after_the_ecb_publishes(): void
    {
        $event = collect(app(Schedule::class)->events())
            ->first(fn (Event $event): bool => str_contains((string) $event->command, 'rates:update'));

        $this->assertNotNull($event);
        $this->assertSame('0 17 * * *', $event->expression);
        $this->assertSame('Europe/Berlin', $event->timezone);
    }

    private function fakeRates(): void
    {
        Http::fake([UpdateExchangeRates::URL => Http::response((string) file_get_contents(base_path('tests/Fixtures/ecb/eurofxref-daily.xml')))]);
    }

    private function assertRate(string $rate, ?string $date, Bookmaker $account): void
    {
        $account->refresh();

        $this->assertSame($rate, $account->exchange_rate);
        $this->assertSame($date, $account->rate_updated_on?->toDateString());
    }
}
