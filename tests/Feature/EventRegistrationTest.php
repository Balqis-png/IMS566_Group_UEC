<?php

namespace Tests\Feature;

use App\Models\Attendance;
use App\Models\BranchMember;
use App\Models\Event;
use App\Models\IprmsaBranch;
use App\Models\Registration;
use App\Models\Role;
use App\Models\Ticket;
use App\Models\User;
use Database\Factories\EventFactory;
use Database\Factories\IprmsaBranchFactory;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Str;
use Tests\TestCase;

class EventRegistrationTest extends TestCase
{
    use RefreshDatabase;

    public function test_guest_can_register_for_public_event_without_account_and_server_controls_identity(): void
    {
        $event = $this->publishedEvent();
        $form = $this->get(route('events.show', $event))->assertOk();
        $form->assertSee('name="participant_name"', false)
            ->assertSee('name="participant_email"', false)
            ->assertSee('name="participant_phone"', false);

        $response = $this->followingRedirects()->post(route('events.registrations.store', $event), [
            'participant_name' => 'Guest Participant',
            'participant_email' => '  GUEST.PARTICIPANT@EXAMPLE.TEST  ',
            'participant_phone' => '012-345 6789',
            'organization_faculty' => 'Community Group',
            'participant_type' => 'uitm_student',
            'user_id' => 99999,
            'event_id' => 99999,
            'status' => 'waitlisted',
            'registered_at' => '2001-01-01 00:00:00',
        ]);

        $response->assertOk()
            ->assertSee('Your registration is confirmed.')
            ->assertSee('data-ticket-qr', false)
            ->assertDontSee('name="participant_name"', false);
        $this->assertDatabaseHas('registrations', [
            'event_id' => $event->id,
            'user_id' => null,
            'participant_name' => 'Guest Participant',
            'participant_email' => 'guest.participant@example.test',
            'participant_phone' => '012-345 6789',
            'participant_type' => 'public',
            'status' => 'confirmed',
            'uitm_id' => null,
        ]);
        $this->assertDatabaseCount('tickets', 1);
    }

    public function test_verified_students_and_staff_register_using_account_identity(): void
    {
        foreach ([
            ['uitm_student', 'student@student.uitm.edu.my', 'uitm_student'],
            ['uitm_staff', 'staff@staff.uitm.edu.my', 'uitm_staff'],
        ] as [$role, $email, $participantType]) {
            $event = $this->publishedEvent();
            $user = $this->userWithRole($role, [
                'name' => 'Verified '.$participantType,
                'email' => $email,
                'email_verified_at' => now(),
                'uitm_id' => 'UEC-'.Str::upper(Str::random(8)),
                'user_type' => 'public',
            ]);

            $this->actingAs($user)->get(route('events.show', $event))
                ->assertOk()
                ->assertSee($user->name)
                ->assertSee($user->email)
                ->assertSee($user->uitm_id);

            $this->actingAs($user)->post(route('events.registrations.store', $event), [
                'participant_phone' => $user->phone_number,
                'organization_faculty' => 'Faculty of Computing',
                'participant_name' => 'Impersonated Name',
                'participant_email' => 'attacker@example.test',
                'participant_type' => 'public',
                'uitm_id' => 'FORGED-ID',
                'user_id' => 99999,
                'status' => 'cancelled',
            ])->assertRedirect(route('registrations.index'));

            $this->assertDatabaseHas('registrations', [
                'event_id' => $event->id,
                'user_id' => $user->id,
                'participant_name' => $user->name,
                'participant_email' => $email,
                'participant_type' => $participantType,
                'uitm_id' => $user->uitm_id,
                'status' => 'confirmed',
            ]);
            $this->assertDatabaseMissing('registrations', ['event_id' => $event->id, 'participant_email' => 'attacker@example.test']);
            $registration = Registration::query()->where('event_id', $event->id)->where('user_id', $user->id)->firstOrFail();
            $this->assertDatabaseHas('tickets', ['registration_id' => $registration->id, 'status' => 'valid']);
            $this->get(route('tickets.participant.show', $registration))
                ->assertOk()
                ->assertSee('data-ticket-qr', false)
                ->assertHeader('Cache-Control', 'max-age=0, no-store, private');
        }
    }

