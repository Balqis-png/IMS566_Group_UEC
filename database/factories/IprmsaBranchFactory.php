<?php

namespace Database\Factories;

use App\Models\IprmsaBranch;
use App\Models\State;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<IprmsaBranch>
 */
class IprmsaBranchFactory extends Factory
{
    public function definition(): array
    {
        $suffix = strtoupper(fake()->unique()->lexify('????'));

        return [
            'state_id' => StateFactory::new(),
            'name' => 'IPRMSA Test Branch ' . $suffix,
            'code' => 'IPRMSA-T-' . $suffix,
            'description' => fake()->sentence(),
            'logo_path' => null,
            'is_active' => true,
        ];
    }
}