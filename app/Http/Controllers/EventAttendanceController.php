<?php

namespace App\Http\Controllers;

use App\Models\Event;
use App\Models\User;
use App\Services\EventAttendanceService;
use App\Services\EventManagementService;
use App\Services\EventTimezoneService;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Str;
use Illuminate\Validation\Rule;
use Illuminate\View\View;

class EventAttendanceController extends Controller
{
    public function branchIndex(
        Request $request,
        int $id,
        EventManagementService $management,
        EventAttendanceService $attendance,
        EventTimezoneService $timezones,
    ): View {
        $event = $this->branchEvent($request->user(), $id, $management);

        return $this->attendanceIndex($request, $event, $attendance, $timezones, true);
    }

    public function adminIndex(
        Request $request,
        int $id,
        EventManagementService $management,
        EventAttendanceService $attendance,
        EventTimezoneService $timezones,
    ): View {
        $event = $management->globalListing($request->user())->whereKey($id)->firstOrFail();

        return $this->attendanceIndex($request, $event, $attendance, $timezones, false);
    }

    public function scanner(
        Request $request,
        int $id,
        EventManagementService $management,
        EventAttendanceService $attendance,
        EventTimezoneService $timezones,
    ): View {
        $event = $this->branchEvent($request->user(), $id, $management);

        return view('attendance.scanner', [
            'event' => $event,
            'checkInOpensAt' => $attendance->checkInOpensAt($event),
            'eventTimezone' => $timezones,
            'windowStatus' => $attendance->checkInWindowStatus($event),
        ]);
    }

    public function scan(Request $request, int $id, EventAttendanceService $attendance): JsonResponse
    {
        $payload = $request->validate([
            'qr_payload' => ['required', 'string', 'size:64', 'regex:/\A[a-f0-9]{64}\z/'],
        ])['qr_payload'];
        $status = $attendance->checkInByQr($request->user(), $id, $payload);

        return response()->json([
            'status' => $status,
            'message' => $this->resultMessage($status),
        ], $this->resultStatusCode($status));
    }

    public function manual(
        Request $request,
        int $id,
        int $registration,
        EventAttendanceService $attendance,
    ): RedirectResponse {
        $validated = $request->validate([
            'notes' => ['nullable', 'string', 'max:255'],
        ]);
        $status = $attendance->checkInManually(
            $request->user(),
            $id,
            $registration,
            filled($validated['notes'] ?? null) ? trim($validated['notes']) : null,
        );

        if ($status !== 'checked_in') {
            return back()->withErrors(['attendance' => $this->resultMessage($status)]);
        }

        return back()->with('status', $this->resultMessage($status));
    }

    private function attendanceIndex(
        Request $request,
        Event $event,
        EventAttendanceService $attendance,
        EventTimezoneService $timezones,
        bool $canCheckIn,
    ): View {
        $filters = $request->validate([
            'q' => ['nullable', 'string', 'max:100'],
            'registration_status' => ['nullable', Rule::in(['confirmed', 'waitlisted', 'cancelled'])],
            'ticket_status' => ['nullable', Rule::in(['valid', 'used', 'revoked', 'none'])],
            'attendance_status' => ['nullable', Rule::in(['checked_in', 'not_checked_in'])],
        ]);
        $search = Str::squish($filters['q'] ?? '');
        $registrations = $event->registrations()
            ->with(['ticket.attendance.checkedInBy'])
            ->when($search !== '', fn (Builder $query): Builder => $query->where(function (Builder $searchQuery) use ($search): void {
                $pattern = '%'.$search.'%';
                $searchQuery->where('participant_name', 'like', $pattern)
                    ->orWhere('participant_email', 'like', $pattern)
                    ->orWhere('participant_phone', 'like', $pattern)
                    ->orWhere('uitm_id', 'like', $pattern);
            }))
            ->when(filled($filters['registration_status'] ?? null), fn (Builder $query): Builder => $query->where('status', $filters['registration_status']))
            ->when(($filters['ticket_status'] ?? null) === 'none', fn (Builder $query): Builder => $query->whereDoesntHave('ticket'))
            ->when(filled($filters['ticket_status'] ?? null) && $filters['ticket_status'] !== 'none', fn (Builder $query): Builder => $query->whereHas('ticket', fn (Builder $ticketQuery): Builder => $ticketQuery->where('status', $filters['ticket_status'])))
            ->when(($filters['attendance_status'] ?? null) === 'checked_in', fn (Builder $query): Builder => $query->whereHas('ticket.attendance'))
            ->when(($filters['attendance_status'] ?? null) === 'not_checked_in', fn (Builder $query): Builder => $query->whereDoesntHave('ticket.attendance'))
            ->orderBy('participant_name')
            ->orderBy('id')
            ->paginate(20)
            ->withQueryString();

        return view('attendance.index', [
            'event' => $event,
            'registrations' => $registrations,
            'summary' => $attendance->summary($event),
            'filters' => [
                'q' => $search,
                'registration_status' => $filters['registration_status'] ?? '',
                'ticket_status' => $filters['ticket_status'] ?? '',
                'attendance_status' => $filters['attendance_status'] ?? '',
            ],
            'canCheckIn' => $canCheckIn,
            'checkInOpensAt' => $attendance->checkInOpensAt($event),
            'windowStatus' => $attendance->checkInWindowStatus($event),
            'eventTimezone' => $timezones,
        ]);
    }

    private function branchEvent(?User $user, int $id, EventManagementService $management): Event
    {
        abort_if($user === null, 403);
        $event = Event::query()->whereKey($id)->firstOrFail();
        abort_unless($management->canManageEvent($user, $event), 404);

        return $event;
    }

    private function resultMessage(string $status): string
    {
        return match ($status) {
            'checked_in' => 'Check-in recorded successfully.',
            'already_checked_in' => 'This ticket has already been checked in.',
            'revoked' => 'This ticket has been revoked and cannot be checked in.',
            'too_early' => 'Check-in has not opened yet.',
            'closed' => 'Check-in has closed for this event.',
            'event_unavailable' => 'Check-in is unavailable for this event.',
            default => 'This ticket could not be verified for the selected event.',
        };
    }

    private function resultStatusCode(string $status): int
    {
        return match ($status) {
            'checked_in' => 200,
            'revoked' => 410,
            'invalid' => 422,
            default => 409,
        };
    }
}
