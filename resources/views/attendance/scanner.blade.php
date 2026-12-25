@extends('layouts.public')

@section('title', 'QR Check-In – UEC')

@section('content')
<main class="container uec-management-surface uec-attendance-page py-3 py-lg-4" style="max-width: 900px;">
    <a class="text-decoration-none" href="{{ route('branch.events.attendance.index', $event) }}">← Back to Attendance</a>
    <header class="mt-3 mb-4">
        <p class="text-uppercase small fw-semibold text-secondary mb-1">Event check-in</p>
        <h1 class="h2 mb-2">{{ $event->title }}</h1>
        <p class="text-secondary mb-1">Check-in opens {{ $eventTimezone->formatForUser($checkInOpensAt, 'd M Y, g:i A') }} MYT</p>
        <p class="text-secondary mb-0">Check-in closes {{ $eventTimezone->formatForUser($event->end_datetime, 'd M Y, g:i A') }} MYT</p>
    </header>

    @if ($windowStatus === 'too_early')
        <div class="alert alert-info" role="status">Check-in opens 60 minutes before the event starts. Return during the displayed check-in window.</div>
    @elseif ($windowStatus === 'closed')
        <div class="alert alert-secondary" role="status">Check-in has closed for this event.</div>
    @elseif ($windowStatus !== 'available')
        <div class="alert alert-secondary" role="status">Check-in is unavailable for this event.</div>
    @endif

    <section class="card p-3 p-lg-4" aria-labelledby="qr-scanner-heading" data-qr-scanner data-checkin-url="{{ route('branch.events.attendance.scan', $event) }}" data-csrf="{{ csrf_token() }}">
        <h2 id="qr-scanner-heading" class="h4">Scan a participant ticket</h2>
        <p class="uec-attendance-secondary">Camera access begins only after you start scanning. Use the manual check-in option if the camera is unavailable.</p>
        <div class="uec-scanner-frame mb-3">
            <video data-scanner-video muted playsinline aria-label="Camera view for scanning a participant ticket QR code"></video>
            <p class="uec-attendance-secondary small mb-0" data-scanner-placeholder>Camera preview will appear here.</p>
        </div>
        <div class="d-flex flex-wrap gap-2">
            <button type="button" class="btn btn-uec-accent" data-scanner-start @disabled($windowStatus !== 'available')>Start Camera Scan</button>
            <button type="button" class="btn btn-uec-ticket-secondary" data-scanner-stop hidden>Stop Camera</button>
            <a href="{{ route('branch.events.attendance.index', $event) }}" class="btn btn-uec-ticket-secondary">Manual Check-In List</a>
        </div>
        <p class="uec-scanner-feedback mt-3 mb-0" data-scanner-feedback role="status" aria-live="polite" aria-atomic="true">Ready when you are.</p>
    </section>
</main>
@endsection
