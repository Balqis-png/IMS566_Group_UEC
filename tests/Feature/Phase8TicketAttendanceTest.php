<?php

namespace Tests\Feature;

use App\Models\Attendance;
use App\Models\BranchMember;
use App\Models\Event;
use App\Models\Registration;
use App\Models\Role;
use App\Models\Ticket;
use App\Models\User;
use Carbon\CarbonImmutable;
use Database\Factories\EventFactory;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Str;
use Tests\TestCase;

class Phase8TicketAttendanceTest extends TestCase
{
    use RefreshDatabase;

    public function test_guest_registration_issues_private_session_scoped_ticket_with_opaque_payload(): void
    {
        $event = $this->publishedEvent();

        $this->post(route('events.registrations.store', $event), [
            'participant_name' => 'Guest Ticket Holder',
            'participant_email' => 'guest.ticket@example.test',
            'participant_phone' => '0123456789',
        ])->assertRedirect(route('tickets.guest.show'));

        $registration = Registration::query()->where('participant_email', 'guest.ticket@example.test')->firstOrFail();
        $ticket = $registration->ticket()->firstOrFail();
        $this->assertSame('confirmed', $registration->status);
        $this->assertSame('valid', $ticket->status);
        $this->assertMatchesRegularExpression('/\A[a-f0-9]{64}\z/', $ticket->qr_payload);
        $this->assertStringNotContainsString('guest.ticket@example.test', $ticket->qr_payload);
        $this->assertStringNotContainsString('Guest Ticket Holder', $ticket->qr_payload);
        $this->assertStringNotContainsString('0123456789', $ticket->qr_payload);

        $response = $this->get(route('tickets.guest.show'))->assertOk();
        $response->assertSee('data-ticket-qr', false)
            ->assertSee('Your registration is confirmed. Your ticket is ready.')
            ->assertDontSee('guest.ticket@example.test')
            ->assertHeader('Cache-Control', 'max-age=0, no-store, private')
            ->assertHeader('Referrer-Policy', 'no-referrer');
    }

    public function test_guest_ticket_requires_its_session_and_does_not_use_an_identifier_url(): void
    {
        $event = $this->publishedEvent();
        $this->post(route('events.registrations.store', $event), [
            'participant_name' => 'Session Guest',
            'participant_email' => 'session.guest@example.test',
            'participant_phone' => '0123456789',
        ])->assertRedirect(route('tickets.guest.show'));

        $this->get(route('tickets.guest.show'))->assertOk();
        $this->flushSession();
        $this->get(route('tickets.guest.show'))->assertNotFound();
    }

    public function test_confirmed_uitm_registration_issues_ticket_and_owner_can_view_it(): void
    {
        $user = $this->participant('uitm_student');
        $event = $this->publishedEvent(['visibility' => 'uitm_only']);

        $this->actingAs($user)->post(route('events.registrations.store', $event), [
            'participant_phone' => $user->phone_number,
        ])->assertRedirect(route('registrations.index'));

        $registration = Registration::query()->where('event_id', $event->id)->where('user_id', $user->id)->firstOrFail();
        $ticket = $registration->ticket()->firstOrFail();
        $this->assertSame('valid', $ticket->status);
        $this->actingAs($user)->get(route('tickets.participant.show', $registration))
            ->assertOk()
            ->assertSee('data-ticket-qr', false)
            ->assertSee($ticket->ticket_code);
    }

    public function test_get_ticket_is_an_explicit_idempotent_post_for_an_existing_confirmed_registration(): void
    {
        $user = $this->participant('uitm_staff');
        $event = $this->publishedEvent();
        $registration = $this->registration($event, $user);

        $this->actingAs($user)->get(route('tickets.participant.show', $registration))
            ->assertOk()
            ->assertSee('Get Ticket')
            ->assertDontSee('data-ticket-qr', false);
        $this->assertDatabaseCount('tickets', 0);

        $this->post(route('tickets.participant.issue', $registration))->assertRedirect(route('tickets.participant.show', $registration));
        $ticket = $registration->ticket()->firstOrFail();
        $this->post(route('tickets.participant.issue', $registration))->assertRedirect(route('tickets.participant.show', $registration));

        $this->assertDatabaseCount('tickets', 1);
        $this->assertSame($ticket->id, $registration->ticket()->firstOrFail()->id);
    }

