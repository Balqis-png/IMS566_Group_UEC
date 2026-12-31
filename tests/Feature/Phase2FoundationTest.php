<?php

namespace Tests\Feature;

use App\Models\Attendance;
use App\Models\Bookmark;
use App\Models\BranchMember;
use App\Models\EventApproval;
use App\Models\IprmsaBranch;
use App\Models\Role;
use App\Models\Ticket;
use App\Models\User;
use Database\Factories\EventFactory;
use Database\Factories\IprmsaBranchFactory;
use Database\Factories\RegistrationFactory;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Auth;
use Laravel\Socialite\Facades\Socialite;
use Laravel\Socialite\Two\User as SocialiteUser;
use Tests\TestCase;

class Phase2FoundationTest extends TestCase
{
    use RefreshDatabase;

    public function test_tests_use_an_isolated_in_memory_sqlite_database(): void
    {
        $this->assertSame('sqlite', config('database.default'));
        $this->assertSame(':memory:', config('database.connections.sqlite.database'));
    }

    public function test_admin_dashboard_loads_and_uses_registered_schema_tables(): void
    {
        $admin = $this->userWithRole('system_admin');
        $event = EventFactory::new()->create();
        RegistrationFactory::new()->create(['event_id' => $event->id]);

        $this->actingAs($admin)
            ->get(route('admin.dashboard'))
            ->assertOk()
            ->assertViewHas('stats', fn (array $stats): bool => $stats['total_events'] === 1
                && $stats['total_registrations'] === 1);
    }

    public function test_student_and_staff_roles_can_open_the_shared_dashboard(): void
    {
        foreach (['uitm_student', 'uitm_staff'] as $roleSlug) {
            $user = $this->userWithRole($roleSlug);

            $this->actingAs($user)
                ->get(route('dashboard'))
                ->assertOk()
                ->assertViewIs('student.dashboard');
        }
    }

    public function test_branch_member_can_open_only_the_scoped_branch_dashboard(): void
    {
        $branchStaff = $this->userWithRole('iprmsa_branch_staff');
        $branch = IprmsaBranchFactory::new()->create();
        $this->addBranchMember($branchStaff, $branch);

        $this->actingAs($branchStaff)
            ->get(route('branch.dashboard'))
            ->assertOk()
            ->assertViewHas('branch', fn ($loadedBranch): bool => $loadedBranch->is($branch));
    }

    public function test_public_pages_do_not_expose_restricted_static_event_cards(): void
    {
        $restrictedTitles = [
            'Creative Design Summit 2027',
            'Laravel & AI Hackathon',
            'Penang Digital Design Summit',
        ];

        foreach ([url('/'), url('/events')] as $url) {
            $response = $this->get($url)->assertOk();

            foreach ($restrictedTitles as $title) {
                $response->assertDontSee($title);
            }
        }
    }

    public function test_public_header_links_to_the_dashboard_for_the_assigned_role(): void
    {
        $roleRoutes = [
            'system_admin' => route('admin.dashboard'),
            'iprmsa_branch_staff' => route('branch.dashboard'),
            'iprmsa_ketua_staff' => route('branch.dashboard'),
            'uitm_student' => route('dashboard'),
            'uitm_staff' => route('dashboard'),
        ];

        foreach ($roleRoutes as $roleSlug => $dashboardUrl) {
            $user = $this->userWithRole($roleSlug);

            $this->actingAs($user)
                ->get(url('/'))
                ->assertOk()
                ->assertSee('href="'.$dashboardUrl.'"', false);
        }
    }

    public function test_guest_header_keeps_the_login_action(): void
    {
        $this->get(url('/'))
            ->assertOk()
            ->assertSee('href="'.route('login').'"', false)
            ->assertSee('>Login</a>', false)
            ->assertSee('id="uecLoginModal"', false)
            ->assertSee('data-login-modal-trigger', false)
            ->assertSee('href="'.route('google.redirect').'"', false)
            ->assertSee('action="'.route('login.attempt').'"', false)
            ->assertSee('name="_token"', false)
            ->assertSee('data-password-toggle', false)
            ->assertDontSee('id="uecAccountToggle"', false);
    }

