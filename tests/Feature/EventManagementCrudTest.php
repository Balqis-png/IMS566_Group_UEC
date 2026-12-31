<?php

namespace Tests\Feature;

use App\Models\Attendance;
use App\Models\AuditLog;
use App\Models\BranchMember;
use App\Models\Event;
use App\Models\EventApproval;
use App\Models\EventImage;
use App\Models\IprmsaBranch;
use App\Models\Registration;
use App\Models\Role;
use App\Models\Ticket;
use App\Models\User;
use App\Services\EventDiscoveryService;
use Carbon\CarbonImmutable;
use Database\Factories\EventCategoryFactory;
use Database\Factories\EventFactory;
use Database\Factories\IprmsaBranchFactory;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use RuntimeException;
use Tests\TestCase;
use Throwable;

class EventManagementCrudTest extends TestCase
{
    use RefreshDatabase;

    public function test_management_details_are_available_only_to_authorized_management_accounts(): void
    {
        $branch = IprmsaBranchFactory::new()->create();
        $staff = $this->branchUser('iprmsa_branch_staff', $branch);
        $head = $this->branchUser('iprmsa_ketua_staff', $branch, true);
        $admin = $this->userWithRole('system_admin');
        $student = $this->userWithRole('uitm_student');
        $event = EventFactory::new()->create(['branch_id' => $branch->id, 'title' => 'Details event']);
        $registration = Registration::query()->create([
            'event_id' => $event->id,
            'participant_name' => 'Test Participant',
            'participant_email' => 'details@example.test',
            'participant_phone' => '0123456789',
            'participant_type' => 'public',
        ]);
        $ticket = Ticket::query()->create([
            'registration_id' => $registration->id,
            'ticket_code' => 'UEC-DETAILS-1',
            'qr_payload' => 'uec:details:1',
        ]);
        Attendance::query()->create(['ticket_id' => $ticket->id]);

        $this->actingAs($staff)
            ->get(route('branch.events.show', $event))
            ->assertOk()
            ->assertSee('Details event')
            ->assertSee('Unsubmitted Draft')
            ->assertSee('Attendance records')
            ->assertSee('MYT')
            ->assertViewHas('event', fn (Event $details): bool => $details->registrations_count === 1
                && $details->confirmed_registrations_count === 1
                && $details->attendance_count === 1);
        $this->actingAs($head)->get(route('branch.events.show', $event))->assertOk();
        $this->actingAs($admin)->get(route('admin.events.show', $event))->assertOk();
        $this->actingAs($student)->get(route('branch.events.show', $event))->assertForbidden();
        $this->get(route('admin.events.show', $event))->assertForbidden();
    }

    public function test_branch_event_details_and_edit_are_hidden_from_another_branch_and_creator(): void
    {
        $branch = IprmsaBranchFactory::new()->create();
        $otherBranch = IprmsaBranchFactory::new()->create();
        $owner = $this->branchUser('iprmsa_branch_staff', $branch);
        $colleague = $this->branchUser('iprmsa_branch_staff', $branch);
        $otherStaff = $this->branchUser('iprmsa_branch_staff', $otherBranch);
        $event = EventFactory::new()->create(['branch_id' => $branch->id, 'created_by' => $owner->id]);

        $this->actingAs($otherStaff)->get(route('branch.events.show', $event))->assertNotFound();
        $this->actingAs($colleague)->get(route('branch.events.edit', $event))->assertNotFound();
        $this->actingAs($owner)->get(route('branch.events.edit', $event))->assertOk();
    }

    public function test_owner_can_update_an_eligible_draft_and_myt_datetimes_are_stored_as_utc(): void
    {
        $branch = IprmsaBranchFactory::new()->create();
        $staff = $this->branchUser('iprmsa_branch_staff', $branch);
        $event = EventFactory::new()->create([
            'branch_id' => $branch->id,
            'created_by' => $staff->id,
            'title' => 'Original draft',
        ]);
        $slug = $event->slug;

        $this->actingAs($staff)
            ->put(route('branch.events.update', $event), $this->validPayload([
                'title' => 'Updated draft',
                'start_datetime' => '2027-03-10T10:30',
                'end_datetime' => '2027-03-10T14:00',
                'registration_deadline' => '',
                'capacity' => '',
                'poster_action' => 'keep',
                'poster_caption' => '',
            ]))
            ->assertRedirect(route('branch.events.show', $event));

        $event->refresh();
        $this->assertSame('Updated draft', $event->title);
        $this->assertSame($slug, $event->slug);
        $this->assertSame($staff->id, $event->created_by);
        $this->assertSame($branch->id, $event->branch_id);
        $this->assertSame('2027-03-10 02:30:00', $event->getRawOriginal('start_datetime'));
        $this->assertSame('2027-03-10 06:00:00', $event->getRawOriginal('end_datetime'));
        $this->assertNull($event->getRawOriginal('registration_deadline'));
        $this->assertDatabaseHas('audit_logs', [
            'user_id' => $staff->id,
            'action' => 'event.material_updated',
            'auditable_id' => $event->id,
        ]);
    }

