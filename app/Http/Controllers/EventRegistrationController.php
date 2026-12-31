<?php

namespace App\Http\Controllers;

use App\Models\Event;
use App\Models\Registration;
use App\Services\EventDiscoveryService;
use App\Services\EventManagementService;
use App\Services\EventRegistrationService;
use App\Services\EventTimezoneService;
use App\Services\TicketService;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Str;
use Illuminate\Validation\Rule;
use Illuminate\View\View;

class EventRegistrationController extends Controller
{
    public function store(
        Request $request,
        int $id,
        EventDiscoveryService $discovery,
        EventRegistrationService $registrations,
        TicketService $tickets,
    ): RedirectResponse {
        $user = $request->user();

        if ($user !== null) {
            abort_if($registrations->participantTypeFor($user) === null, 403, 'This account is not eligible to register for events.');
        } elseif (is_string($request->input('participant_email'))) {
            $request->merge([
                'participant_email' => Str::lower(trim($request->input('participant_email'))),
            ]);
        }

        $details = $user === null
            ? $request->validate([
                'participant_name' => ['required', 'string', 'min:2', 'max:150'],
                'participant_email' => ['required', 'string', 'email:rfc', 'max:150'],
                'participant_phone' => ['required', 'string', 'max:25', 'regex:/\A[0-9+\s().-]{7,25}\z/'],
                'organization_faculty' => ['nullable', 'string', 'max:150'],
            ])
            : $request->validate([
                'participant_phone' => ['required', 'string', 'max:25', 'regex:/\A[0-9+\s().-]{7,25}\z/'],
                'organization_faculty' => ['nullable', 'string', 'max:150'],
            ]);

        $event = $discovery->queryFor($user)->whereKey($id)->firstOrFail();
        $registration = $registrations->register($event, $user, $details);

        if ($user === null) {
            $tickets->grantGuestSessionAccess($request->session(), $registration);

            return redirect()
                ->route('tickets.guest.show')
                ->with('status', 'Your registration is confirmed. Your ticket is ready.');
        }

        return redirect()
            ->route('registrations.index')
            ->with('status', 'Your registration is confirmed.');
    }

    public function index(Request $request, EventDiscoveryService $discovery, EventRegistrationService $registrationService, EventTimezoneService $timezones): View
    {
        $user = $request->user();
        abort_if($registrationService->participantTypeFor($user) === null, 403);

        $registrations = Registration::query()
            ->where('user_id', $user->id)
            ->whereHas('event', fn (Builder $query): Builder => $discovery->applyTo($query, $user))
            ->with(['event:id,title,slug,start_datetime,end_datetime,venue,visibility,status,approval_status', 'ticket.attendance'])
            ->orderByDesc('registered_at')
            ->orderByDesc('id')
            ->paginate(12);
        $nowUtc = $timezones->nowUtc();
        $registrations->getCollection()->each(function (Registration $registration) use ($nowUtc): void {
            $registration->setAttribute(
                'can_manage_registration',
                $registration->status !== 'cancelled'
                    && $registration->event->status === 'published'
                    && $registration->event->start_datetime?->isAfter($nowUtc) === true,
            );
        });

        return view('registrations.index', [
            'registrations' => $registrations,
            'eventTimezone' => $timezones,
        ]);
    }

    public function edit(
        Request $request,
        int $registration,
        EventDiscoveryService $discovery,
        EventRegistrationService $registrationService,
        EventTimezoneService $timezones
    ): View {
        $user = $request->user();
        abort_if($registrationService->participantTypeFor($user) === null, 403);

        $ownedRegistration = Registration::query()
            ->whereKey($registration)
            ->where('user_id', $user->id)
            ->whereHas('event', fn (Builder $query): Builder => $discovery->applyTo($query, $user))
            ->with('event:id,title,start_datetime,end_datetime,registration_deadline,visibility,status,approval_status')
            ->firstOrFail();
        abort_if(
            $ownedRegistration->status === 'cancelled'
                || $ownedRegistration->event->status !== 'published'
                || ! $ownedRegistration->event->start_datetime?->isAfter($timezones->nowUtc()),
            409,
            'This registration can no longer be edited.'
        );

        return view('registrations.edit', [
            'registration' => $ownedRegistration,
            'eventTimezone' => $timezones,
        ]);
    }

