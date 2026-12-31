<?php

namespace App\Http\Controllers;

use App\EventVisibility;
use App\Models\Registration;
use App\Services\EventDiscoveryService;
use App\Services\EventRegistrationService;
use App\Services\EventTimezoneService;
use App\Services\TicketService;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Response;

class TicketController extends Controller
{
    public function showParticipant(
        Request $request,
        int $registration,
        EventRegistrationService $eligibility,
        EventDiscoveryService $discovery,
        EventTimezoneService $timezones,
    ): Response {
        $user = $request->user();
        $participantType = $eligibility->participantTypeFor($user);
        abort_if($participantType === null, 403);

        $registration = Registration::query()
            ->whereKey($registration)
            ->where('user_id', $user->id)
            ->where('participant_type', $participantType)
            ->with(['event.branch.state', 'event.campus', 'event.category', 'ticket.attendance'])
            ->whereHas('event', fn (Builder $query): Builder => $discovery->applyTo($query, $user))
            ->firstOrFail();

        return $this->ticketResponse($registration, false, $timezones);
    }

    public function issueParticipant(
        Request $request,
        int $registration,
        EventRegistrationService $eligibility,
        TicketService $tickets,
    ): RedirectResponse {
        $user = $request->user();
        $participantType = $eligibility->participantTypeFor($user);
        abort_if($participantType === null, 403);

        $tickets->issueForParticipant($user, $registration, $participantType);

        return redirect()->route('tickets.participant.show', $registration)->with('status', 'Your ticket is ready.');
    }

    public function showGuest(
        Request $request,
        TicketService $tickets,
        EventTimezoneService $timezones,
    ): Response {
        $registration = $tickets->guestRegistration($request->user(), $request->session());

        return $this->ticketResponse($registration, true, $timezones);
    }

    private function ticketResponse(Registration $registration, bool $isGuest, EventTimezoneService $timezones): Response
    {
        $event = $registration->event;
        $ticket = $registration->ticket;
        $canGetTicket = ! $isGuest
            && $registration->status === 'confirmed'
            && $ticket === null
            && $event->approval_status === 'approved'
            && in_array($event->status, ['published', 'ongoing'], true)
            && in_array($event->visibility, EventVisibility::participantEligibleValues(), true);
        $view = view('tickets.show', [
            'registration' => $registration,
            'event' => $event,
            'ticket' => $ticket,
            'isGuest' => $isGuest,
            'canGetTicket' => $canGetTicket,
            'eventTimezone' => $timezones,
        ]);

        return response($view)
            ->header('Cache-Control', 'private, no-store, max-age=0')
            ->header('Pragma', 'no-cache')
            ->header('Referrer-Policy', 'no-referrer')
            ->header('X-Content-Type-Options', 'nosniff');
    }
}
