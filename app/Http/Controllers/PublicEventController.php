<?php

namespace App\Http\Controllers;

use App\EventVisibility;
use App\Models\Campus;
use App\Models\Event;
use App\Models\EventCategory;
use App\Models\EventImage;
use App\Models\State;
use App\Models\User;
use App\Services\EventDiscoveryService;
use App\Services\EventRegistrationService;
use App\Services\EventTimezoneService;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\Request;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Illuminate\Validation\Rule;
use Illuminate\View\View;

class PublicEventController extends Controller
{
    public function home(Request $request, EventDiscoveryService $discovery, EventTimezoneService $timezones): View
    {
        $viewer = $request->user();
        $nowUtc = $timezones->nowUtc();
        $localMonthStart = $timezones->nowMalaysiaTime()->startOfMonth();
        $nextLocalMonthStartUtc = $timezones->toUtc($localMonthStart->addMonth());
        $featuredEvents = $this->eventCards($discovery, $viewer)
            ->where('events.start_datetime', '>=', $nowUtc)
            ->orderBy('events.start_datetime')
            ->limit(3)
            ->get();
        $featuredEventIds = $featuredEvents->modelKeys();

        $upcomingEvents = $this->eventCards($discovery, $viewer)
            ->where('events.start_datetime', '>=', $nowUtc)
            ->when($featuredEventIds !== [], fn (Builder $query): Builder => $query->whereNotIn('events.id', $featuredEventIds))
            ->orderBy('events.start_datetime')
            ->limit(6)
            ->get();

        $calendarPreviewEvents = $this->eventCards($discovery, $viewer)
            ->where('events.start_datetime', '>=', $nowUtc)
            ->where('events.start_datetime', '<', $nextLocalMonthStartUtc)
            ->orderBy('events.start_datetime')
            ->limit(5)
            ->get();

        $categories = $this->categoriesWithDiscoveryCounts($discovery, $viewer);
        $states = $this->statesWithDiscoveryCounts($discovery, $viewer);

        return view('welcome', [
            'featuredEvents' => $this->prepareEventCards($featuredEvents),
            'upcomingEvents' => $this->prepareEventCards($upcomingEvents),
            'calendarPreviewEvents' => $this->prepareEventCards($calendarPreviewEvents),
            'categories' => $categories,
            'states' => $states,
            'eventTimezone' => $timezones,
        ]);
    }