    public function test_update_rejects_server_controlled_fields_and_invalid_branch_only_registration_values(): void
    {
        $branch = IprmsaBranchFactory::new()->create();
        $staff = $this->branchUser('iprmsa_branch_staff', $branch);
        $event = EventFactory::new()->create(['branch_id' => $branch->id, 'created_by' => $staff->id]);

        $this->actingAs($staff)
            ->from(route('branch.events.edit', $event))
            ->put(route('branch.events.update', $event), $this->validPayload([
                'branch_id' => IprmsaBranchFactory::new()->create()->id,
                'visibility' => 'branch_only',
                'capacity' => '25',
            ]))
            ->assertRedirect(route('branch.events.edit', $event))
            ->assertSessionHasErrors(['branch_id', 'capacity']);

        $this->assertSame($branch->id, $event->fresh()->branch_id);
        $this->assertSame('public', $event->fresh()->visibility);
    }

    public function test_submitted_event_and_event_with_registration_cannot_be_edited(): void
    {
        $branch = IprmsaBranchFactory::new()->create();
        $staff = $this->branchUser('iprmsa_branch_staff', $branch);
        $submitted = EventFactory::new()->create(['branch_id' => $branch->id, 'created_by' => $staff->id]);
        EventApproval::query()->create([
            'event_id' => $submitted->id,
            'reviewed_by' => $staff->id,
            'action' => 'submitted',
        ]);

        $registered = EventFactory::new()->create(['branch_id' => $branch->id, 'created_by' => $staff->id]);
        Registration::query()->create([
            'event_id' => $registered->id,
            'participant_name' => 'Test Participant',
            'participant_email' => 'participant@example.test',
            'participant_phone' => '0123456789',
            'participant_type' => 'public',
        ]);

        $this->actingAs($staff)->get(route('branch.events.edit', $submitted))->assertNotFound();
        $this->get(route('branch.events.edit', $registered))->assertNotFound();

        $approvedWithActivity = EventFactory::new()->publishedApproved()->create([
            'branch_id' => $branch->id,
            'created_by' => $staff->id,
        ]);
        Registration::query()->create([
            'event_id' => $approvedWithActivity->id,
            'participant_name' => 'Approved Participant',
            'participant_email' => 'approved-activity@example.test',
            'participant_phone' => '0123456789',
            'participant_type' => 'public',
        ]);
        $this->get(route('branch.events.edit', $approvedWithActivity))->assertNotFound();
    }

    public function test_revision_requested_events_remain_editable_and_rejected_edits_can_be_resubmitted(): void
    {
        $branch = IprmsaBranchFactory::new()->create();
        $staff = $this->branchUser('iprmsa_branch_staff', $branch);
        $head = $this->branchUser('iprmsa_ketua_staff', $branch, true);
        $revisionRequested = EventFactory::new()->create([
            'branch_id' => $branch->id,
            'created_by' => $staff->id,
            'approval_status' => 'revision_requested',
        ]);
        EventApproval::query()->create([
            'event_id' => $revisionRequested->id,
            'reviewed_by' => $head->id,
            'action' => 'revision_requested',
            'remarks' => 'Please update the schedule.',
        ]);

        $this->actingAs($staff)
            ->put(route('branch.events.update', $revisionRequested), $this->validPayload())
            ->assertRedirect();
        $this->assertSame('revision_requested', $revisionRequested->fresh()->approval_status);
        $this->post(route('branch.events.submit', $revisionRequested->id))->assertRedirect();
        $this->assertSame('submitted', EventApproval::query()->where('event_id', $revisionRequested->id)->latest('id')->value('action'));

        $rejected = EventFactory::new()->create([
            'branch_id' => $branch->id,
            'created_by' => $staff->id,
            'approval_status' => 'rejected',
        ]);
        EventApproval::query()->create([
            'event_id' => $rejected->id,
            'reviewed_by' => $head->id,
            'action' => 'rejected',
            'remarks' => 'Please make the event details clearer.',
        ]);

        $this->put(route('branch.events.update', $rejected), $this->validPayload(['title' => 'Revised rejected event']))
            ->assertRedirect();
        $this->assertSame('rejected', $rejected->fresh()->approval_status);
        $this->post(route('branch.events.submit', $rejected->id))->assertRedirect();
        $this->assertSame('pending', $rejected->fresh()->approval_status);
        $this->assertSame('submitted', EventApproval::query()->where('event_id', $rejected->id)->latest('id')->value('action'));
    }

