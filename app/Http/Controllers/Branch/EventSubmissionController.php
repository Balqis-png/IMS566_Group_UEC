<?php

namespace App\Http\Controllers\Branch;

use App\Http\Controllers\Controller;
use App\Http\Requests\StoreEventRequest;
use App\Http\Requests\UpdateEventRequest;
use App\Models\Campus;
use App\Models\EventCategory;
use App\Services\EventCreationService;
use App\Services\EventManagementService;
use App\Services\EventMutationService;
use App\Services\EventTimezoneService;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\View\View;

class EventSubmissionController extends Controller
{
    public function create(
        Request $request,
        EventManagementService $management,
        EventTimezoneService $timezones
    ): View {
        $branch = $management->organizerBranch($request->user());

        return view('branch.events.create', [
            'branch' => $branch,
            'categories' => EventCategory::query()->select(['id', 'name'])->orderBy('name')->get(),
            'campuses' => Campus::query()
                ->select(['id', 'name', 'state_id'])
                ->where('state_id', $branch->state_id)
                ->orderBy('name')
                ->get(),
            'event' => null,
            'currentImage' => null,
            'canDirectPublish' => $management->canDirectPublishEvents($request->user()),
            'eventTimezone' => $timezones,
        ]);
    }

    public function edit(
        Request $request,
        int $id,
        EventManagementService $management,
        EventTimezoneService $timezones
    ): View {
        $authorized = $management->branchListing($request->user());
        $event = $authorized['events']->with([
            'images' => fn (HasMany $images): HasMany => $images
                ->orderByDesc('is_banner')
                ->orderBy('sort_order')
                ->orderBy('id'),
        ])->whereKey($id)->firstOrFail();
        abort_unless($management->canEditEvent($request->user(), $event), 404);
        $branch = $authorized['branch'];
        $currentImage = $event->images->first();

        return view('branch.events.edit', [
            'branch' => $branch,
            'event' => $event,
            'currentImage' => $currentImage,
            'canDirectPublish' => $management->canDirectPublishEvents($request->user()),
            'categories' => EventCategory::query()->select(['id', 'name'])->orderBy('name')->get(),
            'campuses' => Campus::query()
                ->select(['id', 'name', 'state_id'])
                ->where('state_id', $branch->state_id)
                ->orderBy('name')
                ->get(),
            'eventTimezone' => $timezones,
        ]);
    }

    public function store(StoreEventRequest $request, EventCreationService $creation): RedirectResponse
    {
        $validated = $request->safe()->only([
            'title',
            'description',
            'category_id',
            'campus_id',
            'venue',
            'start_datetime',
            'end_datetime',
            'registration_deadline',
            'capacity',
            'visibility',
        ]);
        $event = $creation->createDraft(
            $request->user(),
            $validated,
            $request->file('poster'),
            $request->validated('poster_caption'),
            $request->ip(),
            $request->userAgent()
        );

        if ($event === null) {
            return back()
                ->withInput($request->except('poster'))
                ->withErrors(['form' => 'The draft could not be saved. Please try again.']);
        }

        return redirect()
            ->route('branch.events.index')
            ->with('status', $event->status === 'published'
                ? 'Event created and published by your branch head.'
                : 'Event saved as a draft.');
    }

    public function update(UpdateEventRequest $request, int $id, EventMutationService $mutation): RedirectResponse
    {
        $validated = $request->safe()->only([
            'title',
            'description',
            'category_id',
            'campus_id',
            'venue',
            'start_datetime',
            'end_datetime',
            'registration_deadline',
            'capacity',
            'visibility',
        ]);
        $result = $mutation->updateEvent(
            $request->user(),
            $id,
            $validated,
            $request->validated('poster_action'),
            $request->file('poster'),
            $request->validated('poster_caption'),
            $request->ip(),
            $request->userAgent()
        );
        $message = $result['poster_cleanup_failed']
            ? 'Event updated, but the previous private poster could not be removed.'
            : 'Event changes saved.';

        if ($result['event']->approval_status === 'pending' && $result['event']->status === 'draft') {
            $message .= ' The event is not available for discovery and must be submitted again for branch-head review.';
        } elseif ($result['event']->status === 'published' && $result['event']->approval_status === 'approved') {
            $message .= ' It remains approved and published by your branch head.';
        }

        return redirect()
            ->route('branch.events.show', $result['event'])
            ->with('status', $message);
    }

    public function destroy(Request $request, int $id, EventMutationService $mutation): RedirectResponse
    {
        $mutation->softDeleteDraft($request->user(), $id, $request->ip(), $request->userAgent());

        return redirect()
            ->route('branch.events.index')
            ->with('status', 'The unsubmitted draft was deleted.');
    }
}