    public function index(Request $request, EventDiscoveryService $discovery, EventTimezoneService $timezones): View
    {
        $viewer = $request->user();
        $allowedVisibilities = $discovery->allowedVisibilityValues($viewer);
        $validated = $request->validate([
            'q' => ['nullable', 'string', 'max:100'],
            'category' => ['nullable', 'string', 'max:100', Rule::exists('event_categories', 'slug')],
            'state' => ['nullable', 'string', 'max:10', Rule::exists('states', 'code')],
            'campus_id' => ['nullable', 'integer', Rule::exists('campuses', 'id')],
            'date_from' => ['nullable', 'date_format:Y-m-d'],
            'date_to' => ['nullable', 'date_format:Y-m-d', 'after_or_equal:date_from'],
            'period' => ['nullable', Rule::in(['all', 'upcoming', 'past'])],
            'visibility' => ['nullable', Rule::in($allowedVisibilities)],
            'sort' => ['nullable', Rule::in(['upcoming', 'recent', 'date_asc', 'date_desc'])],
        ]);

        $filters = [
            'q' => Str::squish($validated['q'] ?? ''),
            'category' => $validated['category'] ?? '',
            'state' => $validated['state'] ?? '',
            'campus_id' => $validated['campus_id'] ?? '',
            'date_from' => $validated['date_from'] ?? '',
            'date_to' => $validated['date_to'] ?? '',
            'period' => $validated['period'] ?? 'all',
            'visibility' => $validated['visibility'] ?? '',
            'sort' => $validated['sort'] ?? 'upcoming',
        ];
        $nowUtc = $timezones->nowUtc();
        $eventsQuery = $this->eventCards($discovery, $viewer)
            ->when($filters['q'] !== '', function (Builder $query) use ($filters): Builder {
                $searchPattern = '%'.$filters['q'].'%';

                return $query->where(function (Builder $searchQuery) use ($searchPattern): void {
                    $searchQuery
                        ->where('events.title', 'like', $searchPattern)
                        ->orWhere('events.description', 'like', $searchPattern)
                        ->orWhere('events.venue', 'like', $searchPattern)
                        ->orWhereHas('category', fn (Builder $categoryQuery): Builder => $categoryQuery
                            ->where('event_categories.name', 'like', $searchPattern))
                        ->orWhereHas('branch', fn (Builder $branchQuery): Builder => $branchQuery
                            ->where('iprmsa_branches.name', 'like', $searchPattern)
                            ->orWhereHas('state', fn (Builder $stateQuery): Builder => $stateQuery
                                ->where('states.name', 'like', $searchPattern)))
                        ->orWhereHas('campus', fn (Builder $campusQuery): Builder => $campusQuery
                            ->where('campuses.name', 'like', $searchPattern)
                            ->orWhere('campuses.city', 'like', $searchPattern));
                });
            })
            ->when($filters['category'] !== '', fn (Builder $query): Builder => $query
                ->whereHas('category', fn (Builder $categoryQuery): Builder => $categoryQuery->where('slug', $filters['category'])))
            ->when($filters['state'] !== '', fn (Builder $query): Builder => $query
                ->whereHas('branch.state', fn (Builder $stateQuery): Builder => $stateQuery->where('code', $filters['state'])))
            ->when($filters['campus_id'] !== '', fn (Builder $query): Builder => $query
                ->where('events.campus_id', $filters['campus_id']))
            ->when($filters['date_from'] !== '', fn (Builder $query): Builder => $query
                ->where('events.start_datetime', '>=', $timezones->malaysiaDateStartAsUtc($filters['date_from'])))
            ->when($filters['date_to'] !== '', fn (Builder $query): Builder => $query
                ->where('events.start_datetime', '<', $timezones->malaysiaDateEndExclusiveAsUtc($filters['date_to'])))
            ->when($filters['period'] === 'upcoming', fn (Builder $query): Builder => $query
                ->whereIn('events.status', ['published', 'ongoing'])
                ->where('events.end_datetime', '>=', $nowUtc))
            ->when($filters['period'] === 'past', fn (Builder $query): Builder => $query
                ->where(fn (Builder $periodQuery): Builder => $periodQuery
                    ->where('events.end_datetime', '<', $nowUtc)
                    ->orWhere('events.status', 'completed')))
            ->when($filters['visibility'] !== '', fn (Builder $query): Builder => $query
                ->where('events.visibility', $filters['visibility']));

        $events = $this->sortDiscoveryResults($eventsQuery, $filters['sort'], $nowUtc)
            ->paginate(12)
            ->withQueryString();
        $this->prepareEventCards($events->getCollection());

        $categories = $this->categoriesWithDiscoveryCounts($discovery, $viewer);
        $states = $this->statesWithDiscoveryCounts($discovery, $viewer);
        $campuses = Campus::query()
            ->select(['id', 'name', 'state_id'])
            ->whereHas('events', fn (Builder $query): Builder => $discovery->applyTo($query, $viewer))
            ->when($filters['state'] !== '', fn (Builder $query): Builder => $query
                ->whereHas('state', fn (Builder $stateQuery): Builder => $stateQuery->where('code', $filters['state'])))
            ->withCount([
                'events as discoverable_events_count' => fn (Builder $query): Builder => $discovery->applyTo($query, $viewer),
            ])
            ->orderBy('name')
            ->get();
        $activeFilters = $this->activeDiscoveryFilters($filters, $categories, $states, $campuses);

        return view('public.events.index', [
            'events' => $events,
            'categories' => $categories,
            'states' => $states,
            'campuses' => $campuses,
            'filters' => $filters,
            'activeFilters' => $activeFilters,
            'allowedVisibilities' => $allowedVisibilities,
            'eventTimezone' => $timezones,
        ]);
    }

