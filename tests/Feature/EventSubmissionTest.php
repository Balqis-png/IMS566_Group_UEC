<?php

namespace Tests\Feature;

use App\Models\AuditLog;
use App\Models\BranchMember;
use App\Models\Event;
use App\Models\EventImage;
use App\Models\IprmsaBranch;
use App\Models\Role;
use App\Models\User;
use App\Services\EventDiscoveryService;
use App\Services\EventManagementService;
use Database\Factories\CampusFactory;
use Database\Factories\EventCategoryFactory;
use Database\Factories\EventFactory;
use Database\Factories\IprmsaBranchFactory;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Tests\TestCase;

class EventSubmissionTest extends TestCase
{
    use RefreshDatabase;

    public function test_tests_use_an_isolated_in_memory_sqlite_database(): void
    {
        $this->assertSame('sqlite', config('database.default'));
        $this->assertSame(':memory:', config('database.connections.sqlite.database'));
    }

    public function test_eligible_branch_staff_can_open_the_create_form_and_management_action(): void
    {
        $branch = IprmsaBranchFactory::new()->create();
        $staff = $this->branchUser('iprmsa_branch_staff', $branch);

        $this->actingAs($staff)
            ->get(route('branch.events.create'))
            ->assertOk()
            ->assertViewIs('branch.events.create')
            ->assertSee($branch->name)
            ->assertSee('All event times use Malaysia Time (MYT, UTC+8).')
            ->assertSee('Save as Draft');

        $this->get(route('branch.events.index'))
            ->assertOk()
            ->assertSee(route('branch.events.create'));
    }

    public function test_guests_and_participant_accounts_cannot_open_or_submit_event_creation(): void
    {
        $this->get(route('branch.events.create'))->assertRedirect(route('login'));
        $this->post(route('branch.events.store'), $this->validPayload())->assertRedirect(route('login'));

        foreach (['uitm_student', 'uitm_staff'] as $roleSlug) {
            $participant = $this->userWithRole($roleSlug);

            $this->actingAs($participant)->get(route('branch.events.create'))->assertForbidden();
            $this->post(route('branch.events.store'), $this->validPayload())->assertForbidden();
        }
    }

    public function test_system_admin_cannot_create_events_or_see_create_action(): void
    {
        $branch = IprmsaBranchFactory::new()->create();
        $admin = $this->branchUser('system_admin', $branch);

        $this->actingAs($admin)->get(route('branch.events.create'))->assertForbidden();
        $this->post(route('branch.events.store'), $this->validPayload())->assertForbidden();
        $this->get(route('branch.events.index'))->assertForbidden();
    }

    public function test_inactive_unassigned_inactive_branch_and_lead_memberships_are_denied(): void
    {
        $activeBranch = IprmsaBranchFactory::new()->create();
        $inactiveStaff = $this->branchUser('iprmsa_branch_staff', $activeBranch, false, ['is_active' => false]);
        $unassignedStaff = $this->userWithRole('iprmsa_branch_staff');
        $inactiveBranch = IprmsaBranchFactory::new()->create(['is_active' => false]);
        $staffOnInactiveBranch = $this->branchUser('iprmsa_branch_staff', $inactiveBranch);
        $leadMembershipStaff = $this->branchUser('iprmsa_branch_staff', $activeBranch, true);

        foreach ([$inactiveStaff, $unassignedStaff, $staffOnInactiveBranch, $leadMembershipStaff] as $user) {
            $this->actingAs($user)->get(route('branch.events.create'))->assertForbidden();
        }
    }

    public function test_overlapping_ketua_or_admin_roles_cannot_create_as_branch_staff(): void
    {
        foreach ([['iprmsa_branch_staff', 'iprmsa_ketua_staff'], ['iprmsa_branch_staff', 'system_admin']] as $roleSlugs) {
            $branch = IprmsaBranchFactory::new()->create();
            $user = $this->userWithRoles($roleSlugs);
            $this->addBranchMember($user, $branch, in_array('iprmsa_ketua_staff', $roleSlugs, true));

            $this->actingAs($user)->get(route('branch.events.create'))->assertForbidden();
            $this->post(route('branch.events.store'), $this->validPayload())->assertForbidden();
        }
    }

