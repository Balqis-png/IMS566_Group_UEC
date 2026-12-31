<?php

namespace App\Services;

use App\Models\AuditLog;
use App\Models\Event;
use App\Models\EventImage;
use App\Models\User;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Throwable;

class EventCreationService
{
    public function __construct(private EventTimezoneService $timezones) {}

    /**
     * @param  array<string, mixed>  $attributes
     */
    public function createDraft(
        User $user,
        array $attributes,
        ?UploadedFile $poster,
        ?string $posterCaption,
        ?string $ipAddress,
        ?string $userAgent
    ): ?Event {
        $management = app(EventManagementService::class);
        $branch = $management->organizerBranch($user);
        $isDirectPublish = $management->canDirectPublishEvents($user);
        $storedPath = null;

        try {
            return DB::transaction(function () use ($user, $branch, $attributes, $poster, $posterCaption, $ipAddress, $userAgent, $isDirectPublish, &$storedPath): Event {
                $publishedAt = $isDirectPublish ? now() : null;
                $event = Event::query()->create([
                    'branch_id' => $branch->id,
                    'campus_id' => $attributes['campus_id'] ?? null,
                    'category_id' => $attributes['category_id'],
                    'created_by' => $user->id,
                    'title' => $attributes['title'],
                    'slug' => $this->uniqueSlug($attributes['title']),
                    'description' => $attributes['description'],
                    'venue' => $attributes['venue'],
                    'start_datetime' => $this->timezones->fromLocalInput($attributes['start_datetime']),
                    'end_datetime' => $this->timezones->fromLocalInput($attributes['end_datetime']),
                    'registration_deadline' => filled($attributes['registration_deadline'] ?? null)
                        ? $this->timezones->fromLocalInput($attributes['registration_deadline'])
                        : null,
                    'capacity' => filled($attributes['capacity'] ?? null) ? (int) $attributes['capacity'] : null,
                    'visibility' => $attributes['visibility'],
                    'status' => $isDirectPublish ? 'published' : 'draft',
                    'approval_status' => $isDirectPublish ? 'approved' : 'pending',
                    'approved_by' => $isDirectPublish ? $user->id : null,
                    'approved_at' => $publishedAt,
                ]);

                if ($poster !== null) {
                    $imageInfo = @getimagesize($poster->getRealPath());
                    $extension = match ($imageInfo['mime'] ?? null) {
                        'image/jpeg' => 'jpg',
                        'image/png' => 'png',
                        'image/webp' => 'webp',
                        default => throw new \RuntimeException('Unsupported poster content.'),
                    };
                    $directory = 'event-posters/'.$event->id;
                    $fileName = Str::lower((string) Str::uuid()).'.'.$extension;
                    $storedPath = $directory.'/'.$fileName;

                    if (! Storage::disk('local')->putFileAs($directory, $poster, $fileName)) {
                        throw new \RuntimeException('Poster storage failed.');
                    }

                    EventImage::query()->create([
                        'event_id' => $event->id,
                        'image_path' => $storedPath,
                        'caption' => filled($posterCaption) ? $posterCaption : null,
                    ]);
                }

                if ($isDirectPublish) {
                    $event->approvals()->create([
                        'reviewed_by' => $user->id,
                        'action' => 'approved',
                        'remarks' => 'Published directly by the authorized branch head at creation.',
                    ]);
                }

                AuditLog::query()->create([
                    'user_id' => $user->id,
                    'action' => $isDirectPublish ? 'event.direct_published' : 'event.draft_created',
                    'auditable_type' => Event::class,
                    'auditable_id' => $event->id,
                    'old_values' => null,
                    'new_values' => [
                        'status' => $event->status,
                        'approval_status' => $event->approval_status,
                        'visibility' => $event->visibility,
                        'has_poster' => $poster !== null,
                        'direct_publish' => $isDirectPublish,
                    ],
                    'ip_address' => $ipAddress,
                    'user_agent' => $userAgent === null ? null : mb_substr($userAgent, 0, 255),
                ]);

                return $event;
            });
        } catch (Throwable) {
            if ($storedPath !== null) {
                Storage::disk('local')->delete($storedPath);
            }

            Log::warning('Event draft creation failed.');

            return null;
        }
    }

    private function uniqueSlug(string $title): string
    {
        $base = Str::limit(Str::slug($title), 175, '');
        $base = $base !== '' ? $base : 'event';
        $slug = $base.'-'.Str::lower((string) Str::uuid());

        while (Event::withTrashed()->where('slug', $slug)->exists()) {
            $slug = $base.'-'.Str::lower((string) Str::uuid());
        }

        return $slug;
    }
}