    public function test_standalone_login_fallback_renders_both_real_authentication_routes(): void
    {
        $this->get(route('login'))
            ->assertOk()
            ->assertViewIs('auth.login')
            ->assertSee('href="'.route('google.redirect').'"', false)
            ->assertSee('action="'.route('login.attempt').'"', false)
            ->assertSee('name="_token"', false)
            ->assertSee('data-password-toggle', false)
            ->assertSee('id="page-email"', false)
            ->assertSee('id="page-password"', false)
            ->assertDontSee('id="uecLoginModal"', false);
    }

    public function test_failed_management_login_returns_to_the_modal_tab_without_flashing_password(): void
    {
        $response = $this->from(url('/'))
            ->followingRedirects()
            ->post(route('login.attempt'), [
                'auth_tab' => 'management',
                'email' => 'manager@example.test',
                'password' => 'do-not-retain-this-password',
            ]);

        $response
            ->assertOk()
            ->assertSee('Invalid email or password.')
            ->assertSee('data-open-on-load="true"', false)
            ->assertSee('id="uec-tab-management"', false)
            ->assertSee('uec-auth-tab active', false)
            ->assertSee('aria-selected="true"', false)
            ->assertSee('value="manager@example.test"', false)
            ->assertDontSee('do-not-retain-this-password');
    }

    public function test_standalone_login_fallback_displays_failed_authentication_errors(): void
    {
        $response = $this->from(route('login'))
            ->followingRedirects()
            ->post(route('login.attempt'), [
                'auth_tab' => 'management',
                'email' => 'manager@example.test',
                'password' => 'standalone-password-value',
            ]);

        $response
            ->assertOk()
            ->assertSee('Invalid email or password.')
            ->assertSee('Sign in to UiTM Event Calendar')
            ->assertDontSee('id="uecLoginModal"', false)
            ->assertDontSee('standalone-password-value');
    }

    public function test_uitm_account_is_not_allowed_to_use_management_password_login(): void
    {
        $student = $this->userWithRole('uitm_student', ['user_type' => 'student']);

        $this->from(url('/'))
            ->post(route('login.attempt'), [
                'auth_tab' => 'management',
                'email' => $student->email,
                'password' => 'password',
            ])
            ->assertRedirect(url('/'))
            ->assertSessionHasErrors('email')
            ->assertSessionHas('_old_input.auth_tab', 'management');

        $this->assertGuest();
    }

    public function test_google_authentication_errors_are_visible_on_the_standalone_fallback(): void
    {
        Socialite::fake('google', SocialiteUser::fake([
            'email' => 'student@student.uitm.edu.my',
            'verified_email' => false,
        ]));

        $this->followingRedirects()
            ->get(route('google.callback'))
            ->assertOk()
            ->assertSee('Sign-in could not be completed.')
            ->assertSee('Google must verify your email address before sign-in.');
    }

    public function test_all_authenticated_dashboard_roles_receive_the_shared_navigation(): void
    {
        $dashboardRoles = [
            'system_admin' => [route('admin.dashboard'), 'System Admin'],
            'iprmsa_branch_staff' => [route('branch.dashboard'), 'IPRMSA Staff'],
            'iprmsa_ketua_staff' => [route('branch.dashboard'), 'IPRMSA Ketua Staff'],
            'uitm_student' => [route('dashboard'), 'UiTM Student'],
            'uitm_staff' => [route('dashboard'), 'UiTM Staff'],
        ];

        foreach ($dashboardRoles as $roleSlug => [$dashboardUrl, $roleLabel]) {
            $user = $this->userWithRole($roleSlug);

            if (str_starts_with($roleSlug, 'iprmsa_')) {
                $branch = IprmsaBranchFactory::new()->create();
                $this->addBranchMember($user, $branch, $roleSlug === 'iprmsa_ketua_staff');
            }

            $this->actingAs($user)
                ->get($dashboardUrl)
                ->assertOk()
                ->assertSee('id="uecMenuOpen"', false)
                ->assertSee('id="uecDrawer"', false)
                ->assertSee('id="uecAccountToggle"', false)
                ->assertSee('id="uecAccountMenu"', false)
                ->assertSee('data-theme-toggle', false)
                ->assertSeeInOrder([
                    'class="uec-header-brand d-flex align-items-center"',
                    'id="uecMenuOpen"',
                    'class="uec-header-actions d-flex align-items-center"',
                    'data-theme-toggle',
                    'id="uecAccountToggle"',
                ], false)
                ->assertSee('images/uitm.logo.webp')
                ->assertSee('UiTM Event Calendar')
                ->assertSee($user->name)
                ->assertSee($roleLabel)
                ->assertSee('href="'.url('/').'"', false)
                ->assertSee('href="'.$dashboardUrl.'"', false)
                ->assertSee('action="'.route('logout').'"', false)
                ->assertDontSee('id="uecLoginModal"', false)
                ->assertDontSee('uec-account-link');
        }
    }

