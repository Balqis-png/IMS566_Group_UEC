<?php

namespace App\Services;

use App\Models\AuditLog;
use App\Models\Event;
use App\Models\EventApproval;
use App\Models\EventImage;
use App\Models\User;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use RuntimeException;
use Symfony\Component\HttpKernel\Exception\ConflictHttpException;
use Throwable;

class EventMutationService
{
    public function __construct(
        private EventManagementService $management,
        private EventTimezoneService $timezones,
    ) {}

    /**
     * @param  array<string, mixed>  $attributes
     * @return array{event: Event, poster_cleanup_failed: bool}
     */
    public function updateEvent(
        User $user,
        int $eventId,
        array $attributes,
        string $posterAction,
        ?UploadedFile $poster,
        ?string $posterCaption,
        ?string $ipAddress,
        ?string $userAgent
    ): array {
        $storedPath = null;
        $oldPosterPath = null;
        $event = null;

        try {
            $event = DB::transaction(function () use (
                $user,
                $eventId,
                $attributes,
                $posterAction,
                $poster,
                $posterCaption,
                $ipAddress,
                $userAgent,
                &$storedPath,
                &$oldPosterPath,
            ): Event {
                $authorized = $this->management->branchListing($user);
                $event = $authorized['events']->whereKey($eventId)->lockForUpdate()->firstOrFail();

                if (! $this->management->canEditEvent($user, $event)) {
                    throw new ConflictHttpException('This event can no longer be edited.');
                }

                $currentImage = $event->images()
                    ->orderByDesc('is_banner')
                    ->orderBy('sort_order')
                    ->orderBy('id')
                    ->first();
                $imageForAudit = $currentImage;
                $oldValues = $this->auditEventValues($event, $currentImage);
                $wasApproved = $event->approval_status === 'approved';
                $directlyRepublished = $wasApproved && $this->management->canDirectPublishEvents($user);
                $workflowReopenedFrom = ! $directlyRepublished
                    && in_array($event->approval_status, ['approved', 'rejected'], true)
                    ? $event->approval_status
                    : null;

                $event->fill([
                    'title' => $attributes['title'],
                    'description' => $attributes['description'],
                    'category_id' => $attributes['category_id'],
                    'campus_id' => $attributes['campus_id'] ?? null,
                    'venue' => $attributes['venue'],
                    'start_datetime' => $this->timezones->fromLocalInput($attributes['start_datetime']),
                    'end_datetime' => $this->timezones->fromLocalInput($attributes['end_datetime']),
                    'registration_deadline' => filled($attributes['registration_deadline'] ?? null)
                        ? $this->timezones->fromLocalInput($attributes['registration_deadline'])
                        : null,
                    'capacity' => filled($attributes['capacity'] ?? null) ? (int) $attributes['capacity'] : null,
                    'visibility' => $attributes['visibility'],
                ]);

                $eventFieldsChanged = $event->isDirty([
                    'title',
                    'description',
                    'category_id',
                    'campus_id',
                    'venue',
                    'start_datetime',
                    'end_datetime',
                    'registration_deadline',
                    'capacity',
                    'visibility',
                ]);
                $posterChanged = false;

                if ($posterAction === 'replace' && $poster !== null) {
                    $storedPath = $this->storePoster($event, $poster);
                    $oldPosterPath = $currentImage?->image_path;
                    $posterChanged = true;
                } elseif ($posterAction === 'remove' && $currentImage !== null) {
                    $oldPosterPath = $currentImage->image_path;
                    $currentImage->delete();
                    $imageForAudit = null;
                    $posterChanged = true;
                } elseif ($posterAction === 'keep' && $currentImage !== null) {
                    $currentImage->caption = filled($posterCaption) ? trim((string) $posterCaption) : null;
                    $posterChanged = $currentImage->isDirty('caption');
                }

                if (! $eventFieldsChanged && ! $posterChanged) {
                    return $event;
                }

                if ($posterAction === 'replace' && $storedPath !== null) {
                    $caption = filled($posterCaption) ? trim((string) $posterCaption) : null;

                    if ($currentImage === null) {
                        $imageForAudit = $event->images()->create([
                            'image_path' => $storedPath,
                            'caption' => $caption,
                            'is_banner' => true,
                            'sort_order' => 0,
                        ]);
                    } else {
                        $currentImage->image_path = $storedPath;
                        $currentImage->caption = $caption;
                        $currentImage->save();
                        $imageForAudit = $currentImage;
                    }
                } elseif ($posterAction === 'keep' && $currentImage !== null && $posterChanged) {
                    $currentImage->save();
                }

                if ($wasApproved) {
                    if ($directlyRepublished) {
                        $event->status = 'published';
                        $event->approval_status = 'approved';
                        $event->approved_by = $user->id;
                        $event->approved_at = now();
                    } else {
                        $event->status = 'draft';
                        $event->approval_status = 'pending';
                        $event->approved_by = null;
                        $event->approved_at = null;
                    }
                }

                $event->save();

                if ($directlyRepublished) {
                    EventApproval::query()->create([
                        'event_id' => $event->id,
                        'reviewed_by' => $user->id,
                        'action' => 'approved',
                        'remarks' => 'Republished directly by the authorized branch head after an event update.',
                    ]);
                }

                $newValues = $this->auditEventValues($event, $imageForAudit);
                $newValues['poster_action'] = $posterAction;
                $newValues['approval_invalidated'] = $wasApproved && ! $directlyRepublished;
                $newValues['directly_republished'] = $directlyRepublished;

                if ($workflowReopenedFrom !== null) {
                    $newValues['workflow_reopened_from'] = $workflowReopenedFrom;
                }

                AuditLog::query()->create([
                    'user_id' => $user->id,
                    'action' => 'event.material_updated',
                    'auditable_type' => Event::class,
                    'auditable_id' => $event->id,
                    'old_values' => $oldValues,
                    'new_values' => $newValues,
                    'ip_address' => $ipAddress,
                    'user_agent' => $userAgent === null ? null : mb_substr($userAgent, 0, 255),
                ]);

                return $event;
            });
        } catch (Throwable $exception) {
            if ($storedPath !== null) {
                $this->deleteStoredPoster($storedPath, $eventId);
            }

            throw $exception;
        }

        $posterCleanupFailed = false;

        if ($oldPosterPath !== null) {
            try {
                $posterCleanupFailed = ! $this->deleteUnreferencedPrivatePoster($oldPosterPath, $eventId);
            } catch (Throwable) {
                Log::warning('An event poster could not be checked for cleanup.', ['event_id' => $eventId]);
                $posterCleanupFailed = true;
            }
        }

        return [
            'event' => $event->load(['images']),
            'poster_cleanup_failed' => $posterCleanupFailed,
        ];
    }

