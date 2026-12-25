<?php

namespace Tests\Feature;

use App\Models\Event;
use App\Models\EventImage;
use App\Models\Role;
use App\Models\State;
use App\Models\User;
use Database\Factories\EventCategoryFactory;
use Database\Factories\EventFactory;
use Database\Factories\IprmsaBranchFactory;
use Database\Factories\StateFactory;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Tests\TestCase;

class EventDiscoveryTest extends TestCase
{
    use RefreshDatabase;

    public function test_guest_homepage_and_listing_only_render_approved_public_event_data(): void
    {
        $publicEvent = $this->publishedEvent('Public Discovery Example', [
            'description' => 'Public discovery description.',
            'venue' => 'Public discovery venue.',
        ]);
        $uitmEvent = $this->publishedEvent('Restricted UiTM Discovery Example', [
            'visibility' => 'uitm_only',
            'description' => 'Restricted UiTM description marker.',
            'venue' => 'Restricted UiTM venue marker.',
        ]);
        $branchEvent = $this->publishedEvent('Restricted Branch Discovery Example', [
            'visibility' => 'branch_only',
            'description' => 'Restricted branch description marker.',
            'venue' => 'Restricted branch venue marker.',
        ]);

        foreach ([url('/'), route('events.index')] as $url) {
            $response = $this->get($url)->assertOk();

            $response->assertSee($publicEvent->title);
            $response->assertDontSee($uitmEvent->title);
            $response->assertDontSee($uitmEvent->description);
            $response->assertDontSee($uitmEvent->venue);
            $response->assertDontSee($branchEvent->title);
            $response->assertDontSee($branchEvent->description);
            $response->assertDontSee($branchEvent->venue);
        }
    }

    public function test_verified_uitm_student_and_staff_roles_can_discover_uitm_only_events(): void
    {
        $publicEvent = $this->publishedEvent('Public for UiTM Example');
        $uitmEvent = $this->publishedEvent('UiTM Only for UiTM Example', ['visibility' => 'uitm_only']);
        $branchEvent = $this->publishedEvent('Branch Only for UiTM Example', ['visibility' => 'branch_only']);

        foreach ([
            ['uitm_student', 'student@student.uitm.edu.my'],
            ['uitm_staff', 'staff@staff.uitm.edu.my'],
        ] as [$roleSlug, $email]) {
            $user = $this->userWithRole($roleSlug, [
                'email' => $email,
                'email_verified_at' => now(),
                'user_type' => 'public',
            ]);

            $response = $this->actingAs($user)->get(route('events.index'))->assertOk();
            $response->assertSee($publicEvent->title);
            $response->assertSee($uitmEvent->title);
            $response->assertDontSee($branchEvent->title);
        }
    }

    public function test_unverified_or_unassigned_accounts_do_not_receive_uitm_only_discovery(): void
    {
        $uitmEvent = $this->publishedEvent('Protected UiTM Identity Example', ['visibility' => 'uitm_only']);
        $publicEvent = $this->publishedEvent('Public Identity Example');

        $unverifiedStudent = $this->userWithRole('uitm_student', [
            'email' => 'unverified@student.uitm.edu.my',
            'email_verified_at' => null,
            'user_type' => 'student',
        ]);
        $unassignedStudent = User::factory()->student()->create([
            'email' => 'unassigned@student.uitm.edu.my',
            'email_verified_at' => now(),
        ]);

        foreach ([$unverifiedStudent, $unassignedStudent] as $user) {
            $response = $this->actingAs($user)->get(route('events.index'))->assertOk();
            $response->assertSee($publicEvent->title);
            $response->assertDontSee($uitmEvent->title);
        }
    }

    public function test_management_roles_receive_public_discovery_without_participant_privileges(): void
    {
        $publicEvent = $this->publishedEvent('Public Management Example');
        $uitmEvent = $this->publishedEvent('UiTM Only Management Example', ['visibility' => 'uitm_only']);
        $branchEvent = $this->publishedEvent('Branch Only Management Example', ['visibility' => 'branch_only']);

        foreach (['iprmsa_branch_staff', 'iprmsa_ketua_staff', 'system_admin'] as $roleSlug) {
            $user = $this->userWithRole($roleSlug, [
                'email' => $roleSlug.'@example.test',
                'email_verified_at' => now(),
                'user_type' => 'student',
            ]);

            $response = $this->actingAs($user)->get(route('events.index'))->assertOk();
            $response->assertSee($publicEvent->title);
            $response->assertDontSee($uitmEvent->title);
            $response->assertDontSee($branchEvent->title);
        }
    }

