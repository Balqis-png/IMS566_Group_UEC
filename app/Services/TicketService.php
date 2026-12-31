<?php

namespace App\Services;

use App\EventVisibility;
use App\Models\Event;
use App\Models\Registration;
use App\Models\Ticket;
use App\Models\User;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\QueryException;
use Illuminate\Session\Store as SessionStore;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;

class TicketService
{
    public function __construct(
        private EventDiscoveryService $discovery,
        private EventTimezoneService $timezones,
    ) {}

    public function issueForConfirmedRegistration(Event $event, Registration $registration, string $participantType): Ticket
    {
        $this->assertIssuableRegistration($event, $registration, $participantType);

        try {
            $ticket = $registration->ticket()->lockForUpdate()->first();

            if ($ticket !== null) {
                if (in_array($ticket->status, ['used', 'valid'], true)) {
                    return $ticket;
                }

                if ($ticket->attendance()->exists()) {
                    throw ValidationException::withMessages([
                        'ticket' => 'A ticket with attendance history cannot be reactivated.',
                    ]);
                }

                $ticket->fill($this->newCredentials());
                $ticket->status = 'valid';
                $ticket->issued_at = $this->timezones->nowUtc();
                $ticket->save();

                return $ticket;
            }

            return $registration->ticket()->create([
                ...$this->newCredentials(),
                'status' => 'valid',
                'issued_at' => $this->timezones->nowUtc(),
            ]);
        } catch (QueryException $exception) {
            if (! $this->isUniqueConstraintViolation($exception)) {
                throw $exception;
            }

            throw ValidationException::withMessages([
                'ticket' => 'A ticket could not be issued. Please retry the request.',
            ]);
        }
    }

    public function issueForParticipant(User $user, int $registrationId, string $participantType): Ticket
    {
        return DB::transaction(function () use ($user, $registrationId, $participantType): Ticket {
            $eventId = Registration::query()
                ->whereKey($registrationId)
                ->where('user_id', $user->id)
                ->value('event_id');
            abort_if($eventId === null, 404);

            $event = $this->discovery->queryFor($user)
                ->whereKey((int) $eventId)
                ->lockForUpdate()
                ->firstOrFail();
            $registration = $event->registrations()
                ->whereKey($registrationId)
                ->where('user_id', $user->id)
                ->lockForUpdate()
                ->firstOrFail();

            return $this->issueForConfirmedRegistration($event, $registration, $participantType);
        }, attempts: 3);
    }

    /**
     * @return array{registration_id: int, expires_at: string}
     */
    public function guestAccessForSession(?User $user, SessionStore $session): array
    {
        abort_if($user !== null, 404);

        $access = $session->get('uec_guest_ticket_access');
        abort_unless(is_array($access), 404);
        abort_unless(
            isset($access['registration_id'], $access['expires_at'])
                && $this->timezones->nowUtc()->lessThan($access['expires_at']),
            404
        );

        return $access;
    }

    public function grantGuestSessionAccess(SessionStore $session, Registration $registration): void
    {
        abort_unless($registration->user_id === null && $registration->participant_type === 'public', 404);

        $minutes = max(1, (int) config('session.lifetime', 120));
        $session->put('uec_guest_ticket_access', [
            'registration_id' => (int) $registration->id,
            'expires_at' => $this->timezones->nowUtc()->addMinutes($minutes)->toIso8601String(),
        ]);
    }

    public function guestRegistration(?User $user, SessionStore $session): Registration
    {
        $access = $this->guestAccessForSession($user, $session);

        return Registration::query()
            ->whereKey($access['registration_id'])
            ->whereNull('user_id')
            ->where('participant_type', 'public')
            ->with(['event.branch.state', 'event.campus', 'event.category', 'ticket.attendance'])
            ->whereHas('event', fn (Builder $query): Builder => $this->discovery->applyTo($query))
            ->firstOrFail();
    }

    private function assertIssuableRegistration(Event $event, Registration $registration, string $participantType): void
    {
        abort_unless(
            (int) $registration->event_id === (int) $event->id
                && $registration->status === 'confirmed'
                && $event->approval_status === 'approved'
                && in_array($event->status, ['published', 'ongoing'], true)
                && in_array($event->visibility, EventVisibility::participantEligibleValues(), true)
                && in_array($participantType, ['public', 'uitm_student', 'uitm_staff'], true)
                && $registration->participant_type === $participantType
                && (($participantType === 'public') === ($registration->user_id === null)),
            404
        );
    }

    /**
     * @return array{ticket_code: string, qr_payload: string}
     */
    private function newCredentials(): array
    {
        return [
            'ticket_code' => 'UEC-'.Str::upper(bin2hex(random_bytes(14))),
            'qr_payload' => bin2hex(random_bytes(32)),
        ];
    }

    private function isUniqueConstraintViolation(QueryException $exception): bool
    {
        $sqlState = (string) ($exception->errorInfo[0] ?? '');
        $driverCode = (int) ($exception->errorInfo[1] ?? 0);
        $message = Str::lower($exception->getMessage());

        return $sqlState === '23505'
            || ($sqlState === '23000' && ($driverCode === 1062 || $driverCode === 19))
            || str_contains($message, 'unique');
    }
}