    public function test_management_roles_cannot_register_even_with_overlapping_participant_role(): void
    {
        $event = $this->publishedEvent();

        foreach (['system_admin', 'iprmsa_branch_staff', 'iprmsa_ketua_staff'] as $managementRole) {
            $user = $this->userWithRole('uitm_student', [
                'email' => Str::slug($managementRole).$event->id.'@student.uitm.edu.my',
                'email_verified_at' => now(),
            ]);
            $this->assignRole($user, $managementRole);

            $this->actingAs($user)
                ->post(route('events.registrations.store', $event), ['participant_phone' => '0123456789'])
                ->assertForbidden();
        }

        $this->assertDatabaseCount('registrations', 0);
    }

    public function test_unverified_inactive_or_domain_mismatched_accounts_cannot_register(): void
    {
        $event = $this->publishedEvent();
        $accounts = [
            $this->userWithRole('uitm_student', [
                'email' => 'unverified@student.uitm.edu.my',
                'email_verified_at' => null,
            ]),
            $this->userWithRole('uitm_student', [
                'email' => 'inactive@student.uitm.edu.my',
                'is_active' => false,
            ]),
            $this->userWithRole('uitm_student', ['email' => 'wrong-domain@staff.uitm.edu.my']),
        ];

        foreach ($accounts as $user) {
            $this->actingAs($user)
                ->post(route('events.registrations.store', $event), ['participant_phone' => '0123456789'])
                ->assertForbidden();
        }

        $this->assertDatabaseCount('registrations', 0);
    }

    public function test_guest_cannot_register_for_uitm_only_branch_only_or_ineligible_lifecycle_events(): void
    {
        $events = [
            $this->publishedEvent(['visibility' => 'uitm_only']),
            $this->publishedEvent(['visibility' => 'branch_only']),
            $this->publishedEvent(['status' => 'cancelled']),
            $this->publishedEvent(['status' => 'draft']),
            $this->publishedEvent(['approval_status' => 'pending']),
            $this->publishedEvent(['approval_status' => 'rejected']),
        ];

        foreach ($events as $event) {
            $this->post(route('events.registrations.store', $event), $this->guestDetails())
                ->assertNotFound();
        }

        $this->assertDatabaseCount('registrations', 0);
    }

    public function test_public_and_uitm_event_accepts_guest_and_verified_participant_registration(): void
    {
        $event = $this->publishedEvent(['visibility' => 'public_uitm']);
        $participant = $this->userWithRole('uitm_student', ['email' => 'public-uitm@student.uitm.edu.my']);

        $this->post(route('events.registrations.store', $event), $this->guestDetails('public-uitm-guest@example.test'))
            ->assertRedirect(route('tickets.guest.show'));

        $this->actingAs($participant)
            ->post(route('events.registrations.store', $event), ['participant_phone' => $participant->phone_number])
            ->assertRedirect(route('registrations.index'));

        $this->assertDatabaseHas('registrations', [
            'event_id' => $event->id,
            'participant_email' => 'public-uitm-guest@example.test',
            'participant_type' => 'public',
            'status' => 'confirmed',
        ]);
        $this->assertDatabaseHas('registrations', [
            'event_id' => $event->id,
            'user_id' => $participant->id,
            'participant_type' => 'uitm_student',
            'status' => 'confirmed',
        ]);
        $this->assertDatabaseCount('tickets', 2);
    }

    public function test_verified_participants_can_register_for_uitm_only_but_not_branch_only_events(): void
    {
        $user = $this->userWithRole('uitm_student', ['email' => 'eligible@student.uitm.edu.my']);
        $uitmEvent = $this->publishedEvent(['visibility' => 'uitm_only']);
        $branchEvent = $this->publishedEvent(['visibility' => 'branch_only']);

        $this->actingAs($user)
            ->post(route('events.registrations.store', $uitmEvent), ['participant_phone' => $user->phone_number])
            ->assertRedirect(route('registrations.index'));
        $this->post(route('events.registrations.store', $branchEvent), ['participant_phone' => $user->phone_number])
            ->assertNotFound();

        $this->assertDatabaseHas('registrations', ['event_id' => $uitmEvent->id, 'user_id' => $user->id]);
        $this->assertDatabaseMissing('registrations', ['event_id' => $branchEvent->id, 'user_id' => $user->id]);
    }

