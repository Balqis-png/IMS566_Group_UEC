@extends('layouts.public')

@section('title', 'Explore Events – UEC')

@section('content')
<div class="container uec-events-page">
    <header class="uec-page-heading">
        <p class="uec-section-kicker">Discover events</p>
        <h1>Explore Events</h1>
        <p>Find events across UiTM branches by title, category, state, campus, venue, or date.</p>
    </header>

    <form action="{{ route('events.index') }}" method="GET" class="uec-event-search-form" role="search">
        <div class="uec-event-search-field">
            <label for="event-search">Search events</label>
            <input
                type="search"
                id="event-search"
                name="q"
                value="{{ $filters['q'] }}"
                placeholder="Search events, branches, campuses..."
                maxlength="100"
            >
        </div>

        <div class="uec-event-filter-field">
            <label for="event-category">Category</label>
            <select id="event-category" name="category">
                <option value="">All categories</option>
                @foreach ($categories as $category)
                    <option value="{{ $category->slug }}" @selected($filters['category'] === $category->slug)>
                        {{ $category->name }} ({{ $category->discoverable_events_count }})
                    </option>
                @endforeach
            </select>
        </div>

        <div class="uec-event-filter-field">
            <label for="event-state">State</label>
            <select id="event-state" name="state">
                <option value="">All states</option>
                @foreach ($states as $state)
                    <option value="{{ $state->code }}" @selected($filters['state'] === $state->code)>
                        {{ $state->name }} ({{ $state->discoverable_events_count }})
                    </option>
                @endforeach
            </select>
        </div>

        <div class="uec-event-filter-field">
            <label for="event-campus">Campus</label>
            <select id="event-campus" name="campus_id">
                <option value="">All campuses</option>
                @foreach ($campuses as $campus)
                    <option value="{{ $campus->id }}" @selected((string) $filters['campus_id'] === (string) $campus->id)>
                        {{ $campus->name }} ({{ $campus->discoverable_events_count }})
                    </option>
                @endforeach
            </select>
        </div>

        <div class="uec-event-filter-field">
            <label for="event-date-from">Date from</label>
            <input id="event-date-from" type="date" name="date_from" value="{{ $filters['date_from'] }}">
        </div>

        <div class="uec-event-filter-field">
            <label for="event-date-to">Date through</label>
            <input id="event-date-to" type="date" name="date_to" value="{{ $filters['date_to'] }}">
        </div>

        <div class="uec-event-filter-field">
            <label for="event-period">When</label>
            <select id="event-period" name="period">
                <option value="all" @selected($filters['period'] === 'all')>Any time</option>
                <option value="upcoming" @selected($filters['period'] === 'upcoming')>Upcoming and ongoing</option>
                <option value="past" @selected($filters['period'] === 'past')>Past and completed</option>
            </select>
        </div>

        @if (count($allowedVisibilities) > 1)
            <div class="uec-event-filter-field">
                <label for="event-visibility">Visibility</label>
                <select id="event-visibility" name="visibility">
                    <option value="">All available events</option>
                    @foreach ($allowedVisibilities as $visibility)
                        <option value="{{ $visibility }}" @selected($filters['visibility'] === $visibility)>
                            {{ \App\EventVisibility::tryFrom($visibility)?->label() ?? 'Public' }}
                        </option>
                    @endforeach
                </select>
            </div>
        @endif

        <div class="uec-event-filter-field">
            <label for="event-sort">Sort by</label>
            <select id="event-sort" name="sort">
                <option value="upcoming" @selected($filters['sort'] === 'upcoming')>Upcoming events</option>
                <option value="recent" @selected($filters['sort'] === 'recent')>Recently added</option>
                <option value="date_asc" @selected($filters['sort'] === 'date_asc')>Event date: earliest first</option>
                <option value="date_desc" @selected($filters['sort'] === 'date_desc')>Event date: latest first</option>
            </select>
        </div>

        <button type="submit" class="uec-filter-submit">Apply filters</button>
        @if ($activeFilters !== [] || $filters['sort'] !== 'upcoming')
            <a class="uec-filter-clear" href="{{ route('events.index') }}">Clear filters</a>
        @endif
    </form>

    <section class="uec-search-results" aria-labelledby="event-results-heading">
        <div class="uec-section-heading">
            <div>
                <p class="uec-section-kicker">Find your next event</p>
                <h2 id="event-results-heading">Events available to you</h2>
                <p>{{ number_format($events->total()) }} {{ \Illuminate\Support\Str::plural('event', $events->total()) }} found</p>
            </div>
        </div>

        @if ($activeFilters !== [])
            <div class="uec-active-filters mb-3" aria-label="Active filters">
                @foreach ($activeFilters as $activeFilter)
                    <span class="uec-active-filter"><strong>{{ $activeFilter['label'] }}:</strong> {{ $activeFilter['value'] }}</span>
                @endforeach
            </div>
        @endif

        @if ($events->count() > 0)
            <div class="uec-event-grid">
                @foreach ($events as $event)
                    @include('public.events.partials.card', ['event' => $event])
                @endforeach
            </div>

            @if ($events->hasPages())
                <nav class="uec-event-pagination mt-4" aria-label="Event result pages">
                    {{ $events->links('pagination::bootstrap-5') }}
                </nav>
            @endif
        @else
            <div class="uec-empty-state">
                <h3>No events match your search or selected filters.</h3>
                <p>Try another search or clear your filters to see more events.</p>
                <a class="btn btn-dark mt-2" href="{{ route('events.index') }}">Clear filters</a>
            </div>
        @endif
    </section>
</div>
@endsection