    public function test_multiple_eligible_branch_memberships_are_not_arbitrarily_assigned(): void
    {
        $staff = $this->userWithRole('iprmsa_branch_staff');
        $firstBranch = IprmsaBranchFactory::new()->create();
        $secondBranch = IprmsaBranchFactory::new()->create();
        $this->addBranchMember($staff, $firstBranch);
        $this->addBranchMember($staff, $secondBranch);

        $this->actingAs($staff)->get(route('branch.events.create'))->assertForbidden();
        $this->get(route('branch.events.index'))
            ->assertOk()
            ->assertDontSee(route('branch.events.create'));
        $this->post(route('branch.events.store'), $this->validPayload())->assertForbidden();

        $this->assertSame(0, Event::query()->count());
    }

    public function test_branch_staff_can_create_a_draft_with_server_owned_fields_and_audit_history(): void
    {
        $branch = IprmsaBranchFactory::new()->create();
        $staff = $this->branchUser('iprmsa_branch_staff', $branch);
        $category = EventCategoryFactory::new()->create();
        $campus = CampusFactory::new()->create(['state_id' => $branch->state_id]);
        $payload = $this->validPayload([
            'title' => 'Branch Event Draft',
            'category_id' => $category->id,
            'campus_id' => $campus->id,
            'visibility' => 'uitm_only',
            'capacity' => '120',
        ]);

        $response = $this->actingAs($staff)
            ->from(route('branch.events.create'))
            ->post(route('branch.events.store'), $payload);

        $response->assertRedirect(route('branch.events.index'));
        $event = Event::query()->where('title', 'Branch Event Draft')->firstOrFail();
        $this->assertSame($branch->id, $event->branch_id);
        $this->assertSame($staff->id, $event->created_by);
        $this->assertSame('draft', $event->status);
        $this->assertSame('pending', $event->approval_status);
        $this->assertSame('uitm_only', $event->visibility);
        $this->assertSame(120, $event->capacity);
        $this->assertNull($event->approved_by);
        $this->assertNull($event->approved_at);
        $this->assertDatabaseMissing('event_approvals', ['event_id' => $event->id]);
        $this->assertDatabaseHas('audit_logs', [
            'user_id' => $staff->id,
            'action' => 'event.draft_created',
            'auditable_type' => Event::class,
            'auditable_id' => $event->id,
        ]);
        $this->assertFalse(app(EventDiscoveryService::class)->queryFor()->whereKey($event->id)->exists());
        $this->assertSame(0, app(EventManagementService::class)->applyCurrentSubmission(Event::query())->count());
    }

    public function test_ketua_can_create_and_directly_publish_a_branch_event_with_approval_and_audit_history(): void
    {
        $branch = IprmsaBranchFactory::new()->create();
        $ketua = $this->branchUser('iprmsa_ketua_staff', $branch, true);

        $this->actingAs($ketua)
            ->get(route('branch.events.create'))
            ->assertOk()
            ->assertSee('Create & Publish Event')
            ->assertSee('It will be published under your branch-head authority.');

        $this->post(route('branch.events.store'), $this->validPayload([
            'title' => 'Ketua Directly Published Event',
        ]))->assertRedirect(route('branch.events.index'))
            ->assertSessionHas('status', 'Event created and published by your branch head.');

        $event = Event::query()->where('title', 'Ketua Directly Published Event')->firstOrFail();
        $this->assertSame($branch->id, $event->branch_id);
        $this->assertSame($ketua->id, $event->created_by);
        $this->assertSame('published', $event->status);
        $this->assertSame('approved', $event->approval_status);
        $this->assertSame($ketua->id, $event->approved_by);
        $this->assertNotNull($event->approved_at);
        $this->assertDatabaseCount('notifications', 0);
        $this->assertDatabaseHas('event_approvals', [
            'event_id' => $event->id,
            'reviewed_by' => $ketua->id,
            'action' => 'approved',
            'remarks' => 'Published directly by the authorized branch head at creation.',
        ]);
        $this->assertDatabaseHas('audit_logs', [
            'user_id' => $ketua->id,
            'action' => 'event.direct_published',
            'auditable_type' => Event::class,
            'auditable_id' => $event->id,
        ]);
        $this->assertTrue(app(EventDiscoveryService::class)->queryFor()->whereKey($event->id)->exists());
        $this->post(route('branch.events.submit', $event))->assertForbidden();
        $this->assertDatabaseCount('event_approvals', 1);

        $this->get(route('branch.events.index'))
            ->assertOk()
            ->assertSee('Create & Publish Event')
            ->assertSee(route('branch.events.edit', $event));
        $this->get(route('branch.events.show', $event))
            ->assertOk()
            ->assertSee(route('branch.events.edit', $event))
            ->assertDontSee(route('branch.events.submit', $event));
    }

