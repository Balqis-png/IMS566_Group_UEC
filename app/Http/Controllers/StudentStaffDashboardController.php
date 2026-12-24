<?php

namespace App\Http\Controllers;

use App\Models\Attendance;
use App\Models\Bookmark;
use App\Models\Event;
use App\Models\Registration;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Carbon;
use Illuminate\View\View;

class StudentStaffDashboardController extends Controller
{
    public function index(Request $request): View
    {
        $user = $request->user();

        $registrations = Registration::query()
            ->with(['event', 'ticket'])
            ->where('user_id', $user->id)
            ->whereHas('event', fn ($query) => $query->whereIn('visibility', ['public', 'uitm_only']))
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

        $upcomingEvents = Event::query()
            ->where('approval_status', 'approved')
            ->whereIn('status', ['published', 'ongoing'])
            ->whereIn('visibility', ['public', 'uitm_only'])
            ->where('start_datetime', '>=', now())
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
            ->with(['ticket.registration.event'])
            ->whereHas('ticket.registration', fn ($query) => $query
                ->where('user_id', $user->id)
                ->whereHas('event', fn ($eventQuery) => $eventQuery
                    ->whereIn('visibility', ['public', 'uitm_only'])))
            ->latest('checked_in_at')
            ->get()
            ->map(fn (Attendance $attendance): object => (object) [
                'title' => $attendance->ticket->registration->event->title,
                'start_at' => $attendance->ticket->registration->event->start_datetime,
                'checked_in_at' => $attendance->checked_in_at,
                'status' => 'attended',
            ]);

        $savedEvents = Bookmark::query()
            ->with('event')
            ->where('user_id', $user->id)
            ->whereHas('event', fn ($query) => $query->whereIn('visibility', ['public', 'uitm_only']))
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
            'start' => Carbon::parse($event->start_at)->toIso8601String(),
            'location' => $event->location,
        ])->values();

        $months = collect(range(5, 0))->map(fn (int $monthsAgo): string => now()->subMonths($monthsAgo)->format('Y-m'));
        $monthLabels = $months->map(fn (string $yearMonth): string => Carbon::createFromFormat('Y-m', $yearMonth)->format('M Y'))->values();
        $registrationsByMonth = $registeredEvents->groupBy(fn (object $registration): string => Carbon::parse($registration->start_at)->format('Y-m'));
        $attendanceByMonth = $attendanceHistory->groupBy(fn (object $attendance): string => Carbon::parse($attendance->checked_in_at)->format('Y-m'));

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
        ]);
    }

    public function toggleSave(Request $request, int $event): RedirectResponse
    {
        Event::query()
            ->where('approval_status', 'approved')
            ->whereIn('status', ['published', 'ongoing'])
            ->whereIn('visibility', ['public', 'uitm_only'])
            ->findOrFail($event);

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
