@extends('layouts.public')

@section('title', 'Edit Event – UEC')

@section('content')
<main class="container py-4 py-lg-5 uec-event-form-page">
    <header class="mb-4">
        <a href="{{ route('branch.events.show', $event) }}" class="text-decoration-none">← Back to Event Details</a>
        <p class="text-uppercase small fw-semibold text-secondary mt-3 mb-1">{{ $branch->name }}</p>
        <h1 class="h2 mb-2">Edit event</h1>
        @if ($canDirectPublish)
            <p class="text-secondary mb-0">You can manage events assigned to your branch. @if ($event->status === 'published' && $event->approval_status === 'approved') Permitted updates to this approved event remain published under your branch-head authority.@else This draft remains in the existing Branch Staff submission workflow.@endif</p>
        @else
            <p class="text-secondary mb-0">Changes to event details, schedule, venue, visibility or poster require branch-head review before discovery.</p>
        @endif
    </header>

    @if ($errors->has('form'))
        <div class="alert alert-danger" role="alert">{{ $errors->first('form') }}</div>
    @endif

    @include('branch.events.form')
</main>
@endsection