    public function test_account_avatar_uses_a_verified_https_url_and_falls_back_to_initials(): void
    {
        $userWithAvatar = $this->userWithRole('uitm_student', [
            'name' => 'Ada Lovelace',
            'avatar_path' => 'https://profiles.example.test/ada.png',
        ]);

        $this->actingAs($userWithAvatar)
            ->get(url('/'))
            ->assertOk()
            ->assertSee('src="https://profiles.example.test/ada.png"', false)
            ->assertSee('Ada Lovelace')
            ->assertSee('AL');

        $userWithInvalidAvatar = $this->userWithRole('uitm_staff', [
            'name' => 'Grace Hopper',
            'avatar_path' => 'javascript:alert(1)',
        ]);

        $this->actingAs($userWithInvalidAvatar)
            ->get(url('/'))
            ->assertOk()
            ->assertDontSee('javascript:alert(1)')
            ->assertSee('GH');
    }

    public function test_student_dashboard_and_bookmarks_exclude_branch_only_events(): void
    {
        $student = $this->userWithRole('uitm_student', [
            'email' => 'visibility@student.uitm.edu.my',
            'email_verified_at' => now(),
            'user_type' => 'student',
        ]);
        $publicEvent = EventFactory::new()->publishedApproved()->create([
            'title' => 'Visible public event',
            'visibility' => 'public',
        ]);
        $uitmEvent = EventFactory::new()->publishedApproved()->create([
            'title' => 'Visible UiTM event',
            'visibility' => 'uitm_only',
        ]);
        $branchOnlyEvent = EventFactory::new()->publishedApproved()->create([
            'title' => 'Hidden branch event',
            'visibility' => 'branch_only',
        ]);
        Bookmark::query()->create(['user_id' => $student->id, 'event_id' => $branchOnlyEvent->id]);
        $registration = RegistrationFactory::new()->uitmStudent($student)->create(['event_id' => $branchOnlyEvent->id]);
        $ticket = Ticket::query()->create([
            'registration_id' => $registration->id,
            'ticket_code' => 'UEC-BRANCH-ONLY-001',
            'qr_payload' => 'phase-4a-hidden-ticket-payload',
            'status' => 'valid',
            'issued_at' => now(),
        ]);
        Attendance::query()->create([
            'ticket_id' => $ticket->id,
            'checked_in_at' => now(),
            'check_in_method' => 'manual',
        ]);

        $this->actingAs($student)
            ->get(route('dashboard'))
            ->assertOk()
            ->assertViewHas('upcomingEvents', fn ($events): bool => $events->contains('id', $publicEvent->id)
                && $events->contains('id', $uitmEvent->id)
                && ! $events->contains('id', $branchOnlyEvent->id))
            ->assertSee(route('events.show', $publicEvent->id), false)
            ->assertViewHas('savedEvents', fn ($events): bool => $events->isEmpty())
            ->assertViewHas('registeredEvents', fn ($events): bool => $events->isEmpty())
            ->assertViewHas('attendanceHistory', fn ($records): bool => $records->isEmpty())
            ->assertDontSee($ticket->ticket_code)
            ->assertDontSee($ticket->qr_payload);

        $this->post(route('events.save', $branchOnlyEvent->id))->assertNotFound();
        $this->assertDatabaseHas('bookmarks', ['user_id' => $student->id, 'event_id' => $branchOnlyEvent->id]);
    }

