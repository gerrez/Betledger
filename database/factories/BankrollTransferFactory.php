<?php

namespace Database\Factories;

use App\Models\BankrollTransfer;
use App\Models\Bookmaker;
use App\Models\User;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<BankrollTransfer>
 */
class BankrollTransferFactory extends Factory
{
    /**
     * Define the model's default state: 100.00 between two new EUR bookmakers of the same
     * user, dated today.
     *
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        return [
            'user_id' => User::factory(),
            'from_bookmaker_id' => fn (array $attributes) => Bookmaker::factory()->create(['user_id' => $attributes['user_id']])->id,
            'to_bookmaker_id' => fn (array $attributes) => Bookmaker::factory()->create(['user_id' => $attributes['user_id']])->id,
            'amount_out' => 10000,
            'currency_out' => fn (array $attributes) => Bookmaker::findOrFail($attributes['from_bookmaker_id'])->currency,
            'amount_in' => fn (array $attributes) => $attributes['amount_out'],
            'currency_in' => fn (array $attributes) => Bookmaker::findOrFail($attributes['to_bookmaker_id'])->currency,
            'occurred_on' => today()->toDateString(),
            'note' => null,
        ];
    }

    /**
     * A transfer between two accounts of the same user, in their currencies: `$amountOut`
     * leaves the first, `$amountIn` (the same amount when null) reaches the second.
     */
    public function between(Bookmaker $from, Bookmaker $to, int $amountOut = 10000, ?int $amountIn = null): static
    {
        return $this->state(fn (array $attributes) => [
            'user_id' => $from->user_id,
            'from_bookmaker_id' => $from->id,
            'to_bookmaker_id' => $to->id,
            'amount_out' => $amountOut,
            'currency_out' => $from->currency,
            'amount_in' => $amountIn ?? $amountOut,
            'currency_in' => $to->currency,
        ]);
    }
}
