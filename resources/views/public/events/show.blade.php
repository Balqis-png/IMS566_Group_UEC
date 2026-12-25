@extends('layouts.public')

@section('title', $event->title.' – UEC')

@section('content')
<div class="container uec-event-detail-page">
    <nav class="uec-event-breadcrumbs" aria-label="Breadcrumb">
        <a href="{{ route('home') }}">Home</a>
        <span aria-hidden="true">/</span>
        <a href="{{ route('events.index') }}">Explore Events</a>
        <span aria-hidden="true">/</span>
        <span aria-current="page">{{ $event->title }}</span>
    </nav>

    <article class="uec-event-detail-card">
        <div class="uec-event-detail-media">
            @if ($event->discovery_image_url)
                <img src="{{ $event->discovery_image_url }}" alt="{{ $event->discovery_image_alt }}">
            @else
                <div class="uec-event-image-fallback" role="img" aria-label="UEC event image placeholder">
                    <span class="uec-event-image-badge">UEC</span>
                    <span class="uec-event-image-line" aria-hidden="true"></span>
                    <span class="uec-event-image-caption" aria-hidden="true">UiTM Event Calendar</span>
                </div>
            @endif
        </div>

        <div class="uec-event-detail-content">
            <div class="uec-event-meta">
                <span>{{ $event->category?->name ?? 'Event' }}</span>
                <span aria-hidden="true">·</span>
                <span>{{ $event->branch?->state?->name ?? 'UiTM' }}</span>
                <span class="uec-event-visibility {{ $event->visibility === 'uitm_only' ? 'uec-event-visibility-uitm' : '' }}">
                    {{ $event->visibility === 'uitm_only' ? 'UiTM Only' : 'Public' }}
                </span>
            </div>

            <h1>{{ $event->title }}</h1>

            <div class="uec-event-detail-facts">
                <p><strong>Date and time</strong><time datetime="{{ $eventTimezone->toUtcIso8601($event->start_datetime) }}">{{ $eventTimezone->formatForUser($event->start_datetime, 'l, d F Y · g:i A') }}</time></p>
                <p><strong>Venue</strong><span>{{ $event->venue }}</span></p>
                @if ($event->campus)
                    <p><strong>Campus</strong><span>{{ $event->campus->name }}</span></p>
                @endif
            </div>

            <section class="uec-event-description-panel" aria-labelledby="event-description-heading">
                <h2 id="event-description-heading">About this event</h2>
                <p>{{ $event->description }}</p>
            </section>

            <a class="uec-event-detail-link" href="{{ route('events.index') }}">Back to events <span aria-hidden="true">→</span></a>
        </div>
    </article>
</div>
@endsection