    public function test_student_dashboard_reads_registrations_tickets_attendance_and_bookmarks(): void
    {
        $student = $this->userWithRole('uitm_student', ['user_type' => 'student']);
        $event = EventFactory::new()->publishedApproved()->create();
        $registration = RegistrationFactory::new()->uitmStudent($student)->create(['event_id' => $event->id]);
        $ticket = Ticket::query()->create([
            'registration_id' => $registration->id,
            'ticket_code' => 'UEC-TEST-QR-0001',
            'qr_payload' => 'phase-2-sensitive-ticket-payload',
            'status' => 'valid',
            'issued_at' => now(),
        ]);
        Attendance::query()->create([
            'ticket_id' => $ticket->id,
            'checked_in_at' => now(),
            'check_in_method' => 'qr_scan',
        ]);
        Bookmark::query()->create(['user_id' => $student->id, 'event_id' => $event->id]);

        $this->actingAs($student)
            ->get(route('dashboard'))
            ->assertOk()
            ->assertSee($event->title)
            ->assertSee($ticket->ticket_code)
            ->assertDontSee($ticket->qr_payload)
            ->assertViewHas('attendanceHistory', fn ($records): bool => $records->count() === 1)
            ->assertViewHas('savedEvents', fn ($records): bool => $records->count() === 1);
    }

    public function test_bookmark_toggle_uses_the_existing_bookmarks_table(): void
    {
        $student = $this->userWithRole('uitm_student', ['user_type' => 'student']);
        $event = EventFactory::new()->publishedApproved()->create();

        $this->actingAs($student)
            ->from(route('dashboard'))
            ->post(route('events.save', $event->id))
            ->assertRedirect(route('dashboard'));
        $this->assertDatabaseHas('bookmarks', ['user_id' => $student->id, 'event_id' => $event->id]);

        $this->post(route('events.save', $event->id));
        $this->assertDatabaseMissing('bookmarks', ['user_id' => $student->id, 'event_id' => $event->id]);
    }

    public function test_branch_head_approval_updates_workflow_and_records_reviewer_atomically(): void
    {
        $branchHead = $this->userWithRole('iprmsa_ketua_staff');
        $branchStaff = $this->userWithRole('iprmsa_branch_staff');
        $branch = IprmsaBranchFactory::new()->create();
        $this->addBranchMember($branchHead, $branch, true);
        $this->addBranchMember($branchStaff, $branch);
        $event = EventFactory::new()->create(['branch_id' => $branch->id, 'created_by' => $branchStaff->id]);
        $this->submitEventAsStaff($branchStaff, $event->id);

        $this->actingAs($branchHead)
            ->from(route('branch.dashboard'))
            ->post(route('branch.events.approve', $event->id))
            ->assertRedirect(route('branch.dashboard'));

        $event->refresh();
        $this->assertSame('published', $event->status);
        $this->assertSame('approved', $event->approval_status);
        $this->assertSame($branchHead->id, $event->approved_by);
        $this->assertNotNull($event->approved_at);
        $this->assertDatabaseHas('event_approvals', [
            'event_id' => $event->id,
            'reviewed_by' => $branchHead->id,
            'action' => 'approved',
            'remarks' => null,
        ]);
    }

    public function test_branch_head_rejection_requires_and_records_a_reason(): void
    {
        $branchHead = $this->userWithRole('iprmsa_ketua_staff');
        $branchStaff = $this->userWithRole('iprmsa_branch_staff');
        $branch = IprmsaBranchFactory::new()->create();
        $this->addBranchMember($branchHead, $branch, true);
        $this->addBranchMember($branchStaff, $branch);
        $event = EventFactory::new()->create(['branch_id' => $branch->id, 'created_by' => $branchStaff->id]);
        $this->submitEventAsStaff($branchStaff, $event->id);

        $this->actingAs($branchHead)
            ->from(route('branch.dashboard'))
            ->post(route('branch.events.reject', $event->id), ['remarks' => 'Please provide a safer venue.'])
            ->assertRedirect(route('branch.dashboard'));

        $event->refresh();
        $this->assertSame('draft', $event->status);
        $this->assertSame('rejected', $event->approval_status);
        $this->assertNull($event->approved_by);
        $this->assertDatabaseHas('event_approvals', [
            'event_id' => $event->id,
            'reviewed_by' => $branchHead->id,
            'action' => 'rejected',
            'remarks' => 'Please provide a safer venue.',
        ]);

        $this->assertNotNull(EventApproval::query()->where('event_id', $event->id)->first()?->created_at);
    }

    public function test_branch_head_cannot_reject_without_a_reason(): void
    {
        $branchHead = $this->userWithRole('iprmsa_ketua_staff');
        $branch = IprmsaBranchFactory::new()->create();
        $this->addBranchMember($branchHead, $branch, true);
        $event = EventFactory::new()->create(['branch_id' => $branch->id]);

        $this->actingAs($branchHead)
            ->post(route('branch.events.reject', $event->id), ['remarks' => ' '])
            ->assertSessionHasErrors('remarks');

        $this->assertSame('pending', $event->fresh()->approval_status);
        $this->assertDatabaseMissing('event_approvals', ['event_id' => $event->id]);
    }