    public function test_discovery_excludes_unapproved_ineligible_and_soft_deleted_events(): void
    {
        $publishedEvent = $this->publishedEvent('Eligible Published Example');
        $ongoingEvent = $this->publishedEvent('Eligible Ongoing Example', [
            'status' => 'ongoing',
            'start_datetime' => now()->subHour(),
            'end_datetime' => now()->addHour(),
        ]);
        $completedEvent = $this->publishedEvent('Eligible Completed Example', [
            'status' => 'completed',
            'start_datetime' => now()->subDays(2),
            'end_datetime' => now()->subDays(2)->addHours(2),
        ]);

        $excludedEvents = [
            $this->publishedEvent('Excluded Draft Example', ['status' => 'draft']),
            $this->publishedEvent('Excluded Cancelled Example', ['status' => 'cancelled']),
            $this->publishedEvent('Excluded Pending Example', ['approval_status' => 'pending']),
            $this->publishedEvent('Excluded Rejected Example', ['approval_status' => 'rejected']),
            $this->publishedEvent('Excluded Revision Example', ['approval_status' => 'revision_requested']),
        ];
        $deletedEvent = $this->publishedEvent('Excluded Deleted Example');
        $deletedEvent->delete();

        $response = $this->get(route('events.index'))->assertOk();

        foreach ([$publishedEvent, $ongoingEvent, $completedEvent] as $event) {
            $response->assertSee($event->title);
        }

        foreach ([...$excludedEvents, $deletedEvent] as $event) {
            $response->assertDontSee($event->title);
        }
    }

    public function test_direct_event_route_returns_generic_not_found_for_restricted_event(): void
    {
        $event = $this->publishedEvent('Restricted Direct Event Marker', [
            'visibility' => 'uitm_only',
            'description' => 'Secret direct event description marker.',
            'venue' => 'Secret direct event venue marker.',
        ]);

        $this->get(route('events.show', $event->id))
            ->assertNotFound()
            ->assertDontSee($event->title)
            ->assertDontSee($event->description)
            ->assertDontSee($event->venue);
    }

    public function test_homepage_category_and_state_counts_use_the_viewers_discovery_scope(): void
    {
        $category = EventCategoryFactory::new()->create([
            'name' => 'Scoped Category Example',
            'slug' => 'scoped-category-example',
        ]);
        $state = StateFactory::new()->create([
            'name' => 'Scoped State Example',
            'code' => 'TSC1',
        ]);
        $branch = IprmsaBranchFactory::new()->create(['state_id' => $state->id]);

        $this->publishedEvent('Public Count Example', [
            'branch_id' => $branch->id,
            'category_id' => $category->id,
        ]);
        $this->publishedEvent('UiTM Count Example', [
            'branch_id' => $branch->id,
            'category_id' => $category->id,
            'visibility' => 'uitm_only',
        ]);

        $guestResponse = $this->get(url('/'))->assertOk();
        $guestResponse->assertViewHas('categories', fn ($categories): bool => $categories
            ->firstWhere('slug', $category->slug)?->discoverable_events_count === 1);
        $guestResponse->assertViewHas('states', fn ($states): bool => $states->count() === 14
            && $states->firstWhere('code', $state->code)?->discoverable_events_count === 1);

        $student = $this->userWithRole('uitm_student', [
            'email' => 'count@student.uitm.edu.my',
            'email_verified_at' => now(),
        ]);
        $studentResponse = $this->actingAs($student)->get(url('/'))->assertOk();
        $studentResponse->assertViewHas('categories', fn ($categories): bool => $categories
            ->firstWhere('slug', $category->slug)?->discoverable_events_count === 2);
        $studentResponse->assertViewHas('states', fn ($states): bool => $states
            ->firstWhere('code', $state->code)?->discoverable_events_count === 2);
    }

    public function test_homepage_and_server_side_search_render_real_records_and_empty_states(): void
    {
        $this->get(url('/'))
            ->assertOk()
            ->assertSee('No upcoming events yet.');
        $this->get(route('events.index'))
            ->assertOk()
            ->assertSee('No events match your search or selected filters.');

        $category = EventCategoryFactory::new()->create([
            'name' => 'Search Category Example',
            'slug' => 'search-category-example',
        ]);
        $state = StateFactory::new()->create([
            'name' => 'Search State Example',
            'code' => 'TSC2',
        ]);
        $branch = IprmsaBranchFactory::new()->create(['state_id' => $state->id]);
        $event = $this->publishedEvent('Database Searchable Symposium', [
            'description' => 'A real record used for server-side discovery.',
            'venue' => 'Database Search Hall',
            'branch_id' => $branch->id,
            'category_id' => $category->id,
        ]);

        $this->get(route('events.index', [
            'q' => 'Searchable',
            'category' => $category->slug,
            'state' => $state->code,
        ]))
            ->assertOk()
            ->assertSee($event->title)
            ->assertSee('Database Search Hall')
            ->assertDontSee('UiTM Indie Night Fest')
            ->assertDontSee('Southern E-Sports Cup');
    }

    public function test_featured_event_is_excluded_from_upcoming_and_empty_state_says_additional(): void
    {
        $featuredEvent = $this->publishedEvent('Only Featured Event Example');

        $this->get(url('/'))
            ->assertOk()
            ->assertSee($featuredEvent->title)
            ->assertSee('No additional upcoming events yet.')
            ->assertViewHas('featuredEvents', fn ($events): bool => $events->modelKeys() === [$featuredEvent->id])
            ->assertViewHas('upcomingEvents', fn ($events): bool => $events->isEmpty());
    }

