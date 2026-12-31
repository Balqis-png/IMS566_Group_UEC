<?php

namespace Tests\Feature;

use App\Models\BranchMember;
use App\Models\EventApproval;
use App\Models\IprmsaBranch;
use App\Models\Notification;
use App\Models\Role;
use App\Models\User;
use Database\Factories\EventFactory;
use Database\Factories\IprmsaBranchFactory;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class EventApprovalWorkflowTest extends TestCase
{
    use RefreshDatabase;

    public function test_owner_can_submit_an_unsubmitted_draft_once_and_other_staff_cannot_submit_it(): void
    {
        $branch = IprmsaBranchFactory::new()->create();
        $owner = $this->branchUser('iprmsa_branch_staff', $branch);
        $colleague = $this->branchUser('iprmsa_branch_staff', $branch);
        $this->branchUser('iprmsa_ketua_staff', $branch, true);
        $event = EventFactory::new()->create([
            'branch_id' => $branch->id,
            'created_by' => $owner->id,
            'title' => 'Submission workflow event',
        ]);

        $this->actingAs($owner)
            ->get(route('branch.events.index'))
            ->assertOk()
            ->assertSee('Unsubmitted Draft')
            ->assertSee('Submit for Approval')
            ->assertDontSee('Pending Review');

        $this->post(route('branch.events.submit', $event->id))
            ->assertRedirect();

        $this->assertSame('pending', $event->fresh()->approval_status);
        $this->assertDatabaseHas('event_approvals', [
            'event_id' => $event->id,
            'reviewed_by' => $owner->id,
            'action' => 'submitted',
        ]);

        $this->post(route('branch.events.submit', $event->id))->assertStatus(409);
        $this->actingAs($colleague)
            ->post(route('branch.events.submit', $event->id))
            ->assertForbidden();

        $this->assertSame(1, EventApproval::query()->where('event_id', $event->id)->count());
    }

    public function test_submission_controls_are_role_specific_and_admin_remains_read_only(): void
    {
        $branch = IprmsaBranchFactory::new()->create();
        $owner = $this->branchUser('iprmsa_branch_staff', $branch);
        $head = $this->branchUser('iprmsa_ketua_staff', $branch, true);
        $admin = $this->userWithRole('system_admin');
        $event = EventFactory::new()->create([
            'branch_id' => $branch->id,
            'created_by' => $owner->id,
            'title' => 'Role-specific approval event',
        ]);
        $this->actingAs($owner)->post(route('branch.events.submit', $event->id))->assertRedirect();

        $this->actingAs($owner)
            ->get(route('branch.events.show', $event))
            ->assertOk()
            ->assertSee('Pending Review')
            ->assertDontSee('Approve and Publish')
            ->assertDontSee('Reject Event');

        $this->actingAs($head)
            ->get(route('branch.events.index'))
            ->assertOk()
            ->assertSee('Review');

        $this->get(route('branch.events.show', $event))
            ->assertOk()
            ->assertSee('Approve and Publish')
            ->assertSee('Reject Event')
            ->assertSee('Request Revision');

        $this->actingAs($admin)
            ->get(route('admin.events.show', $event))
            ->assertOk()
            ->assertSee('Pending Review')
            ->assertDontSee('Approve and Publish')
            ->assertDontSee('Reject Event')
            ->assertDontSee(route('branch.events.submit', $event), false);
    }

    public function test_rejection_requires_meaningful_remarks_and_preserves_draft_lifecycle(): void
    {
        $branch = IprmsaBranchFactory::new()->create();
        $owner = $this->branchUser('iprmsa_branch_staff', $branch);
        $head = $this->branchUser('iprmsa_ketua_staff', $branch, true);
        $event = EventFactory::new()->create([
            'branch_id' => $branch->id,
            'created_by' => $owner->id,
        ]);
        $this->actingAs($owner)->post(route('branch.events.submit', $event->id))->assertRedirect();

        $this->actingAs($head)
            ->from(route('branch.events.show', $event))
            ->post(route('branch.events.reject', $event->id), ['remarks' => '  '])
            ->assertRedirect(route('branch.events.show', $event))
            ->assertSessionHasErrors('remarks');

        $this->post(route('branch.events.reject', $event->id), ['remarks' => 'Please clarify the venue.'])
            ->assertRedirect();

        $event->refresh();
        $this->assertSame('draft', $event->status);
        $this->assertSame('rejected', $event->approval_status);
        $this->assertNull($event->approved_by);
        $this->assertDatabaseHas('event_approvals', [
            'event_id' => $event->id,
            'reviewed_by' => $head->id,
            'action' => 'rejected',
            'remarks' => 'Please clarify the venue.',
        ]);
    }

    public function test_non_draft_pending_event_is_not_presented_as_awaiting_review(): void
    {
        $branch = IprmsaBranchFactory::new()->create();
        $staff = $this->branchUser('iprmsa_branch_staff', $branch);
        $event = EventFactory::new()->create([
            'branch_id' => $branch->id,
            'created_by' => $staff->id,
            'status' => 'cancelled',
            'approval_status' => 'pending',
        ]);

        $this->actingAs($staff)
            ->get(route('branch.events.show', $event))
            ->assertOk()
            ->assertSee('No Active Review')
            ->assertDontSee('Pending Review');
    }

    public function test_submission_notifies_only_eligible_same_branch_ketua_and_opening_marks_it_read(): void
    {
        $branch = IprmsaBranchFactory::new()->create();
        $otherBranch = IprmsaBranchFactory::new()->create();
        $staff = $this->branchUser('iprmsa_branch_staff', $branch);
        $ketua = $this->branchUser('iprmsa_ketua_staff', $branch, true);
        $otherKetua = $this->branchUser('iprmsa_ketua_staff', $otherBranch, true);
        $inactiveKetua = $this->branchUser('iprmsa_ketua_staff', $branch, true);
        $inactiveKetua->update(['is_active' => false]);
        $mixedRoleKetua = $this->branchUser('iprmsa_ketua_staff', $branch, true);
        $mixedRoleKetua->roles()->attach(Role::query()->where('slug', 'iprmsa_branch_staff')->value('id'));
        $event = EventFactory::new()->create([
            'branch_id' => $branch->id,
            'created_by' => $staff->id,
            'title' => 'Same branch notification event',
        ]);

        $this->actingAs($staff)
            ->post(route('branch.events.submit', $event->id))
            ->assertRedirect();

        $notification = Notification::query()->where('user_id', $ketua->id)->firstOrFail();
        $this->assertSame('event_approval_request', $notification->type);
        $this->assertNull($notification->read_at);
        $this->assertDatabaseCount('notifications', 1);
        $this->assertDatabaseMissing('notifications', ['user_id' => $otherKetua->id]);
        $this->assertDatabaseMissing('notifications', ['user_id' => $inactiveKetua->id]);
        $this->assertDatabaseMissing('notifications', ['user_id' => $mixedRoleKetua->id]);

        $this->actingAs($staff)
            ->get(route('branch.dashboard'))
            ->assertOk()
            ->assertDontSee('Approval notifications')
            ->assertDontSee('uecNotificationToggle', false);

        $this->actingAs($otherKetua)
            ->post(route('branch.notifications.open', $notification))
            ->assertNotFound();
        $this->assertNull($notification->fresh()->read_at);

        $this->actingAs($otherKetua)
            ->get(route('branch.dashboard'))
            ->assertOk()
            ->assertDontSee('Same branch notification event');

        $this->actingAs($ketua)
            ->get(route('branch.dashboard'))
            ->assertOk()
            ->assertSee('Approval notifications')
            ->assertSee('1 unread')
            ->assertSee('Same branch notification event')
            ->assertSee('“Same branch notification event” is ready for branch review.')
            ->assertSee('MYT')
            ->assertSee('Unread')
            ->assertSee('id="uecNotificationToggle"', false)
            ->assertSee('aria-label="Notifications, 1 unread"', false)
            ->assertSee('Open Approval')
            ->assertSee('Mark as Read')
            ->assertSee('data-approval-toast', false)
            ->assertSee('data-approval-toast-dismiss', false);

        $this->get(route('branch.dashboard'))
            ->assertOk()
            ->assertDontSee('id="uecApprovalToast"', false);
        $this->assertNull($notification->fresh()->read_at);

        $this->post(route('branch.notifications.open', $notification))
            ->assertRedirect(route('branch.events.show', $event));
        $this->assertNotNull($notification->fresh()->read_at);
        $this->get(route('branch.dashboard'))->assertOk()->assertSee('0 unread');
    }

    public function test_duplicate_submission_creates_no_duplicate_notification_and_resubmission_creates_a_new_one(): void
    {
        $branch = IprmsaBranchFactory::new()->create();
        $staff = $this->branchUser('iprmsa_branch_staff', $branch);
        $ketua = $this->branchUser('iprmsa_ketua_staff', $branch, true);
        $event = EventFactory::new()->create([
            'branch_id' => $branch->id,
            'created_by' => $staff->id,
        ]);

        $this->actingAs($staff)->post(route('branch.events.submit', $event->id))->assertRedirect();
        $this->post(route('branch.events.submit', $event->id))->assertStatus(409);
        $this->assertDatabaseCount('notifications', 1);

        $this->actingAs($ketua)
            ->post(route('branch.events.revision', $event->id), ['remarks' => 'Please clarify the event schedule.'])
            ->assertRedirect();
        $this->actingAs($staff)->post(route('branch.events.submit', $event->id))->assertRedirect();

        $notifications = Notification::query()->where('user_id', $ketua->id)->orderBy('id')->get();
        $this->assertCount(2, $notifications);
        $this->assertNotSame($notifications->first()->action_url, $notifications->last()->action_url);
        $this->assertDatabaseCount('notifications', 2);

        $this->actingAs($ketua)
            ->post(route('branch.notifications.open', $notifications->first()))
            ->assertRedirect(route('branch.events.show', $event));
        $this->from(route('branch.dashboard'))
            ->post(route('branch.notifications.read', $notifications->last()))
            ->assertRedirect(route('branch.dashboard'))
            ->assertSessionHas('status', 'Notification marked as read.');
        $this->assertNotNull($notifications->first()->fresh()->read_at);
        $this->assertNotNull($notifications->last()->fresh()->read_at);
    }

    public function test_submission_preserves_existing_behavior_when_no_active_ketua_can_be_notified(): void
    {
        $branch = IprmsaBranchFactory::new()->create();
        $staff = $this->branchUser('iprmsa_branch_staff', $branch);
        $event = EventFactory::new()->create([
            'branch_id' => $branch->id,
            'created_by' => $staff->id,
        ]);

        $this->actingAs($staff)
            ->post(route('branch.events.submit', $event->id))
            ->assertRedirect();

        $this->assertSame('pending', $event->fresh()->approval_status);
        $this->assertDatabaseHas('event_approvals', [
            'event_id' => $event->id,
            'reviewed_by' => $staff->id,
            'action' => 'submitted',
        ]);
        $this->assertDatabaseCount('notifications', 0);
    }

    private function branchUser(string $roleSlug, IprmsaBranch $branch, bool $isLead = false): User
    {
        $user = $this->userWithRole($roleSlug);

        BranchMember::query()->create([
            'branch_id' => $branch->id,
            'user_id' => $user->id,
            'position' => $isLead ? 'Ketua Staff' : 'Branch Staff',
            'is_lead' => $isLead,
            'joined_at' => now()->toDateString(),
        ]);

        return $user;
    }

    private function userWithRole(string $roleSlug): User
    {
        $user = User::factory()->create();
        $role = Role::query()->firstOrCreate(
            ['slug' => $roleSlug],
            ['name' => str($roleSlug)->replace('_', ' ')->title()->toString()]
        );
        $user->roles()->attach($role->id);

        return $user;
    }
}
