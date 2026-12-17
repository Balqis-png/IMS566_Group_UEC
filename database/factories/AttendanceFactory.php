<?php

namespace Database\Factories;

use App\Models\Attendance;
use App\Models\Ticket;
use App\Models\User;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<Attendance>
 */
class AttendanceFactory extends Factory
{
    public function definition(): array
    {
        return [
            'ticket_id' => TicketFactory::new(),
            'checked_in_by' => User::factory()->staff(),
            'checked_in_at' => now(),
            'check_in_method' => 'qr_scan',
            'notes' => null,
        ];
    }
}