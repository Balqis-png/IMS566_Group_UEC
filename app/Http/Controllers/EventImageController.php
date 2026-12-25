<?php

namespace App\Http\Controllers;

use App\Models\EventImage;
use App\Services\EventDiscoveryService;
use App\Services\EventManagementService;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Symfony\Component\HttpFoundation\Response;

class EventImageController extends Controller
{
    public function show(
        Request $request,
        int $eventImage,
        EventDiscoveryService $discovery,
        EventManagementService $management
    ): Response {
        $image = EventImage::query()->with('event')->find($eventImage);
        $event = $image?->event;

        if ($image === null || $event === null) {
            return $this->notFound();
        }

        $viewer = $request->user();
        $isDiscoverable = $discovery->queryFor($viewer)->whereKey($event->id)->exists();
        $isAuthorizedManager = $viewer !== null && $management->canManageEvent($viewer, $event);

        if (! $isDiscoverable && ! $isAuthorizedManager) {
            return $this->notFound();
        }

        $storedImage = $this->resolveStoredImage($image);

        if ($storedImage === null) {
            return $this->notFound();
        }

        [$diskName, $path] = $storedImage;
        $disk = Storage::disk($diskName);
        $mimeType = $disk->mimeType($path);
        $extension = match ($mimeType) {
            'image/jpeg' => 'jpg',
            'image/png' => 'png',
            'image/webp' => 'webp',
            default => null,
        };

        if ($extension === null) {
            return $this->notFound();
        }

        return response()->stream(function () use ($disk, $path): void {
            $stream = $disk->readStream($path);

            if (! is_resource($stream)) {
                return;
            }

            try {
                fpassthru($stream);
            } finally {
                fclose($stream);
            }
        }, 200, $this->noStoreHeaders() + [
            'Content-Type' => $mimeType,
            'Content-Disposition' => 'inline; filename="event-poster.'.$extension.'"',
            'X-Content-Type-Options' => 'nosniff',
        ]);
    }

    /**
     * @return array{0: string, 1: string}
     */
    private function resolveStoredImage(EventImage $image): ?array
    {
        $path = $image->image_path;
        $eventId = $image->event_id;
        $privateDirectory = 'event-posters/'.$eventId;
        $extension = pathinfo($path, PATHINFO_EXTENSION);
        $fileName = pathinfo($path, PATHINFO_FILENAME);

        if (dirname($path) === $privateDirectory
            && Str::isUuid($fileName)
            && in_array(strtolower($extension), ['jpg', 'png', 'webp'], true)
            && Storage::disk('local')->exists($path)) {
            return ['local', $path];
        }

        if (str_starts_with($path, 'event-posters/') || ! $this->isSafeLegacyPath($path)) {
            return null;
        }

        if (! Storage::disk('public')->exists($path)) {
            return null;
        }

        return ['public', $path];
    }

    private function notFound(): Response
    {
        return response('', 404, $this->noStoreHeaders());
    }

    /**
     * @return array<string, string>
     */
    private function noStoreHeaders(): array
    {
        return [
            'Cache-Control' => 'private, no-store, max-age=0',
            'Pragma' => 'no-cache',
            'Expires' => '0',
        ];
    }

    private function isSafeLegacyPath(string $path): bool
    {
        if ($path === '' || str_contains($path, '\\') || str_contains($path, "\0") || str_starts_with($path, '/')) {
            return false;
        }

        foreach (explode('/', $path) as $segment) {
            if ($segment === '' || $segment === '.' || $segment === '..') {
                return false;
            }
        }

        return preg_match('/\A[a-zA-Z0-9][a-zA-Z0-9._\/-]*\z/', $path) === 1;
    }
}