    public function test_guest_registration_validation_rejects_bad_contact_values_without_writing(): void
    {
        $event = $this->publishedEvent();

        $response = $this->from(route('events.show', $event))->post(route('events.registrations.store', $event), [
            'participant_name' => '',
            'participant_email' => 'invalid-email',
            'participant_phone' => 'letters-only',
            'organization_faculty' => str_repeat('x', 151),
        ]);

        $response->assertRedirect(route('events.show', $event))
            ->assertSessionHasErrors(['participant_name', 'participant_email', 'participant_phone', 'organization_faculty']);
        $this->assertDatabaseCount('registrations', 0);
    }

    public function test_registration_deadline_and_event_start_are_exclusive_utc_boundaries(): void
    {
        $this->travelTo('2026-11-01 10:00:00');
        $deadlineEvent = $this->publishedEvent([
            'start_datetime' => now('UTC')->addDay(),
            'end_datetime' => now('UTC')->addDay()->addHours(2),
            'registration_deadline' => now('UTC'),
        ]);
        $startEvent = $this->publishedEvent([
            'start_datetime' => now('UTC'),
            'end_datetime' => now('UTC')->addHours(2),
            'registration_deadline' => null,
        ]);

        foreach ([$deadlineEvent, $startEvent] as $event) {
            $this->from(route('events.show', $event))
                ->post(route('events.registrations.store', $event), $this->guestDetails())
                ->assertSessionHasErrors('event_registration');
        }

        $this->assertDatabaseCount('registrations', 0);
    }

    public function test_full_event_rejects_registration_and_waitlisted_or_cancelled_rows_do_not_occupy_capacity(): void
    {
        $event = $this->publishedEvent(['capacity' => 1]);
        $this->registration($event, ['participant_email' => 'waitlisted@example.test', 'status' => 'waitlisted']);
        $this->registration($event, ['participant_email' => 'cancelled@example.test', 'status' => 'cancelled']);

        $this->post(route('events.registrations.store', $event), $this->guestDetails('open@example.test'))
            ->assertRedirect(route('tickets.guest.show'));
        $this->assertDatabaseHas('registrations', ['event_id' => $event->id, 'participant_email' => 'open@example.test', 'status' => 'confirmed']);

        $fullEvent = $this->publishedEvent(['capacity' => 1]);
        $this->registration($fullEvent, ['participant_email' => 'confirmed@example.test', 'status' => 'confirmed']);
        $this->from(route('events.show', $fullEvent))
            ->post(route('events.registrations.store', $fullEvent), $this->guestDetails('full@example.test'))
            ->assertSessionHasErrors('event_registration');

        $this->assertDatabaseMissing('registrations', ['event_id' => $fullEvent->id, 'participant_email' => 'full@example.test']);
        $this->assertDatabaseMissing('registrations', ['event_id' => $fullEvent->id, 'participant_email' => 'full@example.test', 'status' => 'waitlisted']);
    }

    public function test_duplicate_guest_email_is_normalized_and_owned_cancelled_registration_is_reactivated(): void
    {
        $event = $this->publishedEvent();
        $details = $this->guestDetails('same.person@example.test');
        $this->post(route('events.registrations.store', $event), $details)->assertRedirect(route('tickets.guest.show'));
        $registration = Registration::query()->where('event_id', $event->id)->firstOrFail();

        $this->from(route('events.show', $event))
            ->post(route('events.registrations.store', $event), $this->guestDetails(' SAME.PERSON@EXAMPLE.TEST '))
            ->assertSessionHasErrors('participant_email');
        $this->assertDatabaseCount('registrations', 1);

        $ownedEvent = $this->publishedEvent();
        $user = $this->userWithRole('uitm_student', ['email' => 'same.account@student.uitm.edu.my']);
        $ownedRegistration = $this->registration($ownedEvent, [
            'user_id' => $user->id,
            'participant_email' => $user->email,
            'participant_name' => $user->name,
            'participant_type' => 'uitm_student',
            'status' => 'cancelled',
        ]);

        $this->actingAs($user)->post(route('events.registrations.store', $ownedEvent), [
            'participant_phone' => $user->phone_number,
        ])->assertRedirect(route('registrations.index'));

        $this->assertDatabaseCount('registrations', 2);
        $this->assertDatabaseHas('registrations', ['id' => $registration->id, 'status' => 'confirmed']);
        $this->assertDatabaseHas('registrations', ['id' => $ownedRegistration->id, 'status' => 'confirmed']);
    }