    public function test_branch_head_cannot_review_an_event_after_its_approval_state_changed(): void
    {
        $branchHead = $this->userWithRole('iprmsa_ketua_staff');
        $branch = IprmsaBranchFactory::new()->create();
        $this->addBranchMember($branchHead, $branch, true);
        $event = EventFactory::new()->publishedApproved($branchHead)->create(['branch_id' => $branch->id]);

        $this->actingAs($branchHead)
            ->post(route('branch.events.approve', $event->id))
            ->assertStatus(409);

        $this->assertSame('approved', $event->fresh()->approval_status);
        $this->assertDatabaseMissing('event_approvals', ['event_id' => $event->id]);
    }

    public function test_branch_head_cannot_approve_another_branches_event(): void
    {
        $branchHead = $this->userWithRole('iprmsa_ketua_staff');
        $assignedBranch = IprmsaBranchFactory::new()->create();
        $otherBranch = IprmsaBranchFactory::new()->create();
        $this->addBranchMember($branchHead, $assignedBranch, true);
        $event = EventFactory::new()->create(['branch_id' => $otherBranch->id]);

        $this->actingAs($branchHead)
            ->post(route('branch.events.approve', $event->id))
            ->assertNotFound();

        $this->assertSame('pending', $event->fresh()->approval_status);
        $this->assertDatabaseMissing('event_approvals', ['event_id' => $event->id]);
    }

    public function test_branch_head_cannot_use_a_lead_role_from_a_different_membership(): void
    {
        $branchHead = $this->userWithRole('iprmsa_ketua_staff');
        $leadBranch = IprmsaBranchFactory::new()->create();
        $staffBranch = IprmsaBranchFactory::new()->create();
        $this->addBranchMember($branchHead, $leadBranch, true);
        $this->addBranchMember($branchHead, $staffBranch);
        $event = EventFactory::new()->create(['branch_id' => $staffBranch->id]);

        $this->actingAs($branchHead)
            ->post(route('branch.events.approve', $event->id))
            ->assertNotFound();

        $this->assertSame('pending', $event->fresh()->approval_status);
        $this->assertDatabaseMissing('event_approvals', ['event_id' => $event->id]);
    }

    public function test_branch_staff_cannot_approve_events(): void
    {
        $branchStaff = $this->userWithRole('iprmsa_branch_staff');
        $branch = IprmsaBranchFactory::new()->create();
        $this->addBranchMember($branchStaff, $branch);
        $event = EventFactory::new()->create(['branch_id' => $branch->id]);

        $this->actingAs($branchStaff)
            ->post(route('branch.events.approve', $event->id))
            ->assertForbidden();

        $this->assertSame('pending', $event->fresh()->approval_status);
        $this->assertDatabaseMissing('event_approvals', ['event_id' => $event->id]);
    }

    public function test_branch_staff_submission_records_history_and_is_visible_to_own_branch_head(): void
    {
        $branchStaff = $this->userWithRole('iprmsa_branch_staff');
        $branchHead = $this->userWithRole('iprmsa_ketua_staff');
        $branch = IprmsaBranchFactory::new()->create();
        $this->addBranchMember($branchStaff, $branch);
        $this->addBranchMember($branchHead, $branch, true);
        $event = EventFactory::new()->create([
            'branch_id' => $branch->id,
            'created_by' => $branchStaff->id,
            'visibility' => 'uitm_only',
        ]);

        $this->actingAs($branchStaff)
            ->post(route('branch.events.submit', $event->id))
            ->assertRedirect();

        $this->assertDatabaseHas('event_approvals', [
            'event_id' => $event->id,
            'reviewed_by' => $branchStaff->id,
            'action' => 'submitted',
        ]);

        $this->actingAs($branchHead)
            ->get(route('branch.dashboard'))
            ->assertOk()
            ->assertViewHas('pendingApprovals', fn ($events): bool => $events->contains('id', $event->id));
    }