    public function update(Request $request, int $registration, EventRegistrationService $registrationService): RedirectResponse
    {
        $user = $request->user();
        abort_if($registrationService->participantTypeFor($user) === null, 403);
        $details = $request->validate([
            'participant_phone' => ['required', 'string', 'max:25', 'regex:/\A[0-9+\s().-]{7,25}\z/'],
            'organization_faculty' => ['nullable', 'string', 'max:150'],
        ]);

        $registrationService->update($user, $registration, $details);

        return redirect()->route('registrations.index')->with('status', 'Your registration details were updated.');
    }

    public function cancel(Request $request, int $registration, EventRegistrationService $registrationService): RedirectResponse
    {
        $user = $request->user();
        abort_if($registrationService->participantTypeFor($user) === null, 403);
        $registrationService->cancel($user, $registration);

        return redirect()->route('registrations.index')->with('status', 'Your registration was cancelled.');
    }

    public function branchIndex(
        Request $request,
        int $id,
        EventManagementService $management,
        EventTimezoneService $timezones
    ): View {
        $authorized = $management->branchListing($request->user());
        $event = $this->managerEvent($authorized['events'], $id);

        return $this->managerIndex($request, $event, $timezones, false);
    }

    public function adminIndex(
        Request $request,
        int $id,
        EventManagementService $management,
        EventTimezoneService $timezones
    ): View {
        $event = $this->managerEvent($management->globalListing($request->user()), $id);

        return $this->managerIndex($request, $event, $timezones, true);
    }

    /**
     * @param  Builder<Event>  $authorizedEvents
     */
    private function managerEvent(Builder $authorizedEvents, int $eventId): Event
    {
        return $authorizedEvents
            ->with(['branch:id,name,code', 'category:id,name', 'campus:id,name'])
            ->withCount([
                'registrations',
                'registrations as confirmed_registrations_count' => fn (Builder $query): Builder => $query->where('status', 'confirmed'),
                'registrations as waitlisted_registrations_count' => fn (Builder $query): Builder => $query->where('status', 'waitlisted'),
                'registrations as cancelled_registrations_count' => fn (Builder $query): Builder => $query->where('status', 'cancelled'),
            ])
            ->whereKey($eventId)
            ->firstOrFail();
    }

    private function managerIndex(Request $request, Event $event, EventTimezoneService $timezones, bool $isGlobalAdmin): View
    {
        $filters = $request->validate([
            'q' => ['nullable', 'string', 'max:100'],
            'status' => ['nullable', Rule::in(['confirmed', 'waitlisted', 'cancelled'])],
        ]);
        $search = Str::squish($filters['q'] ?? '');
        $registrations = $event->registrations()
            ->when($search !== '', fn (Builder $query): Builder => $query->where(function (Builder $searchQuery) use ($search): void {
                $pattern = '%'.$search.'%';
                $searchQuery->where('participant_name', 'like', $pattern)
                    ->orWhere('participant_email', 'like', $pattern)
                    ->orWhere('participant_phone', 'like', $pattern)
                    ->orWhere('uitm_id', 'like', $pattern);
            }))
            ->when(filled($filters['status'] ?? null), fn (Builder $query): Builder => $query->where('status', $filters['status']))
            ->orderByDesc('registered_at')
            ->orderByDesc('id')
            ->paginate(15)
            ->withQueryString();

        return view('registrations.organizer-index', [
            'event' => $event,
            'registrations' => $registrations,
            'filters' => [
                'q' => $search,
                'status' => $filters['status'] ?? '',
            ],
            'isGlobalAdmin' => $isGlobalAdmin,
            'eventTimezone' => $timezones,
        ]);
    }
}