    public function test_guest_cannot_reactivate_cancelled_registration_by_email_alone(): void
    {
        $event = $this->publishedEvent();
        $registration = $this->registration($event, [
            'participant_email' => 'previous-guest@example.test',
            'status' => 'cancelled',
        ]);

        $this->from(route('events.show', $event))
            ->post(route('events.registrations.store', $event), $this->guestDetails('previous-guest@example.test'))
            ->assertSessionHasErrors('participant_email');

        $this->assertDatabaseHas('registrations', ['id' => $registration->id, 'status' => 'cancelled']);
    }

    public function test_my_registrations_lists_only_owned_participant_records_and_links_from_shared_navigation(): void
    {
        $user = $this->userWithRole('uitm_student', ['email' => 'mine@student.uitm.edu.my']);
        $otherUser = $this->userWithRole('uitm_staff', ['email' => 'other@staff.uitm.edu.my']);
        $mine = $this->publishedEvent(['title' => 'Owned Registration Event']);
        $other = $this->publishedEvent(['title' => 'Private Other Registration Event']);
        $this->registration($mine, ['user_id' => $user->id, 'participant_email' => $user->email, 'participant_name' => $user->name, 'participant_type' => 'uitm_student']);
        $this->registration($other, ['user_id' => $otherUser->id, 'participant_email' => $otherUser->email, 'participant_name' => $otherUser->name, 'participant_type' => 'uitm_staff']);

        $response = $this->actingAs($user)->get(route('registrations.index'))->assertOk();
        $response->assertSee('Owned Registration Event')
            ->assertDontSee('Private Other Registration Event')
            ->assertSee('Edit Registration')
            ->assertSee('Cancel Registration')
            ->assertSee('View Event')
            ->assertSee('data-confirm-action', false)
            ->assertSee(route('registrations.index'), false);
    }

    public function test_registration_actions_are_hidden_for_cancelled_or_started_registrations(): void
    {
        $user = $this->userWithRole('uitm_student', ['email' => 'action-owner@student.uitm.edu.my']);
        $futureEvent = $this->publishedEvent(['title' => 'Cancelled Registration Event']);
        $cancelled = $this->registration($futureEvent, [
            'user_id' => $user->id,
            'participant_email' => $user->email,
            'participant_name' => $user->name,
            'participant_type' => 'uitm_student',
            'status' => 'cancelled',
        ]);
        $startedEvent = $this->publishedEvent([
            'title' => 'Started Registration Event',
            'start_datetime' => now('UTC')->subMinute(),
            'end_datetime' => now('UTC')->addHours(2),
        ]);
        $started = $this->registration($startedEvent, [
            'user_id' => $user->id,
            'participant_email' => $user->email,
            'participant_name' => $user->name,
            'participant_type' => 'uitm_student',
        ]);

        $response = $this->actingAs($user)->get(route('registrations.index'))->assertOk();
        $response->assertSee('Cancelled Registration Event')
            ->assertSee('Started Registration Event')
            ->assertSee(route('events.show', $cancelled->event), false)
            ->assertSee(route('events.show', $started->event), false);

        $this->assertSame(2, substr_count($response->getContent(), 'View Event'));
        $this->assertSame(0, substr_count($response->getContent(), 'Edit Registration'));
        $this->assertSame(0, substr_count($response->getContent(), 'Cancel Registration'));
    }

    public function test_management_accounts_cannot_access_participant_registration_actions(): void
    {
        $event = $this->publishedEvent();
        $registration = $this->registration($event);
        $admin = $this->userWithRole('system_admin');

        $this->actingAs($admin)->get(route('registrations.index'))->assertForbidden();
        $this->get(route('registrations.edit', $registration))->assertForbidden();
        $this->put(route('registrations.update', $registration), ['participant_phone' => '0123456789'])->assertForbidden();
        $this->post(route('registrations.cancel', $registration))->assertForbidden();
    }

