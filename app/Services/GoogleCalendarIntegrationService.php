<?php

namespace App\Services;

use App\Models\CalendarEventSync;
use App\Models\Event;
use App\Models\GoogleCalendarConnection;
use App\Models\User;
use Illuminate\Database\Eloquent\ModelNotFoundException;
use Illuminate\Http\Client\ConnectionException;
use Illuminate\Http\Client\Response;
use Illuminate\Http\RedirectResponse;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Str;
use Laravel\Socialite\Facades\Socialite;

class GoogleCalendarIntegrationService
{
    private const CALENDAR_SCOPE = 'https://www.googleapis.com/auth/calendar.events.owned';

    public function __construct(
        private EventDiscoveryService $discovery,
        private EventRegistrationService $eligibility,
        private EventTimezoneService $timezones,
    ) {}

    public function connectionFor(?User $user): ?GoogleCalendarConnection
    {
        if ($user === null || $this->eligibility->participantTypeFor($user) === null) {
            return null;
        }

        return GoogleCalendarConnection::query()->where('user_id', $user->id)->first();
    }

    public function oauthConfigured(): bool
    {
        return filled(config('services.google.client_id')) && filled(config('services.google.client_secret'));
    }

    public function redirect(User $user): RedirectResponse
    {
        $this->assertEligibleParticipant($user);
        abort_unless($this->oauthConfigured(), 503, 'Google Calendar connection is not configured yet.');

        $googleProvider = Socialite::driver('google');
        $googleProvider->redirectUrl(route('calendar.google.callback'));
        $googleProvider->setScopes(['openid', 'email', self::CALENDAR_SCOPE]);
        $googleProvider->with([
            'access_type' => 'offline',
            'include_granted_scopes' => 'true',
            'login_hint' => $user->email,
            'prompt' => 'consent select_account',
        ]);

        return $googleProvider->redirect();
    }

    public function completeConnection(User $user): bool
    {
        $this->assertEligibleParticipant($user);
        $googleProvider = Socialite::driver('google');
        $googleProvider->redirectUrl(route('calendar.google.callback'));
        $googleProvider->setScopes(['openid', 'email', self::CALENDAR_SCOPE]);
        $googleUser = $googleProvider->user();
        $googleEmail = Str::lower(trim((string) $googleUser->getEmail()));
        $rawUser = $googleUser->getRaw();
        $verified = filter_var($rawUser['verified_email'] ?? $rawUser['email_verified'] ?? false, FILTER_VALIDATE_BOOLEAN);

        if (! $verified || ! filter_var($googleEmail, FILTER_VALIDATE_EMAIL)
            || ! hash_equals(Str::lower($user->email), $googleEmail)
            || ! in_array(self::CALENDAR_SCOPE, $googleUser->approvedScopes, true)) {
            return false;
        }

        $accessToken = (string) $googleUser->token;

        if ($accessToken === '') {
            return false;
        }

        DB::transaction(function () use ($user, $googleEmail, $googleUser, $accessToken): void {
            User::query()->whereKey($user->id)->lockForUpdate()->firstOrFail();
            $connection = GoogleCalendarConnection::query()->where('user_id', $user->id)->lockForUpdate()->first();
            $refreshToken = $googleUser->refreshToken ?: $connection?->refresh_token;

            if ($connection === null) {
                $connection = new GoogleCalendarConnection;
                $connection->user_id = $user->id;
                $connection->google_email = $googleEmail;
                $connection->calendar_id = 'primary';
            }

            $connection->google_email = $googleEmail;
            $connection->access_token = $accessToken;
            $connection->refresh_token = $refreshToken;
            $connection->token_expires_at = $googleUser->expiresIn === null
                ? null
                : $this->timezones->nowUtc()->addSeconds((int) $googleUser->expiresIn);
            $connection->is_sync_enabled = true;
            $connection->save();
        }, attempts: 3);

        return true;
    }