    public function test_state_abbreviation_foregrounds_meet_wcag_aa_for_the_state_palette(): void
    {
        $statePalette = [
            '#FACC15', '#16834B', '#60BFF0', '#E5C9A0', '#EF3038', '#EA761B', '#2855D9',
            '#14264C', '#202124', '#F5F5F0', '#981B42', '#159FA8', '#B58A16',
        ];
        $testStates = collect($statePalette)->map(function (string $color, int $index): State {
            return StateFactory::new()->create([
                'name' => 'Contrast State '.($index + 1),
                'code' => 'ACC'.str_pad((string) ($index + 1), 2, '0', STR_PAD_LEFT),
                'hex_color' => $color,
            ]);
        });

        $this->get(url('/'))
            ->assertOk()
            ->assertViewHas('states', function ($states) use ($testStates): bool {
                foreach ($testStates as $testState) {
                    $state = $states->firstWhere('code', $testState->code);
                    $foreground = $state->card_foreground === 'var(--uec-state-code-light)' ? '#FFFFFF' : '#000000';

                    $this->assertGreaterThanOrEqual(
                        4.5,
                        $this->contrastRatio($state->card_color, $foreground),
                        'State abbreviation contrast is below WCAG AA for '.$state->name.'.',
                    );
                }

                return true;
            });
    }

    public function test_student_dashboard_and_bookmark_action_share_discovery_visibility(): void
    {
        $student = $this->userWithRole('uitm_student', [
            'email' => 'dashboard@student.uitm.edu.my',
            'email_verified_at' => now(),
        ]);
        $publicEvent = $this->publishedEvent('Dashboard Public Event Example', [
            'start_datetime' => now()->addDays(3),
            'end_datetime' => now()->addDays(3)->addHours(3),
        ]);
        $uitmEvent = $this->publishedEvent('Dashboard UiTM Event Example', [
            'visibility' => 'uitm_only',
            'start_datetime' => now()->addDays(4),
            'end_datetime' => now()->addDays(4)->addHours(3),
        ]);
        $branchEvent = $this->publishedEvent('Dashboard Branch Event Example', ['visibility' => 'branch_only']);
        $this->publishedEvent('Dashboard Pending Event Example', ['approval_status' => 'pending']);

        $this->actingAs($student)
            ->get(route('dashboard'))
            ->assertOk()
            ->assertViewHas('upcomingEvents', fn ($events): bool => $events->pluck('id')->all()
                === [$publicEvent->id, $uitmEvent->id]);

        $this->actingAs($student)
            ->from(route('dashboard'))
            ->post(route('events.save', $branchEvent->id))
            ->assertNotFound();

        $this->assertDatabaseMissing('bookmarks', [
            'user_id' => $student->id,
            'event_id' => $branchEvent->id,
        ]);
    }

    public function test_public_event_image_uses_valid_storage_asset_and_restricted_image_stays_out_of_guest_html(): void
    {
        Storage::fake('public');
        $assetPath = 'events/public-discovery-image.png';
        $temporaryImage = UploadedFile::fake()->image('public-discovery-image.png');
        Storage::disk('public')->put($assetPath, file_get_contents($temporaryImage->getRealPath()));

        $publicEvent = $this->publishedEvent('Public Event With Image Example');
        $publicImage = EventImage::query()->create([
            'event_id' => $publicEvent->id,
            'image_path' => $assetPath,
            'caption' => 'Public event poster',
            'is_banner' => true,
            'sort_order' => 0,
        ]);

        $restrictedEvent = $this->publishedEvent('Restricted Event With Image Example', ['visibility' => 'uitm_only']);
        EventImage::query()->create([
            'event_id' => $restrictedEvent->id,
            'image_path' => 'events/restricted-image-marker.svg',
            'caption' => 'Restricted event poster marker',
            'is_banner' => true,
            'sort_order' => 0,
        ]);

        $response = $this->get(url('/'))->assertOk();
        $response->assertSee(route('event-images.show', $publicImage), false);
        $response->assertDontSee(Storage::disk('public')->url($assetPath), false);
        $response->assertSee('Public event poster');
        $response->assertDontSee('events/restricted-image-marker.svg');
        $response->assertDontSee('Restricted event poster marker');
        $response->assertDontSee($restrictedEvent->title);
    }

    private function publishedEvent(string $title, array $attributes = []): Event
    {
        $start = now()->addDays(5);

        return EventFactory::new()->publishedApproved()->create(array_merge([
            'title' => $title,
            'slug' => Str::slug($title).'-'.Str::lower(Str::random(6)),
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

    private function contrastRatio(string $firstColor, string $secondColor): float
    {
        $luminance = static function (string $hexColor): float {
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
        $firstLuminance = $luminance($firstColor);
        $secondLuminance = $luminance($secondColor);

        return (max($firstLuminance, $secondLuminance) + 0.05) / (min($firstLuminance, $secondLuminance) + 0.05);
    }
}
