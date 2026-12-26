@extends('layouts.public')

@section('title', 'Digital Ticket – UEC')

@section('content')
<main class="container uec-ticket-page py-3 py-lg-4" style="max-width: 820px;">
    @if ($isGuest)
        <a href="{{ route('events.show', $event) }}" class="uec-ticket-back">← Back to Event</a>
    @else
        <a href="{{ route('registrations.index') }}" class="uec-ticket-back">← Back to My Registrations</a>
    @endif

    @if (session('status'))
        <div class="alert alert-success mt-3" role="status">{{ session('status') }}</div>
    @endif

    <article class="uec-digital-ticket card mt-3 p-3 p-md-4">
        <header class="d-flex flex-wrap align-items-start justify-content-between gap-3 border-bottom pb-3">
            <div class="d-flex align-items-center gap-2">
                <span class="uec-logo-badge" aria-hidden="true">UEC</span>
                <div>
                    <p class="uec-ticket-kicker mb-0">UiTM Event Calendar</p>
                    <p class="uec-ticket-secondary small mb-0">Digital event ticket</p>
                </div>
            </div>
            @if ($ticket)
                <span class="badge {{ $ticket->status === 'valid' ? 'text-bg-success' : ($ticket->status === 'used' ? 'text-bg-primary' : 'text-bg-secondary') }}" aria-label="Ticket status: {{ str($ticket->status)->title() }}">{{ str($ticket->status)->title() }}</span>
            @else
                <span class="badge text-bg-secondary">No ticket issued</span>
            @endif
        </header>

        <section class="mt-4" aria-labelledby="ticket-event-title">
            <p class="uec-ticket-secondary small text-uppercase fw-semibold mb-1">{{ $event->category?->name ?? 'UEC Event' }} · {{ $event->branch?->state?->name ?? 'UiTM' }}</p>
            <h1 id="ticket-event-title" class="h2 mb-3">{{ $event->title }}</h1>
            <dl class="row mb-0">
                <dt class="col-sm-3">Date and time</dt>
                <dd class="col-sm-9">{{ $eventTimezone->formatForUser($event->start_datetime, 'l, d F Y, g:i A') }} MYT</dd>
                <dt class="col-sm-3">Venue</dt>
                <dd class="col-sm-9">{{ $event->venue }}</dd>
            </dl>
        </section>

        <section class="uec-ticket-content mt-4" aria-label="Ticket holder and code">
            <div>
                <p class="uec-ticket-secondary small mb-1">Ticket holder</p>
                <p class="fw-semibold mb-1">{{ $registration->participant_name }}</p>
                <p class="uec-ticket-secondary mb-0">{{ str($registration->participant_type)->replace('_', ' ')->title() }}</p>
            </div>
            @if ($ticket)
                <div>
                    <p class="uec-ticket-secondary small mb-1">Ticket code</p>
                    <p class="font-monospace fw-semibold mb-0">{{ $ticket->ticket_code }}</p>
                </div>
            @endif
        </section>

        @if ($ticket?->status === 'valid' && $registration->status === 'confirmed')
            <section class="uec-ticket-qr-section mt-4" aria-labelledby="ticket-qr-heading">
                <h2 id="ticket-qr-heading" class="h5">Show this QR code at check-in</h2>
                <div class="uec-ticket-qr-frame">
                    <div data-ticket-qr data-qr-payload="{{ $ticket->qr_payload }}" aria-label="Scannable UEC ticket QR code" role="img">
                        <span class="uec-ticket-secondary small">Loading secure QR code…</span>
                    </div>
                </div>
                <p class="uec-ticket-secondary small mt-2 mb-0">Keep this ticket private. The QR code is checked against this event at check-in.</p>
            </section>
        @elseif ($ticket?->status === 'used')
            <div class="alert alert-info mt-4 mb-0" role="status">This ticket has been used. Your attendance record is preserved.</div>
        @elseif ($ticket?->status === 'revoked')
            <div class="alert alert-secondary mt-4 mb-0" role="status">This ticket was revoked and its QR code is no longer available.</div>
        @elseif ($canGetTicket)
            <div class="alert alert-warning mt-4" role="status">Your registration is confirmed, but a ticket has not been issued yet.</div>
            <form method="POST" action="{{ route('tickets.participant.issue', $registration) }}" class="mt-3">
                @csrf
                <button type="submit" class="btn btn-uec-accent">Get Ticket</button>
            </form>
        @elseif ($ticket === null)
            <div class="alert alert-secondary mt-4 mb-0" role="status">A ticket is not available for this registration.</div>
        @endif

        @if ($ticket?->attendance)
            <dl class="uec-ticket-attendance mt-4 mb-0">
                <dt>Attendance</dt>
                <dd class="mb-1">Checked in {{ $eventTimezone->formatForUser($ticket->attendance->checked_in_at, 'd M Y, g:i A') }} MYT</dd>
                <dd class="uec-ticket-secondary mb-0">{{ str($ticket->attendance->check_in_method)->replace('_', ' ')->title() }}</dd>
            </dl>
        @endif

        <p class="uec-ticket-instructions mt-4 mb-0">Present this ticket to the event organizer. A ticket is valid for one check-in only.</p>
    </article>

    <div class="d-flex flex-wrap gap-2 mt-3 uec-ticket-actions">
        <button type="button" class="btn btn-uec-accent" data-print-ticket>Print or Save Ticket</button>
        <a href="{{ route('events.show', $event) }}" class="btn btn-uec-ticket-secondary">View Event</a>
    </div>
</main>
@endsection
