<?php

namespace App\Services;

use App\Models\Event;
use App\Models\IprmsaBranch;
use App\Models\User;
use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Facades\DB;

class ReportingService
{
    public function __construct(private EventTimezoneService $timezones) {}

    /** @return array{branch: IprmsaBranch, query: Builder<Event>} */
    public function branchContext(User $user): array
    {
        abort_unless($user->is_active
            && $user->hasRole(['iprmsa_branch_staff', 'iprmsa_ketua_staff'])
            && ! $user->hasRole('system_admin')
            && ! ($user->hasRole('iprmsa_branch_staff') && $user->hasRole('iprmsa_ketua_staff')), 403);

        $membershipQuery = $user->branchMemberships()
            ->whereHas('branch', fn (Builder $query): Builder => $query->where('is_active', true));
        $memberships = (clone $membershipQuery)->with('branch.state')->get();
        abort_unless($memberships->count() === 1, 403);

        $membership = $memberships->first();
        $mustBeLead = $user->hasRole('iprmsa_ketua_staff');
        abort_unless((bool) $membership->is_lead === $mustBeLead, 403);

        return [
            'branch' => $membership->branch,
            'query' => Event::query()->where('branch_id', $membership->branch_id),
        ];
    }

    /** @return Builder<Event> */
    public function adminContext(User $user): Builder
    {
        abort_unless($user->is_active && $user->hasRole('system_admin'), 403);

        return Event::query();
    }

