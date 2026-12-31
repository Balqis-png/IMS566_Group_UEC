@extends('layouts.public')

@section('title', 'My Registrations – UEC')

@section('content')
<main class="container uec-management-surface uec-registration-page py-3 py-lg-4">
    <header class="mb-4">
        <p class="text-uppercase small fw-semibold text-secondary mb-1">Your events</p>
        <h1 class="h2 mb-2">My Registrations</h1>
        <p class="text-secondary mb-0">Review your event registrations, update contact details, or cancel before an event starts.</p>
    </header>

    @if (session('status'))
        <div class="alert alert-success" role="status">{{ session('status') }}</div>
    @endif

    @if ($errors->any())
        <div class="alert alert-danger" role="alert">
            @foreach ($errors->all() as $message)
                <p class="mb-1">{{ $message }}</p>
            @endforeach
        </div>
    @endif

    <div class="d-grid gap-3">
        @forelse ($registrations as $registration)
            <article class="card p-3 p-lg-4">
                <div class="d-flex flex-wrap justify-content-between align-items-start gap-3">
                    <div>
                        <p class="uec-registration-secondary small mb-1">{{ $eventTimezone->formatForUser($registration->event->start_datetime, 'l, d M Y, g:i A') }} MYT</p>
                        <h2 class="h5 mb-2"><a class="uec-registration-event-link" href="{{ route('events.show', $registration->event) }}">{{ $registration->event->title }}</a></h2>
                        <p class="mb-1">{{ $registration->event->venue }}</p>
                        <p class="uec-registration-secondary small mb-0">Registered {{ $eventTimezone->formatForUser($registration->registered_at, 'd M Y, g:i A') }} MYT</p>
                    </div>
                    <span class="badge {{ $registration->status === 'confirmed' ? 'text-bg-success' : ($registration->status === 'waitlisted' ? 'text-bg-warning' : 'text-bg-secondary') }}">{{ str($registration->status)->replace('_', ' ')->title() }}</span>
                </div>

                <dl class="row small mt-3 mb-0">
                    <dt class="col-sm-3">Phone</dt><dd class="col-sm-9">{{ $registration->participant_phone }}</dd>
                    @if ($registration->organization_faculty)
                        <dt class="col-sm-3">Organization / faculty</dt><dd class="col-sm-9">{{ $registration->organization_faculty }}</dd>
                    @endif
                </dl>

                <div class="d-flex flex-wrap gap-2 mt-3">
                    <a href="{{ route('events.show', $registration->event) }}" class="btn btn-uec-registration-secondary btn-sm">View Event</a>
                    @if ($registration->ticket)
                        <a href="{{ route('tickets.participant.show', $registration) }}" class="btn btn-uec-registration-secondary btn-sm">View Ticket</a>
                    @elseif ($registration->status === 'confirmed' && $registration->event->approval_status === 'approved' && in_array($registration->event->status, ['published', 'ongoing'], true) && in_array($registration->event->visibility, \App\EventVisibility::participantEligibleValues(), true))
                        <form method="POST" action="{{ route('tickets.participant.issue', $registration) }}">
                            @csrf
                            <button type="submit" class="btn btn-uec-registration-primary btn-sm">Get Ticket</button>
                        </form>
                    @endif
                    @if ($registration->can_manage_registration)
                        <a href="{{ route('registrations.edit', $registration) }}" class="btn btn-uec-registration-primary btn-sm">Edit Registration</a>
                        <form method="POST" action="{{ route('registrations.cancel', $registration) }}" data-confirm-action data-confirm-message="Cancel your registration for ‘{{ $registration->event->title }}’?">
                            @csrf
                            <button type="submit" class="btn btn-uec-registration-danger btn-sm">Cancel Registration</button>
                        </form>
                    @endif
                </div>
            </article>
        @empty
            <div class="card p-4 text-center">
                <h2 class="h5">No registrations yet</h2>
                <p class="text-secondary">Explore events and register to see them here.</p>
                <a href="{{ route('events.index') }}" class="btn btn-dark align-self-center">Explore Events</a>
            </div>
        @endforelse
    </div>

    @if ($registrations->hasPages())
        <nav class="mt-4" aria-label="Registration pages">{{ $registrations->links('pagination::bootstrap-5') }}</nav>
    @endif
</main>
@endsection
