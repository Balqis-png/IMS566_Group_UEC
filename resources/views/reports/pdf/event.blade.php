<!doctype html>
<html lang="en">
<head><meta charset="utf-8"><style>body{font-family:DejaVu Sans,sans-serif;color:#18181b;font-size:11px;line-height:1.5}h1{font-size:20px;margin:0 0 4px}h2{font-size:14px;margin:18px 0 8px}.brand{font-size:9px;font-weight:bold;letter-spacing:1px;text-transform:uppercase;color:#52525b}.muted{color:#52525b}table{width:100%;border-collapse:collapse;page-break-inside:auto}tr{page-break-inside:avoid}th,td{border:1px solid #d4d4d8;padding:7px;text-align:left}th{width:35%;background:#f4f4f5}.foot{margin-top:18px;font-size:8px;color:#52525b}</style></head>
<body>
    <div class="brand">UiTM Event Calendar</div>
    <h1>UEC Event Report</h1>
    <div class="muted">{{ $scopeLabel }} · Report filter {{ $dateFrom }} through {{ $dateTo }} (MYT)</div>
    @if (collect($filters)->isNotEmpty())<div class="muted">Filters: {{ collect($filters)->map(fn ($value, $key) => str($key)->headline().': '.$value)->implode(' · ') }}</div>@endif
    <h2>Event information</h2>
    <table>
        <tr><th>Event</th><td>{{ $event->title }}</td></tr>
        <tr><th>Branch</th><td>{{ $event->branch?->name ?? 'Branch unavailable' }}</td></tr>
        <tr><th>Category</th><td>{{ $event->category?->name ?? 'Uncategorized' }}</td></tr>
        <tr><th>Venue</th><td>{{ $event->venue }}</td></tr>
        <tr><th>Starts (MYT)</th><td>{{ $timezones->formatForUser($event->start_datetime, 'd M Y, g:i A') }}</td></tr>
        <tr><th>Ends (MYT)</th><td>{{ $timezones->formatForUser($event->end_datetime, 'd M Y, g:i A') }}</td></tr>
        <tr><th>Lifecycle</th><td>{{ ucfirst($event->status) }}</td></tr>
        <tr><th>Approval</th><td>{{ ucfirst(str_replace('_', ' ', $event->approval_status)) }}</td></tr>
        <tr><th>Capacity</th><td>{{ $event->capacity ? number_format($event->capacity) : 'Not specified' }}</td></tr>
        <tr><th>Capacity used</th><td>{{ $capacityUtilization !== null ? $capacityUtilization.'%' : 'Unlimited' }}</td></tr>
    </table>
    <h2>Participation summary</h2>
    <table>
        <tr><th>Confirmed registrations</th><td>{{ number_format($confirmed) }}</td></tr>
        <tr><th>Waitlisted registrations</th><td>{{ number_format($waitlisted) }}</td></tr>
        <tr><th>Cancelled registrations</th><td>{{ number_format($cancelled) }}</td></tr>
        <tr><th>Attendance records</th><td>{{ number_format($attendance) }}</td></tr>
        <tr><th>Attendance rate</th><td>{{ $attendanceRate !== null ? $attendanceRate.'%' : 'Not yet available' }}</td></tr>
    </table>
    <div class="foot">Generated {{ $generatedAt->format('d M Y, g:i A') }} MYT. No participant contact details or ticket credentials are included.</div>
</body></html>
