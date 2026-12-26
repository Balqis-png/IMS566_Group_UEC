<article class="uec-event-card">
    <div class="uec-event-card-media">
        @if ($event->discovery_image_url)
            <img
                src="{{ $event->discovery_image_url }}"
                alt="{{ $event->discovery_image_alt }}"
                loading="lazy"
                decoding="async"
            >
        @else
            <div class="uec-event-image-fallback" role="img" aria-label="UEC event image placeholder">
                <span class="uec-event-image-badge">UEC</span>
                <span class="uec-event-image-line" aria-hidden="true"></span>
                <span class="uec-event-image-caption" aria-hidden="true">UiTM Event Calendar</span>
            </div>
        @endif

        <span class="uec-event-visibility {{ $event->visibility === 'uitm_only' ? 'uec-event-visibility-uitm' : '' }}">
            {{ $event->visibility === 'uitm_only' ? 'UiTM Only' : 'Public' }}
        </span>
    </div>

    <div class="uec-event-card-body">
        <div class="uec-event-meta">
            <span>{{ $event->category?->name ?? 'Event' }}</span>
            <span aria-hidden="true">·</span>
            <span>{{ $event->branch?->state?->name ?? 'UiTM' }}</span>
        </div>
        <h3>{{ $event->title }}</h3>
        <p class="uec-event-description">{{ \Illuminate\Support\Str::limit($event->description, 140) }}</p>
        <p class="uec-event-date">
            <time datetime="{{ $eventTimezone->toUtcIso8601($event->start_datetime) }}">{{ $eventTimezone->formatForUser($event->start_datetime, 'D, d M Y · g:i A') }}</time>
        </p>
        <p class="uec-event-venue">{{ $event->campus?->name ? $event->campus->name.' · ' : '' }}{{ $event->venue }}</p>
        <a class="uec-event-detail-link" href="{{ route('events.show', $event->id) }}">
            View event details <span aria-hidden="true">→</span>
        </a>
    </div>
</article>
