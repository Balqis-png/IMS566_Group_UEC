<?php

namespace Database\Factories;

use App\Models\GoogleCalendarConnection;
use App\Models\User;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<GoogleCalendarConnection>
 */
class GoogleCalendarConnectionFactory extends Factory
{
    public function definition(): array
    {
        return [
            'user_id' => User::factory()->student(),
            'google_email' => fake()->unique()->safeEmail(),
            'calendar_id' => 'primary',
            'access_token' => 'DUMMY_TEST_ACCESS_TOKEN',
            'refresh_token' => 'DUMMY_TEST_REFRESH_TOKEN',
            'token_expires_at' => now()->addHour(),
            'is_sync_enabled' => true,
        ];
    }
}