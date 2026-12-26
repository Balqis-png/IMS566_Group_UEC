<!doctype html>
<html lang="en">
<head>
    <meta charset="utf-8">
    <style>
        body{font-family:DejaVu Sans,sans-serif;color:#18181b;font-size:10px;line-height:1.45}h1{font-size:20px;margin:0 0 4px}h2{font-size:13px;margin:18px 0 7px}.muted{color:#52525b}.brand{font-size:9px;font-weight:bold;letter-spacing:1px;text-transform:uppercase;color:#52525b}.summary{width:100%;border-collapse:collapse;margin:12px 0}.summary td{width:25%;border:1px solid #d4d4d8;padding:9px}.value{font-size:18px;font-weight:bold}table.data{width:100%;border-collapse:collapse;page-break-inside:auto}table.data tr{page-break-inside:avoid;page-break-after:auto}table.data thead{display:table-header-group}table.data th,table.data td{border:1px solid #d4d4d8;padding:5px;text-align:left;vertical-align:top}table.data th{background:#f4f4f5}.event-title{word-wrap:break-word}.foot{margin-top:18px;font-size:8px;color:#52525b}
    </style>
</head>
<body>
    <div class="brand">UiTM Event Calendar</div>
    <h1>UEC Reporting Summary</h1>
    <div class="muted">{{ $scopeLabel }} · {{ $dateFrom }} through {{ $dateTo }} (MYT)</div>
    @if (collect($filters)->isNotEmpty())<div class="muted">Filters: {{ collect($filters)->map(fn ($value, $key) => str($key)->headline().': '.$value)->implode(' · ') }}</div>@endif
    <table class="summary"><tr>
        <td>Events<div class="value">{{ number_format($events['total']) }}</div></td>
        <td>Confirmed registrations<div class="value">{{ number_format($registrations['confirmed']) }}</div></td>
        <td>Waitlisted<div class="value">{{ number_format($registrations['waitlisted']) }}</div></td>
        <td>Attendance<div class="value">{{ number_format($attendance['total']) }}</div></td>
    </tr></table>
    <h2>Event lifecycle</h2>
    <table class="data"><thead><tr><th>Draft</th><th>Published</th><th>Ongoing</th><th>Completed</th><th>Cancelled</th><th>Awaiting review</th></tr></thead><tbody><tr><td>{{ $events['draft'] }}</td><td>{{ $events['published'] }}</td><td>{{ $events['ongoing'] }}</td><td>{{ $events['completed'] }}</td><td>{{ $events['cancelled'] }}</td><td>{{ $events['pending_review'] }}</td></tr></tbody></table>
    <h2>Approval status</h2>
    <table class="data"><thead><tr><th>Status</th><th>Events</th></tr></thead><tbody>@forelse($approvals as $approval)<tr><td>{{ str($approval->approval_status)->headline() }}</td><td>{{ $approval->events_count }}</td></tr>@empty<tr><td colspan="2">No approval activity.</td></tr>@endforelse</tbody></table>
    <h2>Registration and attendance</h2>
    <table class="data"><thead><tr><th>Total records</th><th>Confirmed</th><th>Waitlisted</th><th>Cancelled</th><th>Checked in</th><th>Not checked in</th><th>Attendance rate for ended events</th></tr></thead><tbody><tr><td>{{ $registrations['total'] }}</td><td>{{ $registrations['confirmed'] }}</td><td>{{ $registrations['waitlisted'] }}</td><td>{{ $registrations['cancelled'] }}</td><td>{{ $attendance['total'] }}</td><td>{{ $attendance['not_checked_in'] }}</td><td>{{ $attendance['rate'] !== null ? $attendance['rate'].'%' : 'Not yet available' }}</td></tr></tbody></table>
    <h2>Events by category</h2>
    <table class="data"><thead><tr><th>Category</th><th>Events</th></tr></thead><tbody>
        @forelse($categories as $category)<tr><td>{{ $category->name }}</td><td>{{ $category->events_count }}</td></tr>@empty<tr><td colspan="2">No category totals for this period.</td></tr>@endforelse
    </tbody></table>
    @if ($branches->isNotEmpty())
        <h2>Active branch comparison</h2>
        <table class="data"><thead><tr><th>Branch</th><th>Events</th><th>Registrations</th></tr></thead><tbody>
            @foreach($branches as $branch)<tr><td>{{ $branch->name }}</td><td>{{ $branch->events_count }}</td><td>{{ $branch->registrations_count }}</td></tr>@endforeach
        </tbody></table>
    @endif
    <h2>Latest event performance (up to 20 rows; newest event dates first)</h2>
    <table class="data"><thead><tr><th>Event</th><th>Branch</th><th>Category</th><th>Date (MYT)</th><th>Lifecycle</th><th>Approval</th></tr></thead><tbody>
        @forelse($events_page as $event)<tr><td class="event-title">{{ $event->title }}</td><td>{{ $event->branch?->name ?? 'Branch unavailable' }}</td><td>{{ $event->category?->name ?? 'Uncategorized' }}</td><td>{{ app(\App\Services\EventTimezoneService::class)->formatForUser($event->start_datetime, 'd M Y, g:i A') }}</td><td>{{ str($event->status)->headline() }}</td><td>{{ str($event->approval_status)->headline() }}</td></tr>@empty<tr><td colspan="6">No events in this period.</td></tr>@endforelse
    </tbody></table>
    <table class="data"><thead><tr><th>Event</th><th>Capacity</th><th>Confirmed</th><th>Waitlisted</th><th>Cancelled</th><th>Attended</th><th>Attendance rate</th></tr></thead><tbody>
        @forelse($events_page as $event)@php $ended = $event->status === 'completed' || $event->end_datetime?->lt(now('UTC')); @endphp<tr><td class="event-title">{{ $event->title }}</td><td>{{ $event->capacity > 0 ? number_format($event->capacity) : 'Unlimited' }}</td><td>{{ $event->confirmed_registrations_count }}</td><td>{{ $event->waitlisted_registrations_count }}</td><td>{{ $event->cancelled_registrations_count }}</td><td>{{ $event->attendance_count }}</td><td>{{ $ended && $event->confirmed_registrations_count > 0 ? number_format(($event->attendance_count / $event->confirmed_registrations_count) * 100, 1).'%' : '—' }}</td></tr>@empty<tr><td colspan="7">No event performance rows for this period.</td></tr>@endforelse
    </tbody></table>
    <div class="foot">Generated {{ $generatedAt->format('d M Y, g:i A') }} MYT. This report contains aggregated information and no participant contact details or ticket credentials.</div>
</body>
</html>
