<?php

namespace Tests\Feature;

use App\Models\BranchMember;
use App\Models\Event;
use App\Models\Registration;
use App\Models\Role;
use App\Models\User;
use App\Services\EventManagementService;
use App\Services\EventTimezoneService;
use Carbon\CarbonImmutable;
use Database\Factories\EventFactory;
use Database\Factories\IprmsaBranchFactory;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class EventTimezoneTest extends TestCase
{
    use RefreshDatabase;

    public function test_malaysia_local_input_round_trips_to_utc_storage_and_local_display(): void
    {
        $timezones = app(EventTimezoneService::class);
        $storedUtc = $timezones->fromLocalInput('2027-02-15T09:00');

        $this->assertSame('2027-02-15 01:00:00', $storedUtc?->format('Y-m-d H:i:s'));
        $this->assertSame('UTC', $storedUtc?->getTimezone()->getName());
        $this->assertSame('2027-02-15 09:00:00', $timezones->toMalaysiaTime($storedUtc)?->format('Y-m-d H:i:s'));
        $this->assertSame('2027-02-15 01:00:00', $timezones->toUtc($timezones->toMalaysiaTime($storedUtc))?->format('Y-m-d H:i:s'));
        $this->assertSame('2027-02-15T01:00:00+00:00', $timezones->toUtcIso8601($storedUtc));
    }

    public function test_local_input_conversion_handles_midnight_month_and_year_boundaries(): void
    {
        $timezones = app(EventTimezoneService::class);

        $this->assertSame(
            '2026-12-31 16:15:00',
            $timezones->fromLocalInput('2027-01-01T00:15')?->format('Y-m-d H:i:s'),
        );
        $this->assertSame(
            '2027-02-28 16:30:00',
            $timezones->fromLocalInput('2027-03-01T00:30')?->format('Y-m-d H:i:s'),
        );
        $this->assertSame(
            '2028-01-01 15:59:00',
            $timezones->fromLocalInput('2028-01-01T23:59')?->format('Y-m-d H:i:s'),
        );
    }

    public function test_nullable_datetime_conversion_preserves_null(): void
    {
        $timezones = app(EventTimezoneService::class);

        $this->assertNull($timezones->fromLocalInput(null));
        $this->assertNull($timezones->toMalaysiaTime(null));
        $this->assertNull($timezones->toUtcIso8601(null));
    }

    public function test_event_management_date_filters_use_malaysia_day_boundaries_as_utc(): void
    {
        $beforeMalaysiaDay = EventFactory::new()->create(['start_datetime' => '2027-02-14 15:59:59']);
        $atMalaysiaDayStart = EventFactory::new()->create(['start_datetime' => '2027-02-14 16:00:00']);
        $beforeNextMalaysiaDay = EventFactory::new()->create(['start_datetime' => '2027-02-15 15:59:59']);
        $atNextMalaysiaDayStart = EventFactory::new()->create(['start_datetime' => '2027-02-15 16:00:00']);

        $filteredEvents = app(EventManagementService::class)->applyFilters(
            Event::query(),
            ['date_from' => '2027-02-15', 'date_to' => '2027-02-15'],
            false,
        )->pluck('id')->all();

        $this->assertEqualsCanonicalizing(
            [$atMalaysiaDayStart->id, $beforeNextMalaysiaDay->id],
            $filteredEvents,
        );
        $this->assertNotContains($beforeMalaysiaDay->id, $filteredEvents);
        $this->assertNotContains($atNextMalaysiaDayStart->id, $filteredEvents);
    }

    public function test_public_event_detail_displays_malaysia_time_and_keeps_utc_instant_metadata(): void
    {
        $event = EventFactory::new()->publishedApproved()->create([
            'start_datetime' => '2027-02-15 01:00:00',
            'end_datetime' => '2027-02-15 03:00:00',
            'visibility' => 'public',
        ]);

        $this->get(route('events.show', $event))
            ->assertOk()
            ->assertSee('Monday, 15 February 2027 · 9:00 AM')
            ->assertSee('datetime="2027-02-15T01:00:00+00:00"', false);
    }

    public function test_branch_and_admin_management_listings_display_malaysia_time(): void
    {
        $branch = IprmsaBranchFactory::new()->create();
        $staff = User::factory()->create();
        $staffRole = Role::query()->firstOrCreate(
            ['slug' => 'iprmsa_branch_staff'],
            ['name' => 'IPRMSA Branch Staff'],
        );
        $staff->roles()->attach($staffRole->id);
        BranchMember::query()->create([
            'branch_id' => $branch->id,
            'user_id' => $staff->id,
            'position' => 'Branch Staff',
            'is_lead' => false,
            'joined_at' => '2027-01-01',
        ]);
        $event = EventFactory::new()->create([
            'branch_id' => $branch->id,
            'title' => 'Management MYT Event',
            'start_datetime' => '2027-02-15 01:00:00',
        ]);
        $admin = User::factory()->create();
        $adminRole = Role::query()->firstOrCreate(
            ['slug' => 'system_admin'],
            ['name' => 'System Admin'],
        );
        $admin->roles()->attach($adminRole->id);

        $this->actingAs($staff)
            ->get(route('branch.events.index'))
            ->assertOk()
            ->assertSee('15 Feb 2027, 9:00 AM');

        $this->actingAs($admin)
            ->get(route('admin.events.index'))
            ->assertOk()
            ->assertSee('15 Feb 2027, 9:00 AM');
    }

    public function test_homepage_upcoming_comparison_uses_utc_across_a_malaysia_calendar_day_boundary(): void
    {
        $this->travelTo(CarbonImmutable::parse('2027-02-14 23:30:00', 'UTC'));
        EventFactory::new()->publishedApproved()->create([
            'title' => 'Upcoming MYT Boundary Event',
            'start_datetime' => '2027-02-15 00:30:00',
            'end_datetime' => '2027-02-15 01:30:00',
            'visibility' => 'public',
        ]);
        EventFactory::new()->publishedApproved()->create([
            'title' => 'Past UTC Boundary Event',
            'start_datetime' => '2027-02-14 23:29:59',
            'end_datetime' => '2027-02-15 00:29:59',
            'visibility' => 'public',
        ]);

        $this->get(route('home'))
            ->assertOk()
            ->assertSee('Upcoming MYT Boundary Event')
            ->assertSee('Mon, 15 Feb 2027 · 8:30 AM')
            ->assertDontSee('Past UTC Boundary Event');
    }

    public function test_student_calendar_payload_is_an_explicit_utc_instant_and_calendar_timezone_is_explicit(): void
    {
        $this->travelTo(CarbonImmutable::parse('2027-02-14 23:00:00', 'UTC'));
        $user = User::factory()->create([
            'email' => 'timezone@student.uitm.edu.my',
            'email_verified_at' => now('UTC'),
            'user_type' => 'student',
        ]);
        $role = Role::query()->firstOrCreate(
            ['slug' => 'uitm_student'],
            ['name' => 'UiTM Student'],
        );
        $user->roles()->attach($role->id);
        $event = EventFactory::new()->publishedApproved()->create([
            'title' => 'MYT Calendar Event',
            'start_datetime' => '2027-02-15 01:00:00',
            'end_datetime' => '2027-02-15 02:00:00',
            'visibility' => 'public',
        ]);
        Registration::query()->create([
            'event_id' => $event->id,
            'user_id' => $user->id,
            'participant_name' => $user->name,
            'participant_email' => $user->email,
            'participant_phone' => '0123456789',
            'participant_type' => 'uitm_student',
            'status' => 'confirmed',
            'registered_at' => now('UTC'),
        ]);

        $this->actingAs($user)
            ->get(route('dashboard'))
            ->assertOk()
            ->assertViewHas('calendarEvents', fn ($events): bool => $events->first()['start'] === '2027-02-15T01:00:00+00:00')
            ->assertSee('15 Feb 2027, 09:00 AM')
            ->assertSee("timeZone: 'local'", false);
    }
}