    public function test_approved_material_edit_invalidates_discovery_and_can_only_return_to_review_after_resubmission(): void
    {
        $this->travelTo(CarbonImmutable::parse('2026-12-01 00:00:00', 'UTC'));
        $branch = IprmsaBranchFactory::new()->create();
        $staff = $this->branchUser('iprmsa_branch_staff', $branch);
        $head = $this->branchUser('iprmsa_ketua_staff', $branch, true);
        $event = EventFactory::new()->publishedApproved($head)->create([
            'branch_id' => $branch->id,
            'created_by' => $staff->id,
            'start_datetime' => CarbonImmutable::parse('2027-04-01 01:00:00', 'UTC'),
            'end_datetime' => CarbonImmutable::parse('2027-04-01 05:00:00', 'UTC'),
            'registration_deadline' => CarbonImmutable::parse('2027-03-30 15:59:00', 'UTC'),
        ]);
        EventApproval::query()->create([
            'event_id' => $event->id,
            'reviewed_by' => $head->id,
            'action' => 'approved',
            'remarks' => 'Approved for publication.',
        ]);

        $this->assertTrue(app(EventDiscoveryService::class)->queryFor()->whereKey($event->id)->exists());
        $this->actingAs($staff)
            ->put(route('branch.events.update', $event), $this->validPayload([
                'title' => 'Updated approved event',
                'start_datetime' => '2027-04-01T10:00',
                'end_datetime' => '2027-04-01T14:00',
                'registration_deadline' => '2027-03-30T23:59',
                'poster_action' => 'keep',
                'poster_caption' => '',
            ]))
            ->assertRedirect(route('branch.events.show', $event));

        $this->assertSame('draft', $event->fresh()->status);
        $this->assertSame('pending', $event->fresh()->approval_status);
        $this->assertNull($event->fresh()->approved_by);
        $this->assertNull($event->fresh()->approved_at);
        $this->assertFalse(app(EventDiscoveryService::class)->queryFor()->whereKey($event->id)->exists());
        $this->assertSame(1, EventApproval::query()->where('event_id', $event->id)->count());
        $this->assertSame('approved', EventApproval::query()->where('event_id', $event->id)->latest('id')->value('action'));

        $this->post(route('branch.events.submit', $event->id))->assertRedirect();

        $this->assertSame(2, EventApproval::query()->where('event_id', $event->id)->count());
        $this->assertSame('submitted', EventApproval::query()->where('event_id', $event->id)->latest('id')->value('action'));
        $this->assertFalse(app(EventDiscoveryService::class)->queryFor()->whereKey($event->id)->exists());
    }

    public function test_owner_can_update_the_poster_caption_replace_and_remove_without_exposing_its_path(): void
    {
        Storage::fake('local');
        $branch = IprmsaBranchFactory::new()->create();
        $staff = $this->branchUser('iprmsa_branch_staff', $branch);
        $event = EventFactory::new()->create(['branch_id' => $branch->id, 'created_by' => $staff->id]);
        $oldPath = $this->storePrivatePoster($event, 'old poster');
        $image = EventImage::query()->create([
            'event_id' => $event->id,
            'image_path' => $oldPath,
            'caption' => 'Original caption',
            'is_banner' => true,
        ]);

        $this->actingAs($staff)
            ->get(route('branch.events.show', $event))
            ->assertOk()
            ->assertDontSee($oldPath);

        $this->put(route('branch.events.update', $event), $this->validPayload([
            'poster_action' => 'keep',
            'poster_caption' => 'Updated caption',
        ]))
            ->assertRedirect();
        $this->assertSame($oldPath, $image->fresh()->image_path);
        $this->assertSame('Updated caption', $image->fresh()->caption);
        Storage::disk('local')->assertExists($oldPath);

        $this->put(route('branch.events.update', $event), $this->validPayload([
            'poster_action' => 'replace',
            'poster' => UploadedFile::fake()->image('new-poster.png'),
            'poster_caption' => 'Replacement caption',
        ]))->assertRedirect();
        $image->refresh();
        $newPath = $image->image_path;
        $this->assertNotSame($oldPath, $newPath);
        $this->assertStringStartsWith('event-posters/'.$event->id.'/', $newPath);
        Storage::disk('local')->assertMissing($oldPath);
        Storage::disk('local')->assertExists($newPath);

        $this->put(route('branch.events.update', $event), $this->validPayload([
            'poster_action' => 'remove',
            'poster_caption' => '',
        ]))->assertRedirect();
        $this->assertDatabaseMissing('event_images', ['id' => $image->id]);
        Storage::disk('local')->assertMissing($newPath);
    }