    public function test_ketua_can_edit_and_directly_republish_an_editable_event_in_their_branch(): void
    {
        $branch = IprmsaBranchFactory::new()->create();
        $ketua = $this->branchUser('iprmsa_ketua_staff', $branch, true);
        $event = EventFactory::new()->publishedApproved($ketua)->create([
            'branch_id' => $branch->id,
            'created_by' => $ketua->id,
        ]);

        $this->actingAs($ketua)
            ->get(route('branch.events.edit', $event))
            ->assertOk()
            ->assertSee('Permitted updates to this approved event remain published under your branch-head authority.');

        $this->put(route('branch.events.update', $event), $this->validPayload([
            'title' => 'Ketua Updated Published Event',
            'poster_action' => 'keep',
        ]))->assertRedirect(route('branch.events.show', $event))
            ->assertSessionHas('status', 'Event changes saved. It remains approved and published by your branch head.');

        $event->refresh();
        $this->assertSame('Ketua Updated Published Event', $event->title);
        $this->assertSame('published', $event->status);
        $this->assertSame('approved', $event->approval_status);
        $this->assertSame($ketua->id, $event->approved_by);
        $this->assertDatabaseHas('event_approvals', [
            'event_id' => $event->id,
            'reviewed_by' => $ketua->id,
            'action' => 'approved',
            'remarks' => 'Republished directly by the authorized branch head after an event update.',
        ]);
        $this->assertDatabaseHas('audit_logs', [
            'user_id' => $ketua->id,
            'action' => 'event.material_updated',
            'auditable_type' => Event::class,
            'auditable_id' => $event->id,
        ]);
    }

    public function test_ketua_cannot_manage_events_outside_their_assigned_branch(): void
    {
        $ownBranch = IprmsaBranchFactory::new()->create();
        $otherBranch = IprmsaBranchFactory::new()->create();
        $ketua = $this->branchUser('iprmsa_ketua_staff', $ownBranch, true);
        $otherEvent = EventFactory::new()->create(['branch_id' => $otherBranch->id]);

        $this->actingAs($ketua)
            ->get(route('branch.events.show', $otherEvent))
            ->assertNotFound();
        $this->get(route('branch.events.edit', $otherEvent))->assertNotFound();
        $this->put(route('branch.events.update', $otherEvent), $this->validPayload([
            'title' => 'Unauthorized cross-branch update',
            'poster_action' => 'keep',
        ]))->assertNotFound();

        $this->assertDatabaseHas('events', [
            'id' => $otherEvent->id,
            'branch_id' => $otherBranch->id,
            'status' => 'draft',
        ]);
        $this->assertDatabaseMissing('audit_logs', [
            'user_id' => $ketua->id,
            'action' => 'event.material_updated',
            'auditable_type' => Event::class,
            'auditable_id' => $otherEvent->id,
        ]);
    }

    public function test_public_and_uitm_visibility_is_labelled_and_accepted_for_branch_staff(): void
    {
        $branch = IprmsaBranchFactory::new()->create();
        $staff = $this->branchUser('iprmsa_branch_staff', $branch);

        $this->actingAs($staff)
            ->get(route('branch.events.create'))
            ->assertOk()
            ->assertSee('Public & UiTM')
            ->assertSee('this label makes UiTM access explicit.');

        $this->post(route('branch.events.store'), $this->validPayload([
            'title' => 'Public and UiTM visibility draft',
            'visibility' => 'public_uitm',
        ]))->assertRedirect(route('branch.events.index'));

        $this->assertDatabaseHas('events', [
            'title' => 'Public and UiTM visibility draft',
            'visibility' => 'public_uitm',
            'status' => 'draft',
        ]);
    }