    /**
     * @param  Builder<Event>  $query
     * @return Builder<Event>
     */
    private function sortDiscoveryResults(Builder $query, string $sort, \DateTimeInterface $nowUtc): Builder
    {
        return match ($sort) {
            'recent' => $query->orderByDesc('events.created_at')->orderByDesc('events.id'),
            'date_asc' => $query->orderBy('events.start_datetime')->orderBy('events.id'),
            'date_desc' => $query->orderByDesc('events.start_datetime')->orderByDesc('events.id'),
            default => $query
                ->orderByRaw("CASE WHEN events.status IN ('published', 'ongoing') AND events.end_datetime >= ? THEN 0 ELSE 1 END", [$nowUtc])
                ->orderBy('events.start_datetime')
                ->orderBy('events.id'),
        };
    }

    /**
     * @param  array{q: string, category: string, state: string, campus_id: int|string, date_from: string, date_to: string, period: string, visibility: string, sort: string}  $filters
     * @param  Collection<int, EventCategory>  $categories
     * @param  Collection<int, State>  $states
     * @param  Collection<int, Campus>  $campuses
     * @return array<int, array{label: string, value: string}>
     */
    private function activeDiscoveryFilters(array $filters, Collection $categories, Collection $states, Collection $campuses): array
    {
        $activeFilters = [];

        foreach ([
            ['q', 'Search', null],
            ['category', 'Category', $categories],
            ['state', 'State', $states],
            ['campus_id', 'Campus', $campuses],
        ] as [$key, $label, $options]) {
            if ($filters[$key] === '' || $filters[$key] === null) {
                continue;
            }

            $value = match ($key) {
                'category' => $options->firstWhere('slug', $filters[$key])?->name ?? $filters[$key],
                'state' => $options->firstWhere('code', $filters[$key])?->name ?? $filters[$key],
                'campus_id' => $options->firstWhere('id', $filters[$key])?->name ?? (string) $filters[$key],
                default => (string) $filters[$key],
            };
            $activeFilters[] = ['label' => $label, 'value' => $value];
        }

        foreach (['date_from' => 'From', 'date_to' => 'Through'] as $key => $label) {
            if ($filters[$key] !== '') {
                $activeFilters[] = ['label' => 'Date '.$label, 'value' => $filters[$key]];
            }
        }

        if ($filters['period'] !== 'all') {
            $activeFilters[] = ['label' => 'Time', 'value' => ucfirst($filters['period'])];
        }

        if ($filters['visibility'] !== '') {
            $activeFilters[] = [
                'label' => 'Visibility',
                'value' => EventVisibility::tryFrom($filters['visibility'])?->label() ?? 'Public',
            ];
        }

        if ($filters['sort'] !== 'upcoming') {
            $activeFilters[] = ['label' => 'Sort', 'value' => match ($filters['sort']) {
                'recent' => 'Recently added',
                'date_asc' => 'Event date: earliest first',
                'date_desc' => 'Event date: latest first',
            }];
        }

        return $activeFilters;
    }

    public function show(
        Request $request,
        EventDiscoveryService $discovery,
        EventRegistrationService $registrations,
        EventTimezoneService $timezones,
        string $id
    ): View {
        $event = $this->eventCards($discovery, $request->user())
            ->whereKey($id)
            ->firstOrFail();

        $this->prepareEventCards(collect([$event]));
        $registrationAvailability = $registrations->availability($event, $request->user());

        return view('public.events.show', [
            'event' => $event,
            'eventTimezone' => $timezones,
            'registrationAvailability' => $registrationAvailability,
        ]);
    }

    /**
     * @return Builder<Event>
     */
    private function eventCards(EventDiscoveryService $discovery, ?User $viewer): Builder
    {
        return $discovery->queryFor($viewer)->with([
            'category:id,name,slug,icon',
            'campus:id,name,state_id',
            'branch:id,name,state_id',
            'branch.state:id,name,code,hex_color',
            'images' => fn ($query) => $query
                ->reorder()
                ->orderByDesc('is_banner')
                ->orderBy('sort_order')
                ->limit(1),
        ]);
    }

