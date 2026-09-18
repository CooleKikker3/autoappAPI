<?php

namespace Database\Factories;

use App\Models\FuelUp;
use App\Models\User;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<FuelUp>
 */
class FuelUpFactory extends Factory
{
    /**
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        return [
            'user_id' => User::factory(),
            'amount_cents' => fake()->numberBetween(3000, 8000),
            'kilometers' => fake()->numberBetween(200, 600),
        ];
    }
}
