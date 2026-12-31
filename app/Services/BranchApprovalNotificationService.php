<?php

namespace App\Services;

use App\Models\Event;
use App\Models\EventApproval;
use App\Models\Notification;
use App\Models\User;
use Illuminate\Support\Collection;

class BranchApprovalNotificationService
{
    public const TYPE = 'event_approval_request';

    public function __construct(private EventManagementService $management) {}

    public function canReceiveApprovalNotifications(User $ketua): bool
    {
        return $this->management->canReviewBranchEvents($ketua);
    }

    /**
     * @return Collection<int, Notification>
     */
    public function forKetua(User $ketua): Collection
    {
        if (! $this->canReceiveApprovalNotifications($ketua)) {
            return collect();
        }

        $branchIds = $ketua->branchMemberships()
            ->where('is_lead', true)
            ->whereHas('branch', fn ($query) => $query->where('is_active', true))
            ->pluck('branch_id');

        return $branchIds
            ->flatMap(fn ($branchId) => $this->forBranch($ketua, (int) $branchId))
            ->unique('id')
            ->sortByDesc('id')
            ->values();
    }

    public function notifySubmission(Event $event, EventApproval $submission): int
    {
        $ketuaAccounts = User::query()
            ->where('is_active', true)
            ->whereHas('roles', fn ($query) => $query->where('slug', 'iprmsa_ketua_staff'))
            ->whereDoesntHave('roles', fn ($query) => $query->whereIn('slug', ['system_admin', 'iprmsa_branch_staff']))
            ->whereHas('branchMemberships', fn ($query) => $query
                ->where('branch_id', $event->branch_id)
                ->where('is_lead', true)
                ->whereHas('branch', fn ($branch) => $branch->where('is_active', true)))
            ->get();

        $notifiedCount = 0;

        foreach ($ketuaAccounts as $ketua) {
            if (! $this->management->canReviewEvent($ketua, $event)) {
                continue;
            }

            $actionUrl = route('branch.events.show', ['id' => $event->id], false)
                .'?submission_id='.$submission->id;

            $ketua->systemNotifications()->firstOrCreate([
                'type' => self::TYPE,
                'action_url' => $actionUrl,
            ], [
                'title' => 'Event submitted for approval',
                'message' => '“'.$event->title.'” is ready for branch review.',
            ]);

            $notifiedCount++;
        }

        return $notifiedCount;
    }

    /**
     * @return Collection<int, Notification>
     */
    public function forBranch(User $ketua, int $branchId): Collection
    {
        if (! $this->management->canReviewBranchEvents($ketua)
            || ! $ketua->branchMemberships()
                ->where('branch_id', $branchId)
                ->where('is_lead', true)
                ->whereHas('branch', fn ($query) => $query->where('is_active', true))
                ->exists()) {
            return collect();
        }

        $notifications = $ketua->systemNotifications()
            ->where('type', self::TYPE)
            ->latest('id')
            ->get();
        $submissionIds = $notifications
            ->map(fn (Notification $notification): ?int => $this->submissionId($notification))
            ->filter()
            ->unique()
            ->values();

        if ($submissionIds->isEmpty()) {
            return collect();
        }

        $submissions = EventApproval::query()
            ->with('event:id,branch_id,title')
            ->whereIn('id', $submissionIds)
            ->where('action', 'submitted')
            ->get()
            ->keyBy('id');

        return $notifications
            ->filter(function (Notification $notification) use ($branchId, $submissions): bool {
                $submission = $submissions->get($this->submissionId($notification));

                return $submission instanceof EventApproval
                    && $submission->event !== null
                    && (int) $submission->event->branch_id === $branchId
                    && $this->linkMatchesEvent($notification, $submission->event);
            })
            ->each(function (Notification $notification) use ($submissions): void {
                $submission = $submissions->get($this->submissionId($notification));
                $notification->setAttribute('event_title', $submission?->event?->title);
            })
            ->values();
    }

    /**
     * @return array{notification: Notification, event: Event}
     */
    public function resolveForKetua(User $ketua, int $notificationId): array
    {
        abort_unless($this->management->canReviewBranchEvents($ketua), 403);

        $notification = $ketua->systemNotifications()
            ->whereKey($notificationId)
            ->where('type', self::TYPE)
            ->firstOrFail();
        $submissionId = $this->submissionId($notification);

        abort_if($submissionId === null, 404);

        $submission = EventApproval::query()
            ->with('event:id,branch_id')
            ->whereKey($submissionId)
            ->where('action', 'submitted')
            ->firstOrFail();
        $event = $submission->event;

        abort_if($event === null || ! $this->linkMatchesEvent($notification, $event), 404);
        abort_unless($ketua->branchMemberships()
            ->where('branch_id', $event->branch_id)
            ->where('is_lead', true)
            ->whereHas('branch', fn ($query) => $query->where('is_active', true))
            ->exists(), 404);

        return ['notification' => $notification, 'event' => $event];
    }

    private function submissionId(Notification $notification): ?int
    {
        $query = parse_url((string) $notification->action_url, PHP_URL_QUERY);
        $parameters = [];

        if (! is_string($query)) {
            return null;
        }

        parse_str($query, $parameters);
        $submissionId = filter_var($parameters['submission_id'] ?? null, FILTER_VALIDATE_INT);

        return is_int($submissionId) && $submissionId > 0 ? $submissionId : null;
    }

    private function linkMatchesEvent(Notification $notification, Event $event): bool
    {
        $storedPath = parse_url((string) $notification->action_url, PHP_URL_PATH);
        $expectedPath = parse_url(route('branch.events.show', ['id' => $event->id], false), PHP_URL_PATH);

        return is_string($storedPath)
            && is_string($expectedPath)
            && $storedPath === $expectedPath;
    }
}