    /**
     * @return array{success: bool, message: string, updated: bool}
     */
    public function syncEvent(User $user, int $eventId): array
    {
        $this->assertEligibleParticipant($user);
        $event = $this->discovery->queryFor($user)->whereKey($eventId)->firstOrFail();

        if ($event->status === 'cancelled') {
            throw (new ModelNotFoundException)->setModel(Event::class, [$eventId]);
        }

        return DB::transaction(function () use ($user, $event): array {
            $connection = GoogleCalendarConnection::query()
                ->where('user_id', $user->id)
                ->lockForUpdate()
                ->firstOrFail();
            $sync = CalendarEventSync::query()
                ->where('user_id', $user->id)
                ->where('event_id', $event->id)
                ->lockForUpdate()
                ->first();
            $googleEventId = $sync?->google_event_id ?: hash('sha256', 'UEC:'.$user->id.':'.$event->id);
            $accessToken = $this->accessToken($connection);

            if ($accessToken === null || ! $connection->is_sync_enabled) {
                $this->saveSync($user, $event, $googleEventId, 'failed');

                return [
                    'success' => false,
                    'message' => 'Reconnect Google Calendar before syncing this event.',
                    'updated' => $sync !== null,
                ];
            }

            try {
                $response = $sync === null
                    ? $this->insertEvent($connection, $accessToken, $event, $googleEventId)
                    : $this->updateEvent($connection, $accessToken, $event, $googleEventId);

                if ($response->status() === 401) {
                    $accessToken = $this->refreshAccessToken($connection);
                    $response = $accessToken === null
                        ? $response
                        : ($sync === null
                            ? $this->insertEvent($connection, $accessToken, $event, $googleEventId)
                            : $this->updateEvent($connection, $accessToken, $event, $googleEventId));
                }

                if ($sync === null && $response->status() === 409) {
                    $response = $this->updateEvent($connection, $accessToken, $event, $googleEventId);
                } elseif ($sync !== null && $response->status() === 404) {
                    $response = $this->insertEvent($connection, $accessToken, $event, $googleEventId);

                    if ($response->status() === 409) {
                        $response = $this->updateEvent($connection, $accessToken, $event, $googleEventId);
                    }
                }
            } catch (ConnectionException) {
                $this->saveSync($user, $event, $googleEventId, 'failed');

                return [
                    'success' => false,
                    'message' => 'Google Calendar did not respond. Please try syncing again.',
                    'updated' => $sync !== null,
                ];
            }

            if (! $response->successful()) {
                $this->saveSync($user, $event, $googleEventId, 'failed');

                return [
                    'success' => false,
                    'message' => 'Google Calendar could not save this event. Please reconnect or try again.',
                    'updated' => $sync !== null,
                ];
            }

            $this->saveSync($user, $event, $googleEventId, 'synced');

            return [
                'success' => true,
                'message' => $sync === null
                    ? 'Event added to your Google Calendar.'
                    : 'Your Google Calendar event was updated.',
                'updated' => $sync !== null,
            ];
        }, attempts: 3);
    }

    public function disconnect(User $user): bool
    {
        $connection = GoogleCalendarConnection::query()->where('user_id', $user->id)->first();

        if ($connection === null) {
            return true;
        }

        $token = $connection->refresh_token ?: $connection->access_token;
        $revoked = false;

        try {
            $response = Http::asForm()
                ->acceptJson()
                ->connectTimeout(3)
                ->timeout(10)
                ->post('https://oauth2.googleapis.com/revoke', ['token' => $token]);
            $revoked = $response->successful();
        } catch (ConnectionException) {
            $revoked = false;
        }

        GoogleCalendarConnection::query()->where('user_id', $user->id)->delete();

        return $revoked;
    }

    private function assertEligibleParticipant(User $user): void
    {
        abort_if($this->eligibility->participantTypeFor($user) === null, 403);
    }

    private function accessToken(GoogleCalendarConnection $connection): ?string
    {
        $expiresAt = $connection->token_expires_at;

        if ($connection->access_token !== null
            && ($expiresAt === null || $expiresAt->greaterThan($this->timezones->nowUtc()->addMinute()))) {
            return $connection->access_token;
        }

        return $this->refreshAccessToken($connection);
    }

