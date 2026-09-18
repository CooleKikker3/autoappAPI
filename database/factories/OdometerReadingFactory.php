<?php

namespace Database\Factories;

use App\Models\OdometerReading;
use App\Models\User;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<OdometerReading>
 */
class OdometerReadingFactory extends Factory
{
    /**
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        return [
            'user_id' => User::factory(),
            'kilometers' => fake()->numberBetween(60000, 90000),
        ];
    }
}
