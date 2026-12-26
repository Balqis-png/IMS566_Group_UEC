<?php

namespace Tests\Feature;

use App\Models\BranchMember;
use App\Models\EventApproval;
use App\Models\IprmsaBranch;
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
