<?php

namespace Tests\Feature;

use App\Models\BranchMember;
use App\Models\Event;
use App\Models\EventApproval;
use App\Models\IprmsaBranch;
use App\Models\Role;
use App\Models\User;
use Database\Factories\EventCategoryFactory;
use Database\Factories\EventFactory;
use Database\Factories\IprmsaBranchFactory;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class EventManagementTest extends TestCase
{
    use RefreshDatabase;

    public function test_tests_use_an_isolated_in_memory_sqlite_database(): void
    {
        $this->assertSame('sqlite', config('database.default'));
        $this->assertSame(':memory:', config('database.connections.sqlite.database'));
    }

    public function test_branch_staff_can_view_only_their_branch_event_management_listing(): void
    {
        $staff = $this->userWithRole('iprmsa_branch_staff');
        $branch = IprmsaBranchFactory::new()->create();
        $this->addBranchMember($staff, $branch);
        $ownEvent = EventFactory::new()->create(['branch_id' => $branch->id, 'title' => 'Branch-owned event']);
        $otherEvent = EventFactory::new()->create(['title' => 'Other branch secret']);

        $this->actingAs($staff)
            ->get(route('branch.events.index'))
            ->assertOk()
            ->assertViewIs('management.events.index')
            ->assertSee('Branch-owned event')
            ->assertDontSee('Other branch secret')
            ->assertViewHas('branch', fn (IprmsaBranch $loadedBranch): bool => $loadedBranch->is($branch));
    }

    public function test_branch_head_can_view_their_branch_event_management_listing(): void
    {
        $head = $this->userWithRole('iprmsa_ketua_staff');
        $branch = IprmsaBranchFactory::new()->create();
        $this->addBranchMember($head, $branch, true);
        EventFactory::new()->create(['branch_id' => $branch->id, 'title' => 'Head branch event']);

        $this->actingAs($head)
            ->get(route('branch.events.index'))
            ->assertOk()
            ->assertSee('Head branch event');
    }

    public function test_system_admin_can_view_and_filter_the_global_event_listing(): void
    {
        $admin = $this->userWithRole('system_admin');
        $northBranch = IprmsaBranchFactory::new()->create(['name' => 'North Branch']);
        $southBranch = IprmsaBranchFactory::new()->create(['name' => 'South Branch']);
        EventFactory::new()->create(['branch_id' => $northBranch->id, 'title' => 'North event']);
        EventFactory::new()->create(['branch_id' => $southBranch->id, 'title' => 'South event']);

        $this->actingAs($admin)
            ->get(route('admin.events.index', ['branch_id' => $southBranch->id]))
            ->assertOk()
            ->assertSee('South event')
            ->assertDontSee('North event')
            ->assertSee('South Branch');
    }

    public function test_admin_dashboard_pending_summary_excludes_unsubmitted_drafts(): void
    {
        $admin = $this->userWithRole('system_admin');
        $staff = $this->userWithRole('iprmsa_branch_staff');
        $branch = IprmsaBranchFactory::new()->create();
        $this->addBranchMember($staff, $branch);
        EventFactory::new()->create(['branch_id' => $branch->id]);
        $submitted = EventFactory::new()->create(['branch_id' => $branch->id]);
        EventApproval::query()->create([
            'event_id' => $submitted->id,
            'reviewed_by' => $staff->id,
            'action' => 'submitted',
            'remarks' => null,
        ]);

        $this->actingAs($admin)
            ->get(route('admin.dashboard'))
            ->assertOk()
            ->assertViewHas('eventsOverview', fn (array $overview): bool => $overview['pending'] === 1);
    }

    public function test_guest_and_participant_accounts_cannot_view_management_listings(): void
    {
        $this->get(route('branch.events.index'))->assertRedirect(route('login'));
        $this->get(route('admin.events.index'))->assertRedirect(route('login'));

        foreach (['uitm_student', 'uitm_staff'] as $roleSlug) {
            $participant = $this->userWithRole($roleSlug);

            $this->actingAs($participant)->get(route('branch.events.index'))->assertForbidden();
            $this->get(route('admin.events.index'))->assertForbidden();
        }
    }

    public function test_user_type_without_an_assigned_management_role_does_not_grant_listing_access(): void
    {
        $unassignedStaff = User::factory()->staff()->create(['user_type' => 'staff']);

        $this->actingAs($unassignedStaff)
            ->get(route('branch.events.index'))
            ->assertForbidden();

        $this->get(route('admin.events.index'))->assertForbidden();
    }

    public function test_inactive_branch_staff_and_unassigned_branch_accounts_are_denied(): void
    {
        $inactiveStaff = $this->userWithRole('iprmsa_branch_staff', ['is_active' => false]);
        $branch = IprmsaBranchFactory::new()->create();
        $this->addBranchMember($inactiveStaff, $branch);
        $unassignedStaff = $this->userWithRole('iprmsa_branch_staff');
        $inactiveBranch = IprmsaBranchFactory::new()->create(['is_active' => false]);
        $staffOfInactiveBranch = $this->userWithRole('iprmsa_branch_staff');
        $this->addBranchMember($staffOfInactiveBranch, $inactiveBranch);

        $this->actingAs($inactiveStaff)->get(route('branch.events.index'))->assertForbidden();
        $this->actingAs($unassignedStaff)->get(route('branch.events.index'))->assertForbidden();
        $this->actingAs($staffOfInactiveBranch)->get(route('branch.events.index'))->assertForbidden();
    }

    public function test_branch_search_conditions_cannot_leak_other_branch_matches(): void
    {
        $staff = $this->userWithRole('iprmsa_branch_staff');
        $branch = IprmsaBranchFactory::new()->create();
        $otherBranch = IprmsaBranchFactory::new()->create();
        $this->addBranchMember($staff, $branch);
        EventFactory::new()->create(['branch_id' => $branch->id, 'title' => 'Local summit', 'venue' => 'Local Hall']);
        EventFactory::new()->create(['branch_id' => $otherBranch->id, 'title' => 'Private event', 'venue' => 'Local Hall']);

        $this->actingAs($staff)
            ->get(route('branch.events.index', ['q' => 'Local Hall']))
            ->assertOk()
            ->assertSee('Local summit')
            ->assertDontSee('Private event');
    }

    public function test_keyword_search_matches_event_titles_and_empty_search_has_a_clear_state(): void
    {
        $staff = $this->userWithRole('iprmsa_branch_staff');
        $branch = IprmsaBranchFactory::new()->create();
        $this->addBranchMember($staff, $branch);
        EventFactory::new()->create(['branch_id' => $branch->id, 'title' => 'Digital Skills Workshop']);

        $this->actingAs($staff)
            ->get(route('branch.events.index', ['q' => 'Digital Skills']))
            ->assertOk()
            ->assertSee('Digital Skills Workshop');

        $this->get(route('branch.events.index', ['q' => 'no-such-program']))
            ->assertOk()
            ->assertSee('No matching events');
    }

    public function test_branch_filter_cannot_override_authenticated_branch_scope(): void
    {
        $staff = $this->userWithRole('iprmsa_branch_staff');
        $branch = IprmsaBranchFactory::new()->create();
        $otherBranch = IprmsaBranchFactory::new()->create();
        $this->addBranchMember($staff, $branch);
        EventFactory::new()->create(['branch_id' => $branch->id, 'title' => 'Own branch record']);
        EventFactory::new()->create(['branch_id' => $otherBranch->id, 'title' => 'Other branch record']);

        $this->actingAs($staff)
            ->get(route('branch.events.index', ['branch_id' => $otherBranch->id]))
            ->assertSessionHasErrors('branch_id');
    }

    public function test_management_listing_excludes_soft_deleted_events(): void
    {
        $staff = $this->userWithRole('iprmsa_branch_staff');
        $branch = IprmsaBranchFactory::new()->create();
        $this->addBranchMember($staff, $branch);
        $visibleEvent = EventFactory::new()->create(['branch_id' => $branch->id, 'title' => 'Visible event']);
        $deletedEvent = EventFactory::new()->create(['branch_id' => $branch->id, 'title' => 'Deleted event']);
        $deletedEvent->delete();

        $this->actingAs($staff)
            ->get(route('branch.events.index'))
            ->assertOk()
            ->assertSee($visibleEvent->title)
            ->assertDontSee($deletedEvent->title);
    }

    public function test_category_visibility_and_lifecycle_filters_are_applied_in_the_database(): void
    {
        $staff = $this->userWithRole('iprmsa_branch_staff');
        $branch = IprmsaBranchFactory::new()->create();
        $this->addBranchMember($staff, $branch);
        $category = EventCategoryFactory::new()->create();
        EventFactory::new()->create([
            'branch_id' => $branch->id,
            'category_id' => $category->id,
            'title' => 'Filtered event',
            'visibility' => 'branch_only',
            'status' => 'cancelled',
        ]);
        EventFactory::new()->create([
            'branch_id' => $branch->id,
            'title' => 'Unfiltered event',
            'visibility' => 'public',
            'status' => 'draft',
        ]);

        $this->actingAs($staff)
            ->get(route('branch.events.index', [
                'category_id' => $category->id,
                'visibility' => 'branch_only',
                'status' => 'cancelled',
            ]))
            ->assertOk()
            ->assertSee('Filtered event')
            ->assertDontSee('Unfiltered event');
    }

    public function test_invalid_management_filters_return_validation_errors(): void
    {
        $admin = $this->userWithRole('system_admin');

        $this->actingAs($admin)
            ->get(route('admin.events.index', ['visibility' => 'secret', 'date_from' => 'not-a-date']))
            ->assertSessionHasErrors(['visibility', 'date_from']);
    }

    public function test_pagination_preserves_search_and_filter_parameters(): void
    {
        $staff = $this->userWithRole('iprmsa_branch_staff');
        $branch = IprmsaBranchFactory::new()->create();
        $this->addBranchMember($staff, $branch);
        EventFactory::new()->count(16)->create([
            'branch_id' => $branch->id,
            'visibility' => 'public',
            'venue' => 'Conference Hall',
        ]);

        $this->actingAs($staff)
            ->get(route('branch.events.index', ['q' => 'Hall', 'visibility' => 'public', 'page' => 2]))
            ->assertOk()
            ->assertSee('q=Hall', false)
            ->assertSee('visibility=public', false)
            ->assertSee('page=1', false);
    }

    public function test_pending_summary_counts_only_current_valid_submissions(): void
    {
        $staff = $this->userWithRole('iprmsa_branch_staff');
        $branch = IprmsaBranchFactory::new()->create();
        $this->addBranchMember($staff, $branch);
        $unsubmitted = EventFactory::new()->create(['branch_id' => $branch->id, 'title' => 'Unsubmitted draft']);
        $submitted = EventFactory::new()->create(['branch_id' => $branch->id, 'title' => 'Current submission']);
        EventApproval::query()->create([
            'event_id' => $submitted->id,
            'reviewed_by' => $staff->id,
            'action' => 'submitted',
            'remarks' => null,
        ]);
        $stale = EventFactory::new()->create(['branch_id' => $branch->id, 'title' => 'Stale submission']);
        EventApproval::query()->create([
            'event_id' => $stale->id,
            'reviewed_by' => $staff->id,
            'action' => 'submitted',
            'remarks' => null,
        ]);
        EventApproval::query()->create([
            'event_id' => $stale->id,
            'reviewed_by' => $staff->id,
            'action' => 'revision_requested',
            'remarks' => 'Revise this event.',
        ]);
        $revisionCycle = EventFactory::new()->create(['branch_id' => $branch->id, 'title' => 'Current after revisions']);
        foreach (['submitted', 'revision_requested', 'submitted'] as $action) {
            EventApproval::query()->create([
                'event_id' => $revisionCycle->id,
                'reviewed_by' => $staff->id,
                'action' => $action,
                'remarks' => $action === 'revision_requested' ? 'Please update the plan.' : null,
            ]);
        }
        $inactiveSubmitter = $this->userWithRole('iprmsa_branch_staff');
        $this->addBranchMember($inactiveSubmitter, $branch);
        $invalidSubmission = EventFactory::new()->create(['branch_id' => $branch->id, 'title' => 'Inactive submitter event']);
        EventApproval::query()->create([
            'event_id' => $invalidSubmission->id,
            'reviewed_by' => $inactiveSubmitter->id,
            'action' => 'submitted',
            'remarks' => null,
        ]);
        $inactiveSubmitter->update(['is_active' => false]);

        $response = $this->actingAs($staff)->get(route('branch.dashboard'))->assertOk();
        $response->assertViewHas('eventStats', fn (array $stats): bool => $stats['pending'] === 2);
        $response->assertViewHas('pendingApprovals', fn ($events): bool => $events->count() === 2
            && $events->contains('id', $submitted->id)
            && $events->contains('id', $revisionCycle->id)
            && $events->doesntContain('id', $unsubmitted->id)
            && $events->doesntContain('id', $stale->id)
            && $events->doesntContain('id', $invalidSubmission->id));

        $this->get(route('branch.events.index'))
            ->assertOk()
            ->assertSee('Awaiting review')
            ->assertSee('Unsubmitted draft');
    }

    public function test_workflow_filters_use_the_latest_valid_submission_state(): void
    {
        $staff = $this->userWithRole('iprmsa_branch_staff');
        $branch = IprmsaBranchFactory::new()->create();
        $this->addBranchMember($staff, $branch);
        $unsubmitted = EventFactory::new()->create(['branch_id' => $branch->id, 'title' => 'Filter unsubmitted']);
        $submitted = EventFactory::new()->create(['branch_id' => $branch->id, 'title' => 'Filter submitted']);
        EventApproval::query()->create([
            'event_id' => $submitted->id,
            'reviewed_by' => $staff->id,
            'action' => 'submitted',
            'remarks' => null,
        ]);

        $this->actingAs($staff)
            ->get(route('branch.events.index', ['workflow_status' => 'awaiting_review']))
            ->assertOk()
            ->assertSee('Filter submitted')
            ->assertDontSee('Filter unsubmitted');

        $this->get(route('branch.events.index', ['workflow_status' => 'unsubmitted']))
            ->assertOk()
            ->assertSee('Filter unsubmitted')
            ->assertDontSee('Filter submitted');
    }

    public function test_event_creator_cannot_review_a_valid_submission(): void
    {
        $creatorAndHead = $this->userWithRole('iprmsa_ketua_staff');
        $staff = $this->userWithRole('iprmsa_branch_staff');
        $branch = IprmsaBranchFactory::new()->create();
        $this->addBranchMember($creatorAndHead, $branch, true);
        $this->addBranchMember($staff, $branch);
        $event = EventFactory::new()->create(['branch_id' => $branch->id, 'created_by' => $creatorAndHead->id]);
        EventApproval::query()->create([
            'event_id' => $event->id,
            'reviewed_by' => $staff->id,
            'action' => 'submitted',
            'remarks' => null,
        ]);

        foreach (['approve', 'reject', 'revision'] as $action) {
            $routeName = match ($action) {
                'approve' => 'branch.events.approve',
                'reject' => 'branch.events.reject',
                default => 'branch.events.revision',
            };
            $payload = $action === 'approve' ? [] : ['remarks' => 'Please revise the event details.'];

            $this->actingAs($creatorAndHead)
                ->post(route($routeName, $event->id), $payload)
                ->assertForbidden();
        }

        $this->assertSame('pending', $event->fresh()->approval_status);
        $this->assertSame(1, EventApproval::query()->where('event_id', $event->id)->count());
    }

    public function test_current_submitter_cannot_review_their_own_submission_when_roles_overlap(): void
    {
        $overlappingUser = $this->userWithRoles(['iprmsa_branch_staff', 'iprmsa_ketua_staff']);
        $branch = IprmsaBranchFactory::new()->create();
        $this->addBranchMember($overlappingUser, $branch, true);
        $event = EventFactory::new()->create(['branch_id' => $branch->id, 'created_by' => User::factory()->create()->id]);
        EventApproval::query()->create([
            'event_id' => $event->id,
            'reviewed_by' => $overlappingUser->id,
            'action' => 'submitted',
            'remarks' => null,
        ]);

        $this->actingAs($overlappingUser)
            ->post(route('branch.events.approve', $event->id))
            ->assertForbidden();

        $this->assertSame('pending', $event->fresh()->approval_status);
        $this->assertSame(1, EventApproval::query()->where('event_id', $event->id)->count());
    }

    public function test_system_admin_with_overlapping_branch_head_role_cannot_review(): void
    {
        $admin = $this->userWithRoles(['system_admin', 'iprmsa_ketua_staff']);
        $branch = IprmsaBranchFactory::new()->create();
        $this->addBranchMember($admin, $branch, true);
        $event = EventFactory::new()->create(['branch_id' => $branch->id]);

        $this->actingAs($admin)
            ->post(route('branch.events.approve', $event->id))
            ->assertForbidden();

        $this->assertSame('pending', $event->fresh()->approval_status);
        $this->assertDatabaseMissing('event_approvals', ['event_id' => $event->id]);
    }

    public function test_system_admin_with_overlapping_staff_role_cannot_submit(): void
    {
        $admin = $this->userWithRoles(['system_admin', 'iprmsa_branch_staff']);
        $branch = IprmsaBranchFactory::new()->create();
        $this->addBranchMember($admin, $branch);
        $event = EventFactory::new()->create(['branch_id' => $branch->id]);

        $this->actingAs($admin)
            ->post(route('branch.events.submit', $event->id))
            ->assertForbidden();

        $this->assertDatabaseMissing('event_approvals', ['event_id' => $event->id]);
    }

    public function test_branch_head_with_overlapping_staff_role_cannot_submit(): void
    {
        $head = $this->userWithRoles(['iprmsa_ketua_staff', 'iprmsa_branch_staff']);
        $branch = IprmsaBranchFactory::new()->create();
        $this->addBranchMember($head, $branch, true);
        $event = EventFactory::new()->create(['branch_id' => $branch->id]);

        $this->actingAs($head)
            ->post(route('branch.events.submit', $event->id))
            ->assertForbidden();

        $this->assertDatabaseMissing('event_approvals', ['event_id' => $event->id]);
    }

    public function test_an_independent_branch_head_can_review_a_same_branch_staff_submission(): void
    {
        $head = $this->userWithRole('iprmsa_ketua_staff');
        $staff = $this->userWithRole('iprmsa_branch_staff');
        $branch = IprmsaBranchFactory::new()->create();
        $this->addBranchMember($head, $branch, true);
        $this->addBranchMember($staff, $branch);
        $event = EventFactory::new()->create(['branch_id' => $branch->id, 'created_by' => $staff->id]);
        $this->submitAsStaff($staff, $event);

        $this->actingAs($head)
            ->post(route('branch.events.approve', $event->id))
            ->assertRedirect();

        $this->assertSame('approved', $event->fresh()->approval_status);
        $this->assertSame('published', $event->fresh()->status);
        $this->assertDatabaseHas('event_approvals', [
            'event_id' => $event->id,
            'reviewed_by' => $head->id,
            'action' => 'approved',
        ]);
    }

    private function userWithRole(string $roleSlug, array $attributes = []): User
    {
        return $this->userWithRoles([$roleSlug], $attributes);
    }

    /**
     * @param  array<int, string>  $roleSlugs
     */
    private function userWithRoles(array $roleSlugs, array $attributes = []): User
    {
        $user = User::factory()->create($attributes);

        foreach ($roleSlugs as $roleSlug) {
            $user->roles()->attach($this->role($roleSlug)->id);
        }

        return $user;
    }

    private function role(string $slug): Role
    {
        return Role::query()->firstOrCreate(
            ['slug' => $slug],
            ['name' => str($slug)->replace('_', ' ')->title()->toString()]
        );
    }

    private function addBranchMember(User $user, IprmsaBranch $branch, bool $isLead = false): void
    {
        BranchMember::query()->create([
            'branch_id' => $branch->id,
            'user_id' => $user->id,
            'position' => $isLead ? 'Ketua Staff' : 'Branch Staff',
            'is_lead' => $isLead,
            'joined_at' => now()->toDateString(),
        ]);
    }

    private function submitAsStaff(User $staff, Event $event): void
    {
        $this->actingAs($staff)
            ->post(route('branch.events.submit', $event->id))
            ->assertRedirect();
    }
}