    public function softDeleteDraft(User $user, int $eventId, ?string $ipAddress, ?string $userAgent): void
    {
        DB::transaction(function () use ($user, $eventId, $ipAddress, $userAgent): void {
            $authorized = $this->management->branchListing($user);
            $event = $authorized['events']->whereKey($eventId)->lockForUpdate()->firstOrFail();

            abort_unless($this->management->isAuthorizedEventEditor($user, $event), 403);

            if (! $this->management->canDeleteEvent($user, $event)) {
                throw new ConflictHttpException('Only your unsubmitted draft without participant activity can be deleted.');
            }

            AuditLog::query()->create([
                'user_id' => $user->id,
                'action' => 'event.soft_deleted',
                'auditable_type' => Event::class,
                'auditable_id' => $event->id,
                'old_values' => [
                    'title' => $event->title,
                    'status' => $event->status,
                    'approval_status' => $event->approval_status,
                    'visibility' => $event->visibility,
                    'has_poster' => $event->images()->exists(),
                ],
                'new_values' => ['deleted' => true],
                'ip_address' => $ipAddress,
                'user_agent' => $userAgent === null ? null : mb_substr($userAgent, 0, 255),
            ]);

            $event->delete();
        });
    }

    private function storePoster(Event $event, UploadedFile $poster): string
    {
        $imageInfo = @getimagesize($poster->getRealPath());
        $extension = match ($imageInfo['mime'] ?? null) {
            'image/jpeg' => 'jpg',
            'image/png' => 'png',
            'image/webp' => 'webp',
            default => throw new RuntimeException('Unsupported poster content.'),
        };
        $directory = 'event-posters/'.$event->id;
        $fileName = Str::lower((string) Str::uuid()).'.'.$extension;
        $path = $directory.'/'.$fileName;

        if (! Storage::disk('local')->putFileAs($directory, $poster, $fileName)) {
            throw new RuntimeException('Poster storage failed.');
        }

        return $path;
    }

    private function deleteUnreferencedPrivatePoster(string $path, int $eventId): bool
    {
        if (! $this->isPrivatePosterPath($path, $eventId)
            || EventImage::query()->where('image_path', $path)->exists()) {
            return true;
        }

        return $this->deleteStoredPoster($path, $eventId);
    }

    private function deleteStoredPoster(string $path, int $eventId): bool
    {
        if (! $this->isPrivatePosterPath($path, $eventId)) {
            return true;
        }

        try {
            if (! Storage::disk('local')->exists($path)) {
                return true;
            }

            $deleted = Storage::disk('local')->delete($path);

            if (! $deleted) {
                Log::warning('An event poster could not be cleaned up.', ['event_id' => $eventId]);
            }

            return $deleted;
        } catch (Throwable) {
            Log::warning('An event poster could not be cleaned up.', ['event_id' => $eventId]);

            return false;
        }
    }

    private function isPrivatePosterPath(string $path, int $eventId): bool
    {
        return dirname($path) === 'event-posters/'.$eventId
            && preg_match('/\A[a-f0-9-]{36}\.(jpg|png|webp)\z/i', basename($path)) === 1;
    }

    /**
     * @return array<string, mixed>
     */
    private function auditEventValues(Event $event, ?EventImage $image): array
    {
        return [
            'title' => $event->title,
            'description' => $event->description,
            'category_id' => $event->category_id,
            'campus_id' => $event->campus_id,
            'venue' => $event->venue,
            'start_datetime' => $event->getRawOriginal('start_datetime'),
            'end_datetime' => $event->getRawOriginal('end_datetime'),
            'registration_deadline' => $event->getRawOriginal('registration_deadline'),
            'capacity' => $event->capacity,
            'visibility' => $event->visibility,
            'status' => $event->status,
            'approval_status' => $event->approval_status,
            'has_poster' => $image !== null,
            'poster_caption' => $image?->caption,
        ];
    }
}