    /** @param Builder<Event> $eventQuery
     * @return array<string, mixed>
     */
    public function report(Builder $eventQuery, CarbonImmutable $fromUtc, CarbonImmutable $toExclusiveUtc, bool $includeBranches, array $filters = []): array
    {
        $eventQuery->where('start_datetime', '>=', $fromUtc)
            ->where('start_datetime', '<', $toExclusiveUtc);
        foreach (['category_id', 'event_id', 'status', 'approval_status'] as $filter) {
            if (filled($filters[$filter] ?? null)) {
                $column = $filter === 'event_id' ? 'id' : $filter;
                $eventQuery->where($column, $filters[$filter]);
            }
        }
        if ($includeBranches && filled($filters['branch_id'] ?? null)) {
            $eventQuery->where('branch_id', (int) $filters['branch_id']);
        }
        $eventIds = (clone $eventQuery)->select('events.id');

        $lifecycleCounts = (clone $eventQuery)
            ->selectRaw('COUNT(*) AS total, COALESCE(SUM(CASE WHEN status = ? THEN 1 ELSE 0 END), 0) AS published, COALESCE(SUM(CASE WHEN status = ? THEN 1 ELSE 0 END), 0) AS ongoing, COALESCE(SUM(CASE WHEN status = ? THEN 1 ELSE 0 END), 0) AS completed, COALESCE(SUM(CASE WHEN status = ? THEN 1 ELSE 0 END), 0) AS draft, COALESCE(SUM(CASE WHEN status = ? THEN 1 ELSE 0 END), 0) AS cancelled', [
                'published',
                'ongoing',
                'completed',
                'draft',
                'cancelled',
            ])
            ->first();

        $pendingReviewCount = (clone $eventQuery)
            ->where('status', 'draft')
            ->where('approval_status', 'pending')
            ->whereHas('approvals', function (Builder $query): void {
                $query->where('action', 'submitted')
                    ->whereRaw('event_approvals.id = (select max(latest_approval.id) from event_approvals as latest_approval where latest_approval.event_id = event_approvals.event_id)')
                    ->whereHas('reviewer', function (Builder $reviewer): void {
                        $reviewer->where('is_active', true)
                            ->whereHas('roles', fn (Builder $roles): Builder => $roles->where('slug', 'iprmsa_branch_staff'))
                            ->whereDoesntHave('roles', fn (Builder $roles): Builder => $roles->whereIn('slug', ['system_admin', 'iprmsa_ketua_staff']))
                            ->whereHas('branchMemberships', fn (Builder $members): Builder => $members->whereColumn('branch_members.branch_id', 'events.branch_id')->where('is_lead', false)->whereHas('branch', fn (Builder $branch): Builder => $branch->where('is_active', true)));
                    });
            })->count();

        $eventCounts = [
            'total' => (int) $lifecycleCounts->total,
            'published' => (int) $lifecycleCounts->published,
            'ongoing' => (int) $lifecycleCounts->ongoing,
            'completed' => (int) $lifecycleCounts->completed,
            'draft' => (int) $lifecycleCounts->draft,
            'cancelled' => (int) $lifecycleCounts->cancelled,
            'pending_review' => $pendingReviewCount,
        ];

        $registrationTotals = DB::table('registrations')
            ->whereIn('event_id', $eventIds)
            ->selectRaw("count(*) as total, sum(case when status = 'confirmed' then 1 else 0 end) as confirmed, sum(case when status = 'waitlisted' then 1 else 0 end) as waitlisted, sum(case when status = 'cancelled' then 1 else 0 end) as cancelled")
            ->first();

        $attendanceTotals = DB::table('attendance')
            ->join('tickets', 'tickets.id', '=', 'attendance.ticket_id')
            ->join('registrations', 'registrations.id', '=', 'tickets.registration_id')
            ->whereIn('registrations.event_id', $eventIds)
            ->where('registrations.status', 'confirmed')
            ->count();

        $endedConfirmed = DB::table('registrations')
            ->join('events', 'events.id', '=', 'registrations.event_id')
            ->whereIn('events.id', $eventIds)
            ->where('registrations.status', 'confirmed')
            ->where(function ($query): void {
                $query->where('events.status', 'completed')->orWhere('events.end_datetime', '<', $this->timezones->nowUtc());
            })
            ->count();
        $endedAttended = DB::table('attendance')
            ->join('tickets', 'tickets.id', '=', 'attendance.ticket_id')
            ->join('registrations', 'registrations.id', '=', 'tickets.registration_id')
            ->join('events', 'events.id', '=', 'registrations.event_id')
            ->whereIn('events.id', $eventIds)
            ->where('registrations.status', 'confirmed')
            ->where(function ($query): void {
                $query->where('events.status', 'completed')->orWhere('events.end_datetime', '<', $this->timezones->nowUtc());
            })
            ->count();

        $eventRows = (clone $eventQuery)->with(['branch:id,name', 'category:id,name'])
            ->withCount([
                'registrations as registrations_count',
                'registrations as confirmed_registrations_count' => fn (Builder $query): Builder => $query->where('status', 'confirmed'),
                'registrations as waitlisted_registrations_count' => fn (Builder $query): Builder => $query->where('status', 'waitlisted'),
                'registrations as cancelled_registrations_count' => fn (Builder $query): Builder => $query->where('status', 'cancelled'),
            ])
            ->orderByDesc('start_datetime')->paginate(20)->withQueryString();

        $attendanceByEvent = DB::table('attendance')
            ->join('tickets', 'tickets.id', '=', 'attendance.ticket_id')
            ->join('registrations', 'registrations.id', '=', 'tickets.registration_id')
            ->whereIn('registrations.event_id', $eventIds)
            ->where('registrations.status', 'confirmed')
            ->select('registrations.event_id')
            ->selectRaw('count(*) as attendance_count')
            ->groupBy('registrations.event_id')
            ->pluck('attendance_count', 'event_id');

        $categoryRows = DB::table('event_categories')
            ->leftJoin('events', function ($join) use ($eventIds): void {
                $join->on('events.category_id', '=', 'event_categories.id')
                    ->whereIn('events.id', $eventIds);
            })
            ->select('event_categories.id', 'event_categories.name', 'event_categories.slug')
            ->selectRaw('count(events.id) as events_count')
            ->groupBy('event_categories.id', 'event_categories.name', 'event_categories.slug')
            ->orderBy('event_categories.name')->get();

        $approvalRows = (clone $eventQuery)->select('approval_status')
            ->selectRaw('count(*) as events_count')->groupBy('approval_status')->orderBy('approval_status')->get();

        $attendanceMethods = DB::table('attendance')
            ->join('tickets', 'tickets.id', '=', 'attendance.ticket_id')
            ->join('registrations', 'registrations.id', '=', 'tickets.registration_id')
            ->whereIn('registrations.event_id', $eventIds)
            ->where('registrations.status', 'confirmed')
            ->select('attendance.check_in_method')
            ->selectRaw('count(*) as attendance_count')
            ->groupBy('attendance.check_in_method')->get();

        $monthExpression = DB::connection()->getDriverName() === 'sqlite'
            ? "strftime('%Y-%m', datetime(events.start_datetime, '+8 hours'))"
            : "DATE_FORMAT(DATE_ADD(events.start_datetime, INTERVAL 8 HOUR), '%Y-%m')";
        $registrationTrend = DB::table('events')
            ->leftJoin('registrations', 'registrations.event_id', '=', 'events.id')
            ->whereIn('events.id', $eventIds)
            ->selectRaw("{$monthExpression} as event_month, count(distinct registrations.id) as registrations_count, count(distinct case when registrations.status = 'confirmed' then registrations.id end) as confirmed_count")
            ->groupByRaw($monthExpression)->orderBy('event_month')->get();
        $attendanceTrend = DB::table('events')
            ->leftJoin('registrations', function ($join): void {
                $join->on('registrations.event_id', '=', 'events.id')->where('registrations.status', 'confirmed');
            })
            ->leftJoin('tickets', 'tickets.registration_id', '=', 'registrations.id')
            ->leftJoin('attendance', 'attendance.ticket_id', '=', 'tickets.id')
            ->whereIn('events.id', $eventIds)
            ->selectRaw("{$monthExpression} as event_month, count(distinct attendance.id) as attendance_count")
            ->groupByRaw($monthExpression)->orderBy('event_month')->get();

        $branches = $includeBranches
            ? IprmsaBranch::query()->where('is_active', true)->with('state:id,name')->orderBy('name')->get(['id', 'state_id', 'name', 'code'])
            : collect();

        $branchRows = $includeBranches
            ? DB::table('iprmsa_branches')
                ->leftJoin('events', function ($join) use ($fromUtc, $toExclusiveUtc, $filters): void {
                    $join->on('events.branch_id', '=', 'iprmsa_branches.id')
                        ->whereNull('events.deleted_at')
                        ->where('events.start_datetime', '>=', $fromUtc)
                        ->where('events.start_datetime', '<', $toExclusiveUtc)
                        ->when(filled($filters['category_id'] ?? null), fn ($query) => $query->where('events.category_id', (int) $filters['category_id']))
                        ->when(filled($filters['event_id'] ?? null), fn ($query) => $query->where('events.id', (int) $filters['event_id']))
                        ->when(filled($filters['status'] ?? null), fn ($query) => $query->where('events.status', $filters['status']))
                        ->when(filled($filters['approval_status'] ?? null), fn ($query) => $query->where('events.approval_status', $filters['approval_status']));
                })
                ->leftJoin('registrations', 'registrations.event_id', '=', 'events.id')
                ->leftJoin('tickets', 'tickets.registration_id', '=', 'registrations.id')
                ->leftJoin('attendance', 'attendance.ticket_id', '=', 'tickets.id')
                ->where('iprmsa_branches.is_active', true)
                ->when(filled($filters['branch_id'] ?? null), fn ($query) => $query->where('iprmsa_branches.id', (int) $filters['branch_id']))
                ->select('iprmsa_branches.id', 'iprmsa_branches.name', 'iprmsa_branches.code')
                ->selectRaw("count(distinct events.id) as events_count, count(distinct case when registrations.status = 'confirmed' then registrations.id end) as registrations_count, count(distinct case when registrations.status = 'confirmed' then attendance.id end) as attendance_count, count(distinct case when registrations.status = 'confirmed' and (events.status = 'completed' or events.end_datetime < ?) then registrations.id end) as eligible_confirmed, count(distinct case when registrations.status = 'confirmed' and (events.status = 'completed' or events.end_datetime < ?) then attendance.id end) as eligible_attended", [$this->timezones->nowUtc(), $this->timezones->nowUtc()])
                ->groupBy('iprmsa_branches.id', 'iprmsa_branches.name', 'iprmsa_branches.code')
                ->orderBy('iprmsa_branches.name')->get()
            : collect();

        $branchRows->each(function ($branch): void {
            $branch->attendance_rate = (int) $branch->eligible_confirmed > 0
                ? round(((int) $branch->eligible_attended / (int) $branch->eligible_confirmed) * 100, 1)
                : null;
        });

        $eventRows->getCollection()->transform(function (Event $event) use ($attendanceByEvent): Event {
            $event->setAttribute('attendance_count', (int) ($attendanceByEvent[$event->id] ?? 0));

            return $event;
        });

        return [
            'events' => $eventCounts,
            'approvals' => $approvalRows,
            'registrations' => [
                'total' => (int) ($registrationTotals->total ?? 0),
                'confirmed' => (int) ($registrationTotals->confirmed ?? 0),
                'waitlisted' => (int) ($registrationTotals->waitlisted ?? 0),
                'cancelled' => (int) ($registrationTotals->cancelled ?? 0),
            ],
            'attendance' => [
                'total' => (int) $attendanceTotals,
                'eligible_confirmed' => (int) $endedConfirmed,
                'eligible_attended' => (int) $endedAttended,
                'not_checked_in' => max(0, (int) $endedConfirmed - (int) $endedAttended),
                'rate' => $endedConfirmed > 0 ? round(($endedAttended / $endedConfirmed) * 100, 1) : null,
            ],
            'attendance_methods' => $attendanceMethods,
            'registration_trend' => $registrationTrend,
            'attendance_trend' => $attendanceTrend,
            'categories' => $categoryRows,
            'branches' => $branchRows,
            'branch_options' => $branches,
            'events_page' => $eventRows,
        ];
    }
}