    public function test_malaysia_local_event_times_are_saved_as_utc(): void
    {
        $branch = IprmsaBranchFactory::new()->create();
        $staff = $this->branchUser('iprmsa_branch_staff', $branch);

        $this->actingAs($staff)
            ->post(route('branch.events.store'), $this->validPayload([
                'title' => 'Timezone Conversion Draft',
                'start_datetime' => '2027-02-15T09:00',
                'end_datetime' => '2027-02-15T12:30',
                'registration_deadline' => '2027-02-15T00:30',
                'capacity' => 25,
            ]))
            ->assertRedirect(route('branch.events.index'));

        $event = Event::query()->where('title', 'Timezone Conversion Draft')->firstOrFail();

        $this->assertSame('2027-02-15 01:00:00', $event->getRawOriginal('start_datetime'));
        $this->assertSame('2027-02-15 04:30:00', $event->getRawOriginal('end_datetime'));
        $this->assertSame('2027-02-14 16:30:00', $event->getRawOriginal('registration_deadline'));
    }

    public function test_local_datetime_validation_failure_preserves_original_malaysia_input(): void
    {
        $branch = IprmsaBranchFactory::new()->create();
        $staff = $this->branchUser('iprmsa_branch_staff', $branch);
        $payload = $this->validPayload([
            'start_datetime' => '2027-01-01T00:30',
            'end_datetime' => '2027-01-01T00:30',
        ]);

        $this->actingAs($staff)
            ->from(route('branch.events.create'))
            ->post(route('branch.events.store'), $payload)
            ->assertRedirect(route('branch.events.create'))
            ->assertSessionHasErrors('end_datetime')
            ->assertSessionHasInput('start_datetime', '2027-01-01T00:30');
    }

    public function test_invalid_local_calendar_datetime_is_rejected_and_preserved(): void
    {
        $branch = IprmsaBranchFactory::new()->create();
        $staff = $this->branchUser('iprmsa_branch_staff', $branch);
        $payload = $this->validPayload([
            'start_datetime' => '2027-02-30T09:00',
            'end_datetime' => '2027-03-01T10:00',
        ]);

        $this->actingAs($staff)
            ->from(route('branch.events.create'))
            ->post(route('branch.events.store'), $payload)
            ->assertRedirect(route('branch.events.create'))
            ->assertSessionHasErrors('start_datetime')
            ->assertSessionHasInput('start_datetime', '2027-02-30T09:00');
    }

    public function test_forged_branch_creator_and_workflow_fields_are_rejected_without_creating_an_event(): void
    {
        $branch = IprmsaBranchFactory::new()->create();
        $otherBranch = IprmsaBranchFactory::new()->create();
        $staff = $this->branchUser('iprmsa_branch_staff', $branch);
        $forgedCreator = User::factory()->create();

        $this->actingAs($staff)
            ->from(route('branch.events.create'))
            ->post(route('branch.events.store'), $this->validPayload([
                'branch_id' => $otherBranch->id,
                'created_by' => $forgedCreator->id,
                'status' => 'published',
                'approval_status' => 'approved',
                'slug' => 'forged-event-slug',
            ]))
            ->assertRedirect(route('branch.events.create'))
            ->assertSessionHasErrors(['branch_id', 'created_by', 'status', 'approval_status', 'slug']);

        $this->assertSame(0, Event::query()->count());
    }

    public function test_event_slug_is_unique_for_repeated_titles(): void
    {
        $branch = IprmsaBranchFactory::new()->create();
        $staff = $this->branchUser('iprmsa_branch_staff', $branch);
        $payload = $this->validPayload(['title' => 'Repeated Event Name']);

        $this->actingAs($staff)->post(route('branch.events.store'), $payload)->assertRedirect(route('branch.events.index'));
        $this->post(route('branch.events.store'), $payload)->assertRedirect(route('branch.events.index'));

        $events = Event::query()->where('title', 'Repeated Event Name')->get();
        $this->assertSame(2, $events->count());
        $this->assertNotSame($events[0]->slug, $events[1]->slug);
    }

    public function test_required_fields_and_invalid_category_are_reported(): void
    {
        $branch = IprmsaBranchFactory::new()->create();
        $staff = $this->branchUser('iprmsa_branch_staff', $branch);

        $this->actingAs($staff)
            ->from(route('branch.events.create'))
            ->post(route('branch.events.store'), [])
            ->assertSessionHasErrors(['title', 'description', 'category_id', 'venue', 'start_datetime', 'end_datetime', 'visibility']);

        $this->post(route('branch.events.store'), $this->validPayload(['category_id' => 999999]))
            ->assertSessionHasErrors('category_id');
    }

