<?php

namespace Tests\Unit\Models;

use App\Models\BranchMember;
use App\Models\Role;
use App\Models\User;
use App\Models\UserRole;
use Database\Factories\AttendanceFactory;
use Database\Factories\BookmarkFactory;
use Database\Factories\CampusFactory;
use Database\Factories\EventApprovalFactory;
use Database\Factories\EventCategoryFactory;
use Database\Factories\EventFactory;
use Database\Factories\GoogleCalendarConnectionFactory;
use Database\Factories\IprmsaBranchFactory;
use Database\Factories\RegistrationFactory;
use Database\Factories\StateFactory;
use Database\Factories\TicketFactory;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class DatabaseRelationshipTest extends TestCase
{
    use RefreshDatabase;

    public function test_users_and_roles_relationship(): void
    {
        $admin = User::factory()->staff()->create();
        $user = User::factory()->student()->create();
        $role = Role::create(['name' => 'Test Role', 'slug' => 'test_role']);

        UserRole::create([
            'user_id' => $user->id,
            'role_id' => $role->id,
            'assigned_by' => $admin->id,
        ]);

        $this->assertTrue($user->roles->contains('id', $role->id));
        $this->assertTrue($role->users->contains('id', $user->id));
    }

    public function test_users_and_branch_memberships_and_branches_and_staff(): void
    {
        $branch = IprmsaBranchFactory::new()->create();
        $staff = User::factory()->staff()->create();

        $membership = BranchMember::create([
            'branch_id' => $branch->id,
            'user_id' => $staff->id,
            'position' => 'Event Coordinator',
            'is_lead' => true,
            'joined_at' => now()->toDateString(),
        ]);

        $this->assertTrue($staff->branchMemberships->contains('id', $membership->id));
        $this->assertTrue($branch->members->contains('id', $membership->id));
    }

    public function test_states_and_campuses_one_to_many_relationship(): void
    {
        $state = StateFactory::new()->create();
        $c1 = CampusFactory::new()->main()->create(['state_id' => $state->id]);
        $c2 = CampusFactory::new()->create(['state_id' => $state->id]);

        $this->assertCount(2, $state->campuses);
        $this->assertEquals($state->id, $c1->state->id);
        $this->assertEquals($state->id, $c2->state->id);
    }

    public function test_states_and_iprmsa_branches_one_to_one_relationship(): void
    {
        $state = StateFactory::new()->create(['hex_color' => '#123456']);
        $branch = IprmsaBranchFactory::new()->create(['state_id' => $state->id]);

        $this->assertEquals($branch->id, $state->branch->id);
        $this->assertEquals($state->id, $branch->state->id);
        $this->assertEquals('#123456', $branch->state->hex_color);
    }

    public function test_branches_and_events_and_dynamic_state_colour(): void
    {
        $state = StateFactory::new()->create(['hex_color' => '#EA761B']);
        $branch = IprmsaBranchFactory::new()->create(['state_id' => $state->id]);
        $event = EventFactory::new()->create(['branch_id' => $branch->id]);

        $this->assertTrue($branch->events->contains('id', $event->id));
        $this->assertEquals($branch->id, $event->branch->id);
        $this->assertEquals('#EA761B', $event->branch->state->hex_color);
    }

    public function test_events_and_categories_relationship(): void
    {
        $category = EventCategoryFactory::new()->create();
        $event = EventFactory::new()->create(['category_id' => $category->id]);

        $this->assertEquals($category->id, $event->category->id);
        $this->assertTrue($category->events->contains('id', $event->id));
    }

    public function test_events_and_approvals_relationship(): void
    {
        $event = EventFactory::new()->create();
        $approval = EventApprovalFactory::new()->create([
            'event_id' => $event->id,
            'action' => 'approved',
        ]);

        $this->assertTrue($event->approvals->contains('id', $approval->id));
        $this->assertEquals($event->id, $approval->event->id);
    }

    public function test_events_and_registrations_relationship(): void
    {
        $event = EventFactory::new()->create();
        $regStudent = RegistrationFactory::new()->uitmStudent()->create(['event_id' => $event->id]);
        $regPublic = RegistrationFactory::new()->publicParticipant()->create(['event_id' => $event->id]);

        $this->assertCount(2, $event->registrations);
        $this->assertEquals($event->id, $regStudent->event->id);
        $this->assertEquals($event->id, $regPublic->event->id);
    }

    public function test_registrations_and_tickets_and_attendance_chain(): void
    {
        $registration = RegistrationFactory::new()->uitmStudent()->create();
        $ticket = TicketFactory::new()->create(['registration_id' => $registration->id]);
        $attendance = AttendanceFactory::new()->create(['ticket_id' => $ticket->id]);

        $this->assertEquals($ticket->id, $registration->ticket->id);
        $this->assertEquals($registration->id, $ticket->registration->id);
        $this->assertEquals($attendance->id, $ticket->attendance->id);
        $this->assertEquals($attendance->id, $registration->ticket->attendance->id);
    }

    public function test_users_and_google_calendar_connections_relationship(): void
    {
        $user = User::factory()->student()->create();
        $conn = GoogleCalendarConnectionFactory::new()->create(['user_id' => $user->id]);

        $this->assertEquals($conn->id, $user->googleCalendarConnection->id);
        $this->assertEquals($user->id, $conn->user->id);
    }

    public function test_users_and_bookmarks_relationship(): void
    {
        $user = User::factory()->student()->create();
        $event = EventFactory::new()->create();
        $bookmark = BookmarkFactory::new()->create([
            'user_id' => $user->id,
            'event_id' => $event->id,
        ]);

        $this->assertTrue($user->bookmarks->contains('id', $bookmark->id));
        $this->assertEquals($event->id, $bookmark->event->id);
    }
}