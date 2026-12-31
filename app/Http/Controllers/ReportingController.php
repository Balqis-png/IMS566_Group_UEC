<?php

namespace App\Http\Controllers;

use App\Models\Attendance;
use App\Models\Event;
use App\Models\EventCategory;
use App\Models\IprmsaBranch;
use App\Services\EventTimezoneService;
use App\Services\ReportingService;
use Barryvdh\DomPDF\Facade\Pdf;
use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\Request;
use Illuminate\Support\Collection;
use Illuminate\Support\Str;
use Illuminate\View\View;
use Symfony\Component\HttpFoundation\Response;

class ReportingController extends Controller
{
    public function branchIndex(Request $request, ReportingService $reports, EventTimezoneService $timezones): View
    {
        $context = $reports->branchContext($request->user());
        [$from, $to, $fromUtc, $toUtc, $filters] = $this->dateRange($request, $timezones, false, clone $context['query']);
        $data = $reports->report(clone $context['query'], $fromUtc, $toUtc, false, $filters);

        return view('reports.index', [
            ...$data,
            'scopeLabel' => $context['branch']->name,
            'isAdminReport' => false,
            'dateFrom' => $from,
            'dateTo' => $to,
            'filters' => $filters,
            'categoryOptions' => $this->categoryOptions(clone $context['query']),
            'branchOptions' => collect(),
        ]);
    }

    public function adminIndex(Request $request, ReportingService $reports, EventTimezoneService $timezones): View
    {
        $query = $reports->adminContext($request->user());
        [$from, $to, $fromUtc, $toUtc, $filters] = $this->dateRange($request, $timezones, true, clone $query);
        $data = $reports->report(clone $query, $fromUtc, $toUtc, true, $filters);
        $scope = filled($filters['branch_id'] ?? null)
            ? IprmsaBranch::query()->where('is_active', true)->findOrFail((int) $filters['branch_id'])->name
            : 'All active branches';

        return view('reports.index', [
            ...$data,
            'scopeLabel' => $scope,
            'isAdminReport' => true,
            'dateFrom' => $from,
            'dateTo' => $to,
            'filters' => $filters,
            'categoryOptions' => $this->categoryOptions(clone $query),
            'branchOptions' => IprmsaBranch::query()->where('is_active', true)->orderBy('name')->get(['id', 'name']),
        ]);
    }

    public function branchPdf(Request $request, ReportingService $reports, EventTimezoneService $timezones): Response
    {
        $context = $reports->branchContext($request->user());
        [$from, $to, $fromUtc, $toUtc, $filters] = $this->dateRange($request, $timezones, false, clone $context['query']);
        $data = $reports->report(clone $context['query'], $fromUtc, $toUtc, false, $filters);

        return $this->summaryPdf($data, $context['branch']->name, $from, $to, $filters);
    }

    public function adminPdf(Request $request, ReportingService $reports, EventTimezoneService $timezones): Response
    {
        $query = $reports->adminContext($request->user());
        [$from, $to, $fromUtc, $toUtc, $filters] = $this->dateRange($request, $timezones, true, clone $query);
        $data = $reports->report(clone $query, $fromUtc, $toUtc, true, $filters);
        $scope = filled($filters['branch_id'] ?? null)
            ? IprmsaBranch::query()->where('is_active', true)->findOrFail((int) $filters['branch_id'])->name
            : 'All active branches';

        return $this->summaryPdf($data, $scope, $from, $to, $filters);
    }

    public function branchEventPdf(Request $request, int $event, ReportingService $reports, EventTimezoneService $timezones): Response
    {
        $context = $reports->branchContext($request->user());
        $eventModel = $context['query']->whereKey($event)->firstOrFail();
        [$from, $to, $fromUtc, $toUtc, $filters] = $this->dateRange($request, $timezones, false, Event::query()->whereKey($eventModel->id));
        abort_unless($eventModel->start_datetime?->greaterThanOrEqualTo($fromUtc)
            && $eventModel->start_datetime?->lessThan($toUtc)
            && $this->eventMatchesFilters($eventModel, $filters), 404);

        return $this->eventPdf($eventModel, $context['branch']->name, $from, $to, $filters);
    }

