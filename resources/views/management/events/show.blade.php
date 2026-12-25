@extends('layouts.public')

@section('title', $event->title . ' – Event Management – UEC')

@section('content')
<main class="container py-4 py-lg-5 uec-management-surface">
    <header class="d-flex flex-wrap align-items-start justify-content-between gap-3 mb-4">
        <div>
            <a href="{{ $isGlobalAdmin ? route('admin.events.index') : route('branch.events.index') }}" class="text-decoration-none">← Back to Event Management</a>
            <p class="text-uppercase small fw-semibold text-secondary mt-3 mb-1">Event details</p>
            <h1 class="h2 mb-2">{{ $event->title }}</h1>
            <p class="text-secondary mb-0">Event #{{ $event->id }} · {{ $event->branch?->name ?? 'Branch unavailable' }}</p>
        </div>
        <div class="d-flex flex-wrap gap-2">
            @if ($canSubmitEvent)
                <form method="POST" action="{{ route('branch.events.submit', $event) }}" data-confirm-action data-confirm-message="Submit ‘{{ $event->title }}’ for branch-head approval? You will not be able to edit or delete it while review is in progress.">
                    @csrf
                    <button type="submit" class="btn btn-dark">{{ in_array($event->approval_status, ['rejected', 'revision_requested'], true) || $workflowState === 'Awaiting Resubmission' ? 'Resubmit for Approval' : 'Submit for Approval' }}</button>
                </form>
            @endif
            @if ($canEditEvent)
                <a href="{{ route('branch.events.edit', $event) }}" class="btn btn-dark">Edit Event</a>
            @endif
            @if ($canDeleteEvent)
                <form method="POST" action="{{ route('branch.events.destroy', $event) }}" data-confirm-delete data-confirm-message="Delete the unsubmitted draft ‘{{ $event->title }}’? This moves it out of normal event listings.">
                    @csrf
                    @method('DELETE')
                    <button type="submit" class="btn btn-outline-danger">Delete Draft</button>
                </form>
            @endif
        </div>
    </header>

    @if (session('status'))
        <div class="alert alert-success" role="status">{{ session('status') }}</div>
    @endif
    @if ($errors->any())
        <div class="alert alert-danger" role="alert">
            <p class="fw-semibold mb-1">Please review the highlighted information.</p>
            <ul class="mb-0">
                @foreach ($errors->all() as $error)
                    <li>{{ $error }}</li>
                @endforeach
            </ul>
        </div>
    @endif

    @if ($previousReviewerRemarks)
        <section class="alert alert-warning" aria-labelledby="previousReviewerRemarksHeading">
            <h2 id="previousReviewerRemarksHeading" class="h6">Latest reviewer remarks</h2>
            <p class="mb-0">{{ $previousReviewerRemarks }}</p>
        </section>
    @endif

    @if ($canReviewEvent)
        <section class="card p-3 p-lg-4 mb-4" aria-labelledby="reviewDecisionHeading">
            <h2 id="reviewDecisionHeading" class="h4">Review submission</h2>
            <p class="text-secondary">Review the event details and history before choosing a decision. Approval publishes the event using its current visibility.</p>
            <div class="d-flex flex-column gap-3">
                <form method="POST" action="{{ route('branch.events.approve', $event) }}" data-confirm-action data-confirm-message="Approve and publish ‘{{ $event->title }}’ with its current visibility?">
                    @csrf
                    <button type="submit" class="btn btn-success">Approve and Publish</button>
                </form>
                <form method="POST" action="{{ route('branch.events.reject', $event) }}" data-confirm-action data-confirm-message="Reject ‘{{ $event->title }}’? The event will remain unpublished and the staff member can make changes.">
                    @csrf
                    <label for="rejectionRemarks" class="form-label">Rejection remarks <span aria-hidden="true">*</span></label>
                    <textarea id="rejectionRemarks" name="remarks" rows="3" minlength="10" maxlength="2000" required class="form-control @error('remarks') is-invalid @enderror" aria-describedby="rejectionRemarksHelp @error('remarks') rejectionRemarksError @enderror">{{ old('remarks') }}</textarea>
                    <div id="rejectionRemarksHelp" class="form-text">Explain why the submission cannot be approved. Enter at least 10 non-whitespace characters.</div>
                    @error('remarks')<div id="rejectionRemarksError" class="invalid-feedback">{{ $message }}</div>@enderror
                    <button type="submit" class="btn btn-outline-danger mt-2">Reject Event</button>
                </form>
                <form method="POST" action="{{ route('branch.events.revision', $event) }}" data-confirm-action data-confirm-message="Request changes to ‘{{ $event->title }}’? The event will remain unpublished and can be edited and resubmitted.">
                    @csrf
                    <label for="revisionRemarks" class="form-label">Requested changes <span aria-hidden="true">*</span></label>
                    <textarea id="revisionRemarks" name="remarks" rows="3" minlength="10" maxlength="2000" required class="form-control @error('remarks') is-invalid @enderror" aria-describedby="revisionRemarksHelp @error('remarks') revisionRemarksError @enderror">{{ old('remarks') }}</textarea>
                    <div id="revisionRemarksHelp" class="form-text">Describe the changes needed before approval. Enter at least 10 non-whitespace characters.</div>
                    @error('remarks')<div id="revisionRemarksError" class="invalid-feedback">{{ $message }}</div>@enderror
                    <button type="submit" class="btn btn-outline-warning mt-2">Request Revision</button>
                </form>
            </div>
        </section>
    @endif

    @if ($currentImage)
        <section class="card p-3 p-lg-4 mb-4" aria-labelledby="eventPosterHeading">
            <h2 id="eventPosterHeading" class="h5">Event poster</h2>
            <img src="{{ route('event-images.show', $currentImage) }}" alt="{{ $currentImage->caption ?: 'Poster for ' . $event->title }}" class="img-fluid rounded border uec-poster-preview">
            @if ($currentImage->caption)
                <p class="text-secondary mt-2 mb-0">{{ $currentImage->caption }}</p>
            @endif
        </section>
    @endif

    <section class="row g-3 mb-4" aria-label="Event status">
        <div class="col-12 col-md-4">
            <div class="card h-100 p-3">
                <div class="small text-secondary">Lifecycle</div>
                <div class="fw-semibold">{{ str($event->status)->replace('_', ' ')->title() }}</div>
            </div>
        </div>
        <div class="col-12 col-md-4">
            <div class="card h-100 p-3">
                <div class="small text-secondary">Approval</div>
                <div class="fw-semibold">{{ str($event->approval_status)->replace('_', ' ')->title() }}</div>
            </div>
        </div>
        <div class="col-12 col-md-4">
            <div class="card h-100 p-3">
                <div class="small text-secondary">Workflow</div>
                <div class="fw-semibold">{{ $workflowState }}</div>
            </div>
        </div>
    </section>

    <section class="card p-3 p-lg-4 mb-4" aria-labelledby="eventInformationHeading">
        <h2 id="eventInformationHeading" class="h4">Event information</h2>
        <dl class="row mb-0">
            <dt class="col-sm-4">Description</dt>
            <dd class="col-sm-8">{!! nl2br(e($event->description)) !!}</dd>
            <dt class="col-sm-4">Organizer branch</dt>
            <dd class="col-sm-8">{{ $event->branch?->name ?? '—' }}{{ $event->branch?->state?->name ? ' — '.$event->branch->state->name : '' }}</dd>
            <dt class="col-sm-4">Campus</dt>
            <dd class="col-sm-8">{{ $event->campus?->name ?? '—' }}</dd>
            <dt class="col-sm-4">Category</dt>
            <dd class="col-sm-8">{{ $event->category?->name ?? '—' }}</dd>
            <dt class="col-sm-4">Venue</dt>
            <dd class="col-sm-8">{{ $event->venue }}</dd>
            <dt class="col-sm-4">Start</dt>
            <dd class="col-sm-8">{{ $eventTimezone->formatForUser($event->start_datetime, 'd M Y, g:i A') }} MYT</dd>
            <dt class="col-sm-4">End</dt>
            <dd class="col-sm-8">{{ $eventTimezone->formatForUser($event->end_datetime, 'd M Y, g:i A') }} MYT</dd>
            <dt class="col-sm-4">Registration deadline</dt>
            <dd class="col-sm-8">{{ $event->registration_deadline ? $eventTimezone->formatForUser($event->registration_deadline, 'd M Y, g:i A').' MYT' : 'Not set' }}</dd>
            <dt class="col-sm-4">Capacity</dt>
            <dd class="col-sm-8">{{ $event->capacity ?? 'Not set' }}</dd>
            <dt class="col-sm-4">Visibility</dt>
            <dd class="col-sm-8">{{ str($event->visibility)->replace('_', ' ')->title() }}</dd>
        </dl>
    </section>

    <section class="card p-3 p-lg-4 mb-4" aria-labelledby="eventActivityHeading">
        <div class="d-flex flex-wrap justify-content-between align-items-start gap-2">
            <div>
                <h2 id="eventActivityHeading" class="h4">Participant activity</h2>
                <dl class="row mb-0">
                    <dt class="col-sm-6">Registrations</dt>
                    <dd class="col-sm-6">{{ $event->registrations_count }}</dd>
                    <dt class="col-sm-6">Confirmed registrations</dt>
                    <dd class="col-sm-6">{{ $event->confirmed_registrations_count }}</dd>
                    <dt class="col-sm-6">Attendance records</dt>
                    <dd class="col-sm-6">{{ $event->attendance_count }}</dd>
                </dl>
            </div>
            <div class="d-flex flex-wrap gap-2">
                <a class="btn btn-outline-dark" href="{{ $isGlobalAdmin ? route('admin.events.registrations.index', $event) : route('branch.events.registrations.index', $event) }}">Manage Registrations</a>
                <a class="btn btn-outline-dark" href="{{ $isGlobalAdmin ? route('admin.events.attendance.index', $event) : route('branch.events.attendance.index', $event) }}">Manage Attendance</a>
            </div>
        </div>
    </section>

    <section class="card p-3 p-lg-4 mb-4" aria-labelledby="eventHistoryHeading">
        <h2 id="eventHistoryHeading" class="h4">Approval history</h2>
        @if ($event->approvals->isEmpty())
            <p class="text-secondary mb-0">No review actions have been recorded.</p>
        @else
            <ol class="list-group list-group-numbered">
                @foreach ($event->approvals as $approval)
                    <li class="list-group-item">
                        <div class="fw-semibold">{{ str($approval->action)->replace('_', ' ')->title() }}</div>
                        <div class="small text-secondary">
                            {{ $approval->reviewer?->name ?? 'Account unavailable' }}
                            · {{ $eventTimezone->formatForUser($approval->created_at, 'd M Y, g:i A') }} MYT
                        </div>
                        @if ($approval->remarks)
                            <p class="mb-0 mt-2">{{ $approval->remarks }}</p>
                        @endif
                    </li>
                @endforeach
            </ol>
        @endif
    </section>

    <section class="card p-3 p-lg-4" aria-labelledby="eventRecordHeading">
        <h2 id="eventRecordHeading" class="h4">Record information</h2>
        <dl class="row mb-0">
            <dt class="col-sm-4">Created by</dt>
            <dd class="col-sm-8">{{ $event->creator?->name ?? 'Account unavailable' }}</dd>
            <dt class="col-sm-4">Created</dt>
            <dd class="col-sm-8">{{ $eventTimezone->formatForUser($event->created_at, 'd M Y, g:i A') }} MYT</dd>
            <dt class="col-sm-4">Last updated</dt>
            <dd class="col-sm-8">{{ $eventTimezone->formatForUser($event->updated_at, 'd M Y, g:i A') }} MYT</dd>
            <dt class="col-sm-4">Approved by</dt>
            <dd class="col-sm-8">{{ $event->approver?->name ?? '—' }}</dd>
        </dl>
    </section>
</main>
@endsection