    public function test_unsubmitted_drafts_are_not_queued_and_cannot_be_reviewed(): void
    {
        $branchHead = $this->userWithRole('iprmsa_ketua_staff');
        $branch = IprmsaBranchFactory::new()->create();
        $this->addBranchMember($branchHead, $branch, true);
        $event = EventFactory::new()->create(['branch_id' => $branch->id]);

        $this->actingAs($branchHead)
            ->get(route('branch.dashboard'))
            ->assertOk()
            ->assertViewHas('pendingApprovals', fn ($events): bool => $events->doesntContain('id', $event->id));

        $this->post(route('branch.events.approve', $event->id))->assertStatus(409);
        $this->assertSame('pending', $event->fresh()->approval_status);
        $this->assertDatabaseMissing('event_approvals', ['event_id' => $event->id]);
    }

    public function test_submission_cannot_be_duplicated_or_used_from_another_branch(): void
    {
        $branchStaff = $this->userWithRole('iprmsa_branch_staff');
        $assignedBranch = IprmsaBranchFactory::new()->create();
        $otherBranch = IprmsaBranchFactory::new()->create();
        $this->addBranchMember($branchStaff, $assignedBranch);
        $event = EventFactory::new()->create(['branch_id' => $assignedBranch->id, 'created_by' => $branchStaff->id]);

        $this->actingAs($branchStaff)
            ->post(route('branch.events.submit', $event->id))
            ->assertRedirect();
        $this->post(route('branch.events.submit', $event->id))->assertStatus(409);

        $otherEvent = EventFactory::new()->create(['branch_id' => $otherBranch->id]);
        $this->post(route('branch.events.submit', $otherEvent->id))->assertNotFound();
        $this->assertSame(1, EventApproval::query()->where('event_id', $event->id)->where('action', 'submitted')->count());
        $this->assertDatabaseMissing('event_approvals', ['event_id' => $otherEvent->id]);
    }

    public function test_revision_request_requires_reason_and_allows_one_resubmission(): void
    {
        $branchStaff = $this->userWithRole('iprmsa_branch_staff');
        $branchHead = $this->userWithRole('iprmsa_ketua_staff');
        $branch = IprmsaBranchFactory::new()->create();
        $this->addBranchMember($branchStaff, $branch);
        $this->addBranchMember($branchHead, $branch, true);
        $event = EventFactory::new()->create(['branch_id' => $branch->id, 'created_by' => $branchStaff->id]);
        $this->submitEventAsStaff($branchStaff, $event->id);

        $this->actingAs($branchHead)
            ->post(route('branch.events.revision', $event->id), ['remarks' => 'Please clarify the venue.'])
            ->assertRedirect();

        $this->assertSame('draft', $event->fresh()->status);
        $this->assertSame('revision_requested', $event->fresh()->approval_status);
        $this->assertDatabaseHas('event_approvals', [
            'event_id' => $event->id,
            'reviewed_by' => $branchHead->id,
            'action' => 'revision_requested',
            'remarks' => 'Please clarify the venue.',
        ]);

        $this->actingAs($branchHead)
            ->post(route('branch.events.approve', $event->id))
            ->assertStatus(409);

        $this->actingAs($branchStaff)
            ->post(route('branch.events.submit', $event->id))
            ->assertRedirect();
        $this->post(route('branch.events.submit', $event->id))->assertStatus(409);

        $this->actingAs($branchHead)
            ->post(route('branch.events.revision', $event->id), ['remarks' => 'Please add the target audience.'])
            ->assertRedirect();
        $this->actingAs($branchStaff)
            ->post(route('branch.events.submit', $event->id))
            ->assertRedirect();
        $this->post(route('branch.events.submit', $event->id))->assertStatus(409);

        $this->assertSame(3, EventApproval::query()->where('event_id', $event->id)->where('action', 'submitted')->count());
        $this->assertSame(2, EventApproval::query()->where('event_id', $event->id)->where('action', 'revision_requested')->count());
    }

    public function test_user_type_without_an_assigned_role_does_not_grant_dashboard_access(): void
    {
        $unassignedStaff = User::factory()->staff()->create(['user_type' => 'staff']);

        $this->actingAs($unassignedStaff)
            ->get(route('dashboard'))
            ->assertForbidden();
    }

    public function test_non_admin_cannot_access_admin_dashboard(): void
    {
        $student = $this->userWithRole('uitm_student', ['user_type' => 'student']);

        $this->actingAs($student)
            ->get(route('admin.dashboard'))
            ->assertForbidden();
    }

