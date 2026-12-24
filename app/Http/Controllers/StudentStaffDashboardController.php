<?php

namespace App\Http\Controllers;

use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Illuminate\View\View;

class StudentStaffDashboardController extends Controller
{
    public function index(Request $request): View
    {
        $user = $request->user();
        $now = now();

        $hasEvents = Schema::hasTable('events');
        $eventDateCol = $hasEvents
            ? (Schema::hasColumn('events', 'start_datetime') ? 'start_datetime' : 'created_at')
            : null;
        $eventVenueCol = $hasEvents && Schema::hasColumn('events', 'venue') ? 'venue' : null;

        $registeredEvents = collect();
        if ($hasEvents && Schema::hasTable('event_registrations')) {
            $statusCol = Schema::hasColumn('event_registrations', 'status')
                ? 'er.status'
                : DB::raw("'registered' as status");
            $ticketCol = Schema::hasColumn('event_registrations', 'ticket_code')
                ? 'er.ticket_code'
                : DB::raw("NULL as ticket_code");

            $query = DB::table('event_registrations as er')
                ->join('events as e', 'e.id', '=', 'er.event_id')
                ->where('er.user_id', $user->id)
                ->select(
                    'e.id',
                    'e.title',
                    $eventDateCol ? DB::raw("e.`{$eventDateCol}` as start_at") : DB::raw('e.created_at as start_at'),
                    $eventVenueCol ? DB::raw("e.`{$eventVenueCol}` as location") : DB::raw("'UiTM' as location"),
                    $statusCol instanceof \Illuminate\Database\Query\Expression ? $statusCol : DB::raw("{$statusCol} as registration_status"),
                    $ticketCol instanceof \Illuminate\Database\Query\Expression ? $ticketCol : DB::raw("{$ticketCol} as ticket_code")
                );

            if ($eventDateCol) {
                $query->orderBy("e.{$eventDateCol}");
            }

            $registeredEvents = $query->get();
        }

        $upcomingEvents = collect();
        if ($hasEvents) {
            $query = DB::table('events');

            if (Schema::hasColumn('events', 'approval_status')) {
                $query->where('approval_status', 'approved');
            } elseif (Schema::hasColumn('events', 'status')) {
                $query->where('status', 'approved');
            }

            if ($eventDateCol === 'start_datetime') {
                $query->where('start_datetime', '>=', $now)->orderBy('start_datetime');
            } elseif ($eventDateCol) {
                $query->orderBy($eventDateCol);
            }

            $upcomingEvents = $query->limit(12)->get()->map(function ($ev) use ($eventDateCol, $eventVenueCol) {
                $ev->start_at = $eventDateCol ? ($ev->{$eventDateCol} ?? now()) : now();
                $ev->location = $eventVenueCol ? ($ev->{$eventVenueCol} ?? 'UiTM') : 'UiTM';

                return $ev;
            });
        }

        $qrTickets = $registeredEvents->filter(function ($item) {
            return in_array($item->registration_status ?? 'registered', ['confirmed', 'approved', 'registered'], true);
        })->values();

        $attendanceHistory = collect();
        if ($hasEvents && Schema::hasTable('attendance_logs')) {
            $checkedCol = Schema::hasColumn('attendance_logs', 'checked_in_at')
                ? 'al.checked_in_at'
                : 'al.created_at';
            $attStatusCol = Schema::hasColumn('attendance_logs', 'status')
                ? 'al.status'
                : DB::raw("'attended' as status");

            $attendanceHistory = DB::table('attendance_logs as al')
                ->join('events as e', 'e.id', '=', 'al.event_id')
                ->where('al.user_id', $user->id)
                ->select(
                    'e.id',
                    'e.title',
                    $eventDateCol ? DB::raw("e.`{$eventDateCol}` as start_at") : DB::raw('e.created_at as start_at'),
                    DB::raw("{$checkedCol} as checked_in_at"),
                    $attStatusCol instanceof \Illuminate\Database\Query\Expression ? $attStatusCol : DB::raw("{$attStatusCol} as status")
                )
                ->orderByDesc($checkedCol)
                ->get();
        }

        $savedEvents = collect();
        if ($hasEvents && Schema::hasTable('saved_events')) {
            $query = DB::table('saved_events as se')
                ->join('events as e', 'e.id', '=', 'se.event_id')
                ->where('se.user_id', $user->id)
                ->select(
                    'e.id',
                    'e.title',
                    $eventDateCol ? DB::raw("e.`{$eventDateCol}` as start_at") : DB::raw('e.created_at as start_at'),
                    $eventVenueCol ? DB::raw("e.`{$eventVenueCol}` as location") : DB::raw("'UiTM' as location")
                );

            if ($eventDateCol) {
                $query->orderBy("e.{$eventDateCol}");
            }

            $savedEvents = $query->get();
        }

        $calendarEvents = $registeredEvents->map(function ($ev) {
            return [
                'title' => $ev->title,
                'start' => Carbon::parse($ev->start_at)->toIso8601String(),
                'location' => $ev->location ?? 'UiTM',
            ];
        })->values();

        $months = collect(range(5, 0))->map(fn ($i) => now()->subMonths($i)->format('Y-m'));
        $monthLabels = $months->map(fn ($ym) => Carbon::createFromFormat('Y-m', $ym)->format('M Y'))->values();

        $regByMonth = $registeredEvents->groupBy(fn ($r) => Carbon::parse($r->start_at)->format('Y-m'));
        $attByMonth = $attendanceHistory->groupBy(fn ($a) => Carbon::parse($a->checked_in_at ?? $a->start_at)->format('Y-m'));

        $chartStats = [
            'labels' => $monthLabels,
            'registered' => $months->map(fn ($ym) => $regByMonth->get($ym, collect())->count())->values(),
            'attended' => $months->map(fn ($ym) => $attByMonth->get($ym, collect())->count())->values(),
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
        if (! Schema::hasTable('saved_events')) {
            return back()->withErrors(['save' => 'Saved events table is not ready yet.']);
        }

        $userId = $request->user()->id;
        $exists = DB::table('saved_events')
            ->where('user_id', $userId)
            ->where('event_id', $event)
            ->exists();

        if ($exists) {
            DB::table('saved_events')
                ->where('user_id', $userId)
                ->where('event_id', $event)
                ->delete();
        } else {
            DB::table('saved_events')->insertOrIgnore([
                'user_id' => $userId,
                'event_id' => $event,
                'created_at' => now(),
                'updated_at' => now(),
            ]);
        }

        return back();
    }
}