    public function test_verified_account_does_not_gain_guest_registration_self_service_from_email_match(): void
    {
        $user = $this->userWithRole('uitm_student', ['email' => 'verified-guest@student.uitm.edu.my']);
        $event = $this->publishedEvent(['title' => 'Guest Owned Registration']);
        $guestRegistration = $this->registration($event, [
            'participant_email' => $user->email,
            'participant_name' => 'Guest Name',
            'participant_type' => 'public',
            'user_id' => null,
        ]);

        $detail = $this->actingAs($user)->get(route('events.show', $event))->assertOk();
        $detail->assertSee('Register Now')->assertDontSee('Already Registered');
        $this->get(route('registrations.index'))->assertOk()->assertDontSee('Guest Owned Registration');
        $this->get(route('registrations.edit', $guestRegistration))->assertNotFound();
        $this->post(route('registrations.cancel', $guestRegistration))->assertNotFound();
    }

    public function test_participant_can_edit_only_contact_details_before_event_start(): void
    {
        $user = $this->userWithRole('uitm_student', ['email' => 'edit@student.uitm.edu.my']);
        $event = $this->publishedEvent();
        $registration = $this->registration($event, [
            'user_id' => $user->id,
            'participant_email' => $user->email,
            'participant_name' => $user->name,
            'participant_type' => 'uitm_student',
            'uitm_id' => $user->uitm_id,
        ]);

        $this->actingAs($user)->put(route('registrations.update', $registration), [
            'participant_phone' => '012-998 7766',
            'organization_faculty' => 'New Faculty',
            'participant_name' => 'Forged Participant',
            'participant_email' => 'forged@example.test',
            'participant_type' => 'public',
            'uitm_id' => 'FORGED',
            'status' => 'cancelled',
            'event_id' => 99999,
            'user_id' => 99999,
        ])->assertRedirect(route('registrations.index'));

        $this->assertDatabaseHas('registrations', [
            'id' => $registration->id,
            'event_id' => $event->id,
            'user_id' => $user->id,
            'participant_name' => $user->name,
            'participant_email' => $user->email,
            'participant_type' => 'uitm_student',
            'uitm_id' => $user->uitm_id,
            'participant_phone' => '012-998 7766',
            'organization_faculty' => 'New Faculty',
            'status' => 'confirmed',
        ]);
        $this->assertDatabaseMissing('registrations', ['participant_email' => 'forged@example.test']);
    }

    public function test_cross_user_registration_edit_and_cancel_return_not_found(): void
    {
        $owner = $this->userWithRole('uitm_student', ['email' => 'owner@student.uitm.edu.my']);
        $other = $this->userWithRole('uitm_student', ['email' => 'other@student.uitm.edu.my']);
        $event = $this->publishedEvent();
        $registration = $this->registration($event, [
            'user_id' => $owner->id,
            'participant_email' => $owner->email,
            'participant_name' => $owner->name,
            'participant_type' => 'uitm_student',
        ]);

        $this->actingAs($other)->get(route('registrations.edit', $registration))->assertNotFound();
        $this->post(route('registrations.cancel', $registration))->assertNotFound();
        $this->assertDatabaseHas('registrations', ['id' => $registration->id, 'status' => 'confirmed']);
    }

    public function test_participant_cancellation_keeps_registration_and_attendance_history_and_revokes_valid_ticket(): void
    {
        $user = $this->userWithRole('uitm_student', ['email' => 'cancel@student.uitm.edu.my']);
        $event = $this->publishedEvent();
        $registration = $this->registration($event, [
            'user_id' => $user->id,
            'participant_email' => $user->email,
            'participant_name' => $user->name,
            'participant_type' => 'uitm_student',
        ]);
        $ticket = Ticket::query()->create([
            'registration_id' => $registration->id,
            'ticket_code' => 'UEC-TEST-'.Str::upper(Str::random(10)),
            'qr_payload' => Str::random(40),
            'status' => 'valid',
        ]);
        $attendance = Attendance::query()->create([
            'ticket_id' => $ticket->id,
            'check_in_method' => 'manual',
        ]);

        $this->actingAs($user)->post(route('registrations.cancel', $registration))
            ->assertRedirect(route('registrations.index'));

        $this->assertDatabaseHas('registrations', ['id' => $registration->id, 'status' => 'cancelled']);
        $this->assertDatabaseHas('tickets', ['id' => $ticket->id, 'status' => 'revoked']);
        $this->assertModelExists($attendance);
    }

