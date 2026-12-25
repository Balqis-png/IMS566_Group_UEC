@extends('layouts.public')

@section('title', 'Student and Staff Dashboard – UEC')

@push('styles')
    <link href="https://cdn.jsdelivr.net/npm/fullcalendar@6.1.15/index.global.min.css" rel="stylesheet">
@endpush

@section('content')
<div class="container py-4">
    <div class="d-flex flex-wrap justify-content-between align-items-center mb-4 gap-2">
        <div>
            <h1 class="h4 mb-1">UEC Dashboard</h1>
            <div class="text-muted small">{{ $user->name }} ({{ $user->email }}) · <span class="badge text-bg-secondary">{{ strtoupper($user->user_type ?? 'member') }}</span></div>
        </div>
    </div>

    {{-- Summary KPIs --}}
    <div class="row g-3 mb-4">
        <div class="col-6 col-md-3">
            <div class="card p-3">
                <div class="text-muted small">Registered</div>
                <div class="h4 mb-0">{{ $registeredEvents->count() }}</div>
            </div>
        </div>
        <div class="col-6 col-md-3">
            <div class="card p-3">
                <div class="text-muted small">QR Tickets</div>
                <div class="h4 mb-0">{{ $qrTickets->count() }}</div>
            </div>
        </div>
        <div class="col-6 col-md-3">
            <div class="card p-3">
                <div class="text-muted small">Attended</div>
                <div class="h4 mb-0">{{ $attendanceHistory->count() }}</div>
            </div>
        </div>
        <div class="col-6 col-md-3">
            <div class="card p-3">
                <div class="text-muted small">Saved Events</div>
                <div class="h4 mb-0">{{ $savedEvents->count() }}</div>
            </div>
        </div>
    </div>

    {{-- Chart.js Analytics --}}
    <div class="row g-3 mb-4">
        <div class="col-md-8">
            <div class="card p-3 h-100">
                <h2 class="h6 mb-3">Registered vs Attended (Last 6 Months)</h2>
                <div style="height: 240px;">
                    <canvas id="activityBarChart"></canvas>
                </div>
            </div>
        </div>
        <div class="col-md-4">
            <div class="card p-3 h-100">
                <h2 class="h6 mb-3">Breakdown</h2>
                <div style="height: 240px;">
                    <canvas id="breakdownDoughnutChart"></canvas>
                </div>
            </div>
        </div>
    </div>

    {{-- Navigation Tabs --}}
    <ul class="nav nav-tabs mb-3" role="tablist">
        <li class="nav-item"><button class="nav-link active" data-bs-toggle="tab" data-bs-target="#tab-registered">My Registered Events</button></li>
        <li class="nav-item"><button class="nav-link" data-bs-toggle="tab" data-bs-target="#tab-upcoming">Upcoming Events</button></li>
        <li class="nav-item"><button class="nav-link" data-bs-toggle="tab" data-bs-target="#tab-tickets">My QR Tickets</button></li>
        <li class="nav-item"><button class="nav-link" data-bs-toggle="tab" data-bs-target="#tab-attendance">Attendance History</button></li>
        <li class="nav-item"><button class="nav-link" data-bs-toggle="tab" data-bs-target="#tab-saved">Saved Events</button></li>
        <li class="nav-item"><button class="nav-link" data-bs-toggle="tab" data-bs-target="#tab-calendar" id="calendar-tab-btn">Calendar</button></li>
    </ul>

    <div class="tab-content">
        {{-- 1. My Registered Events --}}
        <div class="tab-pane fade show active" id="tab-registered">
            <div class="card p-3">
                <div class="table-responsive">
                    <table class="table table-sm align-middle mb-0">
                        <thead><tr><th>Event</th><th>Date</th><th>Location</th><th>Status</th></tr></thead>
                        <tbody>
                        @forelse($registeredEvents as $ev)
                            <tr>
                                <td>{{ $ev->title }}</td>
                                <td>{{ $eventTimezone->formatForUser($ev->start_at, 'd M Y, h:i A') }}</td>
                                <td>{{ $ev->location ?? '-' }}</td>
                                <td><span class="badge text-bg-primary">{{ $ev->registration_status ?? 'registered' }}</span></td>
                            </tr>
                        @empty
                            <tr><td colspan="4" class="text-muted text-center py-3">No registered events yet.</td></tr>
                        @endforelse
                        </tbody>
                    </table>
                </div>
            </div>
        </div>

        {{-- 2. Upcoming Events --}}
        <div class="tab-pane fade" id="tab-upcoming">
            <div class="row g-3">
                @forelse($upcomingEvents as $ev)
                    <div class="col-md-6">
                        <div class="card p-3 h-100 d-flex justify-content-between">
                            <div>
                                <h3 class="h6 mb-1">{{ $ev->title }}</h3>
                                <div class="text-muted small mb-2">{{ $eventTimezone->formatForUser($ev->start_at, 'd M Y, h:i A') }} · {{ $ev->location ?? 'UiTM' }}</div>
                            </div>
                            <form method="POST" action="{{ route('events.save', $ev->id) }}">
                                @csrf
                                <button class="btn btn-outline-primary btn-sm">Save / Unsave</button>
                            </form>
                        </div>
                    </div>
                @empty
                    <div class="col-12"><div class="card p-3 text-muted text-center">No upcoming events.</div></div>
                @endforelse
            </div>
        </div>

        {{-- 3. My QR Tickets --}}
        <div class="tab-pane fade" id="tab-tickets">
            <div class="row g-3">
                @forelse($qrTickets as $ticket)
                    <div class="col-md-4">
                        <div class="card p-3 text-center">
                            <h3 class="h6 mb-1">{{ $ticket->title }}</h3>
                            <div class="text-muted small mb-2">{{ $eventTimezone->formatForUser($ticket->start_at, 'd M Y') }}</div>
                            <span class="badge {{ $ticket->ticket_status === 'valid' ? 'text-bg-success' : ($ticket->ticket_status === 'used' ? 'text-bg-primary' : 'text-bg-secondary') }} align-self-center mb-2">{{ str($ticket->ticket_status)->title() }}</span>
                            <div class="small font-monospace">{{ $ticket->ticket_code }}</div>
                            <a class="btn btn-uec-accent btn-sm mt-3 align-self-center" href="{{ route('tickets.participant.show', $ticket->registration_id) }}">View Ticket</a>
                        </div>
                    </div>
                @empty
                    <div class="col-12"><div class="card p-3 text-muted text-center">No active QR tickets.</div></div>
                @endforelse
            </div>
        </div>

        {{-- 4. Attendance History --}}
        <div class="tab-pane fade" id="tab-attendance">
            <div class="card p-3">
                <div class="table-responsive">
                    <table class="table table-sm align-middle mb-0">
                        <thead><tr><th>Event</th><th>Checked In</th><th>Status</th></tr></thead>
                        <tbody>
                        @forelse($attendanceHistory as $log)
                            <tr>
                                <td>{{ $log->title }}</td>
                                <td>{{ $eventTimezone->formatForUser($log->checked_in_at ?? $log->start_at, 'd M Y, h:i A') }}</td>
                                <td><span class="badge text-bg-success">{{ $log->status ?? 'attended' }}</span></td>
                            </tr>
                        @empty
                            <tr><td colspan="3" class="text-muted text-center py-3">No attendance records yet.</td></tr>
                        @endforelse
                        </tbody>
                    </table>
                </div>
            </div>
        </div>

        {{-- 5. Saved Events --}}
        <div class="tab-pane fade" id="tab-saved">
            <div class="card p-3">
                <div class="table-responsive">
                    <table class="table table-sm align-middle mb-0">
                        <thead><tr><th>Event</th><th>Date</th><th>Location</th><th></th></tr></thead>
                        <tbody>
                        @forelse($savedEvents as $ev)
                            <tr>
                                <td>{{ $ev->title }}</td>
                                <td>{{ $eventTimezone->formatForUser($ev->start_at, 'd M Y, h:i A') }}</td>
                                <td>{{ $ev->location ?? '-' }}</td>
                                <td class="text-end">
                                    <form method="POST" action="{{ route('events.save', $ev->id) }}" class="d-inline">
                                        @csrf
                                        <button class="btn btn-outline-danger btn-sm">Remove</button>
                                    </form>
                                </td>
                            </tr>
                        @empty
                            <tr><td colspan="4" class="text-muted text-center py-3">No saved events.</td></tr>
                        @endforelse
                        </tbody>
                    </table>
                </div>
            </div>
        </div>

        {{-- 6. Calendar --}}
        <div class="tab-pane fade" id="tab-calendar">
            <div class="card p-3">
                <div id="uecCalendar"></div>
            </div>
        </div>
    </div>
