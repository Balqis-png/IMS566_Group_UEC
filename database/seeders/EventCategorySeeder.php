<?php

namespace Database\Seeders;

use App\Models\EventCategory;
use Illuminate\Database\Seeder;

class EventCategorySeeder extends Seeder
{
    public function run(): void
    {
        $categories = [
            ['name' => 'Academic',          'slug' => 'academic',          'description' => 'Academic talks, colloquiums, and faculty-driven learning sessions.', 'icon' => 'academic-cap'],
            ['name' => 'Career',            'slug' => 'career',            'description' => 'Career fairs, resume clinics, mock interviews, and industry networking.', 'icon' => 'briefcase'],
            ['name' => 'Workshop',          'slug' => 'workshop',          'description' => 'Hands-on training sessions and practical skills workshops.', 'icon' => 'wrench-screwdriver'],
            ['name' => 'Seminar',           'slug' => 'seminar',           'description' => 'Knowledge-sharing seminars, forums, and panel discussions.', 'icon' => 'presentation-chart-line'],
            ['name' => 'Sports',            'slug' => 'sports',            'description' => 'Athletic tournaments, recreational activities, and fitness events.', 'icon' => 'trophy'],
            ['name' => 'Cultural',          'slug' => 'cultural',          'description' => 'Arts, heritage showcases, and cultural celebrations.', 'icon' => 'globe-asia-australia'],
            ['name' => 'Competition',       'slug' => 'competition',       'description' => 'Hackathons, debates, innovation challenges, and contests.', 'icon' => 'sparkles'],
            ['name' => 'Community Service', 'slug' => 'community-service', 'description' => 'Volunteering, outreach, and CSR initiatives.', 'icon' => 'heart'],
            ['name' => 'Entertainment',     'slug' => 'entertainment',     'description' => 'Concerts, campus festivals, and student showcases.', 'icon' => 'musical-note'],
            ['name' => 'Leadership',        'slug' => 'leadership',        'description' => 'Student leadership camps, governance briefings, and mentoring.', 'icon' => 'user-group'],
        ];

        foreach ($categories as $category) {
            EventCategory::updateOrCreate(
                ['slug' => $category['slug']],
                [
                    'name' => $category['name'],
                    'description' => $category['description'],
                    'icon' => $category['icon'],
                ]
            );
        }
    }
}