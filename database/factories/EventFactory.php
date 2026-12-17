<?php

namespace Database\Factories;

use App\Models\Event;
use App\Models\EventCategory;
use App\Models\IprmsaBranch;
use App\Models\User;
use Illuminate\Database\Eloquent\Factories\Factory;
use Illuminate\Support\Str;

/**
 * @extends Factory<Event>
 */
class EventFactory extends Factory
{
    public function definition(): array
    {
        $title = fake()->sentence(4);
        $start = now()->addDays(fake()->numberBetween(7, 45))->setTime(9, 0);

        return [
            'branch_id' => IprmsaBranchFactory::new(),
            'campus_id' => null,
            'category_id' => EventCategoryFactory::new(),
            'created_by' => User::factory()->staff(),
            'title' => $title,
            'slug' => Str::slug($title) . '-' . strtolower(Str::random(6)),
            'description' => fake()->paragraphs(2, true),
            'venue' => 'Dewan Ujian ' . fake()->buildingNumber(),
            'start_datetime' => $start,
            'end_datetime' => (clone $start)->addHours(4),
            'registration_deadline' => (clone $start)->subDays(2),
            'capacity' => 50,
            'visibility' => 'public',
            'status' => 'draft',
            'approval_status' => 'pending',
            'approved_by' => null,
            'approved_at' => null,
        ];
    }

    public function publishedApproved(?User $approver = null): static
    {
        return $this->state(fn () => [
            'status' => 'published',
            'approval_status' => 'approved',
            'approved_by' => $approver?->id ?? User::factory()->staff(),
            'approved_at' => now(),
        ]);
    }
}