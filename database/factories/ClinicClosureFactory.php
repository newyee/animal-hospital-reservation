<?php

namespace Database\Factories;

use App\Models\ClinicClosure;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<ClinicClosure>
 */
class ClinicClosureFactory extends Factory
{
    /**
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        return [
            'date' => today()->toDateString(),
            'reason' => null,
        ];
    }
}
