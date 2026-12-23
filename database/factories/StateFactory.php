<?php

namespace Database\Factories;

use App\Models\State;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<State>
 */
class StateFactory extends Factory
{
    public function definition(): array
    {
        // Uses "T" + 4 random chars to avoid colliding with the 13 seeded UiTM state codes.
        $code = strtoupper('T' . fake()->unique()->lexify('????'));

        return [
            'name' => 'Test State ' . $code,
            'code' => $code,
            'hex_color' => strtoupper(fake()->hexColor()),
        ];
    }
}