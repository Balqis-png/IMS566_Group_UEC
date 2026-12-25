@extends('layouts.public')

@section('title', 'UEC – UiTM Event Calendar')

@section('content')
<div class="container uec-homepage">
    <section class="uec-hero mb-5">
        <div class="uec-hero-glow" aria-hidden="true"></div>
        <div class="uec-hero-content">
            <span class="uec-hero-badge">13 UiTM State Branches • Centralized</span>
            <h1>Discover every campus vibe, concert &amp; event in one place.</h1>
            <p>Explore public &amp; UiTM-exclusive events across Malaysia. Stay updated, save dates, and never miss a moment.</p>

            <form action="{{ route('events.index') }}" method="GET" class="uec-home-search" role="search">
                <label class="visually-hidden" for="homepage-event-search">Search events</label>
                <input
                    type="search"
                    id="homepage-event-search"
                    name="q"
                    value="{{ request('q') }}"
                    placeholder="Search events, concerts, workshops..."
                    maxlength="100"
                >
                <button type="submit">Search events</button>
            </form>
        </div>
    </section>

    <section class="uec-home-section" aria-labelledby="featured-events-heading">
        <div class="uec-section-heading">
            <div>
                <p class="uec-section-kicker">Coming up soon</p>
                <h2 id="featured-events-heading">Featured Events</h2>
                <p>Take a look at events happening soon.</p>
            </div>
            <a class="uec-section-link" href="{{ route('events.index') }}">View all events <span aria-hidden="true">→</span></a>
        </div>

        @if ($featuredEvents->isNotEmpty())
            <div class="uec-event-grid uec-event-grid-featured">
                @foreach ($featuredEvents as $event)
                    @include('public.events.partials.card', ['event' => $event])
                @endforeach
            </div>
        @else
            <div class="uec-empty-state">
                <h3>No featured events yet.</h3>
                <p>When new events are available, they will show up here.</p>
            </div>
        @endif
    </section>

    <section class="uec-home-section" aria-labelledby="upcoming-events-heading">
        <div class="uec-section-heading">
            <div>
                <p class="uec-section-kicker">Keep your plans moving</p>
                <h2 id="upcoming-events-heading">Upcoming Events</h2>
                <p>Explore more dates from the events available to your account.</p>
            </div>
            <a class="uec-section-link" href="{{ route('events.index') }}">Explore the listing <span aria-hidden="true">→</span></a>
        </div>

        @if ($upcomingEvents->isNotEmpty())
            <div class="uec-event-grid">
                @foreach ($upcomingEvents as $event)
                    @include('public.events.partials.card', ['event' => $event])
                @endforeach
            </div>
        @else
            <div class="uec-empty-state">
                <h3>{{ $featuredEvents->isNotEmpty() ? 'No additional upcoming events yet.' : 'No upcoming events yet.' }}</h3>
                <p>Check back soon for more events.</p>
            </div>
        @endif
    </section>

    <section class="uec-home-section" aria-labelledby="browse-categories-heading">
        <div class="uec-section-heading">
            <div>
                <p class="uec-section-kicker">Find your next interest</p>
                <h2 id="browse-categories-heading">Browse by Category</h2>
                <p>Choose a category to find events that interest you.</p>
            </div>
        </div>

        @if ($categories->isNotEmpty())
            <div class="uec-category-grid">
                @foreach ($categories as $category)
                    @if ($category->discoverable_events_count > 0)
                        <a class="uec-discovery-card" href="{{ route('events.index', ['category' => $category->slug]) }}">
                    @else
                        <div class="uec-discovery-card uec-discovery-card-muted">
                    @endif
                        <span class="uec-discovery-icon" aria-hidden="true">{{ mb_strtoupper(mb_substr($category->name, 0, 1)) }}</span>
                        <span class="uec-discovery-name">{{ $category->name }}</span>
                        <span class="uec-discovery-count">{{ $category->discoverable_events_count }} {{ \Illuminate\Support\Str::plural('event', $category->discoverable_events_count) }}</span>
                    @if ($category->discoverable_events_count > 0)
                        </a>
                    @else
                        </div>
                    @endif
                @endforeach
            </div>
        @else
            <div class="uec-empty-state"><p>No event categories are available yet.</p></div>
        @endif
    </section>

    <section class="uec-home-section" aria-labelledby="explore-states-heading">
        <div class="uec-section-heading">
            <div>
                <p class="uec-section-kicker">Across Malaysia</p>
                <h2 id="explore-states-heading">Explore by State</h2>
                <p>Explore events from UiTM branches across Malaysia.</p>
            </div>
        </div>

        @if ($states->isNotEmpty())
            <div class="uec-state-grid">
                @foreach ($states as $state)
                    @if ($state->discoverable_events_count > 0)
                        <a class="uec-state-card" href="{{ route('events.index', ['state' => $state->code]) }}" style="--uec-state-accent: {{ $state->card_color }}; --uec-state-foreground: {{ $state->card_foreground }}">
                    @else
                        <div class="uec-state-card uec-state-card-muted" style="--uec-state-accent: {{ $state->card_color }}; --uec-state-foreground: {{ $state->card_foreground }}">
                    @endif
                        <span class="uec-state-code">{{ $state->code }}</span>
                        <span class="uec-state-name">{{ $state->name }}</span>
                        <span class="uec-discovery-count">{{ $state->discoverable_events_count }} {{ \Illuminate\Support\Str::plural('event', $state->discoverable_events_count) }}</span>
                    @if ($state->discoverable_events_count > 0)
                        </a>
                    @else
                        </div>
                    @endif
                @endforeach
            </div>
        @else
            <div class="uec-empty-state"><p>No state records are available yet.</p></div>
        @endif
    </section>

    <section class="uec-home-section uec-calendar-preview" aria-labelledby="calendar-preview-heading">
        <div class="uec-section-heading">
            <div>
                <p class="uec-section-kicker">Plan ahead</p>
                <h2 id="calendar-preview-heading">Calendar Preview</h2>
                <p>A quick look at events happening this month.</p>
            </div>
            <a class="uec-section-link" href="{{ route('calendar.index') }}">Open the calendar <span aria-hidden="true">→</span></a>
        </div>

        @if ($calendarPreviewEvents->isNotEmpty())
            <div class="uec-calendar-preview-list">
                @foreach ($calendarPreviewEvents as $event)
                    <a class="uec-calendar-preview-item" href="{{ route('events.show', $event->id) }}">
                        <time datetime="{{ $eventTimezone->toUtcIso8601($event->start_datetime) }}">
                            <span>{{ $eventTimezone->formatForUser($event->start_datetime, 'd') }}</span>
                            <small>{{ $eventTimezone->formatForUser($event->start_datetime, 'M') }}</small>
                        </time>
                        <span class="uec-calendar-preview-copy">
                            <strong>{{ $event->title }}</strong>
                            <small>{{ $eventTimezone->formatForUser($event->start_datetime, 'D, g:i A') }} · {{ $event->branch?->state?->name ?? 'UiTM' }}</small>
                        </span>
                        <span class="uec-calendar-preview-arrow" aria-hidden="true">→</span>
                    </a>
                @endforeach
            </div>
        @else
            <div class="uec-empty-state"><p>No events are scheduled for the rest of this month.</p></div>
        @endif
    </section>

    <section class="uec-community-band" aria-labelledby="uec-community-heading">
        <div class="uec-community-mark" aria-hidden="true">UEC</div>
        <div>
            <p class="uec-section-kicker">One community, many campuses</p>
            <h2 id="uec-community-heading">A shared place to discover UiTM events.</h2>
            <p>Find public events and events for the UiTM community.</p>
        </div>
        <a href="{{ route('events.index') }}">Explore events <span aria-hidden="true">→</span></a>
    </section>
</div>
@endsection
