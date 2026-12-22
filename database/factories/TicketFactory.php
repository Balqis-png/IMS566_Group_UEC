<?php

namespace Database\Factories;

use App\Models\Registration;
use App\Models\Ticket;
use Illuminate\Database\Eloquent\Factories\Factory;
use Illuminate\Support\Str;

/**
 * @extends Factory<Ticket>
 */
class TicketFactory extends Factory
{
    public function definition(): array
    {
        return [
            'registration_id' => RegistrationFactory::new(),
            'ticket_code' => 'UEC-TST-' . strtoupper(Str::random(10)),
            'qr_payload' => hash('sha256', Str::uuid()->toString()),
            'status' => 'valid',
            'issued_at' => now(),
        ];
    }
}