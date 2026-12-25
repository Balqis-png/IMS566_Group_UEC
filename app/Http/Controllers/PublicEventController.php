<?php

namespace App\Http\Controllers;

use App\Models\Event;
use App\Models\EventCategory;
use App\Models\EventImage;
use App\Models\State;
use App\Models\User;
use App\Services\EventDiscoveryService;
use App\Services\EventTimezoneService;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\Request;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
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
        $validated = $request->validate([
            'q' => ['nullable', 'string', 'max:100'],
            'category' => ['nullable', 'string', 'max:100'],
            'state' => ['nullable', 'string', 'max:10'],
        ]);

        $viewer = $request->user();
        $searchTerm = trim($validated['q'] ?? '');
        $events = $this->eventCards($discovery, $viewer)
            ->when($searchTerm !== '', function (Builder $query) use ($searchTerm): Builder {
                $searchPattern = '%'.$searchTerm.'%';

                return $query->where(function (Builder $searchQuery) use ($searchPattern): void {
                    $searchQuery
                        ->where('events.title', 'like', $searchPattern)
                        ->orWhere('events.description', 'like', $searchPattern)
                        ->orWhere('events.venue', 'like', $searchPattern);
                });
            })
            ->when($validated['category'] ?? null, fn (Builder $query, string $category): Builder => $query
                ->whereHas('category', fn (Builder $categoryQuery): Builder => $categoryQuery->where('slug', $category)))
            ->when($validated['state'] ?? null, fn (Builder $query, string $stateCode): Builder => $query
                ->whereHas('branch.state', fn (Builder $stateQuery): Builder => $stateQuery->where('code', $stateCode)))
            ->orderByRaw('CASE WHEN events.end_datetime >= ? THEN 0 ELSE 1 END', [$timezones->nowUtc()])
            ->orderBy('events.start_datetime')
            ->limit(12)
            ->get();

        return view('public.events.index', [
            'events' => $this->prepareEventCards($events),
            'categories' => $this->categoriesWithDiscoveryCounts($discovery, $viewer),
            'states' => $this->statesWithDiscoveryCounts($discovery, $viewer),
            'searchTerm' => $searchTerm,
            'selectedCategory' => $validated['category'] ?? '',
            'selectedState' => $validated['state'] ?? '',
            'eventTimezone' => $timezones,
        ]);
    }

    public function show(Request $request, EventDiscoveryService $discovery, EventTimezoneService $timezones, string $id): View
    {
        $event = $this->eventCards($discovery, $request->user())
            ->whereKey($id)
            ->firstOrFail();

        $this->prepareEventCards(collect([$event]));

        return view('public.events.show', ['event' => $event, 'eventTimezone' => $timezones]);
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