    private function refreshAccessToken(GoogleCalendarConnection $connection): ?string
    {
        if (blank($connection->refresh_token)) {
            return null;
        }

        try {
            $response = Http::asForm()
                ->acceptJson()
                ->connectTimeout(3)
                ->timeout(10)
                ->post('https://oauth2.googleapis.com/token', [
                    'client_id' => config('services.google.client_id'),
                    'client_secret' => config('services.google.client_secret'),
                    'grant_type' => 'refresh_token',
                    'refresh_token' => $connection->refresh_token,
                ]);
        } catch (ConnectionException) {
            return null;
        }

        $accessToken = $response->json('access_token');

        if (! $response->successful() || ! is_string($accessToken) || $accessToken === '') {
            if ($response->json('error') === 'invalid_grant') {
                $connection->is_sync_enabled = false;
                $connection->save();
            }

            return null;
        }

        $connection->access_token = $accessToken;
        $connection->refresh_token = $response->json('refresh_token') ?: $connection->refresh_token;
        $connection->token_expires_at = $this->timezones->nowUtc()->addSeconds(max(60, (int) $response->json('expires_in', 3600)));
        $connection->save();

        return $accessToken;
    }

    private function insertEvent(
        GoogleCalendarConnection $connection,
        string $accessToken,
        Event $event,
        string $googleEventId,
    ): Response {
        return Http::withToken($accessToken)
            ->acceptJson()
            ->asJson()
            ->connectTimeout(3)
            ->timeout(10)
            ->post($this->eventsUrl($connection), $this->googleEventPayload($event, $googleEventId));
    }

    private function updateEvent(
        GoogleCalendarConnection $connection,
        string $accessToken,
        Event $event,
        string $googleEventId,
    ): Response {
        return Http::withToken($accessToken)
            ->acceptJson()
            ->asJson()
            ->connectTimeout(3)
            ->timeout(10)
            ->put($this->eventsUrl($connection).'/'.rawurlencode($googleEventId), $this->googleEventPayload($event, $googleEventId));
    }

    private function eventsUrl(GoogleCalendarConnection $connection): string
    {
        return 'https://www.googleapis.com/calendar/v3/calendars/'.rawurlencode($connection->calendar_id).'/events';
    }

    /**
     * @return array{id: string, summary: string, location: ?string, description: string, start: array{dateTime: string, timeZone: string}, end: array{dateTime: string, timeZone: string}, extendedProperties: array{private: array{uecEventId: string}}}
     */
    private function googleEventPayload(Event $event, string $googleEventId): array
    {
        $details = trim(strip_tags((string) $event->description));
        $details .= ($details !== '' ? "\n\n" : '').'View UEC event: '.route('events.show', $event);

        return [
            'id' => $googleEventId,
            'summary' => $event->title,
            'location' => $event->venue,
            'description' => Str::limit($details, 7000),
            'start' => [
                'dateTime' => $this->timezones->toMalaysiaTime($event->start_datetime)?->format('Y-m-d\\TH:i:sP'),
                'timeZone' => EventTimezoneService::USER_TIMEZONE,
            ],
            'end' => [
                'dateTime' => $this->timezones->toMalaysiaTime($event->end_datetime)?->format('Y-m-d\\TH:i:sP'),
                'timeZone' => EventTimezoneService::USER_TIMEZONE,
            ],
            'extendedProperties' => [
                'private' => ['uecEventId' => (string) $event->id],
            ],
        ];
    }

    private function saveSync(User $user, Event $event, string $googleEventId, string $status): void
    {
        CalendarEventSync::query()->updateOrCreate(
            ['user_id' => $user->id, 'event_id' => $event->id],
            [
                'google_event_id' => $googleEventId,
                'sync_status' => $status,
                'last_synced_at' => $this->timezones->nowUtc(),
            ],
        );
    }
}
