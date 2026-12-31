<?php

namespace Tests\Feature;

use App\Models\CalendarEventSync;
use App\Models\Event;
use App\Models\GoogleCalendarConnection;
use App\Models\Role;
use App\Models\User;
use App\Services\GoogleCalendarIntegrationService;
use Database\Factories\EventFactory;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Http;
use Laravel\Socialite\Facades\Socialite;
use Laravel\Socialite\Two\User as SocialiteUser;
use Tests\TestCase;

class Phase9CalendarTest extends TestCase
{
    use RefreshDatabase;

    public function test_tests_use_isolated_sqlite_memory_database(): void
    {
        $this->assertSame('sqlite', config('database.default'));
        $this->assertSame(':memory:', config('database.connections.sqlite.database'));
    }

    public function test_calendar_page_has_filters_and_role_appropriate_google_controls(): void
    {
        $public = $this->publishedEvent('Calendar public event');
        $this->publishedEvent('Calendar UiTM event', ['visibility' => 'uitm_only']);
        $student = $this->userWithRole('uitm_student', ['email' => 'calendar@student.uitm.edu.my']);

        $this->get(route('calendar.index'))
            ->assertOk()
            ->assertSee('UEC Event Calendar')
            ->assertSee('All available states')
            ->assertDontSee('Connect Google Calendar');

        config(['services.google.client_id' => 'test-client', 'services.google.client_secret' => 'test-secret']);
        $this->actingAs($student)->get(route('calendar.index'))
            ->assertOk()
            ->assertSee('Connect Google Calendar')
            ->assertViewHas('allowedVisibilities', ['public', 'uitm_only', 'public_uitm']);

        $admin = $this->userWithRole('system_admin', ['email' => 'admin@example.test']);
        $this->actingAs($admin)->get(route('calendar.index'))
            ->assertOk()
            ->assertDontSee('Connect Google Calendar')
            ->assertViewHas('allowedVisibilities', ['public', 'public_uitm']);
        $this->assertNotNull($public->id);
    }

    public function test_calendar_feed_returns_only_discoverable_events_for_guest_and_uitm_participant(): void
    {
        $public = $this->publishedEvent('Calendar public marker');
        $publicAndUiTm = $this->publishedEvent('Calendar public and UiTM marker', ['visibility' => 'public_uitm']);
        $uitm = $this->publishedEvent('Calendar UiTM marker', ['visibility' => 'uitm_only']);
        $branch = $this->publishedEvent('Calendar branch marker', ['visibility' => 'branch_only']);
        $pending = $this->publishedEvent('Calendar pending marker', ['approval_status' => 'pending']);
        $cancelled = $this->publishedEvent('Calendar cancelled marker', ['status' => 'cancelled']);
        $start = now('UTC')->subDay()->toIso8601String();
        $end = now('UTC')->addDays(30)->toIso8601String();

        $guestResponse = $this->getJson(route('calendar.events', compact('start', 'end')))
            ->assertOk()
            ->assertHeader('Cache-Control', 'max-age=0, no-store, private');
        $guestTitles = collect($guestResponse->json())->pluck('title')->all();
        $this->assertContains($public->title, $guestTitles);
        $this->assertContains($publicAndUiTm->title, $guestTitles);
        $this->assertSame('Public & UiTM', collect($guestResponse->json())->firstWhere('title', $publicAndUiTm->title)['extendedProps']['visibility']);
        $this->assertNotContains($uitm->title, $guestTitles);
        $this->assertNotContains($branch->title, $guestTitles);
        $this->assertNotContains($pending->title, $guestTitles);
        $this->assertNotContains($cancelled->title, $guestTitles);

        $student = $this->userWithRole('uitm_student', ['email' => 'calendar@student.uitm.edu.my']);
        $participantTitles = collect($this->actingAs($student)
            ->getJson(route('calendar.events', compact('start', 'end')))->assertOk()->json())->pluck('title')->all();
        $this->assertContains($public->title, $participantTitles);
        $this->assertContains($publicAndUiTm->title, $participantTitles);
        $this->assertContains($uitm->title, $participantTitles);
        $this->assertNotContains($branch->title, $participantTitles);
    }

    public function test_unverified_inactive_and_management_users_do_not_receive_uitm_only_events(): void
    {
        $this->publishedEvent('Calendar restricted marker', ['visibility' => 'uitm_only']);
        $start = now('UTC')->subDay()->toIso8601String();
        $end = now('UTC')->addDays(30)->toIso8601String();

        foreach ([
            $this->userWithRole('uitm_student', ['email' => 'unverified@student.uitm.edu.my', 'email_verified_at' => null]),
            $this->userWithRole('uitm_student', ['email' => 'inactive@student.uitm.edu.my', 'is_active' => false]),
            $this->userWithRole('system_admin', ['email' => 'admin@example.test']),
        ] as $user) {
            $response = $this->actingAs($user)->getJson(route('calendar.events', compact('start', 'end')))->assertOk();
            $this->assertSame([], $response->json());
        }
    }

