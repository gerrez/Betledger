<?php

namespace Tests\Feature;

use App\Domain\Amount;
use App\Domain\Currency;
use Tests\TestCase;

class MoneyComponentTest extends TestCase
{
    public function test_a_profit_is_green_and_a_loss_red(): void
    {
        $this->blade('<x-money :amount="$amount" class="font-semibold" />', ['amount' => Amount::of(4750, Currency::Eur, signed: true)])
            ->assertSee('<span class="whitespace-nowrap tabular-nums text-profit font-semibold">+€47.50</span>', false);

        $this->blade('<x-money :amount="$amount" />', ['amount' => Amount::of(-4750, Currency::Eur, signed: true)])
            ->assertSee('<span class="whitespace-nowrap tabular-nums text-loss">−€47.50</span>', false);
    }

    public function test_an_amount_that_is_not_a_profit_or_loss_keeps_the_text_colour(): void
    {
        $this->blade('<x-money :amount="$amount" />', ['amount' => Amount::of(4750, Currency::Eur)])
            ->assertSee('<span class="whitespace-nowrap tabular-nums">€47.50</span>', false)
            ->assertDontSee('≈');
    }

    public function test_an_amount_in_another_currency_is_followed_by_the_base_amount(): void
    {
        $this->blade('<x-money :amount="$amount" />', ['amount' => Amount::of(-10000, Currency::Dkk, signed: true)->inBase('0.1341', Currency::Eur)])
            ->assertSeeInOrder(['−100.00 kr', '≈ −€13.41']);
    }
}
