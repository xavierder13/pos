<?php

namespace Database\Factories;

use App\Models\Location;
use App\Models\Terminal;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<Terminal>
 */
class TerminalFactory extends Factory
{
    /**
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        return [
            'code' => strtoupper(fake()->unique()->bothify('T##??')),
            'name' => 'Till '.fake()->unique()->numberBetween(1, 9999),
            'location_id' => Location::factory()->state(['type' => 'store']),
            'active' => true,
        ];
    }
}