    private function categoriesWithDiscoveryCounts(EventDiscoveryService $discovery, ?User $viewer): Collection
    {
        return EventCategory::query()
            ->withCount([
                'events as discoverable_events_count' => fn (Builder $query): Builder => $discovery->applyTo($query, $viewer),
            ])
            ->orderBy('name')
            ->get();
    }

    private function statesWithDiscoveryCounts(EventDiscoveryService $discovery, ?User $viewer): Collection
    {
        return State::query()
            ->withCount([
                'events as discoverable_events_count' => fn (Builder $query): Builder => $discovery->applyTo($query, $viewer),
            ])
            ->orderBy('name')
            ->get()
            ->each(function (State $state): void {
                $state->setAttribute('card_color', preg_match('/\A#[\da-fA-F]{6}\z/', $state->hex_color) === 1
                    ? $state->hex_color
                    : '#C4F044');
                $state->setAttribute('card_foreground', $this->stateForegroundToken($state->card_color));
            });
    }

    private function stateForegroundToken(string $backgroundColor): string
    {
        $relativeLuminance = static function (string $hexColor): float {
            $channels = array_map(
                static fn (string $channel): float => hexdec($channel) / 255,
                str_split(ltrim($hexColor, '#'), 2),
            );
            $linearChannels = array_map(
                static fn (float $channel): float => $channel <= 0.04045
                    ? $channel / 12.92
                    : (($channel + 0.055) / 1.055) ** 2.4,
                $channels,
            );

            return (0.2126 * $linearChannels[0]) + (0.7152 * $linearChannels[1]) + (0.0722 * $linearChannels[2]);
        };

        $backgroundLuminance = $relativeLuminance($backgroundColor);
        $darkForegroundLuminance = $relativeLuminance('#000000');
        $lightForegroundLuminance = $relativeLuminance('#FFFFFF');
        $darkContrast = (max($backgroundLuminance, $darkForegroundLuminance) + 0.05)
            / (min($backgroundLuminance, $darkForegroundLuminance) + 0.05);
        $lightContrast = (max($backgroundLuminance, $lightForegroundLuminance) + 0.05)
            / (min($backgroundLuminance, $lightForegroundLuminance) + 0.05);

        return $darkContrast >= $lightContrast
            ? 'var(--uec-state-code-dark)'
            : 'var(--uec-state-code-light)';
    }

    /**
     * @param  Collection<int, Event>  $events
     * @return Collection<int, Event>
     */
    private function prepareEventCards(Collection $events): Collection
    {
        return $events->each(function (Event $event): void {
            $image = $event->images->first();
            $imageExists = $image !== null && $this->hasDeliverableImage($image, $event->id);

            $event->setAttribute(
                'discovery_image_url',
                $imageExists ? route('event-images.show', $image) : null,
            );
            $event->setAttribute(
                'discovery_image_alt',
                filled($image?->caption) ? $image->caption : 'Event poster for '.$event->title,
            );
        });
    }

    private function hasDeliverableImage(EventImage $image, int $eventId): bool
    {
        $path = $image->image_path;

        if (str_starts_with($path, 'event-posters/')) {
            return dirname($path) === 'event-posters/'.$eventId
                && Str::isUuid(pathinfo($path, PATHINFO_FILENAME))
                && in_array(strtolower(pathinfo($path, PATHINFO_EXTENSION)), ['jpg', 'png', 'webp'], true)
                && $this->isSupportedStoredImage('local', $path);
        }

        return $path !== ''
            && ! str_starts_with($path, '/')
            && ! str_contains($path, '\\')
            && ! str_contains($path, "\0")
            && preg_match('/\A[a-zA-Z0-9][a-zA-Z0-9._\/-]*\z/', $path) === 1
            && ! in_array('', explode('/', $path), true)
            && ! in_array('.', explode('/', $path), true)
            && ! in_array('..', explode('/', $path), true)
            && $this->isSupportedStoredImage('public', $path);
    }

    private function isSupportedStoredImage(string $diskName, string $path): bool
    {
        $disk = Storage::disk($diskName);

        return $disk->exists($path)
            && in_array($disk->mimeType($path), ['image/jpeg', 'image/png', 'image/webp'], true);
    }
}
