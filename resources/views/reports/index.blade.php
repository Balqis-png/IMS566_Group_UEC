@extends('layouts.public')

@section('title', 'Reports & Analytics – UEC')

@section('content')
<div class="container py-3 py-md-4 uec-report-page">
    <div class="d-flex flex-wrap justify-content-between align-items-start gap-3 mb-4">
        <div>
            <p class="text-uppercase small fw-semibold text-secondary mb-1">{{ $scopeLabel }}</p>
            <h1 class="h2 mb-1">Reports &amp; analytics</h1>
            <p class="text-secondary mb-0">Event activity, registrations and attendance from {{ $dateFrom }} to {{ $dateTo }} (MYT).</p>
        </div>
        <a class="btn btn-uec-accent" href="{{ route($isAdminReport ? 'admin.reports.pdf' : 'branch.reports.pdf', request()->query()) }}">Download PDF summary</a>
    </div>

    <form method="GET" action="{{ route($isAdminReport ? 'admin.reports.index' : 'branch.reports.index') }}" class="card card-body mb-4">
        <div class="row g-3 align-items-end">
            <div class="col-12 col-sm-6 col-lg-3">
                <label for="reportDateFrom" class="form-label">Date from (MYT)</label>
                <input class="form-control" id="reportDateFrom" name="date_from" type="date" value="{{ $dateFrom }}" required>
            </div>
            <div class="col-12 col-sm-6 col-lg-3">
                <label for="reportDateTo" class="form-label">Date through (MYT)</label>
                <input class="form-control" id="reportDateTo" name="date_to" type="date" value="{{ $dateTo }}" required>
            </div>
            <div class="col-12 col-sm-6 col-lg-3">
                <label for="reportCategory" class="form-label">Category</label>
                <select class="form-select" id="reportCategory" name="category_id"><option value="">All categories</option>@foreach ($categoryOptions as $category)<option value="{{ $category->id }}" @selected(($filters['category_id'] ?? null) == $category->id)>{{ $category->name }}</option>@endforeach</select>
            </div>
            <div class="col-12 col-sm-6 col-lg-3">
                <label for="reportEventId" class="form-label">Event ID</label>
                <input class="form-control" id="reportEventId" name="event_id" type="number" min="1" inputmode="numeric" value="{{ $filters['event_id'] ?? '' }}" placeholder="All events">
            </div>
            <div class="col-12 col-sm-6 col-lg-3">
                <label for="reportLifecycle" class="form-label">Lifecycle status</label>
                <select class="form-select" id="reportLifecycle" name="status"><option value="">All lifecycle statuses</option>@foreach (['draft', 'published', 'ongoing', 'completed', 'cancelled'] as $status)<option value="{{ $status }}" @selected(($filters['status'] ?? null) === $status)>{{ str($status)->headline() }}</option>@endforeach</select>
            </div>
            <div class="col-12 col-sm-6 col-lg-3">
                <label for="reportApproval" class="form-label">Approval status</label>
                <select class="form-select" id="reportApproval" name="approval_status"><option value="">All approval statuses</option>@foreach (['pending', 'approved', 'rejected', 'revision_requested'] as $status)<option value="{{ $status }}" @selected(($filters['approval_status'] ?? null) === $status)>{{ str($status)->headline() }}</option>@endforeach</select>
            </div>
            @if ($isAdminReport)
                <div class="col-12 col-sm-6 col-lg-3">
                    <label for="reportBranch" class="form-label">Branch</label>
                    <select class="form-select" id="reportBranch" name="branch_id"><option value="">All active branches</option>@foreach ($branchOptions as $branchOption)<option value="{{ $branchOption->id }}" @selected(($filters['branch_id'] ?? null) == $branchOption->id)>{{ $branchOption->name }}</option>@endforeach</select>
                </div>
            @endif
            <div class="col-12 col-sm-6 col-lg-3 d-flex gap-2">
                <button class="btn btn-dark flex-fill" type="submit">Apply filters</button>
                <a class="btn btn-outline-secondary flex-fill text-center" href="{{ route($isAdminReport ? 'admin.reports.index' : 'branch.reports.index') }}">Reset</a>
            </div>
        </div>
        @if ($errors->any())
            <div class="text-danger mt-2" role="alert">{{ $errors->first() }}</div>
        @endif
    </form>

    <section aria-labelledby="reportSummaryHeading" class="mb-4">
        <h2 id="reportSummaryHeading" class="h4 mb-3">Summary</h2>
        <div class="row g-3">
            @foreach ([['Events', number_format($events['total'])], ['Registrations', number_format($registrations['total'])], ['Confirmed', number_format($registrations['confirmed'])], ['Waitlisted', number_format($registrations['waitlisted'])], ['Cancelled', number_format($registrations['cancelled'])], ['Checked in', number_format($attendance['total'])], ['Not checked in', number_format($attendance['not_checked_in'])], ['Attendance rate', $attendance['rate'] !== null ? number_format($attendance['rate'], 1).'%' : '—']] as [$label, $value])
                <div class="col-6 col-md-4 col-xl-3"><div class="card h-100"><div class="card-body"><div class="small text-secondary">{{ $label }}@if (in_array($label, ['Not checked in', 'Attendance rate'], true)) <span>(ended events)</span>@endif</div><div class="display-6 fw-semibold">{{ $value }}</div></div></div></div>
            @endforeach
        </div>
    </section>

    <div class="row g-3 mb-4">
        <section class="col-12 col-xl-6" aria-labelledby="eventStatusHeading">
            <div class="card h-100"><div class="card-body">
                <h2 id="eventStatusHeading" class="h5">Event lifecycle</h2>
                <div class="report-chart-wrap"><canvas id="reportEventChart" role="img" aria-label="Event lifecycle totals"></canvas></div>
                <div class="table-responsive"><table class="table table-sm mb-0"><caption class="visually-hidden">Event lifecycle totals</caption><tbody>
                    @foreach (['Draft' => 'draft', 'Published' => 'published', 'Ongoing' => 'ongoing', 'Completed' => 'completed', 'Cancelled' => 'cancelled', 'Awaiting review' => 'pending_review'] as $label => $key)
                        <tr><th scope="row">{{ $label }}</th><td class="text-end">{{ number_format($events[$key]) }}</td></tr>
                    @endforeach
                </tbody></table></div>
            </div></div>
        </section>
        <section class="col-12 col-xl-6" aria-labelledby="categoryHeading">
            <div class="card h-100"><div class="card-body">
                <h2 id="categoryHeading" class="h5">Events by category</h2>
                @if ($categories->isNotEmpty())
                    <div class="report-chart-wrap"><canvas id="reportCategoryChart" role="img" aria-label="Event totals by category"></canvas></div>
                @else
                    <p class="text-secondary py-3 mb-0">No categorized events in this date range.</p>
                @endif
                <div class="table-responsive"><table class="table table-sm mb-0"><caption class="visually-hidden">Event totals by category</caption><tbody>
                    @forelse ($categories as $category)<tr><th scope="row">{{ $category->name }}</th><td class="text-end">{{ number_format($category->events_count) }}</td></tr>@empty<tr><td>No category totals yet.</td></tr>@endforelse
                </tbody></table></div>
            </div></div>
        </section>
    </div>

    <section class="card mb-4" aria-labelledby="approvalHeading">
        <div class="card-body">
            <h2 id="approvalHeading" class="h5">Approval status distribution</h2>
            <div class="d-flex flex-wrap gap-3">
                @forelse ($approvals as $approval)
                    <div class="border rounded px-3 py-2"><span class="me-2">{{ str($approval->approval_status)->headline() }}</span><strong>{{ number_format($approval->events_count) }}</strong></div>
                @empty
                    <p class="text-secondary mb-0">No approval activity in this date range.</p>
                @endforelse
            </div>
        </div>
    </section>

    @if ($isAdminReport)
        <section class="card mb-4" aria-labelledby="branchComparisonHeading">
            <div class="card-body">
                <h2 id="branchComparisonHeading" class="h5">Branch comparison</h2>
                @if ($branches->isNotEmpty())<div class="report-chart-wrap report-branch-chart-wrap"><canvas id="reportBranchChart" role="img" aria-label="Event totals by state branch; hover a bar for its full branch name and registration and attendance totals"></canvas></div>@endif
                <div class="table-responsive"><table class="table align-middle"><caption class="visually-hidden">Event, registration and attendance totals by active branch. Attendance rate uses events that have ended.</caption><thead><tr><th scope="col">Branch</th><th scope="col">Events</th><th scope="col">Confirmed registrations</th><th scope="col">Attendance</th><th scope="col">Rate for ended events</th></tr></thead><tbody>
                    @forelse ($branches as $branch)<tr><th scope="row">{{ $branch->name }}</th><td>{{ number_format($branch->events_count) }}</td><td>{{ number_format($branch->registrations_count) }}</td><td>{{ number_format($branch->attendance_count) }}</td><td>{{ $branch->attendance_rate !== null ? number_format($branch->attendance_rate, 1).'%' : '—' }}</td></tr>@empty<tr><td colspan="5">No active branches found.</td></tr>@endforelse
                </tbody></table></div>
            </div>
        </section>
    @endif

    <section class="row g-3 mb-4" aria-label="Registration and attendance analytics">
        <div class="col-12 col-xl-8">
            <div class="card h-100"><div class="card-body">
                <h2 class="h5">Registration and attendance trends</h2>
                <p class="small text-secondary">Grouped by event date in MYT; these totals describe events in the selected date range.</p>
                <div class="report-chart-wrap"><canvas id="reportTrendChart" role="img" aria-label="Confirmed registrations and attendance by event month"></canvas></div>
                <div class="table-responsive"><table class="table table-sm"><caption class="visually-hidden">Monthly registration and attendance totals by event date</caption><thead><tr><th scope="col">Event month</th><th scope="col">Registrations</th><th scope="col">Confirmed</th><th scope="col">Attendance</th></tr></thead><tbody>
                    @forelse ($registration_trend as $trend)<tr><th scope="row">{{ $trend->event_month }}</th><td>{{ number_format($trend->registrations_count) }}</td><td>{{ number_format($trend->confirmed_count) }}</td><td>{{ number_format($attendance_trend->firstWhere('event_month', $trend->event_month)->attendance_count ?? 0) }}</td></tr>@empty<tr><td colspan="4">No event activity for this date range.</td></tr>@endforelse
                </tbody></table></div>
            </div></div>
        </div>
        <div class="col-12 col-xl-4">
            <div class="card h-100"><div class="card-body">
                <h2 class="h5">Attendance methods</h2>
                <p class="small text-secondary">Confirmed participants with an attendance record.</p>
                @if ($attendance_methods->isNotEmpty())
                    <div class="report-chart-wrap"><canvas id="reportAttendanceMethodChart" role="img" aria-label="Attendance totals by QR scan and manual check-in"></canvas></div>
                @else
                    <p class="text-secondary py-3 mb-0">No attendance records in this report.</p>
                @endif
                <ul class="list-unstyled mb-0">@forelse($attendance_methods as $method)<li class="d-flex justify-content-between"><span>{{ $method->check_in_method === 'qr_scan' ? 'QR scan' : 'Manual' }}</span><strong>{{ number_format($method->attendance_count) }}</strong></li>@empty<li class="text-secondary">No attendance records yet.</li>@endforelse</ul>
            </div></div>
        </div>
    </section>

    <section class="card" aria-labelledby="performanceHeading">
        <div class="card-body">
            <div class="d-flex flex-wrap justify-content-between align-items-center gap-2 mb-3">
                <div><h2 id="performanceHeading" class="h5 mb-1">Event performance</h2><p class="small text-secondary mb-0">Attendance rate is shown only for events that have ended.</p></div>
            </div>
            <div class="table-responsive"><table class="table table-hover align-middle">
                <thead><tr><th scope="col">Event</th>@if ($isAdminReport)<th scope="col">Branch</th>@endif<th scope="col">Category</th><th scope="col">Date (MYT)</th><th scope="col">Lifecycle</th><th scope="col">Approval</th><th scope="col">Capacity</th><th scope="col">Confirmed</th><th scope="col">Waitlisted</th><th scope="col">Cancelled</th><th scope="col">Attended</th><th scope="col">Attendance rate</th><th scope="col">Capacity used</th><th scope="col">PDF</th></tr></thead>
                <tbody>
                    @forelse ($events_page as $event)
                        @php $eligible = $event->status === 'completed' || $event->end_datetime?->lt(now('UTC')); @endphp
                        <tr>
                            <th scope="row">{{ $event->title }}</th>
                            @if ($isAdminReport)<td>{{ $event->branch?->name ?? 'Branch unavailable' }}</td>@endif
                            <td>{{ $event->category?->name ?? 'Uncategorized' }}</td>
                            <td>{{ app(\App\Services\EventTimezoneService::class)->formatForUser($event->start_datetime, 'd M Y, g:i A') }}</td>
                            <td>{{ str($event->status)->headline() }}</td>
                            <td>{{ str($event->approval_status)->headline() }}</td>
                            <td>{{ $event->capacity > 0 ? number_format($event->capacity) : 'Unlimited' }}</td>
                            <td>{{ number_format($event->confirmed_registrations_count) }}</td>
                            <td>{{ number_format($event->waitlisted_registrations_count) }}</td>
                            <td>{{ number_format($event->cancelled_registrations_count) }}</td>
                            <td>{{ number_format($event->attendance_count) }}</td>
                            <td>{{ $eligible && $event->confirmed_registrations_count > 0 ? number_format(($event->attendance_count / $event->confirmed_registrations_count) * 100, 1).'%' : '—' }}</td>
                            <td>{{ $event->capacity > 0 ? number_format(($event->confirmed_registrations_count / $event->capacity) * 100, 1).'%' : '—' }}</td>
                            <td><a class="btn btn-sm btn-outline-secondary" href="{{ route($isAdminReport ? 'admin.reports.events.pdf' : 'branch.reports.events.pdf', array_merge(['event' => $event->id, 'date_from' => $dateFrom, 'date_to' => $dateTo], $filters)) }}">PDF</a></td>
                        </tr>
                    @empty<tr><td colspan="{{ $isAdminReport ? 14 : 13 }}" class="text-secondary">No events fall within this date range.</td></tr>@endforelse
                </tbody>
            </table></div>
            {{ $events_page->links() }}
        </div>
    </section>