    public function test_replacing_a_shared_poster_does_not_delete_a_file_still_referenced_elsewhere(): void
    {
        Storage::fake('local');
        $branch = IprmsaBranchFactory::new()->create();
        $staff = $this->branchUser('iprmsa_branch_staff', $branch);
        $event = EventFactory::new()->create(['branch_id' => $branch->id, 'created_by' => $staff->id]);
        $otherEvent = EventFactory::new()->create(['branch_id' => $branch->id]);
        $sharedPath = $this->storePrivatePoster($event, 'shared poster');
        $image = EventImage::query()->create(['event_id' => $event->id, 'image_path' => $sharedPath, 'is_banner' => true]);
        EventImage::query()->create(['event_id' => $otherEvent->id, 'image_path' => $sharedPath]);

        $this->actingAs($staff)
            ->put(route('branch.events.update', $event), $this->validPayload([
                'poster_action' => 'replace',
                'poster' => UploadedFile::fake()->image('replacement.png'),
            ]))
            ->assertRedirect();

        $this->assertNotSame($sharedPath, $image->fresh()->image_path);
        Storage::disk('local')->assertExists($sharedPath);
    }

    public function test_failed_material_update_removes_the_newly_uploaded_poster_and_rolls_back_changes(): void
    {
        Storage::fake('local');
        $branch = IprmsaBranchFactory::new()->create();
        $staff = $this->branchUser('iprmsa_branch_staff', $branch);
        $event = EventFactory::new()->create(['branch_id' => $branch->id, 'created_by' => $staff->id, 'title' => 'Before failure']);
        AuditLog::creating(function (): void {
            throw new RuntimeException('Simulated audit failure.');
        });

        try {
            $this->withoutExceptionHandling();
            $this->actingAs($staff)->put(route('branch.events.update', $event), $this->validPayload([
                'title' => 'Should roll back',
                'poster_action' => 'replace',
                'poster' => UploadedFile::fake()->image('rollback.png'),
            ]));
            $this->fail('Expected the simulated audit failure.');
        } catch (Throwable $exception) {
            $this->assertSame('Simulated audit failure.', $exception->getMessage());
        }

        $this->assertSame('Before failure', $event->fresh()->title);
        $this->assertSame(0, EventImage::query()->where('event_id', $event->id)->count());
        Storage::disk('local')->assertDirectoryEmpty('event-posters/'.$event->id);
    }

    public function test_only_an_owned_unsubmitted_draft_without_activity_can_be_soft_deleted(): void
    {
        Storage::fake('local');
        $branch = IprmsaBranchFactory::new()->create();
        $staff = $this->branchUser('iprmsa_branch_staff', $branch);
        $event = EventFactory::new()->create(['branch_id' => $branch->id, 'created_by' => $staff->id]);
        $path = $this->storePrivatePoster($event, 'poster retained after deletion');
        $image = EventImage::query()->create(['event_id' => $event->id, 'image_path' => $path]);

        $this->actingAs($staff)
            ->delete(route('branch.events.destroy', $event))
            ->assertRedirect(route('branch.events.index'));

        $this->assertSoftDeleted('events', ['id' => $event->id]);
        $this->assertDatabaseHas('event_images', ['id' => $image->id, 'event_id' => $event->id]);
        $this->assertDatabaseHas('audit_logs', [
            'user_id' => $staff->id,
            'action' => 'event.soft_deleted',
            'auditable_id' => $event->id,
        ]);
        Storage::disk('local')->assertExists($path);
        $this->get(route('event-images.show', $image))->assertNotFound();
    }

