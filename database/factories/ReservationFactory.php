<?php

namespace Database\Factories;

use App\Models\Reservation;
use App\Models\User;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<Reservation>
 */
class ReservationFactory extends Factory
{
    /**
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        $startsAt = fake()->dateTimeBetween('now', '+2 weeks');

        return [
            'user_id' => User::factory(),
            'starts_at' => $startsAt,
            'ends_at' => (clone $startsAt)->modify('+3 hours'),
            'description' => fake()->optional()->sentence(),
            'urgency' => fake()->boolean(25) ? Reservation::URGENCY_HIGH : Reservation::URGENCY_NORMAL,
            'all_day' => false,
        ];
    }

    /**
     * Een reservering voor de hele dag.
     */
    public function allDay(): static
    {
        return $this->state(fn (array $attributes) => [
            'all_day' => true,
            'starts_at' => ($starts = fake()->dateTimeBetween('now', '+2 weeks'))->format('Y-m-d 00:00:00'),
            'ends_at' => $starts->format('Y-m-d 23:59:59'),
        ]);
    }
}
