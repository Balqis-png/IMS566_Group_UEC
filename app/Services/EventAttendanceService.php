<?php

namespace App\Services;

use App\EventVisibility;
use App\Models\Attendance;
use App\Models\Event;
use App\Models\Registration;
use App\Models\Ticket;
use App\Models\User;
use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\QueryException;
use Illuminate\Support\Facades\DB;

class EventAttendanceService
{
    public function __construct(
        private EventManagementService $management,
        private EventTimezoneService $timezones,
    ) {}

    public function checkInByQr(User $organizer, int $eventId, string $payload): string
    {
        try {
            return DB::transaction(function () use ($organizer, $eventId, $payload): string {
                $event = $this->lockOrganizerEvent($organizer, $eventId);
                $windowStatus = $this->checkInWindowStatus($event);

                if ($windowStatus !== 'available') {
                    return $windowStatus;
                }

                $registration = Registration::query()
                    ->where('event_id', $event->id)
                    ->whereHas('ticket', fn (Builder $query): Builder => $query->where('qr_payload', $payload))
                    ->lockForUpdate()
                    ->first();

                if ($registration === null) {
                    return 'invalid';
                }

                $ticket = $registration->ticket()->lockForUpdate()->first();

                if ($ticket === null || ! hash_equals($ticket->qr_payload, $payload)) {
                    return 'invalid';
                }

                return $this->recordCheckIn($organizer, $registration, $ticket, 'qr_scan', null);
            }, attempts: 3);
        } catch (QueryException $exception) {
            if ($this->isAttendanceUniqueViolation($exception)) {
                return 'already_checked_in';
            }

            throw $exception;
        }
    }

    public function checkInManually(User $organizer, int $eventId, int $registrationId, ?string $notes): string
    {
        try {
            return DB::transaction(function () use ($organizer, $eventId, $registrationId, $notes): string {
                $event = $this->lockOrganizerEvent($organizer, $eventId);
                $windowStatus = $this->checkInWindowStatus($event);

                if ($windowStatus !== 'available') {
                    return $windowStatus;
                }

                $registration = Registration::query()
                    ->whereKey($registrationId)
                    ->where('event_id', $event->id)
                    ->lockForUpdate()
                    ->firstOrFail();
                $ticket = $registration->ticket()->lockForUpdate()->first();

                if ($ticket === null) {
                    return 'invalid';
                }

                return $this->recordCheckIn($organizer, $registration, $ticket, 'manual', $notes);
            }, attempts: 3);
        } catch (QueryException $exception) {
            if ($this->isAttendanceUniqueViolation($exception)) {
                return 'already_checked_in';
            }

            throw $exception;
        }
    }

    /**
     * @return array{confirmed_registrations: int, valid_unused_tickets: int, checked_in: int, revoked_tickets: int}
     */
    public function summary(Event $event): array
    {
        $registrations = $event->registrations();

        return [
            'confirmed_registrations' => (clone $registrations)->where('status', 'confirmed')->count(),
            'valid_unused_tickets' => (clone $registrations)
                ->where('status', 'confirmed')
                ->whereHas('ticket', fn (Builder $query): Builder => $query->where('status', 'valid')->whereDoesntHave('attendance'))
                ->count(),
            'checked_in' => (clone $registrations)->whereHas('ticket.attendance')->count(),
            'revoked_tickets' => (clone $registrations)->whereHas('ticket', fn (Builder $query): Builder => $query->where('status', 'revoked'))->count(),
        ];
    }

    public function checkInOpensAt(Event $event): ?CarbonImmutable
    {
        return $event->start_datetime === null
            ? null
            : $this->timezones->toUtc($event->start_datetime)?->subHour();
    }

    private function lockOrganizerEvent(User $organizer, int $eventId): Event
    {
        $event = Event::query()->whereKey($eventId)->lockForUpdate()->firstOrFail();
        abort_unless(
            $organizer->is_active
                && ! $organizer->hasRole('system_admin')
                && $organizer->hasRole(['iprmsa_branch_staff', 'iprmsa_ketua_staff'])
                && $this->management->canManageEvent($organizer, $event),
            403
        );

        return $event;
    }

    public function checkInWindowStatus(Event $event): string
    {
        if ($event->approval_status !== 'approved'
            || ! in_array($event->status, ['published', 'ongoing'], true)
            || ! in_array($event->visibility, EventVisibility::participantEligibleValues(), true)
            || $event->start_datetime === null
            || $event->end_datetime === null) {
            return 'event_unavailable';
        }

        $nowUtc = $this->timezones->nowUtc();
        $opensAt = $this->checkInOpensAt($event);
        $closesAt = $this->timezones->toUtc($event->end_datetime);

        if ($opensAt === null || $closesAt === null) {
            return 'event_unavailable';
        }

        if ($nowUtc->isBefore($opensAt)) {
            return 'too_early';
        }

        if ($nowUtc->isAfter($closesAt)) {
            return 'closed';
        }

        return 'available';
    }

    private function recordCheckIn(
        User $organizer,
        Registration $registration,
        Ticket $ticket,
        string $method,
        ?string $notes,
    ): string {
        if ($registration->status !== 'confirmed' || (int) $ticket->registration_id !== (int) $registration->id) {
            return 'invalid';
        }

        if ($ticket->attendance()->exists()) {
            return 'already_checked_in';
        }

        if ($ticket->status === 'revoked') {
            return 'revoked';
        }

        if ($ticket->status === 'used') {
            return 'already_checked_in';
        }

        if ($ticket->status !== 'valid') {
            return 'invalid';
        }

        Attendance::query()->create([
            'ticket_id' => $ticket->id,
            'checked_in_by' => $organizer->id,
            'checked_in_at' => $this->timezones->nowUtc(),
            'check_in_method' => $method,
            'notes' => $method === 'manual' ? $notes : null,
        ]);

        $ticket->status = 'used';
        $ticket->save();

        return 'checked_in';
    }

    private function isAttendanceUniqueViolation(QueryException $exception): bool
    {
        $sqlState = (string) ($exception->errorInfo[0] ?? '');
        $driverCode = (int) ($exception->errorInfo[1] ?? 0);
        $message = strtolower($exception->getMessage());

        return ($sqlState === '23000' && ($driverCode === 1062 || $driverCode === 19))
            || $sqlState === '23505'
            || str_contains($message, 'attendance_ticket_id_unique');
    }
}
