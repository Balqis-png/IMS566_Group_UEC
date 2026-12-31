<?php

namespace App\Services;

use App\EventVisibility;
use App\Models\Event;
use App\Models\EventCategory;
use App\Models\State;
use App\Models\User;
use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Collection;
use Illuminate\Support\Str;

class EventCalendarService
{
    private const MAX_RANGE_DAYS = 93;

    private const MAX_EVENTS = 500;

    public function __construct(
        private EventDiscoveryService $discovery,
        private EventTimezoneService $timezones,
    ) {}

    /**
     * @return Collection<int, State>
     */
    public function statesFor(?User $viewer): Collection
    {
        return State::query()
            ->select(['id', 'name', 'code', 'hex_color'])
            ->whereHas('events', fn (Builder $query): Builder => $this->discovery->applyTo($query, $viewer))
            ->orderBy('name')
            ->get();
    }

    /**
     * @return Collection<int, EventCategory>
     */
    public function categoriesFor(?User $viewer): Collection
    {
        return EventCategory::query()
            ->select(['id', 'name', 'slug'])
            ->whereHas('events', fn (Builder $query): Builder => $this->discovery->applyTo($query, $viewer))
            ->orderBy('name')
            ->get();
    }

    /**
     * @param  array{state?: string|null, category?: string|null, visibility?: string|null}  $filters
     * @return Collection<int, array<string, mixed>>
     */
    public function eventsFor(
        ?User $viewer,
        array $filters,
        CarbonImmutable $rangeStartUtc,
        CarbonImmutable $rangeEndUtc,
        bool $canSync,
    ): Collection {
        return $this->discovery->queryFor($viewer)
            ->select([
                'events.id',
                'events.title',
                'events.description',
                'events.venue',
                'events.start_datetime',
                'events.end_datetime',
                'events.visibility',
                'events.branch_id',
                'events.category_id',
            ])
            ->where('events.start_datetime', '<', $rangeEndUtc)
            ->where('events.end_datetime', '>', $rangeStartUtc)
            ->when(filled($filters['state'] ?? null), fn (Builder $query): Builder => $query
                ->whereHas('branch.state', fn (Builder $stateQuery): Builder => $stateQuery->where('states.code', $filters['state'])))
            ->when(filled($filters['category'] ?? null), fn (Builder $query): Builder => $query
                ->whereHas('category', fn (Builder $categoryQuery): Builder => $categoryQuery->where('event_categories.slug', $filters['category'])))
            ->when(filled($filters['visibility'] ?? null), fn (Builder $query): Builder => $query
                ->where('events.visibility', $filters['visibility']))
            ->with([
                'branch:id,name,state_id',
                'branch.state:id,name,code,hex_color',
                'category:id,name',
            ])
            ->orderBy('events.start_datetime')
            ->orderBy('events.id')
            ->limit(self::MAX_EVENTS)
            ->get()
            ->map(function (Event $event) use ($canSync): array {
                $state = $event->branch?->state;
                $backgroundColor = $this->safeStateColor($state?->hex_color);
                $start = $this->timezones->toMalaysiaTime($event->start_datetime);
                $end = $this->timezones->toMalaysiaTime($event->end_datetime);

                return [
                    'id' => (string) $event->id,
                    'title' => $event->title,
                    'start' => $start?->format('Y-m-d\\TH:i:s'),
                    'end' => $end?->format('Y-m-d\\TH:i:s'),
                    'backgroundColor' => $backgroundColor,
                    'borderColor' => $backgroundColor,
                    'textColor' => $this->contrastingTextColor($backgroundColor),
                    'extendedProps' => [
                        'stateName' => $state?->name ?? 'UiTM',
                        'stateCode' => $state?->code ?? 'UEC',
                        'category' => $event->category?->name ?? 'UEC Event',
                        'venue' => $event->venue,
                        'startLabel' => $start?->format('D, d M Y, g:i A').' MYT',
                        'endLabel' => $end?->format('D, d M Y, g:i A').' MYT',
                        'visibility' => EventVisibility::tryFrom($event->visibility)?->label() ?? 'Public',
                        'viewUrl' => route('events.show', $event),
                        'googleCalendarUrl' => $this->googleCalendarTemplateUrl($event, $start, $end),
                        'icsUrl' => route('calendar.events.ics', $event),
                        'syncUrl' => $canSync ? route('calendar.google.sync', $event) : null,
                    ],
                ];
            });
    }

    public function googleCalendarTemplateUrl(
        Event $event,
        ?CarbonImmutable $start = null,
        ?CarbonImmutable $end = null,
    ): string {
        $start ??= $this->timezones->toMalaysiaTime($event->start_datetime);
        $end ??= $this->timezones->toMalaysiaTime($event->end_datetime);
        $description = trim((string) $event->description);
        $eventUrl = route('events.show', $event);
        $details = ($description !== '' ? Str::limit($description, 1800)."\n\n" : '').'View event details: '.$eventUrl;

        return 'https://calendar.google.com/calendar/render?'.http_build_query([
            'action' => 'TEMPLATE',
            'text' => $event->title,
            'dates' => $start?->format('Ymd\\THis').'/'.$end?->format('Ymd\\THis'),
            'ctz' => EventTimezoneService::USER_TIMEZONE,
            'details' => $details,
            'location' => $event->venue,
        ], '', '&', PHP_QUERY_RFC3986);
    }

    private function safeStateColor(?string $color): string
    {
        return is_string($color) && preg_match('/\\A#[\\da-fA-F]{6}\\z/', $color) === 1
            ? strtoupper($color)
            : '#27272A';
    }

    private function contrastingTextColor(string $hexColor): string
    {
        $channels = array_map(
            static fn (string $channel): float => hexdec($channel) / 255,
            str_split(substr($hexColor, 1), 2),
        );
        $linear = array_map(
            static fn (float $channel): float => $channel <= 0.04045
                ? $channel / 12.92
                : (($channel + 0.055) / 1.055) ** 2.4,
            $channels,
        );
        $luminance = (0.2126 * $linear[0]) + (0.7152 * $linear[1]) + (0.0722 * $linear[2]);
        $blackContrast = ($luminance + 0.05) / 0.05;
        $whiteContrast = 1.05 / ($luminance + 0.05);

        return $blackContrast >= $whiteContrast ? '#18181B' : '#FFFFFF';
    }
}