    public function test_campus_must_exist_in_the_authorized_branch_state(): void
    {
        $branch = IprmsaBranchFactory::new()->create();
        $staff = $this->branchUser('iprmsa_branch_staff', $branch);
        $otherStateCampus = CampusFactory::new()->create();

        $this->actingAs($staff)
            ->from(route('branch.events.create'))
            ->post(route('branch.events.store'), $this->validPayload(['campus_id' => $otherStateCampus->id]))
            ->assertSessionHasErrors('campus_id');

        $this->assertSame(0, Event::query()->count());
    }

    public function test_end_and_registration_deadline_must_be_before_and_after_the_correct_schedule_boundaries(): void
    {
        $branch = IprmsaBranchFactory::new()->create();
        $staff = $this->branchUser('iprmsa_branch_staff', $branch);
        $validPayload = $this->validPayload();

        $this->actingAs($staff)
            ->from(route('branch.events.create'))
            ->post(route('branch.events.store'), array_merge($validPayload, [
                'end_datetime' => $validPayload['start_datetime'],
            ]))
            ->assertSessionHasErrors('end_datetime');

        $this->post(route('branch.events.store'), array_merge($validPayload, [
            'registration_deadline' => $validPayload['start_datetime'],
        ]))->assertSessionHasErrors('registration_deadline');

        $this->assertSame(0, Event::query()->count());
    }

    public function test_capacity_must_be_positive_and_visibility_must_match_the_supported_values(): void
    {
        $branch = IprmsaBranchFactory::new()->create();
        $staff = $this->branchUser('iprmsa_branch_staff', $branch);

        $this->actingAs($staff)
            ->from(route('branch.events.create'))
            ->post(route('branch.events.store'), $this->validPayload(['capacity' => 0]))
            ->assertSessionHasErrors('capacity');

        $this->post(route('branch.events.store'), $this->validPayload(['visibility' => 'private']))
            ->assertSessionHasErrors('visibility');

        $this->assertSame(0, Event::query()->count());
    }

    public function test_branch_only_events_reject_participant_registration_settings(): void
    {
        $branch = IprmsaBranchFactory::new()->create();
        $staff = $this->branchUser('iprmsa_branch_staff', $branch);

        $this->actingAs($staff)
            ->from(route('branch.events.create'))
            ->post(route('branch.events.store'), $this->validPayload([
                'visibility' => 'branch_only',
                'capacity' => 50,
                'registration_deadline' => now('Asia/Kuala_Lumpur')->addDays(5)->format('Y-m-d\\TH:i'),
            ]))
            ->assertSessionHasErrors(['capacity', 'registration_deadline']);

        $this->assertSame(0, Event::query()->count());
    }

    public function test_poster_is_optional_and_caption_is_saved_only_with_an_image(): void
    {
        $branch = IprmsaBranchFactory::new()->create();
        $staff = $this->branchUser('iprmsa_branch_staff', $branch);

        $this->actingAs($staff)
            ->post(route('branch.events.store'), $this->validPayload(['poster_caption' => 'No image selected']))
            ->assertRedirect(route('branch.events.index'));

        $event = Event::query()->firstOrFail();
        $this->assertSame(0, $event->images()->count());
        $this->assertNull($event->registration_deadline);
    }

    public function test_valid_poster_is_stored_privately_with_a_server_generated_path(): void
    {
        Storage::fake('local');
        Storage::fake('public');
        $branch = IprmsaBranchFactory::new()->create();
        $staff = $this->branchUser('iprmsa_branch_staff', $branch);

        $this->actingAs($staff)
            ->post(route('branch.events.store'), $this->validPayload([
                'poster' => UploadedFile::fake()->image('original-campus-poster.png'),
                'poster_caption' => 'Welcome to the event',
            ]))
            ->assertRedirect(route('branch.events.index'));

        $image = EventImage::query()->firstOrFail();
        $this->assertStringStartsWith('event-posters/'.$image->event_id.'/', $image->image_path);
        $this->assertStringNotContainsString('original-campus-poster', $image->image_path);
        $this->assertTrue(Str::isUuid(pathinfo($image->image_path, PATHINFO_FILENAME)));
        $this->assertSame('Welcome to the event', $image->caption);
        $this->assertTrue(Storage::disk('local')->exists($image->image_path));
        $this->assertFalse(Storage::disk('public')->exists($image->image_path));
        $this->assertDatabaseHas('audit_logs', [
            'auditable_type' => Event::class,
            'auditable_id' => $image->event_id,
            'action' => 'event.draft_created',
        ]);
    }

