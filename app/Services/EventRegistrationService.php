<?php

namespace App\Services;

use App\Models\Event;
use App\Models\Registration;
use App\Models\User;
use Illuminate\Database\QueryException;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;

class EventRegistrationService
{
    public function __construct(
        private EventDiscoveryService $discovery,
        private EventTimezoneService $timezones,
        private TicketService $tickets,
    ) {}

    public function participantTypeFor(?User $user): ?string
    {
        if ($user === null || ! $user->is_active || $user->email_verified_at === null) {
            return null;
        }

        $user->loadMissing('roles');
        $roles = $user->roles->pluck('slug')->all();

        if (array_intersect(['system_admin', 'iprmsa_branch_staff', 'iprmsa_ketua_staff'], $roles) !== []) {
            return null;
        }

        $domain = Str::afterLast(Str::lower($user->email), '@');

        if ($domain === 'student.uitm.edu.my' && in_array('uitm_student', $roles, true)) {
            return 'uitm_student';
        }

        if ($domain === 'staff.uitm.edu.my' && in_array('uitm_staff', $roles, true)) {
            return 'uitm_staff';
        }

        return null;
    }

    /**
     * @return array{status: string, registration: ?Registration, participant_type: ?string}
     */
    public function availability(Event $event, ?User $user): array
    {
        $participantType = $user === null ? 'public' : $this->participantTypeFor($user);

        if ($participantType === null || $event->approval_status !== 'approved' || $event->status !== 'published') {
            return ['status' => 'unavailable', 'registration' => null, 'participant_type' => $participantType];
        }

        $registration = $user === null ? null : $this->registrationFor($event, $user);

        if ($registration !== null && $registration->status !== 'cancelled') {
            return ['status' => 'already_registered', 'registration' => $registration, 'participant_type' => $participantType];
        }

        if (! $this->isBeforeRegistrationClose($event)) {
            return ['status' => 'closed', 'registration' => $registration, 'participant_type' => $participantType];
        }

        if ($event->capacity !== null && $event->registrations()->where('status', 'confirmed')->count() >= $event->capacity) {
            return ['status' => 'full', 'registration' => $registration, 'participant_type' => $participantType];
        }

        return ['status' => 'register_now', 'registration' => $registration, 'participant_type' => $participantType];
    }

    /**
     * @param  array{participant_name?: string, participant_email?: string, participant_phone: string, organization_faculty?: ?string}  $details
     */
    public function register(Event $event, ?User $user, array $details): Registration
    {
        $participantType = $user === null ? 'public' : $this->participantTypeFor($user);

        abort_if($participantType === null, 403, 'This account is not eligible to register for events.');

        if ($user !== null && Str::length(trim($user->name)) > 150) {
            throw ValidationException::withMessages([
                'participant_name' => 'Your account name is longer than the registration form supports. Please contact the event organizer.',
            ]);
        }

        if ($user !== null && Str::length(trim($user->email)) > 150) {
            throw ValidationException::withMessages([
                'participant_email' => 'Your account email is longer than the registration form supports. Please contact the event organizer.',
            ]);
        }

        $participantEmail = Str::lower(trim($user?->email ?? $details['participant_email']));
        $attributes = [
            'user_id' => $user?->id,
            'participant_name' => trim($user?->name ?? $details['participant_name']),
            'participant_email' => $participantEmail,
            'participant_phone' => trim($details['participant_phone']),
            'participant_type' => $participantType,
            'uitm_id' => $user?->uitm_id,
            'organization_faculty' => filled($details['organization_faculty'] ?? null)
                ? trim((string) $details['organization_faculty'])
                : null,
        ];

        try {
            return DB::transaction(function () use ($event, $user, $attributes, $participantEmail, $participantType): Registration {
                $lockedEvent = $this->registrationEvent($event->id, $user, lock: true);
                $this->ensureRegistrationOpen($lockedEvent);

                $matchingRegistrations = $lockedEvent->registrations()
                    ->where(function ($query) use ($participantEmail, $user): void {
                        $query->whereRaw('LOWER(participant_email) = ?', [$participantEmail]);

                        if ($user !== null) {
                            $query->orWhere('user_id', $user->id);
                        }
                    })
                    ->lockForUpdate()
                    ->get();

                if ($matchingRegistrations->count() > 1) {
                    throw ValidationException::withMessages([
                        'participant_email' => 'A registration already exists for this event and account. Please contact the event organizer.',
                    ]);
                }

                $registration = $matchingRegistrations->first();

                if ($registration !== null && $registration->status !== 'cancelled') {
                    throw ValidationException::withMessages([
                        'participant_email' => 'A registration already exists for this event.',
                    ]);
                }

                if ($registration !== null && ($user === null || $registration->user_id !== $user->id)) {
                    throw ValidationException::withMessages([
                        'participant_email' => 'A previous registration exists for this email. Please contact the event organizer for assistance.',
                    ]);
                }

                if ($registration !== null && (
                    $registration->ticket()->where('status', 'used')->exists()
                    || $registration->ticket()->whereHas('attendance')->exists()
                )) {
                    throw ValidationException::withMessages([
                        'participant_email' => 'A registration with check-in history cannot be reactivated.',
                    ]);
                }

                if ($lockedEvent->capacity !== null) {
                    $confirmedRegistrationIds = $lockedEvent->registrations()
                        ->where('status', 'confirmed')
                        ->lockForUpdate()
                        ->pluck('id');

                    if ($confirmedRegistrationIds->count() >= $lockedEvent->capacity) {
                        throw ValidationException::withMessages([
                            'event_registration' => 'This event has reached its registration capacity.',
                        ]);
                    }
                }

                $attributes['status'] = 'confirmed';
                $attributes['registered_at'] = $this->timezones->nowUtc();

                if ($registration !== null) {
                    $registration->fill($attributes);
                    $registration->save();

                    $this->tickets->issueForConfirmedRegistration($lockedEvent, $registration, $participantType);

                    return $registration;
                }

                $registration = $lockedEvent->registrations()->create($attributes);
                $this->tickets->issueForConfirmedRegistration($lockedEvent, $registration, $participantType);

                return $registration;
            }, attempts: 3);
        } catch (QueryException $exception) {
            if (! $this->isUniqueConstraintViolation($exception)) {
                throw $exception;
            }

            throw ValidationException::withMessages([
                'participant_email' => 'A registration already exists for this event.',
            ]);
        }
    }

