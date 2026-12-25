@extends('layouts.public')

@section('title', 'Explore Events – UEC')

@section('content')
<div class="container uec-events-page">
    <header class="uec-page-heading">
        <p class="uec-section-kicker">Discover events</p>
        <h1>Explore Events</h1>
        <p>Find events across UiTM branches by title, category, or state.</p>
    </header>

    <form action="{{ route('events.index') }}" method="GET" class="uec-event-search-form" role="search">
        <div class="uec-event-search-field">
            <label for="event-search">Search events</label>
            <input
                type="search"
                id="event-search"
                name="q"
                value="{{ $searchTerm }}"
                placeholder="Search title, venue, or description..."
                maxlength="100"
            >
        </div>

        <div class="uec-event-filter-field">
            <label for="event-category">Category</label>
            <select id="event-category" name="category">
                <option value="">All categories</option>
                @foreach ($categories as $category)
                    <option value="{{ $category->slug }}" @selected($selectedCategory === $category->slug)>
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
                    <option value="{{ $state->code }}" @selected($selectedState === $state->code)>
                        {{ $state->name }} ({{ $state->discoverable_events_count }})
                    </option>
                @endforeach
            </select>
        </div>

        <button type="submit" class="uec-filter-submit">Search</button>
        @if ($searchTerm !== '' || $selectedCategory !== '' || $selectedState !== '')
            <a class="uec-filter-clear" href="{{ route('events.index') }}">Clear filters</a>
        @endif
    </form>

    <section class="uec-search-results" aria-labelledby="event-results-heading">
        <div class="uec-section-heading">
            <div>
                <p class="uec-section-kicker">Find your next event</p>
                <h2 id="event-results-heading">Events available to you</h2>
                <p>Search by title, venue, or description, or browse by category and state.</p>
            </div>
        </div>

        @if ($events->isNotEmpty())
            <div class="uec-event-grid">
                @foreach ($events as $event)
                    @include('public.events.partials.card', ['event' => $event])
                @endforeach
            </div>
        @else
            <div class="uec-empty-state">
                <h3>No events match your search or selected filters.</h3>
                <p>Try another search or clear your filters to see more events.</p>
            </div>
        @endif
    </section>
</div>
@endsection
