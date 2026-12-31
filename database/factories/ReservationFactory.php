<?php

namespace Database\Factories;

use App\Enums\ReservationSource;
use App\Models\Reservation;
use App\Models\User;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<Reservation>
 */
class ReservationFactory extends Factory
{
    /**
     * 会員が Web から入れた予約。
     *
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        return [
            'date' => today()->toDateString(),
            'start_time' => '10:00',
            'user_id' => User::factory(),
            'source' => ReservationSource::Web,
        ];
    }

    /** 会員でない人の、電話予約 */
    public function guest(): static
    {
        return $this->state(fn (array $attributes) => [
            'user_id' => null,
            'guest_name' => fake()->name(),
            'guest_phone' => fake()->numerify('090-####-####'),
            'source' => ReservationSource::Phone,
        ]);
    }

    public function canceled(): static
    {
        return $this->state(fn (array $attributes) => ['canceled_at' => now()]);
    }
}
