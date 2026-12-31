@extends('layouts.public')

@section('title', 'Event Calendar – UEC')

@section('content')
<div class="container uec-calendar-page" data-uec-calendar
     data-events-url="{{ route('calendar.events') }}"
     data-now="{{ $calendarNow }}">
    <header class="uec-calendar-heading">
        <p class="uec-section-kicker">Plan ahead</p>
        <h1>UEC Event Calendar</h1>
        <p>Explore approved events available to your account. Times are shown in Malaysia Time (MYT).</p>
    </header>

    @if (session('status'))
        <div class="alert alert-success" role="status">{{ session('status') }}</div>
    @endif
    @if (session('calendar_error'))
        <div class="alert alert-warning" role="alert">{{ session('calendar_error') }}</div>
    @endif

    @if ($canConnectGoogleCalendar)
        <section class="uec-calendar-connect" aria-labelledby="calendar-connection-heading">
            <div>
                <h2 id="calendar-connection-heading">Google Calendar</h2>
                @if ($connection && $connection->is_sync_enabled)
                    <p>Connected as <strong>{{ $connection->google_email }}</strong>. Choose an event to add or update it in your primary calendar.</p>
                @elseif ($connection)
                    <p>The connection for <strong>{{ $connection->google_email }}</strong> needs to be renewed before syncing events.</p>
                @else
                    <p>Connect your verified UiTM Google account to sync individual events. Calendar use does not register you for an event.</p>
                @endif
            </div>
            @if ($connection && $connection->is_sync_enabled)
                <form method="POST" action="{{ route('calendar.google.disconnect') }}" data-confirm-action data-confirm-message="Disconnect Google Calendar from UEC? Existing events in Google Calendar will remain.">
                    @csrf
                    <button class="btn btn-outline-secondary" type="submit">Disconnect Google Calendar</button>
                </form>
            @elseif ($canConnectGoogleCalendar)
                <a class="btn btn-uec-accent" href="{{ route('calendar.google.redirect') }}">Connect Google Calendar</a>
            @endif
        </section>
    @endif

    <div class="uec-calendar-filters" aria-label="Calendar filters">
        <label>State
            <select data-calendar-filter="state">
                <option value="">All available states</option>
                @foreach ($states as $state)
                    <option value="{{ $state->code }}">{{ $state->name }}</option>
                @endforeach
            </select>
        </label>
        <label>Category
            <select data-calendar-filter="category">
                <option value="">All available categories</option>
                @foreach ($categories as $category)
                    <option value="{{ $category->slug }}">{{ $category->name }}</option>
                @endforeach
            </select>
        </label>
        <label>Visibility
            <select data-calendar-filter="visibility">
                <option value="">All accessible events</option>
                @foreach ($allowedVisibilities as $visibility)
                    <option value="{{ $visibility }}">{{ \App\EventVisibility::tryFrom($visibility)?->label() ?? 'Public' }}</option>
                @endforeach
            </select>
        </label>
        <button class="btn btn-outline-secondary" type="button" data-calendar-reset>Reset filters</button>
    </div>

    <p class="visually-hidden" data-calendar-status role="status" aria-live="polite">Calendar is loading.</p>
    <div class="uec-calendar-shell">
        <div id="uec-interactive-calendar" aria-label="Interactive event calendar"></div>
    </div>

    <dialog class="uec-calendar-dialog" data-calendar-dialog aria-labelledby="calendar-event-title">
        <div class="uec-calendar-dialog-header">
            <h2 id="calendar-event-title" data-calendar-title></h2>
            <button type="button" class="uec-icon-btn" data-calendar-close aria-label="Close event details">✕</button>
        </div>
        <dl class="uec-calendar-event-meta">
            <div><dt>When</dt><dd data-calendar-when></dd></div>
            <div><dt>Where</dt><dd data-calendar-venue></dd></div>
            <div><dt>State</dt><dd data-calendar-state></dd></div>
            <div><dt>Category</dt><dd data-calendar-category></dd></div>
            <div><dt>Access</dt><dd data-calendar-visibility></dd></div>
        </dl>
        <div class="uec-calendar-dialog-actions">
            <a class="btn btn-uec-accent" data-calendar-view>View event</a>
            <a class="btn btn-outline-secondary" data-calendar-google-target target="_blank" rel="noopener noreferrer">Add to Google Calendar</a>
            <a class="btn btn-outline-secondary" data-calendar-ics>Download .ics</a>
            @if ($connection && $connection->is_sync_enabled)
                <form method="POST" data-calendar-sync-form>
                    @csrf
                    <button class="btn btn-outline-primary" type="submit">Sync to my Google Calendar</button>
                </form>
            @endif
        </div>
        <p class="uec-calendar-dialog-note">Calendar actions do not register you for an event.</p>
    </dialog>
</div>
@endsection

@push('scripts')
    <script src="https://cdn.jsdelivr.net/npm/fullcalendar@6.1.15/index.global.min.js"></script>
@endpush
