<?php

namespace Tests\Feature\Database;

use App\Models\BranchMember;
use App\Models\EventCategory;
use App\Models\IprmsaBranch;
use App\Models\Permission;
use App\Models\Registration;
use App\Models\Role;
use App\Models\State;
use App\Models\User;
use Database\Factories\AttendanceFactory;
use Database\Factories\EventCategoryFactory;
use Database\Factories\EventFactory;
use Database\Factories\IprmsaBranchFactory;
use Database\Factories\RegistrationFactory;
use Database\Factories\StateFactory;
use Database\Factories\TicketFactory;
use Database\Seeders\CampusSeeder;
use Database\Seeders\EventCategorySeeder;
use Database\Seeders\IprmsaBranchSeeder;
use Database\Seeders\PermissionSeeder;
use Database\Seeders\RoleSeeder;
use Database\Seeders\StateSeeder;
use Illuminate\Database\QueryException;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Tests\TestCase;

class DatabaseIntegrityAndScenarioTest extends TestCase
{
    use RefreshDatabase;

    public function test_seeders_are_idempotent_and_match_exact_13_state_colours(): void
    {
        $expected = [
            'PLS' => '#FACC15', 'KDH' => '#16834B', 'PNG' => '#60BFF0',
            'PRK' => '#E5C9A0', 'SGR' => '#EF3038', 'NSN' => '#EA761B',
            'MLK' => '#2855D9', 'JHR' => '#14264C', 'PHG' => '#202124',
            'TRG' => '#F5F5F0', 'KTN' => '#981B42', 'SBH' => '#159FA8',
            'SWK' => '#B58A16',
        ];

        // Seed twice to verify zero duplicate-row errors.
        $this->seed([
            StateSeeder::class,
            IprmsaBranchSeeder::class,
            CampusSeeder::class,
            RoleSeeder::class,
            PermissionSeeder::class,
            EventCategorySeeder::class,
        ]);
        $this->seed([
            StateSeeder::class,
            IprmsaBranchSeeder::class,
            CampusSeeder::class,
            RoleSeeder::class,
            PermissionSeeder::class,
            EventCategorySeeder::class,
        ]);

        $this->assertEquals(13, State::count());
        $this->assertEquals(13, IprmsaBranch::count());
        $this->assertEquals(5, Role::count());
        $this->assertGreaterThan(0, Permission::count());
        $this->assertEquals(10, EventCategory::count());

        foreach ($expected as $code => $hex) {
            $this->assertDatabaseHas('states', ['code' => $code, 'hex_color' => $hex]);
        }
    }

    // Scenarios 1, 2, 3, 4: Branch, Staff Assignment, State Association, Event Creation
    public function test_create_branch_associate_state_assign_staff_and_create_event(): void
    {
        $state = StateFactory::new()->create(['hex_color' => '#159FA8']);
        $branch = IprmsaBranchFactory::new()->create(['state_id' => $state->id]);
        $staff = User::factory()->staff()->create();

        BranchMember::create([
            'branch_id' => $branch->id,
            'user_id' => $staff->id,
            'position' => 'Ketua Staff',
            'is_lead' => true,
            'joined_at' => now()->toDateString(),
        ]);

        $event = EventFactory::new()->publishedApproved($staff)->create([
            'branch_id' => $branch->id,
            'created_by' => $staff->id,
        ]);

        $this->assertDatabaseHas('iprmsa_branches', ['id' => $branch->id, 'state_id' => $state->id]);
        $this->assertDatabaseHas('branch_members', ['branch_id' => $branch->id, 'user_id' => $staff->id]);
        $this->assertDatabaseHas('events', [
            'id' => $event->id,
            'branch_id' => $branch->id,
            'status' => 'published',
            'approval_status' => 'approved',
        ]);
    }

    // Scenarios 5, 6, 7, 8: Student & Public Registrations, Ticket, Attendance
    public function test_student_and_public_registration_ticket_and_attendance_flow(): void
    {
        $event = EventFactory::new()->publishedApproved()->create(['capacity' => 2]);
        $student = User::factory()->student()->create();
        $staff = User::factory()->staff()->create();

        $studentReg = RegistrationFactory::new()->uitmStudent($student)->create(['event_id' => $event->id]);
        $publicReg = RegistrationFactory::new()->publicParticipant()->create([
            'event_id' => $event->id,
            'participant_email' => 'guest.flow@example.test',
        ]);

        $ticket = TicketFactory::new()->create(['registration_id' => $studentReg->id]);
        $attendance = AttendanceFactory::new()->create([
            'ticket_id' => $ticket->id,
            'checked_in_by' => $staff->id,
        ]);

        $this->assertNotNull($studentReg->user_id);
        $this->assertNull($publicReg->user_id);
        $this->assertDatabaseHas('tickets', ['id' => $ticket->id, 'registration_id' => $studentReg->id]);
        $this->assertDatabaseHas('attendance', ['id' => $attendance->id, 'ticket_id' => $ticket->id]);

        // Capacity tracking consistency check (enforcement must occur transactionally in app layer).
        $confirmedCount = Registration::where('event_id', $event->id)->where('status', 'confirmed')->count();
        $this->assertSame($event->capacity, $confirmedCount);
    }