    public function test_ticket_access_is_limited_to_the_owning_eligible_participant(): void
    {
        $owner = $this->participant('uitm_student');
        $other = $this->participant('uitm_staff');
        $event = $this->publishedEvent();
        $registration = $this->registration($event, $owner);
        $this->ticket($registration);

        $this->actingAs($owner)->get(route('tickets.participant.show', $registration))->assertOk();
        $this->actingAs($other)->get(route('tickets.participant.show', $registration))->assertNotFound();
        $admin = $this->userWithRole('system_admin');
        $this->actingAs($admin)->get(route('tickets.participant.show', $registration))->assertForbidden();
    }

    public function test_management_accounts_and_branch_only_events_do_not_receive_tickets(): void
    {
        $event = $this->publishedEvent(['visibility' => 'branch_only']);
        $guestResponse = $this->post(route('events.registrations.store', $event), [
            'participant_name' => 'Branch Guest',
            'participant_email' => 'branch.guest@example.test',
            'participant_phone' => '0123456789',
        ]);
        $guestResponse->assertNotFound();
        $this->assertDatabaseCount('registrations', 0);
        $this->assertDatabaseCount('tickets', 0);

        $publicEvent = $this->publishedEvent();
        $admin = $this->userWithRole('system_admin');
        $this->actingAs($admin)->post(route('events.registrations.store', $publicEvent), [
            'participant_phone' => '0123456789',
        ])->assertForbidden();
        $this->assertDatabaseCount('tickets', 0);
    }

    public function test_ticket_issuance_requires_confirmed_status_and_supported_event_state(): void
    {
        $user = $this->participant('uitm_student');
        $event = $this->publishedEvent();
        $waitlisted = $this->registration($event, $user, ['status' => 'waitlisted']);

        $this->actingAs($user)->post(route('tickets.participant.issue', $waitlisted))->assertNotFound();
        $this->assertDatabaseCount('tickets', 0);

        $draft = $this->publishedEvent(['status' => 'draft']);
        $confirmed = $this->registration($draft, $user);
        $this->post(route('tickets.participant.issue', $confirmed))->assertNotFound();
        $this->assertDatabaseCount('tickets', 0);
    }

    public function test_cancellation_revokes_ticket_and_re_registration_rotates_both_credentials(): void
    {
        $user = $this->participant('uitm_student');
        $event = $this->publishedEvent();
        $this->actingAs($user)->post(route('events.registrations.store', $event), [
            'participant_phone' => $user->phone_number,
        ])->assertRedirect(route('registrations.index'));

        $registration = Registration::query()->where('event_id', $event->id)->where('user_id', $user->id)->firstOrFail();
        $ticket = $registration->ticket()->firstOrFail();
        $oldCode = $ticket->ticket_code;
        $oldPayload = $ticket->qr_payload;

        $this->post(route('registrations.cancel', $registration))->assertRedirect(route('registrations.index'));
        $this->assertDatabaseHas('tickets', ['id' => $ticket->id, 'status' => 'revoked']);
        $this->get(route('tickets.participant.show', $registration))
            ->assertOk()
            ->assertSee('This ticket was revoked')
            ->assertDontSee('data-ticket-qr', false)
            ->assertDontSee($oldPayload);

        $this->post(route('events.registrations.store', $event), [
            'participant_phone' => $user->phone_number,
        ])->assertRedirect(route('registrations.index'));

        $registration->refresh();
        $ticket->refresh();
        $this->assertSame('confirmed', $registration->status);
        $this->assertSame('valid', $ticket->status);
        $this->assertSame(1, Ticket::query()->where('registration_id', $registration->id)->count());
        $this->assertNotSame($oldCode, $ticket->ticket_code);
        $this->assertNotSame($oldPayload, $ticket->qr_payload);
    }

