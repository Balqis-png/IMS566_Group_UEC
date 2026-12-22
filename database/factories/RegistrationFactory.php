<?php

namespace Database\Factories;

use App\Models\Event;
use App\Models\Registration;
use App\Models\User;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<Registration>
 */
class RegistrationFactory extends Factory
{
    public function definition(): array
    {
        return [
            'event_id' => EventFactory::new(),
            'user_id' => null,
            'participant_name' => fake()->name(),
            'participant_email' => fake()->unique()->safeEmail(),
            'participant_phone' => '01' . fake()->numerify('#-#######'),
            'participant_type' => 'public',
            'uitm_id' => null,
            'organization_faculty' => fake()->company(),
            'status' => 'confirmed',
            'registered_at' => now(),
        ];
    }

    public function uitmStudent(?User $user = null): static
    {
        return $this->state(function () use ($user) {
            $student = $user ?? User::factory()->student()->create();

            return [
                'user_id' => $student->id,
                'participant_name' => $student->name,
                'participant_email' => $student->email,
                'participant_phone' => $student->phone_number ?? '010-0000000',
                'participant_type' => 'uitm_student',
                'uitm_id' => $student->uitm_id,
                'organization_faculty' => 'Test Faculty',
            ];
        });
    }

    public function publicParticipant(): static
    {
        return $this->state(fn () => [
            'user_id' => null,
            'participant_type' => 'public',
            'uitm_id' => null,
        ]);
    }
}