</div>
@endsection

@push('scripts')
<script src="https://cdn.jsdelivr.net/npm/chart.js"></script>
<script>
    const reportThemeColors = () => {
        const styles = getComputedStyle(document.documentElement);

        return {
            accent: styles.getPropertyValue('--uec-accent').trim(),
            text: styles.getPropertyValue('--uec-text').trim(),
            muted: styles.getPropertyValue('--uec-report-muted').trim(),
            card: styles.getPropertyValue('--uec-card').trim(),
            chartPrimary: styles.getPropertyValue('--uec-report-chart-primary').trim(),
        };
    };
    let reportColors = reportThemeColors();
    Chart.defaults.color = reportColors.text;
    Chart.defaults.borderColor = reportColors.muted;
    const eventCanvas = document.getElementById('reportEventChart');
    if (eventCanvas) new Chart(eventCanvas, { type: 'bar', data: { labels: ['Draft', 'Published', 'Ongoing', 'Completed', 'Cancelled', 'Awaiting review'], datasets: [{ label: 'Events', data: [{{ $events['draft'] }}, {{ $events['published'] }}, {{ $events['ongoing'] }}, {{ $events['completed'] }}, {{ $events['cancelled'] }}, {{ $events['pending_review'] }}], backgroundColor: reportColors.chartPrimary }] }, options: { responsive: true, maintainAspectRatio: false, plugins: { legend: { display: false } }, scales: { y: { beginAtZero: true, ticks: { precision: 0 } } } } });
    const categoryCanvas = document.getElementById('reportCategoryChart');
    if (categoryCanvas) new Chart(categoryCanvas, { type: 'doughnut', data: { labels: @json($categories->pluck('name')), datasets: [{ data: @json($categories->pluck('events_count')), backgroundColor: [reportColors.chartPrimary, reportColors.muted, '#84CC16', '#A1A1AA', '#65A30D', '#71717A'], borderColor: reportColors.card, borderWidth: 2 }] }, options: { responsive: true, maintainAspectRatio: false } });

    @php
        $branchChartRows = $branches->map(function ($branch) use ($branch_options): array {
            $branchOption = $branch_options->firstWhere('id', $branch->id);

            return [
                'state' => $branchOption?->state?->name ?? $branch->code,
                'name' => $branch->name,
                'events' => (int) $branch->events_count,
                'registrations' => (int) $branch->registrations_count,
                'attendance' => (int) $branch->attendance_count,
                'rate' => $branch->attendance_rate,
            ];
        });
    @endphp
    const branchCanvas = document.getElementById('reportBranchChart');
    const branchChartRows = @json($branchChartRows);
    if (branchCanvas) new Chart(branchCanvas, {
        type: 'bar',
        data: {
            labels: branchChartRows.map((branch) => branch.state),
            datasets: [{ label: 'Events', data: branchChartRows.map((branch) => branch.events), backgroundColor: reportColors.chartPrimary }],
        },
        options: {
            indexAxis: 'y',
            responsive: true,
            maintainAspectRatio: false,
            plugins: {
                legend: { display: false },
                tooltip: {
                    callbacks: {
                        title: (items) => branchChartRows[items[0]?.dataIndex]?.name ?? '',
                        afterBody: (items) => {
                            const branch = branchChartRows[items[0]?.dataIndex];

                            return branch ? [
                                `Events: ${branch.events}`,
                                `Confirmed registrations: ${branch.registrations}`,
                                `Attendance: ${branch.attendance}`,
                                `Attendance rate for ended events: ${branch.rate === null ? '—' : `${branch.rate}%`}`,
                            ] : [];
                        },
                    },
                },
            },
            scales: {
                x: { beginAtZero: true, ticks: { precision: 0 } },
                y: { ticks: { autoSkip: false, font: { size: window.innerWidth <= 575 ? 9 : 11 } } },
            },
        },
    });
    const trendCanvas = document.getElementById('reportTrendChart');
    if (trendCanvas) new Chart(trendCanvas, { type: 'line', data: { labels: @json($registration_trend->pluck('event_month')), datasets: [{ label: 'Confirmed registrations', data: @json($registration_trend->pluck('confirmed_count')), borderColor: reportColors.chartPrimary, backgroundColor: reportColors.chartPrimary, tension: .2 }, { label: 'Attendance', data: @json($attendance_trend->pluck('attendance_count')), borderColor: reportColors.muted, backgroundColor: reportColors.muted, tension: .2 }] }, options: { responsive: true, maintainAspectRatio: false, scales: { y: { beginAtZero: true, ticks: { precision: 0 } } } } });
    const methodsCanvas = document.getElementById('reportAttendanceMethodChart');
    if (methodsCanvas) new Chart(methodsCanvas, { type: 'doughnut', data: { labels: @json($attendance_methods->map(fn ($method) => $method->check_in_method === 'qr_scan' ? 'QR scan' : 'Manual')), datasets: [{ data: @json($attendance_methods->pluck('attendance_count')), backgroundColor: [reportColors.accent, reportColors.muted] }] }, options: { responsive: true, maintainAspectRatio: false } });
    const syncReportChartsTheme = () => {
        reportColors = reportThemeColors();
        Chart.defaults.color = reportColors.text;
        Chart.defaults.borderColor = reportColors.muted;
        ['reportEventChart', 'reportCategoryChart', 'reportBranchChart', 'reportTrendChart', 'reportAttendanceMethodChart'].forEach((id) => {
            const canvas = document.getElementById(id);
            if (!canvas) return;
            const chart = Chart.getChart(canvas);
            if (!chart) return;
            chart.options.color = reportColors.text;
            Object.values(chart.options.scales ?? {}).forEach((scale) => {
                scale.ticks.color = reportColors.text;
                scale.grid.color = reportColors.muted;
                scale.border.color = reportColors.muted;
            });
            chart.options.plugins.legend.labels.color = reportColors.text;
            chart.options.plugins.tooltip.backgroundColor = '#27272A';
            chart.options.plugins.tooltip.titleColor = reportColors.accent;
            chart.options.plugins.tooltip.bodyColor = '#FAFAFA';
            chart.options.plugins.tooltip.footerColor = '#FAFAFA';
            chart.options.plugins.tooltip.borderColor = reportColors.accent;
            chart.options.plugins.tooltip.borderWidth = 1;
            if (id === 'reportEventChart') chart.data.datasets[0].backgroundColor = reportColors.chartPrimary;
            if (id === 'reportCategoryChart') {
                chart.data.datasets[0].backgroundColor = [reportColors.chartPrimary, reportColors.muted, '#84CC16', '#A1A1AA', '#65A30D', '#71717A'];
                chart.data.datasets[0].borderColor = reportColors.card;
            }
            if (id === 'reportBranchChart') chart.data.datasets[0].backgroundColor = reportColors.chartPrimary;
            if (id === 'reportTrendChart') {
                chart.data.datasets[0].borderColor = reportColors.chartPrimary;
                chart.data.datasets[0].backgroundColor = reportColors.chartPrimary;
                chart.data.datasets[1].borderColor = reportColors.muted;
                chart.data.datasets[1].backgroundColor = reportColors.muted;
            }
            if (id === 'reportAttendanceMethodChart') chart.data.datasets[0].backgroundColor[1] = reportColors.muted;
            chart.update();
        });
    };
    syncReportChartsTheme();
    document.querySelectorAll('[data-theme-toggle]').forEach((button) => button.addEventListener('click', () => window.setTimeout(syncReportChartsTheme, 0)));
    new MutationObserver(syncReportChartsTheme).observe(document.documentElement, { attributes: true, attributeFilter: ['data-theme'] });
</script>
@endpush