    public function test_registration_with_used_ticket_or_attendance_cannot_be_reactivated(): void
    {
        $user = $this->participant('uitm_student');
        $event = $this->publishedEvent();
        $registration = $this->registration($event, $user, ['status' => 'cancelled']);
        $ticket = $this->ticket($registration, ['status' => 'used']);
        Attendance::query()->create([
            'ticket_id' => $ticket->id,
            'checked_in_by' => $this->branchOrganizer($event)->id,
            'checked_in_at' => now('UTC'),
            'check_in_method' => 'manual',
        ]);

        $this->actingAs($user)->post(route('events.registrations.store', $event), [
            'participant_phone' => $user->phone_number,
        ])->assertSessionHasErrors('participant_email');

        $this->assertDatabaseHas('registrations', ['id' => $registration->id, 'status' => 'cancelled']);
        $this->assertDatabaseHas('tickets', ['id' => $ticket->id, 'status' => 'used']);
        $this->assertDatabaseCount('attendance', 1);
    }

    public function test_branch_organizer_qr_check_in_is_atomic_event_scoped_and_idempotent(): void
    {
        $this->travelTo(CarbonImmutable::parse('2027-01-10 10:30:00', 'UTC'));
        $event = $this->eventAt('2027-01-10 11:00:00', '2027-01-10 12:00:00');
        $organizer = $this->branchOrganizer($event);
        $registration = $this->registration($event);
        $ticket = $this->ticket($registration);
        $otherEvent = $this->publishedEvent();
        $otherRegistration = $this->registration($otherEvent);
        $otherTicket = $this->ticket($otherRegistration);

        $wrongEvent = $this->actingAs($organizer)->postJson(route('branch.events.attendance.scan', $event), [
            'qr_payload' => $otherTicket->qr_payload,
        ])->assertUnprocessable();
        $wrongEvent->assertJsonPath('status', 'invalid');
        $this->assertDatabaseCount('attendance', 0);

        $response = $this->postJson(route('branch.events.attendance.scan', $event), [
            'qr_payload' => $ticket->qr_payload,
            'checked_in_by' => 99999,
            'checked_in_at' => '2001-01-01 00:00:00',
            'check_in_method' => 'manual',
        ])->assertOk()->assertJsonPath('status', 'checked_in');
        $this->assertDatabaseHas('tickets', ['id' => $ticket->id, 'status' => 'used']);
        $this->assertDatabaseHas('attendance', [
            'ticket_id' => $ticket->id,
            'checked_in_by' => $organizer->id,
            'check_in_method' => 'qr_scan',
            'notes' => null,
        ]);

        $this->postJson(route('branch.events.attendance.scan', $event), ['qr_payload' => $ticket->qr_payload])
            ->assertStatus(409)
            ->assertJsonPath('status', 'already_checked_in');
        $this->assertDatabaseCount('attendance', 1);
        $this->assertNotSame('2001-01-01 00:00:00', $ticket->fresh()->attendance->checked_in_at->toDateTimeString());
    }

    public function test_manual_check_in_uses_the_same_window_and_server_controlled_fields(): void
    {
        $this->travelTo(CarbonImmutable::parse('2027-01-11 09:00:00', 'UTC'));
        $event = $this->eventAt('2027-01-11 10:00:00', '2027-01-11 12:00:00');
        $organizer = $this->branchOrganizer($event);
        $registration = $this->registration($event);
        $ticket = $this->ticket($registration);
        $lateTicket = $this->ticket($this->registration($event));

        $this->actingAs($organizer)->post(route('branch.events.attendance.manual', [$event, $registration]), [
            'notes' => 'Verified student card',
            'checked_in_by' => 99999,
            'checked_in_at' => '2001-01-01 00:00:00',
            'check_in_method' => 'qr_scan',
        ])->assertRedirect()->assertSessionHas('status', 'Check-in recorded successfully.');

        $this->assertDatabaseHas('attendance', [
            'ticket_id' => $ticket->id,
            'checked_in_by' => $organizer->id,
            'check_in_method' => 'manual',
            'notes' => 'Verified student card',
        ]);
        $this->assertDatabaseHas('tickets', ['id' => $ticket->id, 'status' => 'used']);

        $this->travelTo(CarbonImmutable::parse('2027-01-11 12:00:01', 'UTC'));
        $this->post(route('branch.events.attendance.manual', [$event, $lateTicket->registration_id]))
            ->assertSessionHasErrors('attendance');
        $this->assertDatabaseCount('attendance', 1);
    }

