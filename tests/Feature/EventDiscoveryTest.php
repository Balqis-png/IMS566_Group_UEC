<?php

namespace Tests\Feature;

use App\Models\Event;
use App\Models\EventImage;
use App\Models\Role;
use App\Models\State;
use App\Models\User;
use App\Services\EventTimezoneService;
use Database\Factories\CampusFactory;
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
        $publicAndUiTmEvent = $this->publishedEvent('Public and UiTM Discovery Example', ['visibility' => 'public_uitm']);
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
            $response->assertSee($publicAndUiTmEvent->title);
            $response->assertSee('Public & UiTM');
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
        $publicAndUiTmEvent = $this->publishedEvent('Public and UiTM for UiTM Example', ['visibility' => 'public_uitm']);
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
            $response->assertSee($publicAndUiTmEvent->title);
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
        $publicAndUiTmEvent = $this->publishedEvent('Public and UiTM Management Example', ['visibility' => 'public_uitm']);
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
            $response->assertSee($publicAndUiTmEvent->title);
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

    public function test_keyword_search_matches_category_branch_state_campus_and_keeps_visibility_scope(): void
    {
        $category = EventCategoryFactory::new()->create(['name' => 'Needle Category']);
        $state = StateFactory::new()->create(['name' => 'Needle State', 'code' => 'NDS1']);
        $branch = IprmsaBranchFactory::new()->create([
            'name' => 'Needle Branch',
            'state_id' => $state->id,
        ]);
        $campus = CampusFactory::new()->create([
            'state_id' => $state->id,
            'name' => 'Needle Campus',
            'city' => 'Needle City',
        ]);

        $categoryEvent = $this->publishedEvent('Category indexed event', ['category_id' => $category->id]);
        $branchEvent = $this->publishedEvent('Branch indexed event', ['branch_id' => $branch->id]);
        $stateEvent = $this->publishedEvent('State indexed event', ['branch_id' => $branch->id]);
        $campusEvent = $this->publishedEvent('Campus indexed event', [
            'branch_id' => $branch->id,
            'campus_id' => $campus->id,
        ]);
        $restrictedEvent = $this->publishedEvent('Needle restricted event', [
            'visibility' => 'uitm_only',
            'description' => 'Needle restricted description marker.',
        ]);

        foreach ([
            ['Needle Category', $categoryEvent],
            ['Needle Branch', $branchEvent],
            ['Needle State', $stateEvent],
            ['Needle Campus', $campusEvent],
            ['Needle City', $campusEvent],
        ] as [$term, $expectedEvent]) {
            $this->get(route('events.index', ['q' => $term]))
                ->assertOk()
                ->assertSee($expectedEvent->title);
        }

        $this->get(route('events.index', ['q' => 'Needle restricted']))
            ->assertOk()
            ->assertDontSee($restrictedEvent->title)
            ->assertDontSee($restrictedEvent->description);

        $this->get(route('events.index', ['q' => "' OR 1=1 --"]))
            ->assertOk()
            ->assertViewHas('events', fn ($events): bool => $events->total() === 0);
    }

    public function test_combined_category_state_campus_and_myt_date_filters_use_inclusive_local_days(): void
    {
        $timezones = app(EventTimezoneService::class);
        $localDate = $timezones->nowMalaysiaTime()->addDays(14)->format('Y-m-d');
        $category = EventCategoryFactory::new()->create();
        $state = StateFactory::new()->create(['code' => 'MYT6']);
        $branch = IprmsaBranchFactory::new()->create(['state_id' => $state->id]);
        $campus = CampusFactory::new()->create(['state_id' => $state->id]);
        $startOfDay = $timezones->fromLocalInput($localDate.'T00:00');
        $endOfDay = $timezones->fromLocalInput($localDate.'T23:59');
        $nextDay = $timezones->fromLocalInput($timezones->nowMalaysiaTime()->addDays(15)->format('Y-m-d').'T00:00');

        $first = $this->publishedEvent('MYT boundary morning event', [
            'branch_id' => $branch->id,
            'category_id' => $category->id,
            'campus_id' => $campus->id,
            'start_datetime' => $startOfDay,
            'end_datetime' => $startOfDay->addHours(2),
        ]);
        $last = $this->publishedEvent('MYT boundary evening event', [
            'branch_id' => $branch->id,
            'category_id' => $category->id,
            'campus_id' => $campus->id,
            'start_datetime' => $endOfDay,
            'end_datetime' => $endOfDay->addHours(2),
        ]);
        $outside = $this->publishedEvent('MYT next-day event', [
            'branch_id' => $branch->id,
            'category_id' => $category->id,
            'campus_id' => $campus->id,
            'start_datetime' => $nextDay,
            'end_datetime' => $nextDay->addHours(2),
        ]);

        $response = $this->get(route('events.index', [
            'category' => $category->slug,
            'state' => $state->code,
            'campus_id' => $campus->id,
            'date_from' => $localDate,
            'date_to' => $localDate,
        ]))->assertOk();

        $response->assertViewHas('events', fn ($events): bool => $events->total() === 2
            && $events->getCollection()->contains('id', $first->id)
            && $events->getCollection()->contains('id', $last->id)
            && $events->getCollection()->doesntContain('id', $outside->id));
        $response->assertSee($category->name)
            ->assertSee($state->name)
            ->assertSee($campus->name);
    }

    public function test_sort_modes_are_validated_deterministic_and_upcoming_excludes_completed_events(): void
    {
        $timezones = app(EventTimezoneService::class);
        $now = $timezones->nowUtc();
        $completed = $this->publishedEvent('Completed future fixture', [
            'status' => 'completed',
            'start_datetime' => $now->addDays(2),
            'end_datetime' => $now->addDays(2)->addHours(2),
            'created_at' => $now->subDay(),
        ]);
        $soon = $this->publishedEvent('Soon date fixture', [
            'start_datetime' => $now->addDays(5),
            'end_datetime' => $now->addDays(5)->addHours(2),
            'created_at' => $now->subDays(3),
        ]);
        $later = $this->publishedEvent('Later date fixture', [
            'start_datetime' => $now->addDays(10),
            'end_datetime' => $now->addDays(10)->addHours(2),
            'created_at' => $now->subDays(2),
        ]);

        $recentIds = $this->get(route('events.index', ['sort' => 'recent']))
            ->assertOk()
            ->viewData('events')
            ->getCollection()
            ->modelKeys();
        $this->assertSame([$completed->id, $later->id, $soon->id], $recentIds);

        $ascendingIds = $this->get(route('events.index', ['sort' => 'date_asc']))
            ->assertOk()
            ->viewData('events')
            ->getCollection()
            ->modelKeys();
        $this->assertSame([$completed->id, $soon->id, $later->id], $ascendingIds);

        $descendingIds = $this->get(route('events.index', ['sort' => 'date_desc']))
            ->assertOk()
            ->viewData('events')
            ->getCollection()
            ->modelKeys();
        $this->assertSame([$later->id, $soon->id, $completed->id], $descendingIds);

        $upcoming = $this->get(route('events.index', ['period' => 'upcoming']))
            ->assertOk()
            ->viewData('events')
            ->getCollection()
            ->modelKeys();
        $this->assertSame([$soon->id, $later->id], $upcoming);

        $upcomingSort = $this->get(route('events.index', ['sort' => 'upcoming']))
            ->assertOk()
            ->viewData('events')
            ->getCollection()
            ->modelKeys();
        $this->assertSame([$soon->id, $later->id, $completed->id], $upcomingSort);

        $this->get(route('events.index', ['sort' => 'unsafe']))
            ->assertSessionHasErrors('sort');
    }

    public function test_pagination_is_bounded_and_preserves_all_active_query_parameters(): void
    {
        $category = EventCategoryFactory::new()->create();
        $state = StateFactory::new()->create(['code' => 'PGN1']);
        $branch = IprmsaBranchFactory::new()->create(['state_id' => $state->id]);
        $campus = CampusFactory::new()->create(['state_id' => $state->id]);
        $start = app(EventTimezoneService::class)->nowUtc()->addDays(21);

        EventFactory::new()->count(13)->create([
            'branch_id' => $branch->id,
            'category_id' => $category->id,
            'campus_id' => $campus->id,
            'title' => 'Pagination discovery fixture',
            'start_datetime' => $start,
            'end_datetime' => $start->addHours(2),
            'visibility' => 'public',
            'status' => 'published',
            'approval_status' => 'approved',
        ]);

        $response = $this->get(route('events.index', [
            'q' => 'Pagination discovery',
            'category' => $category->slug,
            'state' => $state->code,
            'campus_id' => $campus->id,
            'sort' => 'recent',
            'page' => 2,
        ]))->assertOk();
        $events = $response->viewData('events');

        $this->assertSame(13, $events->total());
        $this->assertSame(12, $events->perPage());
        $this->assertSame(1, $events->count());
        $this->assertSame(2, $events->currentPage());
        $this->assertStringContainsString('q=Pagination', $events->url(1));
        $this->assertStringContainsString('category='.$category->slug, $events->url(1));
        $this->assertStringContainsString('state='.$state->code, $events->url(1));
        $this->assertStringContainsString('campus_id='.$campus->id, $events->url(1));
        $this->assertStringContainsString('sort=recent', $events->url(1));
    }

    public function test_homepage_category_and_state_cards_link_to_existing_filtered_discovery(): void
    {
        $category = EventCategoryFactory::new()->create([
            'name' => 'Functional category entry',
            'slug' => 'functional-category-entry',
        ]);
        $state = StateFactory::new()->create([
            'name' => 'Functional state entry',
            'code' => 'FSE1',
        ]);
        $branch = IprmsaBranchFactory::new()->create(['state_id' => $state->id]);
        $this->publishedEvent('Homepage discovery entry fixture', [
            'branch_id' => $branch->id,
            'category_id' => $category->id,
        ]);

        $response = $this->get(route('home'))->assertOk();
        $response->assertSee(route('events.index', ['category' => $category->slug]), false);
        $response->assertSee(route('events.index', ['state' => $state->code]), false);
        $response->assertViewHas('states', fn ($states): bool => $states->contains('code', $state->code));
    }

    public function test_visibility_filter_only_offers_authorized_values_and_counts_stay_scoped(): void
    {
        $publicEvent = $this->publishedEvent('Visibility result standard audience');
        $publicAndUiTmEvent = $this->publishedEvent('Visibility result all audiences', ['visibility' => 'public_uitm']);
        $uitmEvent = $this->publishedEvent('Visibility result UiTM', ['visibility' => 'uitm_only']);
        $branchEvent = $this->publishedEvent('Visibility result branch', ['visibility' => 'branch_only']);

        $guestResponse = $this->get(route('events.index', ['q' => 'Visibility result']))
            ->assertOk()
            ->assertSee($publicEvent->title)
            ->assertSee($publicAndUiTmEvent->title)
            ->assertDontSee($uitmEvent->title)
            ->assertDontSee($branchEvent->title);
        $this->assertSame(2, $guestResponse->viewData('events')->total());
        $guestResponse->assertSee('id="event-visibility"', false);
        $this->get(route('events.index', ['visibility' => 'uitm_only']))
            ->assertSessionHasErrors('visibility');

        $student = $this->userWithRole('uitm_student', [
            'email' => 'discovery@student.uitm.edu.my',
            'email_verified_at' => now(),
            'is_active' => true,
        ]);
        $studentResponse = $this->actingAs($student)
            ->get(route('events.index', ['q' => 'Visibility result']))
            ->assertOk()
            ->assertSee($publicEvent->title)
            ->assertSee($publicAndUiTmEvent->title)
            ->assertSee($uitmEvent->title)
            ->assertDontSee($branchEvent->title)
            ->assertSee('id="event-visibility"', false);
        $this->assertSame(3, $studentResponse->viewData('events')->total());

        $this->get(route('events.index', ['visibility' => 'public_uitm']))
            ->assertOk()
            ->assertSee('Public & UiTM')
            ->assertSee($publicAndUiTmEvent->title)
            ->assertDontSee($publicEvent->title);

        $this->get(route('events.index', ['visibility' => 'branch_only']))
            ->assertSessionHasErrors('visibility');

        $admin = $this->userWithRole('system_admin', [
            'email' => 'management@example.test',
            'email_verified_at' => now(),
        ]);
        $adminResponse = $this->actingAs($admin)
            ->get(route('events.index', ['q' => 'Visibility result']))
            ->assertOk()
            ->assertSee($publicEvent->title)
            ->assertSee($publicAndUiTmEvent->title)
            ->assertDontSee($uitmEvent->title)
            ->assertDontSee($branchEvent->title)
            ->assertSee('id="event-visibility"', false);
        $this->assertSame(2, $adminResponse->viewData('events')->total());
    }

    public function test_past_period_includes_ended_and_completed_events_but_not_future_events(): void
    {
        $timezones = app(EventTimezoneService::class);
        $now = $timezones->nowUtc();
        $endedPublished = $this->publishedEvent('Ended published event', [
            'start_datetime' => $now->subDays(3),
            'end_datetime' => $now->subDays(3)->addHours(2),
        ]);
        $completed = $this->publishedEvent('Past completed event', [
            'status' => 'completed',
            'start_datetime' => $now->subDays(2),
            'end_datetime' => $now->subDays(2)->addHours(2),
        ]);
        $upcoming = $this->publishedEvent('Future event outside past period', [
            'start_datetime' => $now->addDays(2),
            'end_datetime' => $now->addDays(2)->addHours(2),
        ]);

        $response = $this->get(route('events.index', ['period' => 'past']))->assertOk();
        $events = $response->viewData('events');

        $this->assertSame(2, $events->total());
        $this->assertTrue($events->getCollection()->contains('id', $endedPublished->id));
        $this->assertTrue($events->getCollection()->contains('id', $completed->id));
        $this->assertFalse($events->getCollection()->contains('id', $upcoming->id));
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