    public function test_calendar_filter_values_and_date_ranges_are_validated(): void
    {
        $this->getJson(route('calendar.events', [
            'start' => now()->toIso8601String(),
            'end' => now()->addDays(94)->toIso8601String(),
            'visibility' => 'branch_only',
        ]))->assertUnprocessable();

        $this->getJson(route('calendar.events', [
            'start' => '2027-99-99T99:99:99Z',
            'end' => '2027-10-10T00:00:00Z',
        ]))->assertUnprocessable();
    }

    public function test_ics_export_is_authorized_and_uses_utc_with_escaped_content(): void
    {
        $public = $this->publishedEvent('Safe, Calendar Event', ['description' => "Line one;\nLine two"]);
        $restricted = $this->publishedEvent('Secret ICS marker', ['visibility' => 'uitm_only']);

        $this->get(route('calendar.events.ics', $public))->assertOk()
            ->assertHeader('Content-Type', 'text/calendar; charset=utf-8')
            ->assertSee('SUMMARY:Safe\\, Calendar Event', false)
            ->assertSee('DESCRIPTION:Line one\\;\\nLine two', false)
            ->assertSee('DTSTART:');
        $this->get(route('calendar.events.ics', $restricted))->assertNotFound();

        $student = $this->userWithRole('uitm_student', ['email' => 'ics@student.uitm.edu.my']);
        $this->actingAs($student)->get(route('calendar.events.ics', $restricted))->assertOk();
    }

    public function test_calendar_event_feed_contains_myt_offsets_safe_colors_and_only_authorized_actions(): void
    {
        $event = $this->publishedEvent('MYT feed event', [
            'start_datetime' => now('UTC')->addDays(2)->setTime(4, 0),
            'end_datetime' => now('UTC')->addDays(2)->setTime(6, 0),
        ]);
        $start = now('UTC')->toIso8601String();
        $end = now('UTC')->addDays(5)->toIso8601String();
        $student = $this->userWithRole('uitm_student', ['email' => 'calendar@student.uitm.edu.my']);
        $connection = GoogleCalendarConnection::query()->create([
            'user_id' => $student->id,
            'google_email' => $student->email,
            'calendar_id' => 'primary',
            'access_token' => 'encrypted-access-value',
            'refresh_token' => 'encrypted-refresh-value',
            'token_expires_at' => now()->addHour(),
            'is_sync_enabled' => true,
        ]);

        $response = $this->actingAs($student)->getJson(route('calendar.events', compact('start', 'end')))->assertOk();
        $calendarEvent = collect($response->json())->firstWhere('id', (string) $event->id);
        $this->assertStringEndsWith('12:00:00', $calendarEvent['start']);
        $this->assertStringEndsWith('14:00:00', $calendarEvent['end']);
        $this->assertStringContainsString('12:00 PM MYT', $calendarEvent['extendedProps']['startLabel']);
        $this->assertMatchesRegularExpression('/\A#[A-F0-9]{6}\z/', $calendarEvent['backgroundColor']);
        $this->assertNotNull($calendarEvent['extendedProps']['syncUrl']);
        $this->assertStringContainsString('ctz=Asia%2FKuala_Lumpur', $calendarEvent['extendedProps']['googleCalendarUrl']);
        $this->assertStringContainsString(route('calendar.events.ics', $event), $calendarEvent['extendedProps']['icsUrl']);
        $this->assertNotSame('encrypted-access-value', $connection->getRawOriginal('access_token'));
    }

    public function test_google_calendar_connect_rejects_management_roles_and_requires_verified_same_account(): void
    {
        $admin = $this->userWithRole('system_admin', ['email' => 'admin@example.test']);
        $this->actingAs($admin)->get(route('calendar.google.redirect'))->assertForbidden();

        $student = $this->userWithRole('uitm_student', ['email' => 'connect@student.uitm.edu.my']);
        Socialite::fake('google', SocialiteUser::fake([
            'email' => 'other@student.uitm.edu.my',
            'verified_email' => true,
        ]));
        $this->actingAs($student)->get(route('calendar.google.callback'))
            ->assertRedirect(route('calendar.index'))
            ->assertSessionHas('calendar_error');
        $this->assertDatabaseMissing('google_calendar_connections', ['user_id' => $student->id]);
    }