    public function test_disguised_unsupported_content_and_oversized_posters_are_rejected(): void
    {
        $branch = IprmsaBranchFactory::new()->create();
        $staff = $this->branchUser('iprmsa_branch_staff', $branch);

        $this->actingAs($staff)
            ->from(route('branch.events.create'))
            ->post(route('branch.events.store'), $this->validPayload([
                'poster' => UploadedFile::fake()->createWithContent('not-an-image.jpg', 'this is not image content'),
            ]))
            ->assertRedirect(route('branch.events.create'))
            ->assertSessionHasErrors('form');

        $this->from(route('branch.events.create'))
            ->post(route('branch.events.store'), $this->validPayload([
                'poster' => UploadedFile::fake()->createWithContent('vector.svg', '<svg xmlns="http://www.w3.org/2000/svg"></svg>'),
            ]))
            ->assertRedirect(route('branch.events.create'))
            ->assertSessionHasErrors('poster');

        $this->from(route('branch.events.create'))
            ->post(route('branch.events.store'), $this->validPayload([
                'poster' => UploadedFile::fake()->image('too-large.png')->size(5121),
            ]))
            ->assertSessionHasErrors('poster');

        $this->assertSame(0, Event::query()->count());
        $this->assertSame(0, EventImage::query()->count());
    }

    public function test_event_and_poster_creation_failure_rolls_back_and_removes_the_private_file(): void
    {
        Storage::fake('local');
        $branch = IprmsaBranchFactory::new()->create();
        $staff = $this->branchUser('iprmsa_branch_staff', $branch);
        AuditLog::creating(function (): void {
            throw new \RuntimeException('Failure injected after private poster storage.');
        });

        $this->actingAs($staff)
            ->from(route('branch.events.create'))
            ->post(route('branch.events.store'), $this->validPayload([
                'poster' => UploadedFile::fake()->image('rollback.png'),
            ]))
            ->assertRedirect(route('branch.events.create'))
            ->assertSessionHasErrors('form');

        $this->assertSame(0, Event::query()->count());
        $this->assertSame(0, EventImage::query()->count());
        $this->assertSame([], Storage::disk('local')->allFiles());
    }

    public function test_private_public_event_poster_is_delivered_to_guests_without_public_caching(): void
    {
        Storage::fake('local');
        $branch = IprmsaBranchFactory::new()->create();
        $event = EventFactory::new()->publishedApproved()->create([
            'branch_id' => $branch->id,
            'visibility' => 'public',
        ]);
        $image = $this->privateImage($event);

        $this->get(route('event-images.show', $image))
            ->assertOk()
            ->assertHeader('Content-Type', 'image/png')
            ->assertHeader('Cache-Control', 'max-age=0, no-store, private')
            ->assertHeader('X-Content-Type-Options', 'nosniff');
    }

    public function test_uitm_only_poster_requires_an_eligible_verified_participant_or_manager(): void
    {
        Storage::fake('local');
        $branch = IprmsaBranchFactory::new()->create();
        $event = EventFactory::new()->publishedApproved()->create([
            'branch_id' => $branch->id,
            'visibility' => 'uitm_only',
        ]);
        $image = $this->privateImage($event);
        $student = $this->userWithRole('uitm_student', [
            'email' => 'verified@student.uitm.edu.my',
            'email_verified_at' => now(),
            'user_type' => 'student',
        ]);
        $unverifiedStudent = $this->userWithRole('uitm_student', [
            'email' => 'unverified@student.uitm.edu.my',
            'email_verified_at' => null,
            'user_type' => 'student',
        ]);

        $this->get(route('event-images.show', $image))->assertNotFound();
        $this->actingAs($unverifiedStudent)->get(route('event-images.show', $image))->assertNotFound();
        $this->actingAs($student)->get(route('event-images.show', $image))->assertOk();
        $this->actingAs($this->userWithRole('system_admin'))->get(route('event-images.show', $image))->assertOk();
    }

