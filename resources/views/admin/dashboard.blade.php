<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Admin Dashboard - {{ config('app.name', 'UEC') }}</title>
    <link href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.3/dist/css/bootstrap.min.css" rel="stylesheet">
</head>
<body class="bg-light">
<div class="container py-4">
    <div class="d-flex justify-content-between align-items-center mb-4">
        <div>
            <h1 class="h3 mb-1">Admin Dashboard</h1>
            <small class="text-muted">Role type: <strong>{{ $roleType }}</strong></small>
        </div>
        <div class="d-flex gap-2">
            @if (Route::has('admin.users.index'))
                <a href="{{ route('admin.users.index') }}" class="btn btn-primary btn-sm">Manage Users</a>
            @endif
            @if (Route::has('admin.branches.index'))
                <a href="{{ route('admin.branches.index') }}" class="btn btn-outline-primary btn-sm">Manage Branches</a>
            @endif
        </div>
    </div>

    @if (session('status'))
        <div class="alert alert-success">{{ session('status') }}</div>
    @endif

    <div class="row g-3 mb-4">
        <div class="col-md-3">
            <div class="card p-3">
                <div class="text-muted small">Total users</div>
                <div class="fs-3 fw-bold">{{ $stats['total_users'] }}</div>
            </div>
        </div>
        <div class="col-md-3">
            <div class="card p-3">
                <div class="text-muted small">Total branches</div>
                <div class="fs-3 fw-bold">{{ $stats['total_branches'] }}</div>
            </div>
        </div>
        <div class="col-md-3">
            <div class="card p-3">
                <div class="text-muted small">Total events</div>
                <div class="fs-3 fw-bold">{{ $stats['total_events'] }}</div>
            </div>
        </div>
        <div class="col-md-3">
            <div class="card p-3">
                <div class="text-muted small">Total registrations</div>
                <div class="fs-3 fw-bold">{{ $stats['total_registrations'] }}</div>
            </div>
        </div>
    </div>

    <div class="row g-3 mb-4">
        <div class="col-md-6">
            <div class="card p-3 h-100">
                <h2 class="h6 mb-3">Events overview</h2>
                <ul class="list-group list-group-flush">
                    <li class="list-group-item d-flex justify-content-between"><span>Draft</span><strong>{{ $eventsOverview['draft'] }}</strong></li>
                    <li class="list-group-item d-flex justify-content-between"><span>Pending</span><strong>{{ $eventsOverview['pending'] }}</strong></li>
                    <li class="list-group-item d-flex justify-content-between"><span>Approved</span><strong>{{ $eventsOverview['approved'] }}</strong></li>
                    <li class="list-group-item d-flex justify-content-between"><span>Rejected</span><strong>{{ $eventsOverview['rejected'] }}</strong></li>
                </ul>
            </div>
        </div>
        <div class="col-md-6">
            <div class="card p-3 h-100">
                <h2 class="h6 mb-3">Management shortcuts</h2>
                <div class="d-grid gap-2">
                    <a href="{{ Route::has('admin.users.index') ? route('admin.users.index') : '#' }}" class="btn btn-light text-start">
                        User management shortcuts
                    </a>
                    <a href="{{ Route::has('admin.branches.index') ? route('admin.branches.index') : '#' }}" class="btn btn-light text-start">
                        Branch management shortcuts
                    </a>
                    <a href="{{ Route::has('admin.events.index') ? route('admin.events.index') : '#' }}" class="btn btn-light text-start">
                        Monitor all events
                    </a>
                </div>
            </div>
        </div>
    </div>

    <div class="card p-3 mb-4">
        <h2 class="h6 mb-3">Monitor all events (latest)</h2>
        <div class="table-responsive">
            <table class="table table-sm align-middle mb-0">
                <thead>
                    <tr>
                        <th>ID</th>
                        <th>Title / Name</th>
                        <th>Status</th>
                    </tr>
                </thead>
                <tbody>
                    @forelse ($recentEvents as $event)
                        <tr>
                            <td>{{ $event->id }}</td>
                            <td>{{ $event->title ?? $event->name ?? 'Untitled Event' }}</td>
                            <td>{{ $event->status ?? '-' }}</td>
                        </tr>
                    @empty
                        <tr>
                            <td colspan="3" class="text-muted">No event records found.</td>
                        </tr>
                    @endforelse
                </tbody>
            </table>
        </div>
    </div>

    <div class="card p-3">
        <h2 class="h6 mb-3">Manage system settings</h2>
        <form method="POST" action="{{ route('admin.settings.update') }}" class="row g-3">
            @csrf
            <div class="col-md-6">
                <label class="form-label">Application Name</label>
                <input type="text" name="app_name" class="form-control" value="{{ old('app_name', cache('uec.admin.app_name', $settings['app_name'])) }}" required>
            </div>
            <div class="col-12">
                <button type="submit" class="btn btn-dark btn-sm">Save settings</button>
            </div>
        </form>
    </div>
</div>
</body>
</html>