    public function test_google_calendar_connect_stores_tokens_encrypted_and_preserves_existing_refresh_token(): void
    {
        $student = $this->userWithRole('uitm_student', ['email' => 'connect@student.uitm.edu.my']);
        $connection = GoogleCalendarConnection::query()->create([
            'user_id' => $student->id,
            'google_email' => $student->email,
            'calendar_id' => 'primary',
            'access_token' => 'old-access',
            'refresh_token' => 'existing-refresh',
            'is_sync_enabled' => true,
        ]);
        Socialite::fake('google', SocialiteUser::fake([
            'email' => $student->email,
            'verified_email' => true,
            'token' => 'new-access',
            'refreshToken' => null,
            'approvedScopes' => ['https://www.googleapis.com/auth/calendar.events.owned'],
        ]));

        $this->assertTrue(app(GoogleCalendarIntegrationService::class)->completeConnection($student));
        $connection->refresh();
        $this->assertSame('new-access', $connection->access_token);
        $this->assertSame('existing-refresh', $connection->refresh_token);
        $this->assertNotSame('new-access', $connection->getRawOriginal('access_token'));
    }

    public function test_expired_google_access_token_is_refreshed_before_event_sync(): void
    {
        Http::preventStrayRequests();
        Http::fake([
            'https://oauth2.googleapis.com/token' => Http::response([
                'access_token' => 'refreshed-access-token',
                'expires_in' => 3600,
            ]),
            'https://www.googleapis.com/calendar/v3/calendars/*/events*' => Http::response(['id' => 'uec-event-id']),
        ]);
        $student = $this->userWithRole('uitm_student', ['email' => 'expired-token@student.uitm.edu.my']);
        $connection = GoogleCalendarConnection::query()->create([
            'user_id' => $student->id,
            'google_email' => $student->email,
            'calendar_id' => 'primary',
            'access_token' => 'expired-access-token',
            'refresh_token' => 'valid-refresh-token',
            'token_expires_at' => now()->subMinute(),
            'is_sync_enabled' => true,
        ]);
        $event = $this->publishedEvent('Expired token refresh event');

        $this->actingAs($student)->post(route('calendar.google.sync', $event))
            ->assertRedirect(route('calendar.index'))
            ->assertSessionHas('status');

        $this->assertSame('refreshed-access-token', $connection->refresh()->access_token);
        $this->assertDatabaseHas('calendar_event_syncs', [
            'user_id' => $student->id,
            'event_id' => $event->id,
            'sync_status' => 'synced',
        ]);
        Http::assertSentCount(2);
    }

    public function test_google_calendar_401_refreshes_access_token_and_retries_once(): void
    {
        Http::preventStrayRequests();
        Http::fake([
            'https://oauth2.googleapis.com/token' => Http::response([
                'access_token' => 'retried-access-token',
                'expires_in' => 3600,
            ]),
            'https://www.googleapis.com/calendar/v3/calendars/*/events*' => Http::sequence()
                ->push(['error' => 'unauthorized'], 401)
                ->push(['id' => 'uec-event-id']),
        ]);
        $student = $this->userWithRole('uitm_student', ['email' => 'retry-token@student.uitm.edu.my']);
        $connection = GoogleCalendarConnection::query()->create([
            'user_id' => $student->id,
            'google_email' => $student->email,
            'calendar_id' => 'primary',
            'access_token' => 'rejected-access-token',
            'refresh_token' => 'valid-refresh-token',
            'token_expires_at' => now()->addHour(),
            'is_sync_enabled' => true,
        ]);
        $event = $this->publishedEvent('401 retry calendar event');

        $this->actingAs($student)->post(route('calendar.google.sync', $event))
            ->assertRedirect(route('calendar.index'))
            ->assertSessionHas('status');

        $this->assertSame('retried-access-token', $connection->refresh()->access_token);
        $this->assertDatabaseHas('calendar_event_syncs', [
            'user_id' => $student->id,
            'event_id' => $event->id,
            'sync_status' => 'synced',
        ]);
        Http::assertSentCount(3);
    }