    public function test_inactive_password_account_is_not_authenticated(): void
    {
        $admin = $this->userWithRole('system_admin', ['is_active' => false]);

        $this->post(route('login.attempt'), [
            'email' => $admin->email,
            'password' => 'password',
        ])->assertSessionHasErrors('email');

        $this->assertFalse(Auth::check());
    }

    public function test_inactive_assigned_role_cannot_access_a_protected_dashboard(): void
    {
        $inactiveAdmin = $this->userWithRole('system_admin', ['is_active' => false]);

        $this->actingAs($inactiveAdmin)
            ->get(route('admin.dashboard'))
            ->assertForbidden();
    }

    public function test_google_login_rejects_unverified_email(): void
    {
        Socialite::fake('google', SocialiteUser::fake([
            'email' => 'student@student.uitm.edu.my',
            'verified_email' => false,
        ]));

        $this->get(route('google.callback'))
            ->assertRedirect('/login')
            ->assertSessionHasErrors('email');

        $this->assertDatabaseMissing('users', ['email' => 'student@student.uitm.edu.my']);
        $this->assertFalse(Auth::check());
    }

    public function test_google_login_rejects_non_uitm_domains(): void
    {
        Socialite::fake('google', SocialiteUser::fake([
            'email' => 'student@example.test',
            'verified_email' => true,
        ]));

        $this->get(route('google.callback'))
            ->assertRedirect('/login')
            ->assertSessionHasErrors('email');

        $this->assertDatabaseMissing('users', ['email' => 'student@example.test']);
    }

    public function test_verified_uitm_student_is_assigned_the_student_role(): void
    {
        $this->role('uitm_student');
        Socialite::fake('google', SocialiteUser::fake([
            'email' => 'student@student.uitm.edu.my',
            'verified_email' => true,
        ]));

        $this->get(route('google.callback'))->assertRedirect(route('dashboard'));

        $user = User::query()->where('email', 'student@student.uitm.edu.my')->firstOrFail();
        $this->assertNotNull($user->email_verified_at);
        $this->assertTrue($user->hasRole('uitm_student'));
        $this->assertAuthenticatedAs($user);
    }

    public function test_verified_uitm_staff_is_assigned_the_staff_role(): void
    {
        $this->role('uitm_staff');
        Socialite::fake('google', SocialiteUser::fake([
            'email' => 'staff@staff.uitm.edu.my',
            'verified_email' => true,
        ]));

        $this->get(route('google.callback'))->assertRedirect(route('dashboard'));

        $user = User::query()->where('email', 'staff@staff.uitm.edu.my')->firstOrFail();
        $this->assertSame('staff', $user->user_type);
        $this->assertTrue($user->hasRole('uitm_staff'));
        $this->assertAuthenticatedAs($user);
    }

    public function test_inactive_google_account_is_not_authenticated(): void
    {
        $inactiveUser = User::factory()->student()->create([
            'email' => 'inactive@staff.uitm.edu.my',
            'is_active' => false,
        ]);
        $inactiveUser->roles()->attach($this->role('uitm_staff')->id);
        Socialite::fake('google', SocialiteUser::fake([
            'email' => $inactiveUser->email,
            'verified_email' => true,
        ]));

        $this->get(route('google.callback'))
            ->assertRedirect('/login')
            ->assertSessionHasErrors('email');

        $this->assertFalse(Auth::check());
    }

    private function userWithRole(string $roleSlug, array $attributes = []): User
    {
        $user = User::factory()->create($attributes);
        $user->roles()->attach($this->role($roleSlug)->id);

        return $user;
    }

    private function role(string $slug): Role
    {
        return Role::query()->firstOrCreate(
            ['slug' => $slug],
            ['name' => (string) str($slug)->replace('_', ' ')->title(), 'description' => null]
        );
    }

    private function addBranchMember(User $user, IprmsaBranch $branch, bool $isLead = false): BranchMember
    {
        return BranchMember::query()->create([
            'branch_id' => $branch->id,
            'user_id' => $user->id,
            'position' => $isLead ? 'Ketua Staff' : 'Branch Staff',
            'is_lead' => $isLead,
            'joined_at' => now()->toDateString(),
        ]);
    }

    private function submitEventAsStaff(User $branchStaff, int $eventId): void
    {
        $this->actingAs($branchStaff)
            ->post(route('branch.events.submit', $eventId))
            ->assertRedirect();
    }
}
