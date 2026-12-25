<?php

namespace App\Http\Controllers;

use App\Models\Attendance;
use App\Models\Bookmark;
use App\Models\Event;
use App\Models\Registration;
use App\Services\EventDiscoveryService;
use App\Services\EventTimezoneService;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Carbon;
use Illuminate\View\View;

class StudentStaffDashboardController extends Controller
{
    public function index(Request $request, EventDiscoveryService $discovery, EventTimezoneService $timezones): View
    {
        $user = $request->user();

        $registrations = Registration::query()
            ->with([
                'event' => fn ($query) => $discovery->applyTo($query->getQuery(), $user),
                'ticket',
            ])
            ->where('user_id', $user->id)
            ->whereHas('event', fn ($query) => $discovery->applyTo($query, $user))
            ->latest('registered_at')
            ->get();

        $registeredEvents = $registrations->map(fn (Registration $registration): object => (object) [
            'id' => $registration->event->id,
            'title' => $registration->event->title,
            'start_at' => $registration->event->start_datetime,
            'location' => $registration->event->venue,
            'registration_status' => $registration->status,
            'ticket_code' => $registration->ticket?->ticket_code,
            'ticket_status' => $registration->ticket?->status,
        ]);

        $upcomingEvents = $discovery->queryFor($user)
            ->where('start_datetime', '>=', $timezones->nowUtc())
            ->orderBy('start_datetime')
            ->limit(12)
            ->get()
            ->map(function (Event $event): Event {
                $event->start_at = $event->start_datetime;
                $event->location = $event->venue;

                return $event;
            });

        $qrTickets = $registeredEvents
            ->filter(fn (object $registration): bool => $registration->registration_status === 'confirmed'
                && $registration->ticket_code !== null
                && $registration->ticket_status === 'valid')
            ->values();

        $attendanceHistory = Attendance::query()
            ->with([
                'ticket.registration.event' => fn ($query) => $discovery->applyTo($query->getQuery(), $user),
            ])
            ->whereHas('ticket.registration', fn ($query) => $query
                ->where('user_id', $user->id)
                ->whereHas('event', fn ($eventQuery) => $discovery->applyTo($eventQuery, $user)))
            ->latest('checked_in_at')
            ->get()
            ->map(fn (Attendance $attendance): object => (object) [
                'title' => $attendance->ticket->registration->event->title,
                'start_at' => $attendance->ticket->registration->event->start_datetime,
                'checked_in_at' => $attendance->checked_in_at,
                'status' => 'attended',
            ]);

        $savedEvents = Bookmark::query()
            ->with(['event' => fn ($query) => $discovery->applyTo($query->getQuery(), $user)])
            ->where('user_id', $user->id)
            ->whereHas('event', fn ($query) => $discovery->applyTo($query, $user))
            ->latest()
            ->get()
            ->map(fn (Bookmark $bookmark): object => (object) [
                'id' => $bookmark->event->id,
                'title' => $bookmark->event->title,
                'start_at' => $bookmark->event->start_datetime,
                'location' => $bookmark->event->venue,
            ]);

        $calendarEvents = $registeredEvents->map(fn (object $event): array => [
            'title' => $event->title,
            'start' => $timezones->toUtcIso8601($event->start_at),
            'location' => $event->location,
        ])->values();

        $currentMalaysiaTime = $timezones->nowMalaysiaTime();
        $months = collect(range(5, 0))->map(fn (int $monthsAgo): string => $currentMalaysiaTime->subMonths($monthsAgo)->format('Y-m'));
        $monthLabels = $months->map(fn (string $yearMonth): string => Carbon::createFromFormat('Y-m', $yearMonth)->format('M Y'))->values();
        $registrationsByMonth = $registeredEvents->groupBy(fn (object $registration): string => $timezones->formatForUser($registration->start_at, 'Y-m'));
        $attendanceByMonth = $attendanceHistory->groupBy(fn (object $attendance): string => $timezones->formatForUser($attendance->checked_in_at, 'Y-m'));

        $chartStats = [
            'labels' => $monthLabels,
            'registered' => $months->map(fn (string $yearMonth): int => $registrationsByMonth->get($yearMonth, collect())->count())->values(),
            'attended' => $months->map(fn (string $yearMonth): int => $attendanceByMonth->get($yearMonth, collect())->count())->values(),
            'saved_count' => $savedEvents->count(),
            'tickets_count' => $qrTickets->count(),
        ];

        return view('student.dashboard', [
            'user' => $user,
            'registeredEvents' => $registeredEvents,
            'upcomingEvents' => $upcomingEvents,
            'qrTickets' => $qrTickets,
            'attendanceHistory' => $attendanceHistory,
            'savedEvents' => $savedEvents,
            'calendarEvents' => $calendarEvents,
            'chartStats' => $chartStats,
            'eventTimezone' => $timezones,
        ]);
    }

    public function toggleSave(Request $request, EventDiscoveryService $discovery, int $event): RedirectResponse
    {
        $discovery->queryFor($request->user())->whereKey($event)->firstOrFail();

        $bookmark = Bookmark::query()
            ->where('user_id', $request->user()->id)
            ->where('event_id', $event)
            ->first();

        if ($bookmark) {
            $bookmark->delete();
        } else {
            Bookmark::query()->create([
                'user_id' => $request->user()->id,
                'event_id' => $event,
            ]);
        }

        return back();
    }
}
