@extends('layouts.public')

@section('title', ($isGlobalAdmin ? 'All Events' : ($branch->name . ' Events')) . ' – UEC')

@section('content')
<main class="container py-4 py-lg-5 uec-management-surface">
    <header class="d-flex flex-wrap align-items-end justify-content-between gap-3 mb-4">
        <div>
            <p class="text-uppercase small fw-semibold text-secondary mb-1">{{ $isGlobalAdmin ? 'System oversight' : 'Branch workspace' }}</p>
            <h1 class="h2 mb-1">{{ $isGlobalAdmin ? 'Event Management' : $branch->name . ' Event Management' }}</h1>
            <p class="text-secondary mb-0">
                {{ $isGlobalAdmin ? 'Review event activity across UiTM branches.' : 'View events assigned to your active branch.' }}
            </p>
        </div>
        @unless ($isGlobalAdmin)
            <div class="text-secondary small">{{ $branch->state?->name }}</div>
        @endunless
        @if ($canCreateEvent)
            <a href="{{ route('branch.events.create') }}" class="btn btn-dark">{{ $canDirectPublish ? 'Create & Publish Event' : 'Create Event' }}</a>
        @endif
    </header>

    @if (session('status'))
        <div class="alert alert-success" role="status">{{ session('status') }}</div>
    @endif

    <section class="row g-3 mb-4" aria-label="Event summary">
        @foreach ([
            'total' => 'All events',
            'draft' => 'Draft lifecycle',
            'pending' => 'Awaiting review',
            'approved' => 'Approved',
            'rejected' => 'Rejected',
            'revision_requested' => 'Revision requested',
            'cancelled' => 'Cancelled',
        ] as $key => $label)
            <div class="col-6 col-md-4 col-xl">
                <div class="card h-100 p-3">
                    <div class="small text-secondary">{{ $label }}</div>
                    <div class="fs-4 fw-bold">{{ $summary[$key] }}</div>
                </div>
            </div>
        @endforeach
    </section>

    <section class="card p-3 p-lg-4 mb-4" aria-labelledby="eventFiltersHeading">
        <h2 id="eventFiltersHeading" class="h5 mb-3">Search and filter</h2>
        <form method="GET" action="{{ $isGlobalAdmin ? route('admin.events.index') : route('branch.events.index') }}" class="row g-3 align-items-end">
            <div class="col-12 col-md-6 col-xl-3">
                <label for="eventSearch" class="form-label">Keyword</label>
                <input id="eventSearch" type="search" name="q" value="{{ $filters['q'] ?? '' }}" class="form-control" maxlength="120" placeholder="Title or venue">
            </div>
            <div class="col-6 col-md-3 col-xl-2">
                <label for="categoryFilter" class="form-label">Category</label>
                <select id="categoryFilter" name="category_id" class="form-select">
                    <option value="">All categories</option>
                    @foreach ($categories as $category)
                        <option value="{{ $category->id }}" @selected((string) ($filters['category_id'] ?? '') === (string) $category->id)>{{ $category->name }}</option>
                    @endforeach
                </select>
            </div>
            @if ($isGlobalAdmin)
                <div class="col-6 col-md-3 col-xl-2">
                    <label for="branchFilter" class="form-label">Branch</label>
                    <select id="branchFilter" name="branch_id" class="form-select">
                        <option value="">All branches</option>
                        @foreach ($branches as $listedBranch)
                            <option value="{{ $listedBranch->id }}" @selected((string) ($filters['branch_id'] ?? '') === (string) $listedBranch->id)>{{ $listedBranch->name }}</option>
                        @endforeach
                    </select>
                </div>
            @endif
            <div class="col-6 col-md-3 col-xl-2">
                <label for="lifecycleFilter" class="form-label">Lifecycle</label>
                <select id="lifecycleFilter" name="status" class="form-select">
                    <option value="">All lifecycle states</option>
                    @foreach (['draft', 'published', 'ongoing', 'completed', 'cancelled'] as $status)
                        <option value="{{ $status }}" @selected(($filters['status'] ?? '') === $status)>{{ str($status)->replace('_', ' ')->title() }}</option>
                    @endforeach
                </select>
            </div>
            <div class="col-6 col-md-3 col-xl-2">
                <label for="approvalFilter" class="form-label">Approval</label>
                <select id="approvalFilter" name="approval_status" class="form-select">
                    <option value="">All approval states</option>
                    @foreach (['pending', 'approved', 'rejected', 'revision_requested'] as $status)
                        <option value="{{ $status }}" @selected(($filters['approval_status'] ?? '') === $status)>{{ str($status)->replace('_', ' ')->title() }}</option>
                    @endforeach
                </select>
            </div>
            <div class="col-6 col-md-3 col-xl-2">
                <label for="visibilityFilter" class="form-label">Visibility</label>
                <select id="visibilityFilter" name="visibility" class="form-select">
                    <option value="">All visibility</option>
                    @foreach (\App\EventVisibility::labels() as $visibility => $label)
                        <option value="{{ $visibility }}" @selected(($filters['visibility'] ?? '') === $visibility)>{{ $label }}</option>
                    @endforeach
                </select>
            </div>
            <div class="col-6 col-md-3 col-xl-2">
                <label for="workflowFilter" class="form-label">Workflow</label>
                <select id="workflowFilter" name="workflow_status" class="form-select">
                    <option value="">All workflow states</option>
                    <option value="unsubmitted" @selected(($filters['workflow_status'] ?? '') === 'unsubmitted')>Unsubmitted draft</option>
                    <option value="awaiting_review" @selected(($filters['workflow_status'] ?? '') === 'awaiting_review')>Awaiting review</option>
                    <option value="revision_requested" @selected(($filters['workflow_status'] ?? '') === 'revision_requested')>Revision requested</option>
                    <option value="rejected" @selected(($filters['workflow_status'] ?? '') === 'rejected')>Rejected</option>
                    <option value="approved" @selected(($filters['workflow_status'] ?? '') === 'approved')>Approved</option>
                </select>
            </div>
            <div class="col-6 col-md-3 col-xl-2">
                <label for="dateFrom" class="form-label">Starts from</label>
                <input id="dateFrom" type="date" name="date_from" value="{{ $filters['date_from'] ?? '' }}" class="form-control">
            </div>
            <div class="col-6 col-md-3 col-xl-2">
                <label for="dateTo" class="form-label">Starts through</label>
                <input id="dateTo" type="date" name="date_to" value="{{ $filters['date_to'] ?? '' }}" class="form-control">
            </div>
            <div class="col-12 col-md-auto d-flex gap-2">
                <button type="submit" class="btn btn-dark">Apply filters</button>
                <a href="{{ $isGlobalAdmin ? route('admin.events.index') : route('branch.events.index') }}" class="btn btn-outline-secondary">Clear</a>
            </div>
        </form>
    </section>

    <section class="card p-0 overflow-hidden" aria-labelledby="eventsListHeading">
        <div class="d-flex flex-wrap justify-content-between align-items-center gap-2 p-3 p-lg-4 border-bottom">
            <div>
                <h2 id="eventsListHeading" class="h5 mb-1">Events</h2>
                <p class="small text-secondary mb-0">Lifecycle and approval are shown separately. Drafts awaiting staff submission are not counted as pending reviews.</p>
            </div>
            <span class="small text-secondary">{{ $events->total() }} {{ str('event')->plural($events->total()) }}</span>
        </div>

        @if ($events->isEmpty())
            <div class="p-4 p-lg-5 text-center">
                <h3 class="h5">No matching events</h3>
                <p class="text-secondary mb-0">Try another search or clear some filters.</p>
            </div>
        @else
            <div class="table-responsive">
                <table class="table align-middle mb-0">
                    <caption class="visually-hidden">Events available in this management view</caption>
                    <thead>
                        <tr>
                            @if ($isGlobalAdmin)<th scope="col">Branch</th>@endif
                            <th scope="col">Event</th>
                            <th scope="col">Category</th>
                            <th scope="col">Campus / venue</th>
                            <th scope="col">Starts</th>
                            <th scope="col">Visibility</th>
                            <th scope="col">Lifecycle</th>
                            <th scope="col">Approval</th>
                            <th scope="col">Workflow</th>
                            <th scope="col"><span class="visually-hidden">Actions</span></th>
                        </tr>
                    </thead>
                    <tbody>
                        @foreach ($events as $event)
                            <tr>
                                @if ($isGlobalAdmin)<td>{{ $event->branch?->name ?? '—' }}</td>@endif
                                <th scope="row">
                                    <div class="fw-semibold">{{ $event->title }}</div>
                                    <div class="small text-secondary">#{{ $event->id }}</div>
                                </th>
                                <td>{{ $event->category?->name ?? '—' }}</td>
                                <td>{{ $event->campus?->name ?? $event->venue }}</td>
                                <td class="text-nowrap">{{ $eventTimezone->formatForUser($event->start_datetime, 'd M Y, g:i A') ?? '—' }}</td>
                                <td>{{ $event->visibility_label }}</td>
                                <td><span class="badge uec-management-lifecycle">{{ str($event->status)->replace('_', ' ')->title() }}</span></td>
                                <td><span class="badge uec-management-approval">{{ str($event->approval_status)->replace('_', ' ')->title() }}</span></td>
                                <td>{{ $event->workflow_state }}</td>
                                <td class="text-nowrap">
                                    <div class="d-flex flex-wrap gap-1 justify-content-end">
                                        <a href="{{ route($isGlobalAdmin ? 'admin.events.show' : 'branch.events.show', $event) }}" class="btn btn-outline-secondary btn-sm">View details</a>
                                        @if ($event->can_edit)
                                            <a href="{{ route('branch.events.edit', $event) }}" class="btn btn-outline-secondary btn-sm">Edit</a>
                                        @endif
                                        @if ($event->can_review)
                                            <a href="{{ route('branch.events.show', $event) }}" class="btn btn-dark btn-sm">Review</a>
                                        @endif
                                        @if ($event->can_submit)
                                            <form method="POST" action="{{ route('branch.events.submit', $event) }}" data-confirm-action data-confirm-message="Submit ‘{{ $event->title }}’ for branch-head approval? You will not be able to edit or delete it while review is in progress.">
                                                @csrf
                                                <button type="submit" class="btn btn-dark btn-sm">{{ $event->workflow_state === 'Awaiting Resubmission' || $event->approval_status === 'revision_requested' ? 'Resubmit for Approval' : 'Submit for Approval' }}</button>
                                            </form>
                                        @endif
                                        @if ($event->can_delete)
                                            <form method="POST" action="{{ route('branch.events.destroy', $event) }}" data-confirm-delete data-confirm-message="Delete the unsubmitted draft ‘{{ $event->title }}’? This moves it out of normal event listings.">
                                                @csrf
                                                @method('DELETE')
                                                <button type="submit" class="btn btn-outline-danger btn-sm">Delete Draft</button>
                                            </form>
                                        @endif
                                    </div>
                                </td>
                            </tr>
                        @endforeach
                    </tbody>
                </table>
            </div>
            <div class="p-3 border-top">{{ $events->links() }}</div>
        @endif
    </section>
</main>
@endsection
