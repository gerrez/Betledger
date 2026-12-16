<?php

namespace Database\Factories;

use App\Models\Bet;
use App\Models\PartialCashOut;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * A partial cash out of an open bet. It doesn't settle the bet again: prefer
 * BetFactory::partlyCashedOut(), which does.
 *
 * @extends Factory<PartialCashOut>
 */
class PartialCashOutFactory extends Factory
{
    /**
     * Define the model's default state: 20.00 paid for 25.00 of the stake, now.
     *
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        return [
            'bet_id' => Bet::factory()->state(['stake' => 10000]),
            'user_id' => fn (array $attributes) => Bet::findOrFail($attributes['bet_id'])->user_id,
            'amount' => 2000,
            'stake' => 2500,
            'cashed_out_at' => now(),
        ];
    }
}
