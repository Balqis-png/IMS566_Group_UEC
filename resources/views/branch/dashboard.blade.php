<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>IPRMSA Branch Dashboard - {{ config('app.name', 'UEC') }}</title>
    <link href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.3/dist/css/bootstrap.min.css" rel="stylesheet">
</head>
<body class="bg-light">
<div class="container py-4">
    <div class="d-flex flex-wrap justify-content-between align-items-center gap-2 mb-4">
        <div>
            <h1 class="h3 mb-1">
                {{ $branch->name ?? 'IPRMSA Branch' }} Dashboard
            </h1>
            <small class="text-muted">
                Role type: <strong>{{ $roleType }}</strong>
                @if ($isKetua)
                    <span class="badge bg-primary ms-1">Ketua Staff</span>
                @endif
            </small>
        </div>
        <div class="d-flex gap-2">
            <a href="{{ url('/') }}" class="btn btn-outline-secondary btn-sm">Home</a>
            @if (Route::has('logout'))
                <form method="POST" action="{{ route('logout') }}">
                    @csrf
                    <button type="submit" class="btn btn-outline-danger btn-sm">Logout</button>
                </form>
            @endif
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

    {{-- Pending Approvals (Ketua Staff Review) --}}
    <div class="card p-3 mb-4">
        <div class="d-flex justify-content-between align-items-center mb-3">
            <h2 class="h6 mb-0">Pending approvals (Ketua Staff)</h2>
            <span class="badge bg-warning text-dark">{{ $pendingApprovals->count() }} pending</span>
        </div>
        <div class="table-responsive">
            <table class="table table-sm align-middle mb-0">
                <thead>
                    <tr>
                        <th>ID</th>
                        <th>Event Title</th>
                        <th>Status</th>
                        @if ($isKetua)
                            <th class="text-end">Action</th>
                        @endif
                    </tr>
                </thead>
                <tbody>
                    @forelse ($pendingApprovals as $event)
                        <tr>
                            <td>{{ $event->id }}</td>
                            <td>{{ $event->title ?? $event->name ?? 'Untitled Event' }}</td>
                            <td><span class="badge bg-warning text-dark">{{ $event->approval_status }}</span></td>
                            @if ($isKetua)
                                <td class="text-end">
                                    <form method="POST" action="{{ route('branch.events.approve', $event->id) }}" class="d-inline">
                                        @csrf
                                        <button type="submit" class="btn btn-success btn-sm">Approve</button>
                                    </form>
                                    <form method="POST" action="{{ route('branch.events.reject', $event->id) }}" class="d-inline">
                                        @csrf
                                        <input type="text" name="remarks" class="form-control form-control-sm d-inline-block w-auto" maxlength="2000" placeholder="Reason" aria-label="Rejection reason" required>
                                        <button type="submit" class="btn btn-danger btn-sm">Reject</button>
                                    </form>
                                </td>
                            @endif
                        </tr>
                    @empty
                        <tr>
                            <td colspan="{{ $isKetua ? 4 : 3 }}" class="text-muted">No pending event submissions.</td>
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
                            <td>{{ $event->start_datetime?->format('d M Y, h:i A') ?? '-' }}</td>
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
</body>
</html>
