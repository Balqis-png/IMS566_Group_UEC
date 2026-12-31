@extends('layouts.public')

@section('title', 'Event Attendance – UEC')

@section('content')
<main class="container uec-management-surface uec-attendance-page py-3 py-lg-4">
    <header class="d-flex flex-wrap justify-content-between align-items-start gap-3 mb-4">
        <div>
            <a class="text-decoration-none" href="{{ $canCheckIn ? route('branch.events.show', $event) : route('admin.events.show', $event) }}">← Back to Event Management</a>
            <p class="text-uppercase small fw-semibold text-secondary mt-3 mb-1">Attendance management</p>
            <h1 class="h2 mb-2">{{ $event->title }}</h1>
            <p class="text-secondary mb-0">{{ $event->branch?->name ?? 'Branch unavailable' }} · {{ str($event->status)->title() }}</p>
        </div>
        @if ($canCheckIn && $windowStatus === 'available')
            <a href="{{ route('branch.events.attendance.scanner', $event) }}" class="btn btn-uec-accent">Open QR Scanner</a>
        @endif
    </header>

    @if (session('status'))
        <div class="alert alert-success" role="status">{{ session('status') }}</div>
    @endif
    @if ($errors->has('attendance'))
        <div class="alert alert-danger" role="alert">{{ $errors->first('attendance') }}</div>
    @endif

    <section class="row g-3 mb-4" aria-label="Attendance summary">
        <div class="col-6 col-xl-3"><div class="card h-100 p-3"><span class="uec-attendance-secondary small">Confirmed registrations</span><strong class="h3 mb-0">{{ $summary['confirmed_registrations'] }}</strong></div></div>
        <div class="col-6 col-xl-3"><div class="card h-100 p-3"><span class="uec-attendance-secondary small">Valid unused tickets</span><strong class="h3 mb-0">{{ $summary['valid_unused_tickets'] }}</strong></div></div>
        <div class="col-6 col-xl-3"><div class="card h-100 p-3"><span class="uec-attendance-secondary small">Checked in</span><strong class="h3 mb-0">{{ $summary['checked_in'] }}</strong></div></div>
        <div class="col-6 col-xl-3"><div class="card h-100 p-3"><span class="uec-attendance-secondary small">Revoked tickets</span><strong class="h3 mb-0">{{ $summary['revoked_tickets'] }}</strong></div></div>
    </section>

    <section class="uec-checkin-window card p-3 p-lg-4 mb-4" aria-labelledby="checkin-window-heading">
        <h2 id="checkin-window-heading" class="h5">Check-in window</h2>
        @if ($checkInOpensAt && $event->end_datetime)
            <p class="mb-1">Opens {{ $eventTimezone->formatForUser($checkInOpensAt, 'l, d M Y, g:i A') }} MYT</p>
            <p class="mb-0">Closes {{ $eventTimezone->formatForUser($event->end_datetime, 'l, d M Y, g:i A') }} MYT</p>
        @else
            <p class="mb-0">Check-in times are unavailable for this event.</p>
        @endif
        @if ($windowStatus === 'too_early')
            <p class="uec-attendance-secondary mt-2 mb-0" role="status">Check-in has not opened yet.</p>
        @elseif ($windowStatus === 'closed')
            <p class="uec-attendance-secondary mt-2 mb-0" role="status">Check-in has closed.</p>
        @elseif ($windowStatus === 'event_unavailable')
            <p class="uec-attendance-secondary mt-2 mb-0" role="status">Check-in is unavailable for this event.</p>
        @endif
    </section>

    @if ($event->visibility === 'branch_only')
        <div class="alert alert-secondary" role="status">Branch Only events do not support participant ticket check-in.</div>
    @elseif ($event->approval_status !== 'approved' || in_array($event->status, ['draft', 'cancelled', 'completed'], true))
        <div class="alert alert-secondary" role="status">Check-in is unavailable while this event is {{ str($event->status)->replace('_', ' ')->title() }} or unapproved.</div>
    @endif

    <form method="GET" action="{{ $canCheckIn ? route('branch.events.attendance.index', $event) : route('admin.events.attendance.index', $event) }}" class="card p-3 mb-3">
        <div class="row g-2 align-items-end">
            <div class="col-12 col-lg-5">
                <label for="attendance-search" class="form-label">Search participants</label>
                <input id="attendance-search" type="search" name="q" value="{{ $filters['q'] }}" class="form-control" maxlength="100" placeholder="Name, email, phone or UiTM ID">
            </div>
            <div class="col-6 col-lg-2">
                <label for="registration-status" class="form-label">Registration</label>
                <select id="registration-status" name="registration_status" class="form-select">
                    <option value="">All</option>
                    @foreach (['confirmed', 'waitlisted', 'cancelled'] as $status)
                        <option value="{{ $status }}" @selected($filters['registration_status'] === $status)>{{ str($status)->title() }}</option>
                    @endforeach
                </select>
            </div>
            <div class="col-6 col-lg-2">
                <label for="ticket-status" class="form-label">Ticket</label>
                <select id="ticket-status" name="ticket_status" class="form-select">
                    <option value="">All</option>
                    @foreach (['valid', 'used', 'revoked', 'none'] as $status)
                        <option value="{{ $status }}" @selected($filters['ticket_status'] === $status)>{{ $status === 'none' ? 'Not issued' : str($status)->title() }}</option>
                    @endforeach
                </select>
            </div>
            <div class="col-6 col-lg-2">
                <label for="attendance-status" class="form-label">Attendance</label>
                <select id="attendance-status" name="attendance_status" class="form-select">
                    <option value="">All</option>
                    <option value="checked_in" @selected($filters['attendance_status'] === 'checked_in')>Checked in</option>
                    <option value="not_checked_in" @selected($filters['attendance_status'] === 'not_checked_in')>Not checked in</option>
                </select>
            </div>
            <div class="col-6 col-lg-1 d-grid"><button class="btn btn-uec-accent" type="submit">Filter</button></div>
        </div>
    </form>

    <div class="card p-2 p-lg-3">
        <div class="table-responsive">
            <table class="table align-middle mb-0">
                <caption class="visually-hidden">Registration and attendance records for {{ $event->title }}</caption>
                <thead><tr><th scope="col">Participant</th><th scope="col">Ticket</th><th scope="col">Registration</th><th scope="col">Attendance</th>@if ($canCheckIn)<th scope="col">Action</th>@endif</tr></thead>
                <tbody>
                @forelse ($registrations as $registration)
                    @php($ticket = $registration->ticket)
                    <tr>
                        <td>
                            <strong>{{ $registration->participant_name }}</strong>
                            <div class="uec-attendance-secondary small">{{ $registration->participant_type === 'public' ? 'Public participant' : str($registration->participant_type)->replace('_', ' ')->title() }}</div>
                            <div class="uec-attendance-secondary small">{{ $registration->participant_email }}</div>
                        </td>
                        <td>
                            @if ($ticket)
                                <span class="font-monospace">{{ $ticket->ticket_code }}</span>
                                <div><span class="badge {{ $ticket->status === 'valid' ? 'text-bg-success' : ($ticket->status === 'used' ? 'text-bg-primary' : 'text-bg-secondary') }}">{{ str($ticket->status)->title() }}</span></div>
                            @else
                                <span class="uec-attendance-secondary">Not issued</span>
                            @endif
                        </td>
                        <td><span class="badge {{ $registration->status === 'confirmed' ? 'text-bg-success' : 'text-bg-secondary' }}">{{ str($registration->status)->title() }}</span></td>
                        <td>
                            @if ($ticket?->attendance)
                                <strong>Checked in</strong>
                                <div class="uec-attendance-secondary small">{{ $eventTimezone->formatForUser($ticket->attendance->checked_in_at, 'd M Y, g:i A') }} MYT</div>
                                <div class="uec-attendance-secondary small">{{ str($ticket->attendance->check_in_method)->replace('_', ' ')->title() }}{{ $ticket->attendance->checkedInBy ? ' · '.$ticket->attendance->checkedInBy->name : '' }}</div>
                            @else
                                <span class="uec-attendance-secondary">Not checked in</span>
                            @endif
                        </td>
                        @if ($canCheckIn)
                            <td>
                                @if ($windowStatus === 'available' && $registration->status === 'confirmed' && $ticket?->status === 'valid' && ! $ticket->attendance)
                                    <form method="POST" action="{{ route('branch.events.attendance.manual', [$event, $registration]) }}" data-confirm-action data-confirm-message="Manually check in {{ $registration->participant_name }} for ‘{{ $event->title }}’?">
                                        @csrf
                                        <label for="manual-note-{{ $registration->id }}" class="form-label small">Note (optional)</label>
                                        <input id="manual-note-{{ $registration->id }}" name="notes" type="text" maxlength="255" class="form-control form-control-sm mb-2" aria-label="Optional check-in note for {{ $registration->participant_name }}">
                                        <button class="btn btn-uec-accent btn-sm" type="submit">Manual Check In</button>
                                    </form>
                                @else
                                    <span class="uec-attendance-secondary small">Unavailable</span>
                                @endif
                            </td>
                        @endif
                    </tr>
                @empty
                    <tr><td colspan="{{ $canCheckIn ? 5 : 4 }}" class="text-center uec-attendance-secondary py-4">No registrations match these filters.</td></tr>
                @endforelse
                </tbody>
            </table>
        </div>
    </div>

    @if ($registrations->hasPages())
        <nav class="mt-4" aria-label="Attendance pages">{{ $registrations->links('pagination::bootstrap-5') }}</nav>
    @endif
</main>
@endsection