    public function test_participant_cannot_edit_or_cancel_after_event_starts(): void
    {
        $user = $this->userWithRole('uitm_student', ['email' => 'late@student.uitm.edu.my']);
        $event = $this->publishedEvent([
            'start_datetime' => now('UTC')->subMinute(),
            'end_datetime' => now('UTC')->addHours(2),
        ]);
        $registration = $this->registration($event, [
            'user_id' => $user->id,
            'participant_email' => $user->email,
            'participant_name' => $user->name,
            'participant_type' => 'uitm_student',
        ]);

        $this->actingAs($user)->get(route('registrations.edit', $registration))->assertStatus(409);
        $this->post(route('registrations.cancel', $registration))->assertSessionHasErrors('registration');
        $this->assertDatabaseHas('registrations', ['id' => $registration->id, 'status' => 'confirmed']);
    }

    public function test_branch_organizers_see_only_their_event_participants_and_can_search_and_filter(): void
    {
        $branch = IprmsaBranchFactory::new()->create();
        $otherBranch = IprmsaBranchFactory::new()->create();
        $organizer = $this->userWithRole('iprmsa_branch_staff');
        $this->addBranchMember($organizer, $branch);
        $event = $this->publishedEvent(['branch_id' => $branch->id, 'title' => 'Organizer Registration Event']);
        $otherEvent = $this->publishedEvent(['branch_id' => $otherBranch->id, 'title' => 'Other Branch Registration Event']);
        $confirmed = $this->registration($event, [
            'participant_name' => 'Searchable Participant',
            'participant_email' => 'searchable@example.test',
            'status' => 'confirmed',
        ]);
        $waitlisted = $this->registration($event, [
            'participant_name' => 'Waitlisted Person',
            'participant_email' => 'waitlisted@example.test',
            'status' => 'waitlisted',
        ]);
        $this->registration($otherEvent, ['participant_name' => 'Other Branch Private Person']);

        $response = $this->actingAs($organizer)->get(route('branch.events.registrations.index', $event).'?q=Searchable&status=confirmed')->assertOk();
        $response->assertSee($confirmed->participant_name)
            ->assertDontSee($waitlisted->participant_name)
            ->assertDontSee('Other Branch Private Person');
        $response->assertViewHas('event', fn (Event $managedEvent): bool => $managedEvent->registrations_count === 2
            && $managedEvent->confirmed_registrations_count === 1
            && $managedEvent->waitlisted_registrations_count === 1);

        $this->get(route('branch.events.registrations.index', $otherEvent))->assertNotFound();

        $head = $this->userWithRole('iprmsa_ketua_staff');
        $this->addBranchMember($head, $branch, true);
        $this->actingAs($head)->get(route('branch.events.registrations.index', $event))
            ->assertOk()
            ->assertSee($confirmed->participant_name);
    }

    public function test_system_admin_can_view_registration_records_globally_but_participant_cannot(): void
    {
        $branch = IprmsaBranchFactory::new()->create();
        $event = $this->publishedEvent(['branch_id' => $branch->id]);
        $this->registration($event, ['participant_name' => 'Admin Visible Participant']);
        $admin = $this->userWithRole('system_admin');
        $student = $this->userWithRole('uitm_student', ['email' => 'noorganizer@student.uitm.edu.my']);

        $this->actingAs($admin)->get(route('admin.events.registrations.index', $event))
            ->assertOk()
            ->assertSee('Admin Visible Participant');
        $this->actingAs($student)->get(route('admin.events.registrations.index', $event))->assertForbidden();
    }