    public function test_assigned_branch_head_can_check_in_for_their_own_branch_event(): void
    {
        $this->travelTo(CarbonImmutable::parse('2027-01-17 10:00:00', 'UTC'));
        $event = $this->eventAt('2027-01-17 11:00:00', '2027-01-17 12:00:00');
        $head = $this->userWithRole('iprmsa_ketua_staff');
        BranchMember::query()->create([
            'branch_id' => $event->branch_id,
            'user_id' => $head->id,
            'position' => 'Ketua Staff',
            'is_lead' => true,
            'joined_at' => now()->toDateString(),
        ]);
        $ticket = $this->ticket($this->registration($event));

        $this->actingAs($head)->postJson(route('branch.events.attendance.scan', $event), ['qr_payload' => $ticket->qr_payload])
            ->assertOk()
            ->assertJsonPath('status', 'checked_in');

        $this->assertDatabaseHas('attendance', [
            'ticket_id' => $ticket->id,
            'checked_in_by' => $head->id,
            'check_in_method' => 'qr_scan',
        ]);
    }

    public function test_check_in_is_available_at_exact_open_and_close_boundaries_only(): void
    {
        $event = $this->eventAt('2027-01-12 11:00:00', '2027-01-12 12:00:00', ['visibility' => 'public_uitm']);
        $organizer = $this->branchOrganizer($event);
        $beforeOpen = $this->ticket($this->registration($event));
        $atOpen = $this->ticket($this->registration($event));
        $atClose = $this->ticket($this->registration($event));
        $afterClose = $this->ticket($this->registration($event));

        $this->travelTo(CarbonImmutable::parse('2027-01-12 09:59:59', 'UTC'));
        $this->actingAs($organizer)->postJson(route('branch.events.attendance.scan', $event), ['qr_payload' => $beforeOpen->qr_payload])
            ->assertStatus(409)
            ->assertJsonPath('status', 'too_early');

        $this->travelTo(CarbonImmutable::parse('2027-01-12 10:00:00', 'UTC'));
        $this->postJson(route('branch.events.attendance.scan', $event), ['qr_payload' => $atOpen->qr_payload])
            ->assertOk()->assertJsonPath('status', 'checked_in');

        $this->travelTo(CarbonImmutable::parse('2027-01-12 12:00:00', 'UTC'));
        $this->postJson(route('branch.events.attendance.scan', $event), ['qr_payload' => $atClose->qr_payload])
            ->assertOk()->assertJsonPath('status', 'checked_in');

        $this->travelTo(CarbonImmutable::parse('2027-01-12 12:00:01', 'UTC'));
        $this->postJson(route('branch.events.attendance.scan', $event), ['qr_payload' => $afterClose->qr_payload])
            ->assertStatus(409)
            ->assertJsonPath('status', 'closed');
        $this->assertDatabaseCount('attendance', 2);
    }

    public function test_unapproved_draft_cancelled_completed_and_branch_only_events_reject_check_in(): void
    {
        $this->travelTo(CarbonImmutable::parse('2027-01-13 11:00:00', 'UTC'));
        $branchId = $this->publishedEvent()->branch_id;
        $events = [
            $this->eventAt('2027-01-13 11:00:00', '2027-01-13 12:00:00', ['branch_id' => $branchId, 'status' => 'draft']),
            $this->eventAt('2027-01-13 11:00:00', '2027-01-13 12:00:00', ['branch_id' => $branchId, 'status' => 'cancelled']),
            $this->eventAt('2027-01-13 11:00:00', '2027-01-13 12:00:00', ['branch_id' => $branchId, 'status' => 'completed']),
            $this->eventAt('2027-01-13 11:00:00', '2027-01-13 12:00:00', ['branch_id' => $branchId, 'visibility' => 'branch_only']),
            $this->eventAt('2027-01-13 11:00:00', '2027-01-13 12:00:00', ['branch_id' => $branchId, 'approval_status' => 'pending']),
        ];
        $organizer = $this->branchOrganizer($events[0]);
        foreach ($events as $event) {
            $ticket = $this->ticket($this->registration($event));
            $this->actingAs($organizer)->postJson(route('branch.events.attendance.scan', $event), ['qr_payload' => $ticket->qr_payload])
                ->assertStatus(409)
                ->assertJsonPath('status', 'event_unavailable');
        }

        $this->assertDatabaseCount('attendance', 0);
    }