    public function test_submitted_rejected_and_activity_events_cannot_be_soft_deleted(): void
    {
        $branch = IprmsaBranchFactory::new()->create();
        $staff = $this->branchUser('iprmsa_branch_staff', $branch);
        $submitted = EventFactory::new()->create(['branch_id' => $branch->id, 'created_by' => $staff->id]);
        EventApproval::query()->create(['event_id' => $submitted->id, 'reviewed_by' => $staff->id, 'action' => 'submitted']);
        $rejected = EventFactory::new()->create([
            'branch_id' => $branch->id,
            'created_by' => $staff->id,
            'approval_status' => 'rejected',
        ]);
        EventApproval::query()->create(['event_id' => $rejected->id, 'reviewed_by' => $staff->id, 'action' => 'rejected', 'remarks' => 'Not accepted.']);
        $registered = EventFactory::new()->create(['branch_id' => $branch->id, 'created_by' => $staff->id]);
        Registration::query()->create([
            'event_id' => $registered->id,
            'participant_name' => 'Test Participant',
            'participant_email' => 'delete-check@example.test',
            'participant_phone' => '0123456789',
            'participant_type' => 'public',
        ]);

        foreach ([$submitted, $rejected, $registered] as $event) {
            $this->actingAs($staff)->delete(route('branch.events.destroy', $event))->assertStatus(409);
            $this->assertNull($event->fresh()->deleted_at);
        }
    }

    public function test_ketua_can_manage_an_eligible_same_branch_draft_while_other_roles_remain_restricted(): void
    {
        $branch = IprmsaBranchFactory::new()->create();
        $owner = $this->branchUser('iprmsa_branch_staff', $branch);
        $head = $this->branchUser('iprmsa_ketua_staff', $branch, true);
        $admin = $this->userWithRole('system_admin');
        $student = $this->userWithRole('uitm_student');
        $event = EventFactory::new()->create(['branch_id' => $branch->id, 'created_by' => $owner->id]);
        $inactiveOwner = $this->branchUser('iprmsa_branch_staff', $branch, false, ['is_active' => false]);
        $inactiveEvent = EventFactory::new()->create(['branch_id' => $branch->id, 'created_by' => $inactiveOwner->id]);

        $this->actingAs($head)->get(route('branch.events.edit', $event))->assertOk();
        $this->delete(route('branch.events.destroy', $event))->assertRedirect(route('branch.events.index'));
        $this->assertSoftDeleted('events', ['id' => $event->id]);

        foreach ([$admin, $student] as $user) {
            $this->actingAs($user)->get(route('branch.events.edit', $event))->assertForbidden();
            $this->delete(route('branch.events.destroy', $event))->assertForbidden();
        }

        $this->actingAs($inactiveOwner)->get(route('branch.events.edit', $inactiveEvent))->assertForbidden();
        $this->delete(route('branch.events.destroy', $inactiveEvent))->assertForbidden();
    }

    /**
     * @param  array<string, mixed>  $overrides
     * @return array<string, mixed>
     */
    private function validPayload(array $overrides = []): array
    {
        return array_merge([
            'title' => 'Updated event title',
            'description' => 'A complete description for the updated event.',
            'category_id' => EventCategoryFactory::new()->create()->id,
            'campus_id' => '',
            'venue' => 'Main Hall',
            'start_datetime' => '2027-04-10T09:00',
            'end_datetime' => '2027-04-10T12:00',
            'registration_deadline' => '2027-04-08T23:00',
            'capacity' => '40',
            'visibility' => 'public',
            'poster_action' => 'keep',
            'poster_caption' => '',
        ], $overrides);
    }

    private function branchUser(string $roleSlug, IprmsaBranch $branch, bool $isLead = false, array $attributes = []): User
    {
        $user = $this->userWithRole($roleSlug, $attributes);
        BranchMember::query()->create([
            'branch_id' => $branch->id,
            'user_id' => $user->id,
            'position' => $isLead ? 'Ketua Staff' : 'Branch Staff',
            'is_lead' => $isLead,
            'joined_at' => now()->toDateString(),
        ]);

        return $user;
    }

    private function userWithRole(string $roleSlug, array $attributes = []): User
    {
        $user = User::factory()->create($attributes);
        $role = Role::query()->firstOrCreate(
            ['slug' => $roleSlug],
            ['name' => str($roleSlug)->replace('_', ' ')->title()->toString()]
        );
        $user->roles()->attach($role->id);

        return $user;
    }

    private function storePrivatePoster(Event $event, string $contents): string
    {
        $path = 'event-posters/'.$event->id.'/'.Str::uuid().'.png';
        $temporaryImage = UploadedFile::fake()->image('poster.png');
        Storage::disk('local')->put($path, file_get_contents($temporaryImage->getRealPath()) ?: $contents);

        return $path;
    }
}