    public function test_organizer_registration_list_uses_server_side_pagination_and_preserves_filters(): void
    {
        $branch = IprmsaBranchFactory::new()->create();
        $organizer = $this->userWithRole('iprmsa_branch_staff');
        $this->addBranchMember($organizer, $branch);
        $event = $this->publishedEvent(['branch_id' => $branch->id]);

        foreach (range(1, 16) as $number) {
            $this->registration($event, [
                'participant_name' => 'Paged Participant '.$number,
                'participant_email' => 'paged-'.$number.'@example.test',
            ]);
        }

        $response = $this->actingAs($organizer)
            ->get(route('branch.events.registrations.index', $event).'?q=Paged&status=confirmed&page=2')
            ->assertOk();
        $registrations = $response->viewData('registrations');

        $this->assertSame(16, $registrations->total());
        $this->assertSame(15, $registrations->perPage());
        $this->assertSame(1, $registrations->count());
        $this->assertSame(2, $registrations->currentPage());
        $this->assertStringContainsString('q=Paged', $registrations->url(1));
        $this->assertStringContainsString('status=confirmed', $registrations->url(1));
    }

    public function test_event_details_show_registration_availability_states(): void
    {
        $fullEvent = $this->publishedEvent(['capacity' => 1]);
        $this->registration($fullEvent, ['participant_email' => 'existing@example.test', 'status' => 'confirmed']);
        $closedEvent = $this->publishedEvent(['registration_deadline' => now('UTC')->subMinute()]);
        $openEvent = $this->publishedEvent();
        $registeredUser = $this->userWithRole('uitm_student', ['email' => 'already@student.uitm.edu.my']);
        $registeredEvent = $this->publishedEvent();
        $this->registration($registeredEvent, [
            'user_id' => $registeredUser->id,
            'participant_email' => $registeredUser->email,
            'participant_name' => $registeredUser->name,
            'participant_type' => 'uitm_student',
        ]);

        $this->get(route('events.show', $fullEvent))->assertOk()->assertSee('Event Full');
        $this->get(route('events.show', $closedEvent))->assertOk()->assertSee('Registration Closed');
        $this->get(route('events.show', $openEvent))->assertOk()->assertSee('Register Now');
        $this->actingAs($registeredUser)->get(route('events.show', $registeredEvent))->assertOk()->assertSee('Already Registered');
        $this->get(route('events.show', $this->publishedEvent(['visibility' => 'branch_only'])))->assertNotFound();
    }

    private function publishedEvent(array $attributes = []): Event
    {
        $start = now('UTC')->addDays(10);

        return EventFactory::new()->publishedApproved()->create(array_merge([
            'start_datetime' => $start,
            'end_datetime' => $start->copy()->addHours(3),
            'registration_deadline' => $start->copy()->subDay(),
            'capacity' => 25,
            'visibility' => 'public',
        ], $attributes));
    }

    private function guestDetails(string $email = 'guest@example.test'): array
    {
        return [
            'participant_name' => 'Guest Participant',
            'participant_email' => $email,
            'participant_phone' => '0123456789',
            'organization_faculty' => null,
        ];
    }

    private function registration(Event $event, array $attributes = []): Registration
    {
        return $event->registrations()->create(array_merge([
            'participant_name' => 'Test Participant',
            'participant_email' => Str::lower(Str::random(8)).'@example.test',
            'participant_phone' => '0123456789',
            'participant_type' => 'public',
            'status' => 'confirmed',
            'registered_at' => now('UTC'),
        ], $attributes));
    }

    private function userWithRole(string $roleSlug, array $attributes = []): User
    {
        $user = User::factory()->create($attributes);
        $this->assignRole($user, $roleSlug);

        return $user;
    }

    private function assignRole(User $user, string $roleSlug): void
    {
        $role = Role::query()->firstOrCreate(
            ['slug' => $roleSlug],
            ['name' => (string) str($roleSlug)->replace('_', ' ')->title()],
        );

        if (! $user->roles()->whereKey($role->id)->exists()) {
            $user->roles()->attach($role->id);
        }
    }

    private function addBranchMember(User $user, IprmsaBranch $branch, bool $isLead = false): BranchMember
    {
        return BranchMember::query()->create([
            'branch_id' => $branch->id,
            'user_id' => $user->id,
            'position' => $isLead ? 'Ketua Staff' : 'Staff',
            'is_lead' => $isLead,
            'joined_at' => now()->toDateString(),
        ]);
    }
}