    // Scenario 9a: Duplicate registration by same UiTM user
    public function test_prevents_duplicate_registration_for_same_user(): void
    {
        $event = EventFactory::new()->create();
        $student = User::factory()->student()->create();

        RegistrationFactory::new()->uitmStudent($student)->create([
            'event_id' => $event->id,
            'participant_email' => 'first.email@example.test',
        ]);

        $this->expectException(QueryException::class);

        RegistrationFactory::new()->uitmStudent($student)->create([
            'event_id' => $event->id,
            'participant_email' => 'second.email@example.test',
        ]);
    }

    // Scenario 9b: Duplicate registration by same email (public guest with NULL user_id)
    public function test_prevents_duplicate_public_registration_for_same_email(): void
    {
        $event = EventFactory::new()->create();

        RegistrationFactory::new()->publicParticipant()->create([
            'event_id' => $event->id,
            'participant_email' => 'repeat.guest@example.test',
        ]);

        $this->expectException(QueryException::class);

        RegistrationFactory::new()->publicParticipant()->create([
            'event_id' => $event->id,
            'participant_email' => 'repeat.guest@example.test',
        ]);
    }

    // Scenario 10: Invalid foreign key references rejected by MySQL
    public function test_prevents_invalid_foreign_key_on_branch_state(): void
    {
        $this->expectException(QueryException::class);

        DB::table('iprmsa_branches')->insert([
            'state_id' => 999999,
            'name' => 'Invalid Branch',
            'code' => 'INV-999',
            'is_active' => true,
            'created_at' => now(),
            'updated_at' => now(),
        ]);
    }

    public function test_prevents_invalid_foreign_key_on_event_branch(): void
    {
        $category = EventCategoryFactory::new()->create();
        $creator = User::factory()->staff()->create();

        $this->expectException(QueryException::class);

        DB::table('events')->insert([
            'branch_id' => 999999,
            'category_id' => $category->id,
            'created_by' => $creator->id,
            'title' => 'Invalid FK Event',
            'slug' => 'invalid-fk-event',
            'description' => 'Should fail FK check.',
            'venue' => 'Nowhere',
            'start_datetime' => now()->addDays(5),
            'end_datetime' => now()->addDays(5)->addHours(2),
            'visibility' => 'public',
            'status' => 'draft',
            'approval_status' => 'pending',
            'created_at' => now(),
            'updated_at' => now(),
        ]);
    }

    public function test_prevents_duplicate_user_email(): void
    {
        User::factory()->create(['email' => 'unique.check@uec.test']);

        $this->expectException(QueryException::class);

        User::factory()->create(['email' => 'unique.check@uec.test']);
    }

    public function test_prevents_two_branches_assigned_to_same_state(): void
    {
        $state = StateFactory::new()->create();
        IprmsaBranchFactory::new()->create(['state_id' => $state->id]);

        $this->expectException(QueryException::class);

        IprmsaBranchFactory::new()->create(['state_id' => $state->id]);
    }

    public function test_prevents_duplicate_ticket_per_registration(): void
    {
        $registration = RegistrationFactory::new()->create();
        TicketFactory::new()->create(['registration_id' => $registration->id]);

        $this->expectException(QueryException::class);

        TicketFactory::new()->create(['registration_id' => $registration->id]);
    }

    public function test_prevents_duplicate_attendance_per_ticket(): void
    {
        $ticket = TicketFactory::new()->create();
        AttendanceFactory::new()->create(['ticket_id' => $ticket->id]);

        $this->expectException(QueryException::class);

        AttendanceFactory::new()->create(['ticket_id' => $ticket->id]);
    }

    public function test_restrict_deletion_on_state_with_branch(): void
    {
        $state = StateFactory::new()->create();
        IprmsaBranchFactory::new()->create(['state_id' => $state->id]);

        $this->expectException(QueryException::class);

        $state->delete();
    }

    public function test_restrict_deletion_on_branch_with_event(): void
    {
        $branch = IprmsaBranchFactory::new()->create();
        EventFactory::new()->create(['branch_id' => $branch->id]);

        $this->expectException(QueryException::class);

        $branch->delete();
    }

    public function test_cascade_deletion_from_registration_to_ticket_and_attendance(): void
    {
        $registration = RegistrationFactory::new()->create();
        $ticket = TicketFactory::new()->create(['registration_id' => $registration->id]);
        $attendance = AttendanceFactory::new()->create(['ticket_id' => $ticket->id]);

        $registration->delete();

        $this->assertDatabaseMissing('tickets', ['id' => $ticket->id]);
        $this->assertDatabaseMissing('attendance', ['id' => $attendance->id]);
    }
}