    public function adminEventPdf(Request $request, int $event, ReportingService $reports, EventTimezoneService $timezones): Response
    {
        $eventModel = $reports->adminContext($request->user())->whereKey($event)->firstOrFail();
        [$from, $to, $fromUtc, $toUtc, $filters] = $this->dateRange($request, $timezones, true, Event::query()->whereKey($eventModel->id));
        abort_unless($eventModel->start_datetime?->greaterThanOrEqualTo($fromUtc)
            && $eventModel->start_datetime?->lessThan($toUtc)
            && $this->eventMatchesFilters($eventModel, $filters), 404);

        $scope = filled($filters['branch_id'] ?? null)
            ? IprmsaBranch::query()->where('is_active', true)->findOrFail((int) $filters['branch_id'])->name
            : 'System-wide oversight';

        return $this->eventPdf($eventModel, $scope, $from, $to, $filters);
    }

    /** @param array<string, mixed> $data */
    private function summaryPdf(array $data, string $scope, string $from, string $to, array $filters): Response
    {
        $filename = 'uec-report-'.Str::slug($scope).'-'.$from.'-'.$to.'.pdf';

        $pdf = Pdf::loadView('reports.pdf.summary', [
            ...$data,
            'scopeLabel' => $scope,
            'dateFrom' => $from,
            'dateTo' => $to,
            'filters' => $filters,
            'generatedAt' => now('Asia/Kuala_Lumpur'),
        ])->setPaper('a4', 'portrait');
        $pdf->render();
        $pdf->getCanvas()->page_text(490, 820, 'Page {PAGE_NUM} of {PAGE_COUNT}', $pdf->getFontMetrics()->getFont('DejaVu Sans'), 8, [0.32, 0.32, 0.36]);

        return $this->privatePdfResponse($pdf->download($filename));
    }

    /** @param array<string, mixed> $filters */
    private function eventPdf(Event $event, string $scope, string $from, string $to, array $filters): Response
    {
        $event->load(['branch.state', 'category']);
        $registrations = $event->registrations();
        $confirmed = (clone $registrations)->where('status', 'confirmed')->count();
        $waitlisted = (clone $registrations)->where('status', 'waitlisted')->count();
        $cancelled = (clone $registrations)->where('status', 'cancelled')->count();
        $attendance = Attendance::query()
            ->whereHas('ticket.registration', fn ($query) => $query->where('event_id', $event->id)->where('status', 'confirmed'))->count();
        $attendanceEligible = $event->status === 'completed' || $event->end_datetime?->lt(now('UTC'));
        $attendanceRate = $attendanceEligible && $confirmed > 0 ? round(($attendance / $confirmed) * 100, 1) : null;
        $capacityUtilization = $event->capacity > 0 ? round(($confirmed / $event->capacity) * 100, 1) : null;

        $pdf = Pdf::loadView('reports.pdf.event', [
            'event' => $event,
            'scopeLabel' => $scope,
            'dateFrom' => $from,
            'dateTo' => $to,
            'filters' => $filters,
            'confirmed' => $confirmed,
            'waitlisted' => $waitlisted,
            'cancelled' => $cancelled,
            'attendance' => $attendance,
            'attendanceRate' => $attendanceRate,
            'capacityUtilization' => $capacityUtilization,
            'generatedAt' => now('Asia/Kuala_Lumpur'),
            'timezones' => app(EventTimezoneService::class),
        ])->setPaper('a4', 'portrait');
        $pdf->render();
        $pdf->getCanvas()->page_text(490, 820, 'Page {PAGE_NUM} of {PAGE_COUNT}', $pdf->getFontMetrics()->getFont('DejaVu Sans'), 8, [0.32, 0.32, 0.36]);

        return $this->privatePdfResponse($pdf->download('uec-event-report-'.$event->id.'.pdf'));
    }