</div>

@push('scripts')
<script src="https://cdn.jsdelivr.net/npm/chart.js"></script>
<script src="https://cdn.jsdelivr.net/npm/fullcalendar@6.1.15/index.global.min.js"></script>
<script>
    const barCtx = document.getElementById('activityBarChart');
    if (barCtx) {
        new Chart(barCtx, {
            type: 'bar',
            data: {
                labels: @json($chartStats['labels']),
                datasets: [
                    { label: 'Registered', data: @json($chartStats['registered']), backgroundColor: '#0d6efd', borderRadius: 6 },
                    { label: 'Attended', data: @json($chartStats['attended']), backgroundColor: '#198754', borderRadius: 6 }
                ]
            },
            options: { responsive: true, maintainAspectRatio: false, scales: { y: { beginAtZero: true, ticks: { precision: 0 } } } }
        });
    }

    const pieCtx = document.getElementById('breakdownDoughnutChart');
    if (pieCtx) {
        new Chart(pieCtx, {
            type: 'doughnut',
            data: {
                labels: ['Tickets', 'Attended', 'Saved'],
                datasets: [{
                    data: [{{ $chartStats['tickets_count'] }}, {{ $attendanceHistory->count() }}, {{ $chartStats['saved_count'] }}],
                    backgroundColor: ['#0d6efd', '#198754', '#ffc107']
                }]
            },
            options: { responsive: true, maintainAspectRatio: false }
        });
    }

    let calendarRendered = false;
    const calTabBtn = document.getElementById('calendar-tab-btn');
    if (calTabBtn) {
        calTabBtn.addEventListener('shown.bs.tab', () => {
            if (calendarRendered) return;
            calendarRendered = true;
            const calendar = new FullCalendar.Calendar(document.getElementById('uecCalendar'), {
                initialView: 'dayGridMonth',
                timeZone: 'local',
                height: 520,
                events: @json($calendarEvents)
            });
            calendar.render();
        });
    }
</script>
@endpush
@endsection
