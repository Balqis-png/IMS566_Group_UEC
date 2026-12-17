<?php

namespace Database\Factories;

use App\Models\Campus;
use App\Models\State;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<Campus>
 */
class CampusFactory extends Factory
{
    public function definition(): array
    {
        $code = strtoupper('TST-' . fake()->unique()->lexify('?????'));

        return [
            'state_id' => StateFactory::new(),
            'name' => 'UiTM Test Campus ' . $code,
            'code' => $code,
            'address' => fake()->address(),
            'city' => fake()->city(),
            'is_main_campus' => false,
        ];
    }

    public function main(): static
    {
        return $this->state(fn () => ['is_main_campus' => true]);
    }
}