    public function test_branch_only_draft_poster_is_available_only_to_its_branch_managers_and_admin(): void
    {
        Storage::fake('local');
        $branch = IprmsaBranchFactory::new()->create();
        $otherBranch = IprmsaBranchFactory::new()->create();
        $event = EventFactory::new()->create([
            'branch_id' => $branch->id,
            'visibility' => 'branch_only',
        ]);
        $image = $this->privateImage($event);
        $branchStaff = $this->branchUser('iprmsa_branch_staff', $branch);
        $otherBranchStaff = $this->branchUser('iprmsa_branch_staff', $otherBranch);

        $this->get(route('event-images.show', $image))->assertNotFound();
        $this->actingAs($otherBranchStaff)->get(route('event-images.show', $image))->assertNotFound();
        $this->actingAs($branchStaff)->get(route('event-images.show', $image))->assertOk();
        $this->actingAs($this->userWithRole('system_admin'))->get(route('event-images.show', $image))->assertOk();
    }

    public function test_soft_deleted_event_poster_returns_a_generic_noncacheable_404(): void
    {
        Storage::fake('local');
        $event = EventFactory::new()->publishedApproved()->create();
        $image = $this->privateImage($event);
        $event->delete();

        $this->get(route('event-images.show', $image))
            ->assertNotFound()
            ->assertContent('')
            ->assertHeader('Cache-Control', 'max-age=0, no-store, private');
    }

    public function test_legacy_public_disk_images_use_the_authorized_delivery_route_instead_of_direct_storage_urls(): void
    {
        Storage::fake('public');
        Storage::fake('local');
        $event = EventFactory::new()->publishedApproved()->create(['visibility' => 'public']);
        $legacyPath = 'legacy-events/approved-poster.png';
        $temporaryImage = UploadedFile::fake()->image('legacy.png');
        Storage::disk('public')->put($legacyPath, file_get_contents($temporaryImage->getRealPath()));
        $image = EventImage::query()->create([
            'event_id' => $event->id,
            'image_path' => $legacyPath,
            'caption' => 'Legacy image',
        ]);

        $homepage = $this->get(route('home'))->assertOk();
        $homepage->assertSee(route('event-images.show', $image), false);
        $homepage->assertDontSee('/storage/'.$legacyPath, false);
        $this->get(route('event-images.show', $image))->assertOk();
    }

    public function test_legacy_svg_media_is_not_listed_or_delivered_as_an_event_poster(): void
    {
        Storage::fake('public');
        Storage::fake('local');
        $event = EventFactory::new()->publishedApproved()->create(['visibility' => 'public']);
        $path = 'legacy-events/legacy-vector.svg';
        Storage::disk('public')->put($path, '<svg xmlns="http://www.w3.org/2000/svg"></svg>');
        $image = EventImage::query()->create([
            'event_id' => $event->id,
            'image_path' => $path,
            'caption' => 'Legacy vector image',
        ]);

        $this->get(route('home'))
            ->assertOk()
            ->assertDontSee(route('event-images.show', $image), false)
            ->assertDontSee($path);
        $this->get(route('event-images.show', $image))->assertNotFound();
    }

    private function validPayload(array $overrides = []): array
    {
        $category = EventCategoryFactory::new()->create();
        $start = now('Asia/Kuala_Lumpur')->addDays(14)->setTime(10, 0);

        return array_merge([
            'title' => 'Test Event Submission',
            'description' => 'A test event description with enough context for participants.',
            'category_id' => $category->id,
            'campus_id' => null,
            'venue' => 'Main Hall',
            'start_datetime' => $start->format('Y-m-d\\TH:i'),
            'end_datetime' => $start->copy()->addHours(2)->format('Y-m-d\\TH:i'),
            'registration_deadline' => null,
            'capacity' => null,
            'visibility' => 'public',
        ], $overrides);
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

    private function branchUser(string $roleSlug, IprmsaBranch $branch, bool $isLead = false, array $attributes = []): User
    {
        $user = $this->userWithRole($roleSlug, $attributes);
        $this->addBranchMember($user, $branch, $isLead);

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

    private function privateImage(Event $event): EventImage
    {
        $path = 'event-posters/'.$event->id.'/'.Str::uuid().'.png';
        $temporaryImage = UploadedFile::fake()->image('poster.png');
        Storage::disk('local')->put($path, file_get_contents($temporaryImage->getRealPath()));

        return EventImage::query()->create([
            'event_id' => $event->id,
            'image_path' => $path,
            'caption' => 'Test poster',
        ]);
    }
}
