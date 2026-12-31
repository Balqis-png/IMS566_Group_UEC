<?php

namespace App\Http\Controllers\Management;

use App\Http\Controllers\Controller;
use App\Models\Attendance;
use App\Models\Event;
use App\Models\EventCategory;
use App\Models\IprmsaBranch;
use App\Services\EventManagementService;
use App\Services\EventTimezoneService;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Http\Request;
use Illuminate\View\View;

class EventManagementController extends Controller
{
    public function branchIndex(Request $request, EventManagementService $management, EventTimezoneService $timezones): View
    {
        $authorized = $management->branchListing($request->user());
        $canReviewApprovals = $management->canReviewBranchEvents($request->user());
        $filters = $management->validateFilters($request->query(), false);
        $eventsQuery = $authorized['events'];
        $summary = $management->summary($eventsQuery);
        $events = $management->applyFilters(clone $eventsQuery, $filters, false)
            ->with([
                'category:id,name',
                'campus:id,name',
                'approvals' => fn (HasMany $query): HasMany => $query
                    ->with(['reviewer.roles', 'reviewer.branchMemberships.branch'])
                    ->orderByDesc('id')
                    ->limit(1),
            ])
            ->orderByDesc('start_datetime')
            ->orderByDesc('id')
            ->paginate(15)
            ->withQueryString();
        $events->getCollection()->each(function (Event $event) use ($management, $request, $canReviewApprovals): void {
            $event->setAttribute('is_current_submission', $management->hasValidCurrentSubmission($event));
            $event->setAttribute('can_submit', $management->canSubmitEvent($request->user(), $event));
            $event->setAttribute('can_review', $canReviewApprovals && $management->canReviewEvent($request->user(), $event));
            $event->setAttribute('can_edit', $management->canEditEvent($request->user(), $event));
            $event->setAttribute('can_delete', $management->canDeleteEvent($request->user(), $event));
            $event->setAttribute('workflow_state', $management->workflowState($event));
        });

        return view('management.events.index', [
            'events' => $events,
            'summary' => $summary,
            'categories' => EventCategory::query()->select(['id', 'name'])->orderBy('name')->get(),
            'branches' => collect(),
            'branch' => $authorized['branch'],
            'filters' => $filters,
            'isGlobalAdmin' => false,
            'canCreateEvent' => $management->canCreateEvent($request->user()),
            'canDirectPublish' => $management->canDirectPublishEvents($request->user()),
            'canReviewApprovals' => $canReviewApprovals,
            'eventTimezone' => $timezones,
        ]);
    }

    public function adminIndex(Request $request, EventManagementService $management, EventTimezoneService $timezones): View
    {
        $authorizedQuery = $management->globalListing($request->user());
        $filters = $management->validateFilters($request->query(), true);
        $summary = $management->summary($authorizedQuery);
        $events = $management->applyFilters(clone $authorizedQuery, $filters, true)
            ->with([
                'branch:id,name,code',
                'category:id,name',
                'campus:id,name',
                'approvals' => fn (HasMany $query): HasMany => $query
                    ->with(['reviewer.roles', 'reviewer.branchMemberships.branch'])
                    ->orderByDesc('id')
                    ->limit(1),
            ])
            ->orderByDesc('start_datetime')
            ->orderByDesc('id')
            ->paginate(15)
            ->withQueryString();
        $events->getCollection()->each(function (Event $event) use ($management): void {
            $event->setAttribute('is_current_submission', $management->hasValidCurrentSubmission($event));
            $event->setAttribute('can_submit', false);
            $event->setAttribute('can_review', false);
            $event->setAttribute('can_edit', false);
            $event->setAttribute('can_delete', false);
            $event->setAttribute('workflow_state', $management->workflowState($event));
        });

        return view('management.events.index', [
            'events' => $events,
            'summary' => $summary,
            'categories' => EventCategory::query()->select(['id', 'name'])->orderBy('name')->get(),
            'branches' => IprmsaBranch::query()->select(['id', 'name', 'code'])->orderBy('name')->get(),
            'branch' => null,
            'filters' => $filters,
            'isGlobalAdmin' => true,
            'canCreateEvent' => false,
            'canDirectPublish' => false,
            'canReviewApprovals' => false,
            'eventTimezone' => $timezones,
        ]);
    }

    public function branchShow(
        Request $request,
        int $id,
        EventManagementService $management,
        EventTimezoneService $timezones
    ): View {
        $authorized = $management->branchListing($request->user());
        $event = $this->detailsQuery($authorized['events'])->whereKey($id)->firstOrFail();

        return $this->detailsView($event, $request, $management, $timezones, false);
    }

    public function adminShow(
        Request $request,
        int $id,
        EventManagementService $management,
        EventTimezoneService $timezones
    ): View {
        $event = $this->detailsQuery($management->globalListing($request->user()))
            ->whereKey($id)
            ->firstOrFail();

        return $this->detailsView($event, $request, $management, $timezones, true);
    }

    /**
     * @param  Builder<Event>  $query
     * @return Builder<Event>
     */
    private function detailsQuery(Builder $query): Builder
    {
        return $query
            ->with([
                'branch.state',
                'campus',
                'category',
                'creator',
                'approver',
                'images' => fn (HasMany $images): HasMany => $images
                    ->orderByDesc('is_banner')
                    ->orderBy('sort_order')
                    ->orderBy('id'),
                'approvals' => fn (HasMany $approvals): HasMany => $approvals
                    ->with(['reviewer.roles', 'reviewer.branchMemberships.branch'])
                    ->orderBy('id'),
            ])
            ->withCount([
                'registrations',
                'registrations as confirmed_registrations_count' => fn (Builder $registrations): Builder => $registrations->where('status', 'confirmed'),
            ]);
    }

    private function detailsView(
        Event $event,
        Request $request,
        EventManagementService $management,
        EventTimezoneService $timezones,
        bool $isGlobalAdmin
    ): View {
        $workflowState = $management->workflowState($event);
        $latestReview = $event->approvals->last();
        $previousReviewerRemarks = in_array($latestReview?->action, ['rejected', 'revision_requested'], true)
            ? $latestReview->remarks
            : null;
        $attendanceCount = Attendance::query()
            ->whereHas('ticket.registration', fn (Builder $registrations): Builder => $registrations->where('event_id', $event->id))
            ->count();
        $event->setAttribute('attendance_count', $attendanceCount);
        $currentImage = $event->images->first();

        return view('management.events.show', [
            'event' => $event,
            'currentImage' => $currentImage,
            'workflowState' => $workflowState,
            'previousReviewerRemarks' => $previousReviewerRemarks,
            'isGlobalAdmin' => $isGlobalAdmin,
            'canEditEvent' => ! $isGlobalAdmin && $management->canEditEvent($request->user(), $event),
            'canDeleteEvent' => ! $isGlobalAdmin && $management->canDeleteEvent($request->user(), $event),
            'canSubmitEvent' => ! $isGlobalAdmin && $management->canSubmitEvent($request->user(), $event),
            'canReviewEvent' => ! $isGlobalAdmin && $management->canReviewEvent($request->user(), $event),
            'canDirectPublish' => ! $isGlobalAdmin && $management->canDirectPublishEvents($request->user()),
            'eventTimezone' => $timezones,
        ]);
    }
}
