<?php

namespace Database\Factories;

use App\Models\Event;
use App\Models\EventApproval;
use App\Models\User;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<EventApproval>
 */
class EventApprovalFactory extends Factory
{
    public function definition(): array
    {
        return [
            'event_id' => EventFactory::new(),
            'reviewed_by' => User::factory()->staff(),
            'action' => 'submitted',
            'remarks' => fake()->sentence(),
        ];
    }
}