@extends('layouts.public')

@section('title', 'IPRMSA Branch Dashboard – UEC')

@section('content')
<div class="container py-4">
    <div class="d-flex flex-wrap justify-content-between align-items-center gap-2 mb-4">
        <div>
            <h1 class="h3 mb-1">
                {{ $branch->name ?? 'IPRMSA Branch' }} Dashboard
            </h1>
            <small class="uec-branch-role-summary">
                Role type: <strong>{{ $roleType }}</strong>
                @if ($isKetua)
                    <span class="badge bg-primary ms-1">Ketua Staff</span>
                @endif
            </small>
        </div>
        <div class="d-flex flex-wrap gap-2">
            <a href="{{ route('branch.events.index') }}" class="btn btn-dark">Event Management</a>
            <a href="{{ route('branch.reports.index') }}" class="btn btn-outline-secondary">Reports &amp; Analytics</a>
        </div>
    </div>

    @if (session('status'))
        <div class="alert alert-success">{{ session('status') }}</div>
    @endif

    @if (!$branch)
        <div class="alert alert-warning">
            No branch is currently assigned to this account in <code>branch_members</code>.
        </div>
    @endif

    @if ($isKetua)
        <section class="card p-3 mb-4" aria-labelledby="approval-notifications-heading">
            <div class="d-flex flex-wrap justify-content-between align-items-center gap-2 mb-3">
                <h2 id="approval-notifications-heading" class="h6 mb-0">Approval notifications</h2>
                <span class="badge {{ $unreadApprovalNotificationCount > 0 ? 'bg-danger' : 'bg-secondary' }}" aria-live="polite">
                    {{ $unreadApprovalNotificationCount }} unread
                </span>
            </div>
            @forelse ($approvalNotifications as $notification)
                <article class="border-top py-3">
                    <div class="d-flex flex-wrap justify-content-between align-items-start gap-3">
                        <div class="min-w-0">
                            <h3 class="h6 mb-1">{{ $notification->title }}</h3>
                            <p class="mb-1">{{ $notification->message }}</p>
                            <small class="text-muted">{{ $notification->created_at?->timezone('Asia/Kuala_Lumpur')->format('d M Y, g:i A') }} MYT</small>
                            @if ($notification->read_at)
                                <span class="badge bg-secondary ms-2">Read</span>
                            @else
                                <span class="badge bg-primary ms-2">Unread</span>
                            @endif
                        </div>
                        <div class="d-flex flex-wrap gap-2">
                            <form method="POST" action="{{ route('branch.notifications.open', $notification) }}">
                                @csrf
                                <button type="submit" class="btn btn-dark btn-sm">Open approval</button>
                            </form>
                            @unless ($notification->read_at)
                                <form method="POST" action="{{ route('branch.notifications.read', $notification) }}">
                                    @csrf
                                    <button type="submit" class="btn btn-outline-secondary btn-sm">Mark as read</button>
                                </form>
                            @endunless
                        </div>
                    </div>
                </article>
            @empty
                <p class="text-muted mb-0">No approval notifications yet.</p>
            @endforelse
        </section>
    @endif

    {{-- Registration & Attendance Statistics (Bar Chart) --}}
    <div class="row g-3 mb-4">
        <div class="col-md-5">
            <div class="card p-3 h-100">
                <h2 class="h6 mb-3">Registration &amp; Attendance Summary</h2>
                <ul class="list-group list-group-flush">
                    <li class="list-group-item d-flex justify-content-between">
                        <span>Total registrations</span>
                        <strong>{{ $registrationStats['total_registrations'] }}</strong>
                    </li>
                    <li class="list-group-item d-flex justify-content-between">
                        <span>Confirmed registrations</span>
                        <strong>{{ $registrationStats['confirmed_registrations'] }}</strong>
                    </li>
                    <li class="list-group-item d-flex justify-content-between">
                        <span>Total attended</span>
                        <strong>{{ $attendanceStats['total_attended'] }}</strong>
                    </li>
                    <li class="list-group-item d-flex justify-content-between">
                        <span>Attendance rate</span>
                        <strong>{{ $attendanceStats['attendance_rate'] }}%</strong>
                    </li>
                </ul>
            </div>
        </div>
        <div class="col-md-7">
            <div class="card p-3 h-100">
                <h2 class="h6 mb-3">Registration vs Attendance</h2>
                <div style="height: 220px;">
                    <canvas id="regAttendanceChart"></canvas>
                </div>
            </div>
        </div>
    </div>

    {{-- Current branch submissions --}}
    <div class="card p-3 mb-4">
        <div class="d-flex justify-content-between align-items-center mb-3">
            <h2 class="h6 mb-0">{{ $isKetua ? 'Pending approvals' : 'Submissions awaiting review' }}</h2>
            <span class="badge bg-warning text-dark">{{ $eventStats['pending'] }} pending</span>
        </div>
        <div class="table-responsive">
            <table class="table table-sm align-middle mb-0">
                <thead>
                    <tr>
                        <th scope="col">Event</th>
                        <th scope="col">Submitted by</th>
                        <th scope="col">Visibility</th>
                        <th scope="col">Approval</th>
                        <th scope="col" class="text-end">Action</th>
                    </tr>
                </thead>
                <tbody>
                    @forelse ($pendingApprovals as $event)
                        <tr>
                            <th scope="row">
                                <a href="{{ route('branch.events.show', $event) }}" class="fw-semibold">{{ $event->title }}</a>
                                <div class="small text-secondary">Event #{{ $event->id }} · {{ $eventTimezone->formatForUser($event->start_datetime, 'd M Y, g:i A') }} MYT</div>
                            </th>
                            <td>{{ $event->approvals->first()?->reviewer?->name ?? $event->creator?->name ?? 'Account unavailable' }}</td>
                            <td>{{ $event->visibility_label }}</td>
                            <td><span class="badge bg-warning text-dark">Pending Review</span></td>
                            <td class="text-end">
                                <a href="{{ route('branch.events.show', $event) }}" class="btn btn-outline-secondary btn-sm">{{ $isKetua ? 'Review submission' : 'View status' }}</a>
                            </td>
                        </tr>
                    @empty
                        <tr>
                            <td colspan="5" class="text-muted">{{ $isKetua ? 'No event submissions need your review.' : 'No branch submissions are awaiting review.' }}</td>
                        </tr>
                    @endforelse
                </tbody>
            </table>
        </div>
    </div>

    {{-- Upcoming Events --}}
    <div class="card p-3 mb-4">
        <h2 class="h6 mb-3">Upcoming events</h2>
        <div class="table-responsive">
            <table class="table table-sm align-middle mb-0">
                <thead>
                    <tr>
                        <th>ID</th>
                        <th>Event Title</th>
                        <th>Date</th>
                        <th>Status</th>
                    </tr>
                </thead>
                <tbody>
                    @forelse ($upcomingEvents as $event)
                        <tr>
                            <td>{{ $event->id }}</td>
                            <td>{{ $event->title ?? $event->name ?? 'Untitled Event' }}</td>
                            <td>{{ $eventTimezone->formatForUser($event->start_datetime, 'd M Y, h:i A') ?? '-' }}</td>
                            <td><span class="badge bg-success">{{ $event->status ?? 'approved' }}</span></td>
                        </tr>
                    @empty
                        <tr>
                            <td colspan="4" class="text-muted">No upcoming approved events found.</td>
                        </tr>
                    @endforelse
                </tbody>
            </table>
        </div>
    </div>

    {{-- Branch Reports --}}
    <div class="card p-3">
        <h2 class="h6 mb-3">Branch reports (all recent submissions)</h2>
        <div class="table-responsive">
            <table class="table table-sm align-middle mb-0">
                <thead>
                    <tr>
                        <th>ID</th>
                        <th>Event Title</th>
                        <th>Status</th>
                    </tr>
                </thead>
                <tbody>
                    @forelse ($branchReports as $event)
                        <tr>
                            <td>{{ $event->id }}</td>
                            <td>{{ $event->title ?? $event->name ?? 'Untitled Event' }}</td>
                            <td>{{ $event->status ?? '-' }}</td>
                        </tr>
                    @empty
                        <tr>
                            <td colspan="3" class="text-muted">No branch event records found.</td>
                        </tr>
                    @endforelse
                </tbody>
            </table>
        </div>
    </div>
</div>
       
@push('scripts')
<script src="https://cdn.jsdelivr.net/npm/chart.js"></script>
<script>
    const ctx = document.getElementById('regAttendanceChart');
    if (ctx) {
        new Chart(ctx, {
            type: 'bar',
            data: {
                labels: ['Total Registrations', 'Confirmed', 'Attended'],
                datasets: [{
                    label: 'Count',
                    data: [
                        {{ (int) ($registrationStats['total_registrations'] ?? 0) }},
                        {{ (int) ($registrationStats['confirmed_registrations'] ?? 0) }},
                        {{ (int) ($attendanceStats['total_attended'] ?? 0) }}
                    ],
                    backgroundColor: ['#0d6efd', '#198754', '#6f42c1'],
                    borderRadius: 6
                }]
            },
            options: {
                responsive: true,
                maintainAspectRatio: false,
                plugins: {
                    legend: { display: false }
                },
                scales: {
                    y: {
                        beginAtZero: true,
                        ticks: { precision: 0 }
                    }
                }
            }
        });
    }
</script>
@endpush
@endsection