    public function test_revoked_and_used_tickets_never_create_second_attendance(): void
    {
        $this->travelTo(CarbonImmutable::parse('2027-01-14 11:00:00', 'UTC'));
        $event = $this->eventAt('2027-01-14 11:00:00', '2027-01-14 12:00:00');
        $organizer = $this->branchOrganizer($event);
        $revoked = $this->ticket($this->registration($event), ['status' => 'revoked']);
        $used = $this->ticket($this->registration($event), ['status' => 'used']);

        $this->actingAs($organizer)->postJson(route('branch.events.attendance.scan', $event), ['qr_payload' => $revoked->qr_payload])
            ->assertStatus(410)
            ->assertJsonPath('status', 'revoked');
        $this->postJson(route('branch.events.attendance.scan', $event), ['qr_payload' => $used->qr_payload])
            ->assertStatus(409)
            ->assertJsonPath('status', 'already_checked_in');
        $this->assertDatabaseCount('attendance', 0);
    }

    public function test_unrelated_branch_participants_admin_and_guests_cannot_check_in(): void
    {
        $this->travelTo(CarbonImmutable::parse('2027-01-15 11:00:00', 'UTC'));
        $event = $this->eventAt('2027-01-15 11:00:00', '2027-01-15 12:00:00');
        $ticket = $this->ticket($this->registration($event));
        $otherBranchOrganizer = $this->branchOrganizer($this->publishedEvent());

        $this->actingAs($otherBranchOrganizer)->postJson(route('branch.events.attendance.scan', $event), ['qr_payload' => $ticket->qr_payload])
            ->assertNotFound();
        $admin = $this->userWithRole('system_admin');
        $this->actingAs($admin)->postJson(route('branch.events.attendance.scan', $event), ['qr_payload' => $ticket->qr_payload])
            ->assertForbidden();
        $student = $this->participant('uitm_student');
        $this->actingAs($student)->postJson(route('branch.events.attendance.scan', $event), ['qr_payload' => $ticket->qr_payload])
            ->assertForbidden();
        $this->postJson(route('branch.events.attendance.scan', $event), ['qr_payload' => $ticket->qr_payload])
            ->assertForbidden();

        $this->assertDatabaseCount('attendance', 0);
    }

    public function test_admin_can_view_attendance_globally_but_cannot_use_scanner_actions(): void
    {
        $event = $this->publishedEvent();
        $registration = $this->registration($event);
        $this->ticket($registration);
        $admin = $this->userWithRole('system_admin');

        $this->actingAs($admin)->get(route('admin.events.attendance.index', $event))
            ->assertOk()
            ->assertSee($registration->participant_name)
            ->assertDontSee('Open QR Scanner')
            ->assertDontSee('Manual Check In');
        $this->postJson(route('branch.events.attendance.scan', $event), ['qr_payload' => $registration->ticket->qr_payload])
            ->assertForbidden();
    }

    public function test_attendance_page_displays_myt_check_in_window_and_event_scoped_manual_list(): void
    {
        $event = $this->eventAt('2027-01-16 11:00:00', '2027-01-16 12:30:00');
        $organizer = $this->branchOrganizer($event);
        $registration = $this->registration($event);
        $this->ticket($registration);
        $this->travelTo(CarbonImmutable::parse('2027-01-16 10:00:00', 'UTC'));

        $this->actingAs($organizer)->get(route('branch.events.attendance.index', $event))
            ->assertOk()
            ->assertSee('Opens Saturday, 16 Jan 2027, 6:00 PM MYT')
            ->assertSee('Closes Saturday, 16 Jan 2027, 8:30 PM MYT')
            ->assertSee($registration->participant_name)
            ->assertSee('Manual Check In');
    }