    public function test_revoked_google_refresh_token_can_reconnect_and_recover_sync(): void
    {
        Http::preventStrayRequests();
        Http::fake([
            'https://oauth2.googleapis.com/token' => Http::response(['error' => 'invalid_grant'], 400),
            'https://www.googleapis.com/calendar/v3/calendars/*/events*' => Http::response(['id' => 'uec-event-id']),
        ]);
        $student = $this->userWithRole('uitm_student', ['email' => 'reconnect@student.uitm.edu.my']);
        $connection = GoogleCalendarConnection::query()->create([
            'user_id' => $student->id,
            'google_email' => $student->email,
            'calendar_id' => 'primary',
            'access_token' => 'expired-access-token',
            'refresh_token' => 'revoked-refresh-token',
            'token_expires_at' => now()->subMinute(),
            'is_sync_enabled' => true,
        ]);
        $event = $this->publishedEvent('Reconnect recovery calendar event');

        $this->actingAs($student)->post(route('calendar.google.sync', $event))
            ->assertRedirect(route('calendar.index'))
            ->assertSessionHas('calendar_error', 'Reconnect Google Calendar before syncing this event.');
        $this->assertFalse($connection->refresh()->is_sync_enabled);

        Socialite::fake('google', SocialiteUser::fake([
            'email' => $student->email,
            'verified_email' => true,
            'token' => 'reconnected-access-token',
            'refreshToken' => 'reconnected-refresh-token',
            'expiresIn' => 3600,
            'approvedScopes' => ['https://www.googleapis.com/auth/calendar.events.owned'],
        ]));
        $this->actingAs($student)->get(route('calendar.google.callback'))
            ->assertRedirect(route('calendar.index'))
            ->assertSessionHas('status');

        $this->assertTrue($connection->refresh()->is_sync_enabled);
        $this->actingAs($student)->post(route('calendar.google.sync', $event))
            ->assertRedirect(route('calendar.index'))
            ->assertSessionHas('status');
        $this->assertDatabaseHas('calendar_event_syncs', [
            'user_id' => $student->id,
            'event_id' => $event->id,
            'sync_status' => 'synced',
        ]);
        Http::assertSentCount(2);
    }

    public function test_google_calendar_sync_is_idempotent_and_rejects_ineligible_event(): void
    {
        Http::preventStrayRequests();
        Http::fake(['https://www.googleapis.com/calendar/v3/calendars/*/events*' => Http::response(['id' => 'uec-id'], 200)]);
        $student = $this->userWithRole('uitm_student', ['email' => 'sync@student.uitm.edu.my']);
        GoogleCalendarConnection::query()->create([
            'user_id' => $student->id,
            'google_email' => $student->email,
            'calendar_id' => 'primary',
            'access_token' => 'valid-access-token',
            'is_sync_enabled' => true,
        ]);
        $event = $this->publishedEvent('Syncable calendar event');

        $this->actingAs($student)->post(route('calendar.google.sync', $event))->assertRedirect(route('calendar.index'));
        $this->assertDatabaseHas('calendar_event_syncs', [
            'user_id' => $student->id,
            'event_id' => $event->id,
            'sync_status' => 'synced',
        ]);
        $this->actingAs($student)->post(route('calendar.google.sync', $event))->assertRedirect(route('calendar.index'));
        $this->assertSame(1, CalendarEventSync::query()->where('user_id', $student->id)->where('event_id', $event->id)->count());
        Http::assertSentCount(2);

        $restricted = $this->publishedEvent('Restricted sync marker', ['visibility' => 'branch_only']);
        $this->actingAs($student)->post(route('calendar.google.sync', $restricted))->assertNotFound();
    }

    public function test_google_calendar_disconnect_removes_local_credentials_and_reports_remote_revoke_result(): void
    {
        Http::fake(['https://oauth2.googleapis.com/revoke' => Http::response([], 200)]);
        $student = $this->userWithRole('uitm_student', ['email' => 'disconnect@student.uitm.edu.my']);
        GoogleCalendarConnection::query()->create([
            'user_id' => $student->id,
            'google_email' => $student->email,
            'calendar_id' => 'primary',
            'access_token' => 'access-token',
            'is_sync_enabled' => true,
        ]);

        $this->actingAs($student)->post(route('calendar.google.disconnect'))
            ->assertRedirect(route('calendar.index'))
            ->assertSessionHas('status');
        $this->assertDatabaseMissing('google_calendar_connections', ['user_id' => $student->id]);
    }

    private function publishedEvent(string $title, array $attributes = []): Event
    {
        $start = now('UTC')->addDays(5);

        return EventFactory::new()->publishedApproved()->create(array_merge([
            'title' => $title,
            'slug' => str($title)->slug().'-'.str()->random(6),
            'start_datetime' => $start,
            'end_datetime' => (clone $start)->addHours(3),
        ], $attributes));
    }

    private function userWithRole(string $roleSlug, array $attributes = []): User
    {
        $user = User::factory()->create($attributes);
        $role = Role::query()->firstOrCreate(
            ['slug' => $roleSlug],
            ['name' => (string) str($roleSlug)->replace('_', ' ')->title()]
        );
        $user->roles()->attach($role->id);

        return $user;
    }
}