    private function privatePdfResponse(Response $response): Response
    {
        $response->headers->set('Cache-Control', 'private, no-store, max-age=0');
        $response->headers->set('Pragma', 'no-cache');
        $response->headers->set('X-Content-Type-Options', 'nosniff');

        return $response;
    }

    /** @param array<string, mixed> $filters */
    private function eventMatchesFilters(Event $event, array $filters): bool
    {
        return (! isset($filters['category_id']) || (int) $event->category_id === (int) $filters['category_id'])
            && (! isset($filters['event_id']) || (int) $event->id === (int) $filters['event_id'])
            && (! isset($filters['status']) || $event->status === $filters['status'])
            && (! isset($filters['approval_status']) || $event->approval_status === $filters['approval_status'])
            && (! isset($filters['branch_id']) || (int) $event->branch_id === (int) $filters['branch_id']);
    }

    /** @return array{0: string, 1: string, 2: CarbonImmutable, 3: CarbonImmutable, 4: array<string, mixed>} */
    private function dateRange(Request $request, EventTimezoneService $timezones, bool $isAdmin = false, ?Builder $authorizedEvents = null): array
    {
        $today = $timezones->nowMalaysiaTime()->toDateString();
        $validated = $request->validate([
            'date_from' => ['nullable', 'date_format:Y-m-d'],
            'date_to' => ['nullable', 'date_format:Y-m-d', 'after_or_equal:date_from'],
            'category_id' => ['nullable', 'integer', 'min:1'],
            'event_id' => ['nullable', 'integer', 'min:1'],
            'status' => ['nullable', 'in:draft,published,ongoing,completed,cancelled'],
            'approval_status' => ['nullable', 'in:pending,approved,rejected,revision_requested'],
            'branch_id' => $isAdmin ? ['nullable', 'integer', 'exists:iprmsa_branches,id,is_active,1'] : ['prohibited'],
        ]);
        $from = $validated['date_from'] ?? CarbonImmutable::parse($today, EventTimezoneService::USER_TIMEZONE)->startOfMonth()->toDateString();
        $to = $validated['date_to'] ?? $today;
        $fromDate = CarbonImmutable::createFromFormat('!Y-m-d', $from, EventTimezoneService::USER_TIMEZONE);
        $toDate = CarbonImmutable::createFromFormat('!Y-m-d', $to, EventTimezoneService::USER_TIMEZONE);

        abort_unless($fromDate !== false && $toDate !== false && $fromDate->diffInDays($toDate) <= 366, 422, 'Choose a reporting range of no more than 367 calendar days.');

        $filters = array_intersect_key($validated, array_flip(['category_id', 'event_id', 'status', 'approval_status', 'branch_id']));
        if (isset($filters['event_id']) && $authorizedEvents !== null) {
            $scoped = (clone $authorizedEvents)->whereKey((int) $filters['event_id'])->exists();
            abort_unless($scoped, 404);
        }
        if (isset($filters['category_id']) && $authorizedEvents !== null) {
            abort_unless((clone $authorizedEvents)->where('category_id', (int) $filters['category_id'])->exists(), 404);
        }

        return [
            $from,
            $to,
            $timezones->malaysiaDateStartAsUtc($from),
            $timezones->malaysiaDateEndExclusiveAsUtc($to),
            $filters,
        ];
    }

    /** @param Builder<Event> $authorizedEvents */
    private function categoryOptions(Builder $authorizedEvents): Collection
    {
        $categoryIds = (clone $authorizedEvents)->select('category_id')->distinct();

        return EventCategory::query()->whereIn('id', $categoryIds)->orderBy('name')->get(['id', 'name']);
    }
}