    public function test_participant_dashboard_uses_protected_ticket_links_without_external_qr_service(): void
    {
        $user = $this->participant('uitm_student');
        $event = $this->publishedEvent();
        $registration = $this->registration($event, $user);
        $ticket = $this->ticket($registration);

        $response = $this->actingAs($user)->get(route('dashboard'))->assertOk();
        $response->assertSee(route('tickets.participant.show', $registration), false)
            ->assertSee('View Ticket')
            ->assertSee($ticket->ticket_code)
            ->assertDontSee('api.qrserver.com');
    }

    private function publishedEvent(array $attributes = []): Event
    {
        $start = now('UTC')->addDays(2);

        return EventFactory::new()->publishedApproved()->create(array_merge([
            'start_datetime' => $start,
            'end_datetime' => $start->copy()->addHours(2),
            'registration_deadline' => $start->copy()->subHour(),
            'capacity' => 30,
            'visibility' => 'public',
        ], $attributes));
    }

    private function eventAt(string $start, string $end, array $attributes = []): Event
    {
        return $this->publishedEvent(array_merge([
            'start_datetime' => CarbonImmutable::parse($start, 'UTC'),
            'end_datetime' => CarbonImmutable::parse($end, 'UTC'),
            'registration_deadline' => CarbonImmutable::parse($start, 'UTC')->subDay(),
        ], $attributes));
    }

    private function participant(string $roleSlug): User
    {
        $domain = $roleSlug === 'uitm_student' ? 'student.uitm.edu.my' : 'staff.uitm.edu.my';
        $user = User::factory()->create([
            'email' => Str::random(8).'@'.$domain,
            'email_verified_at' => now(),
            'user_type' => 'public',
        ]);
        $this->assignRole($user, $roleSlug);

        return $user;
    }

    private function userWithRole(string $roleSlug): User
    {
        $user = User::factory()->create();
        $this->assignRole($user, $roleSlug);

        return $user;
    }

    private function branchOrganizer(Event $event): User
    {
        $user = $this->userWithRole('iprmsa_branch_staff');
        BranchMember::query()->create([
            'branch_id' => $event->branch_id,
            'user_id' => $user->id,
            'position' => 'Branch Staff',
            'is_lead' => false,
            'joined_at' => now()->toDateString(),
        ]);

        return $user;
    }

    private function assignRole(User $user, string $roleSlug): void
    {
        $role = Role::query()->firstOrCreate(
            ['slug' => $roleSlug],
            ['name' => str($roleSlug)->replace('_', ' ')->title()->toString()],
        );
        $user->roles()->attach($role->id);
    }

    private function registration(Event $event, ?User $user = null, array $attributes = []): Registration
    {
        $participantType = $user === null ? 'public' : ($user->hasRole('uitm_student') ? 'uitm_student' : 'uitm_staff');

        return $event->registrations()->create(array_merge([
            'user_id' => $user?->id,
            'participant_name' => $user?->name ?? 'Public Ticket Holder',
            'participant_email' => $user?->email ?? Str::lower(Str::random(8)).'@example.test',
            'participant_phone' => '0123456789',
            'participant_type' => $participantType,
            'uitm_id' => $user?->uitm_id,
            'status' => 'confirmed',
            'registered_at' => now('UTC'),
        ], $attributes));
    }

    private function ticket(Registration $registration, array $attributes = []): Ticket
    {
        return $registration->ticket()->create(array_merge([
            'ticket_code' => 'UEC-'.Str::upper(Str::random(20)),
            'qr_payload' => bin2hex(random_bytes(32)),
            'status' => 'valid',
            'issued_at' => now('UTC'),
        ], $attributes));
    }
}
