@extends('layouts.public')

@section('title', 'Event Registrations – UEC')

@section('content')
<main class="container uec-management-surface py-3 py-lg-4">
    <a href="{{ $isGlobalAdmin ? route('admin.events.show', $event) : route('branch.events.show', $event) }}" class="text-decoration-none">← Back to Event Details</a>
    <header class="d-flex flex-wrap align-items-start justify-content-between gap-3 mt-3 mb-4">
        <div>
            <p class="text-uppercase small fw-semibold text-secondary mb-1">Participant management</p>
            <h1 class="h2 mb-2">{{ $event->title }}</h1>
            <p class="text-secondary mb-0">{{ $event->branch?->name }} · {{ $eventTimezone->formatForUser($event->start_datetime, 'd M Y, g:i A') }} MYT</p>
        </div>
    </header>

    <section class="row g-3 mb-4" aria-label="Registration status totals">
        <div class="col-6 col-lg-3"><div class="card p-3 h-100"><span class="text-secondary small">All registrations</span><strong class="h4 mb-0">{{ $event->registrations_count }}</strong></div></div>
        <div class="col-6 col-lg-3"><div class="card p-3 h-100"><span class="text-secondary small">Confirmed</span><strong class="h4 mb-0">{{ $event->confirmed_registrations_count }}</strong></div></div>
        <div class="col-6 col-lg-3"><div class="card p-3 h-100"><span class="text-secondary small">Waitlisted</span><strong class="h4 mb-0">{{ $event->waitlisted_registrations_count }}</strong></div></div>
        <div class="col-6 col-lg-3"><div class="card p-3 h-100"><span class="text-secondary small">Cancelled</span><strong class="h4 mb-0">{{ $event->cancelled_registrations_count }}</strong></div></div>
    </section>

    <form method="GET" action="{{ $isGlobalAdmin ? route('admin.events.registrations.index', $event) : route('branch.events.registrations.index', $event) }}" class="card p-3 mb-3">
        <div class="row g-2 align-items-end">
            <div class="col-12 col-md-7">
                <label for="registration-search" class="form-label">Search participant details</label>
                <input id="registration-search" type="search" name="q" value="{{ $filters['q'] }}" class="form-control" maxlength="100" placeholder="Name, email, phone, or UiTM ID">
            </div>
            <div class="col-12 col-md-3">
                <label for="registration-status" class="form-label">Status</label>
                <select id="registration-status" name="status" class="form-select">
                    <option value="">All statuses</option>
                    @foreach (['confirmed' => 'Confirmed', 'waitlisted' => 'Waitlisted', 'cancelled' => 'Cancelled'] as $value => $label)
                        <option value="{{ $value }}" @selected($filters['status'] === $value)>{{ $label }}</option>
                    @endforeach
                </select>
            </div>
            <div class="col-12 col-md-2 d-flex gap-2">
                <button type="submit" class="btn btn-dark flex-grow-1">Search</button>
                <a href="{{ $isGlobalAdmin ? route('admin.events.registrations.index', $event) : route('branch.events.registrations.index', $event) }}" class="btn btn-outline-secondary">Clear</a>
            </div>
        </div>
    </form>

    <div class="card p-2 p-md-3">
        <div class="table-responsive">
            <table class="table table-hover align-middle mb-0">
                <caption class="visually-hidden">Participant registrations for {{ $event->title }}</caption>
                <thead><tr><th scope="col">Participant</th><th scope="col">Contact</th><th scope="col">Type</th><th scope="col">Organization / faculty</th><th scope="col">Status</th><th scope="col">Registered</th></tr></thead>
                <tbody>
                    @forelse ($registrations as $registration)
                        <tr>
                            <td>
                                <strong>{{ $registration->participant_name }}</strong>
                                @if ($registration->uitm_id)<div class="small text-secondary">UiTM ID: {{ $registration->uitm_id }}</div>@endif
                            </td>
                            <td><a href="mailto:{{ $registration->participant_email }}">{{ $registration->participant_email }}</a><div class="small">{{ $registration->participant_phone }}</div></td>
                            <td>{{ str($registration->participant_type)->replace('_', ' ')->title() }}</td>
                            <td>{{ $registration->organization_faculty ?: '—' }}</td>
                            <td><span class="badge {{ $registration->status === 'confirmed' ? 'text-bg-success' : ($registration->status === 'waitlisted' ? 'text-bg-warning' : 'text-bg-secondary') }}">{{ str($registration->status)->replace('_', ' ')->title() }}</span></td>
                            <td>{{ $eventTimezone->formatForUser($registration->registered_at, 'd M Y, g:i A') }} MYT</td>
                        </tr>
                    @empty
                        <tr><td colspan="6" class="text-center text-secondary py-4">No registrations match these filters.</td></tr>
                    @endforelse
                </tbody>
            </table>
        </div>
    </div>

    @if ($registrations->hasPages())
        <nav class="mt-4" aria-label="Participant registration pages">{{ $registrations->links('pagination::bootstrap-5') }}</nav>
    @endif
</main>
@endsection