    /**
     * @param  array{participant_phone: string, organization_faculty?: ?string}  $details
     */
    public function update(User $user, int $registrationId, array $details): Registration
    {
        abort_if($this->participantTypeFor($user) === null, 403, 'This account is not eligible to manage registrations.');

        return DB::transaction(function () use ($user, $registrationId, $details): Registration {
            $eventId = Registration::query()
                ->whereKey($registrationId)
                ->where('user_id', $user->id)
                ->value('event_id');
            abort_if($eventId === null, 404);

            $event = $this->registrationEvent((int) $eventId, $user, lock: true);
            $registration = $event->registrations()
                ->whereKey($registrationId)
                ->where('user_id', $user->id)
                ->lockForUpdate()
                ->firstOrFail();

            $this->ensureBeforeEventStart($event);
            abort_if($registration->status === 'cancelled', 409, 'Cancelled registrations cannot be edited.');

            $registration->fill([
                'participant_phone' => trim($details['participant_phone']),
                'organization_faculty' => filled($details['organization_faculty'] ?? null)
                    ? trim((string) $details['organization_faculty'])
                    : null,
            ])->save();

            return $registration;
        }, attempts: 3);
    }

    public function cancel(User $user, int $registrationId): Registration
    {
        abort_if($this->participantTypeFor($user) === null, 403, 'This account is not eligible to manage registrations.');

        return DB::transaction(function () use ($user, $registrationId): Registration {
            $eventId = Registration::query()
                ->whereKey($registrationId)
                ->where('user_id', $user->id)
                ->value('event_id');
            abort_if($eventId === null, 404);

            $event = $this->registrationEvent((int) $eventId, $user, lock: true);
            $registration = $event->registrations()
                ->whereKey($registrationId)
                ->where('user_id', $user->id)
                ->lockForUpdate()
                ->firstOrFail();

            $this->ensureBeforeEventStart($event);
            abort_if($registration->status === 'cancelled', 409, 'This registration has already been cancelled.');

            $registration->status = 'cancelled';
            $registration->save();
            $registration->ticket()->where('status', 'valid')->update(['status' => 'revoked']);

            return $registration;
        }, attempts: 3);
    }

    private function registrationFor(Event $event, User $user): ?Registration
    {
        return $event->registrations()
            ->where('user_id', $user->id)
            ->orderByDesc('id')
            ->first();
    }

    private function registrationEvent(int $eventId, ?User $user, bool $lock): Event
    {
        $query = $this->discovery->queryFor($user)->whereKey($eventId);

        if ($lock) {
            $query->lockForUpdate();
        }

        return $query->firstOrFail();
    }

    private function ensureRegistrationOpen(Event $event): void
    {
        if ($event->approval_status !== 'approved' || $event->status !== 'published') {
            throw ValidationException::withMessages([
                'event_registration' => 'Registration is unavailable for this event.',
            ]);
        }

        if (! $this->isBeforeRegistrationClose($event)) {
            throw ValidationException::withMessages([
                'event_registration' => 'Registration for this event is closed.',
            ]);
        }
    }

    private function isBeforeRegistrationClose(Event $event): bool
    {
        $now = $this->timezones->nowUtc();
        $registrationClose = $event->registration_deadline ?? $event->start_datetime;

        return $event->start_datetime?->isAfter($now) === true
            && $registrationClose?->isAfter($now) === true;
    }

    private function ensureBeforeEventStart(Event $event): void
    {
        if ($event->status !== 'published' || $event->start_datetime?->isAfter($this->timezones->nowUtc()) !== true) {
            throw ValidationException::withMessages([
                'registration' => 'This registration can no longer be changed because the event has started or closed.',
            ]);
        }
    }

    private function isUniqueConstraintViolation(QueryException $exception): bool
    {
        $sqlState = (string) ($exception->errorInfo[0] ?? '');
        $driverCode = (int) ($exception->errorInfo[1] ?? 0);
        $message = Str::lower($exception->getMessage());

        return $sqlState === '23505'
            || ($sqlState === '23000' && ($driverCode === 1062 || str_contains($message, 'unique') || str_contains($message, 'duplicate')));
    }
}
