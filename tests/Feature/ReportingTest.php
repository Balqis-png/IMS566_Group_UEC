<?php

namespace Tests\Feature;

use App\Models\Attendance;
use App\Models\Event;
use App\Models\EventApproval;
use App\Models\IprmsaBranch;
use App\Models\Registration;
use App\Models\Role;
use App\Models\Ticket;
use App\Models\User;
use App\Services\EventTimezoneService;
use App\Services\ReportingService;
use Database\Factories\EventCategoryFactory;
use Database\Factories\EventFactory;
use Database\Factories\IprmsaBranchFactory;
use Database\Factories\RegistrationFactory;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Str;
use Tests\TestCase;

class ReportingTest extends TestCase
{
    use RefreshDatabase;

    public function test_guests_and_participants_cannot_access_management_reports_or_exports(): void
    {
        $this->get(route('admin.reports.index'))->assertRedirect(route('login'));
        $this->get(route('branch.reports.index'))->assertRedirect(route('login'));

        $student = $this->userWithRole('uitm_student');
        $this->actingAs($student)->get(route('admin.reports.index'))->assertForbidden();
        $this->get(route('branch.reports.pdf'))->assertForbidden();
        $this->get(route('admin.reports.pdf'))->assertForbidden();

        $inactiveAdmin = $this->userWithRole('system_admin', ['is_active' => false]);
        $this->actingAs($inactiveAdmin)->get(route('admin.reports.index'))->assertForbidden();
    }

    public function test_branch_staff_report_is_scoped_to_the_single_active_assigned_branch(): void
    {
        $staff = $this->branchUser('iprmsa_branch_staff', false);
        $ownEvent = $this->event($staff, ['title' => 'Staff branch authorized event']);
        $otherEvent = $this->event($staff, ['title' => 'Other branch restricted event']);
        $otherEvent->update(['branch_id' => $this->branch()->id]);

        $this->actingAs($staff)->get(route('branch.reports.index', [
            'date_from' => '2027-03-01',
            'date_to' => '2027-03-31',
        ]))->assertOk()
            ->assertSee('Staff branch authorized event')
            ->assertDontSee('Other branch restricted event');

        $this->actingAs($staff)->get(route('branch.reports.events.pdf', [
            'event' => $otherEvent->id,
            'date_from' => '2027-03-01',
            'date_to' => '2027-03-31',
        ]))->assertNotFound();
    }

    public function test_ketua_must_have_one_active_lead_membership_and_overlapping_roles_are_denied(): void
    {
        $ketua = $this->branchUser('iprmsa_ketua_staff', true);
        $this->actingAs($ketua)->get(route('branch.reports.index'))->assertOk();

        $ambiguous = $this->userWithRole('iprmsa_ketua_staff');
        $ambiguous->branchMemberships()->create([
            'branch_id' => $this->branch()->id,
            'position' => 'Ketua',
            'is_lead' => true,
            'joined_at' => now()->toDateString(),
        ]);
        $ambiguous->roles()->attach($this->role('iprmsa_branch_staff'));

        $this->actingAs($ambiguous)->get(route('branch.reports.index'))->assertForbidden();

        $inactive = $this->branchUser('iprmsa_branch_staff', false, ['is_active' => false]);
        $this->actingAs($inactive)->get(route('branch.reports.index'))->assertForbidden();
        $unassigned = $this->userWithRole('iprmsa_branch_staff');
        $this->actingAs($unassigned)->get(route('branch.reports.index'))->assertForbidden();
    }

    public function test_admin_can_filter_branch_reports_and_view_zero_activity_active_branches(): void
    {
        $admin = $this->userWithRole('system_admin');
        $branchA = $this->branch();
        $branchB = $this->branch();
        $eventA = $this->event($admin, ['branch_id' => $branchA->id, 'title' => 'Branch A report event']);
        $this->event($admin, ['branch_id' => $branchB->id, 'title' => 'Branch B report event']);

        $response = $this->actingAs($admin)->get(route('admin.reports.index', [
            'branch_id' => $branchA->id,
            'date_from' => '2027-03-01',
            'date_to' => '2027-03-31',
        ]));

        $response->assertOk()->assertSee('Branch A report event')->assertDontSee('Branch B report event');
        $this->assertStringContainsString($branchA->name, $response->getContent());
        $this->actingAs($admin)->get(route('admin.reports.index', [
            'branch_id' => $branchA->id,
            'category_id' => $eventA->category_id,
            'event_id' => $eventA->id,
            'status' => 'published',
            'approval_status' => 'approved',
            'date_from' => '2027-03-01',
            'date_to' => '2027-03-31',
        ]))->assertOk()->assertSee('Branch A report event')->assertDontSee('Branch B report event');
        $this->assertNotNull($eventA->id);
    }

    public function test_reporting_counts_statuses_and_attendance_once_without_exposing_participant_data(): void
    {
        $admin = $this->userWithRole('system_admin');
        $organizer = $this->userWithRole('iprmsa_branch_staff');
        $event = $this->event($organizer, ['status' => 'completed', 'title' => 'Aggregated attendance event']);
        $confirmed = $this->registration($event, 'confirmed', 'private-participant@example.test');
        $waitlisted = $this->registration($event, 'waitlisted', 'waitlist-private@example.test');
        $cancelled = $this->registration($event, 'cancelled', 'cancelled-private@example.test');
        $ticket = $this->ticket($confirmed);
        Attendance::query()->create([
            'ticket_id' => $ticket->id,
            'checked_in_by' => $organizer->id,
            'checked_in_at' => now('UTC'),
            'check_in_method' => 'qr_scan',
        ]);

        $response = $this->actingAs($admin)->get(route('admin.reports.index', [
            'date_from' => '2027-03-01',
            'date_to' => '2027-03-31',
        ]));

        $response->assertOk()
            ->assertSee('Aggregated attendance event')
            ->assertSee('Confirmed registrations')
            ->assertDontSee('private-participant@example.test')
            ->assertDontSee($ticket->qr_payload);
        $this->assertSame(1, Registration::query()->where('event_id', $event->id)->where('status', 'confirmed')->count());
        $this->assertSame(3, Registration::query()->where('event_id', $event->id)->count());
        $this->assertNotNull($waitlisted->id);
        $this->assertNotNull($cancelled->id);
    }

    public function test_aggregates_exclude_soft_deleted_events_and_compute_capacity_and_attendance_rates(): void
    {
        $staff = $this->branchUser('iprmsa_branch_staff', false);
        $event = $this->event($staff, ['status' => 'completed', 'capacity' => 2]);
        $firstConfirmed = $this->registration($event, 'confirmed', 'first-aggregate@example.test');
        $secondConfirmed = $this->registration($event, 'confirmed', 'second-aggregate@example.test');
        $this->registration($event, 'waitlisted', 'waitlisted-aggregate@example.test');
        $this->registration($event, 'cancelled', 'cancelled-aggregate@example.test');
        $ticket = $this->ticket($firstConfirmed);
        Attendance::query()->create([
            'ticket_id' => $ticket->id,
            'checked_in_by' => $staff->id,
            'checked_in_at' => now('UTC'),
            'check_in_method' => 'manual',
        ]);
        $deleted = $this->event($staff, ['title' => 'Soft deleted reporting fixture']);
        $deleted->delete();
        $unlimited = $this->event($staff, ['title' => 'Unlimited capacity reporting fixture', 'capacity' => null]);

        $report = app(ReportingService::class)->report(
            Event::query()->where('branch_id', $event->branch_id),
            app(EventTimezoneService::class)->malaysiaDateStartAsUtc('2027-03-01'),
            app(EventTimezoneService::class)->malaysiaDateEndExclusiveAsUtc('2027-03-31'),
            false,
        );

        $this->assertSame(2, $report['events']['total']);
        $this->assertSame(1, $report['events']['published']);
        $this->assertSame(0, $report['events']['ongoing']);
        $this->assertSame(1, $report['events']['completed']);
        $this->assertSame(0, $report['events']['draft']);
        $this->assertSame(0, $report['events']['cancelled']);
        $this->assertSame(2, $report['registrations']['confirmed']);
        $this->assertSame(1, $report['registrations']['waitlisted']);
        $this->assertSame(1, $report['registrations']['cancelled']);
        $this->assertSame(1, $report['attendance']['total']);
        $this->assertSame(1, $report['attendance']['not_checked_in']);
        $this->assertSame(50.0, $report['attendance']['rate']);
        $this->assertSame('manual', $report['attendance_methods']->first()->check_in_method);
        $eventRows = $report['events_page']->getCollection()->keyBy('id');
        $this->assertSame(2, $eventRows[$event->id]->capacity);
        $this->assertNull($eventRows[$unlimited->id]->capacity);
        $this->assertArrayNotHasKey($deleted->id, $eventRows->all());
        $this->assertNotNull($secondConfirmed->id);

        $futureReport = app(ReportingService::class)->report(
            Event::query()->whereKey($unlimited->id),
            app(EventTimezoneService::class)->malaysiaDateStartAsUtc('2027-03-01'),
            app(EventTimezoneService::class)->malaysiaDateEndExclusiveAsUtc('2027-03-31'),
            false,
        );
        $this->assertNull($futureReport['attendance']['rate']);
        $this->assertSame(0, $futureReport['attendance']['not_checked_in']);
    }

    public function test_pending_approval_metric_excludes_unsubmitted_and_stale_submissions(): void
    {
        $admin = $this->userWithRole('system_admin');
        $staff = $this->branchUser('iprmsa_branch_staff', false);
        $unsubmitted = $this->event($staff, ['title' => 'Unsubmitted report draft', 'status' => 'draft', 'approval_status' => 'pending']);
        $submitted = $this->event($staff, ['title' => 'Current report submission', 'status' => 'draft', 'approval_status' => 'pending']);
        EventApproval::query()->create([
            'event_id' => $submitted->id,
            'reviewed_by' => $staff->id,
            'action' => 'submitted',
            'remarks' => null,
        ]);
        $stale = $this->event($staff, ['title' => 'Stale report submission', 'status' => 'draft', 'approval_status' => 'pending']);
        EventApproval::query()->create([
            'event_id' => $stale->id,
            'reviewed_by' => $staff->id,
            'action' => 'submitted',
            'remarks' => null,
        ]);
        EventApproval::query()->create([
            'event_id' => $stale->id,
            'reviewed_by' => $staff->id,
            'action' => 'revision_requested',
            'remarks' => 'Please update the submission details.',
        ]);

        $response = $this->actingAs($admin)->get(route('admin.reports.index', [
            'date_from' => '2027-03-01',
            'date_to' => '2027-03-31',
        ]));

        $response->assertOk()->assertSee('Unsubmitted report draft')->assertSee('Current report submission')->assertSee('Stale report submission');
        $report = app(ReportingService::class)->report(
            Event::query(),
            app(EventTimezoneService::class)->malaysiaDateStartAsUtc('2027-03-01'),
            app(EventTimezoneService::class)->malaysiaDateEndExclusiveAsUtc('2027-03-31'),
            true,
        );
        $this->assertSame(1, $report['events']['pending_review']);
        $this->assertNotNull($unsubmitted->id);
    }

    public function test_malaysia_date_boundaries_filters_and_maximum_range_are_validated(): void
    {
        $admin = $this->userWithRole('system_admin');
        $event = $this->event($admin, [
            'title' => 'MYT start boundary report event',
            'start_datetime' => '2027-03-01 16:00:00',
            'end_datetime' => '2027-03-01 18:00:00',
        ]);

        $this->actingAs($admin)->get(route('admin.reports.index', [
            'date_from' => '2027-03-02',
            'date_to' => '2027-03-02',
            'event_id' => $event->id,
        ]))->assertOk()->assertSee('MYT start boundary report event');

        $this->get(route('admin.reports.index', ['date_from' => '2027-01-01', 'date_to' => '2028-01-05']))->assertUnprocessable();
        $this->get(route('admin.reports.index', ['date_from' => '2027-03-10', 'date_to' => '2027-03-01']))->assertSessionHasErrors('date_to');
        $this->get(route('admin.reports.index', ['status' => 'fake']))->assertSessionHasErrors('status');
    }

    public function test_pdf_exports_are_private_valid_and_scoped_without_sensitive_values(): void
    {
        $staff = $this->branchUser('iprmsa_branch_staff', false);
        $event = $this->event($staff, ['title' => 'PDF authorized event']);
        $registration = $this->registration($event, 'confirmed', 'pdf-secret-participant@example.test');
        $ticket = $this->ticket($registration);

        $summary = $this->actingAs($staff)->get(route('branch.reports.pdf', [
            'date_from' => '2027-03-01',
            'date_to' => '2027-03-31',
        ]))->assertOk()
            ->assertHeader('Content-Type', 'application/pdf')
            ->assertHeader('Pragma', 'no-cache');
        $this->assertStringContainsString('private', $summary->headers->get('Cache-Control'));
        $this->assertStringContainsString('no-store', $summary->headers->get('Cache-Control'));
        $this->assertStringStartsWith('%PDF-', $summary->getContent());
        $this->assertStringNotContainsString('pdf-secret-participant@example.test', $summary->getContent());
        $this->assertStringNotContainsString($ticket->qr_payload, $summary->getContent());

        $eventPdf = $this->get(route('branch.reports.events.pdf', [
            'event' => $event->id,
            'date_from' => '2027-03-01',
            'date_to' => '2027-03-31',
        ]))->assertOk()->assertHeader('Content-Type', 'application/pdf');
        $this->assertStringStartsWith('%PDF-', $eventPdf->getContent());
    }

    public function test_branch_cannot_use_admin_branch_filters_or_access_inactive_membership(): void
    {
        $staff = $this->branchUser('iprmsa_branch_staff', false);
        $this->actingAs($staff)->get(route('branch.reports.index', ['branch_id' => $this->branch()->id]))
            ->assertSessionHasErrors('branch_id');

        $branch = $this->branch(['is_active' => false]);
        $invalidMember = $this->userWithRole('iprmsa_branch_staff');
        $invalidMember->branchMemberships()->create([
            'branch_id' => $branch->id,
            'position' => 'Staff',
            'is_lead' => false,
            'joined_at' => now()->toDateString(),
        ]);
        $this->actingAs($invalidMember)->get(route('branch.reports.index'))->assertForbidden();
    }

    public function test_admin_branch_specific_summary_pdf_is_filtered_to_the_selected_active_branch(): void
    {
        $admin = $this->userWithRole('system_admin');
        $branch = $this->branch();
        $otherBranch = $this->branch();
        $selected = $this->event($admin, ['branch_id' => $branch->id, 'title' => 'Selected admin PDF branch event']);
        $this->event($admin, ['branch_id' => $otherBranch->id, 'title' => 'Excluded admin PDF branch event']);

        $response = $this->actingAs($admin)->get(route('admin.reports.pdf', [
            'branch_id' => $branch->id,
            'date_from' => '2027-03-01',
            'date_to' => '2027-03-31',
        ]))->assertOk()->assertHeader('Content-Type', 'application/pdf');

        $this->assertStringStartsWith('%PDF-', $response->getContent());
        $this->assertStringNotContainsString('Excluded admin PDF branch event', $response->getContent());
        $this->assertNotNull($selected->id);
    }

    public function test_admin_branch_comparison_includes_empty_branches_and_attendance_rates(): void
    {
        $admin = $this->userWithRole('system_admin');
        $branchWithActivity = $this->branch();
        $emptyBranch = $this->branch();
        $event = $this->event($admin, [
            'branch_id' => $branchWithActivity->id,
            'status' => 'completed',
            'title' => 'Branch comparison fixture',
        ]);
        $registration = $this->registration($event, 'confirmed', 'branch-comparison@example.test');
        $ticket = $this->ticket($registration);
        Attendance::query()->create([
            'ticket_id' => $ticket->id,
            'checked_in_by' => $admin->id,
            'checked_in_at' => now('UTC'),
            'check_in_method' => 'manual',
        ]);

        $report = app(ReportingService::class)->report(
            Event::query(),
            app(EventTimezoneService::class)->malaysiaDateStartAsUtc('2027-03-01'),
            app(EventTimezoneService::class)->malaysiaDateEndExclusiveAsUtc('2027-03-31'),
            true,
        );
        $rows = $report['branches']->keyBy('id');

        $this->assertSame(1, (int) $rows[$branchWithActivity->id]->events_count);
        $this->assertSame(1, (int) $rows[$branchWithActivity->id]->registrations_count);
        $this->assertSame(1, (int) $rows[$branchWithActivity->id]->attendance_count);
        $this->assertSame(100.0, $rows[$branchWithActivity->id]->attendance_rate);
        $this->assertSame(0, (int) $rows[$emptyBranch->id]->events_count);
        $this->assertSame(0, (int) $rows[$emptyBranch->id]->registrations_count);
        $this->assertNull($rows[$emptyBranch->id]->attendance_rate);
    }

    public function test_reporting_categories_include_zero_count_rows_and_update_by_stable_slug(): void
    {
        $admin = $this->userWithRole('system_admin');
        $branch = $this->branch();
        $activeCategory = EventCategoryFactory::new()->create([
            'name' => 'Reporting Active Category',
            'slug' => 'reporting-active-category',
        ]);
        $unusedCategory = EventCategoryFactory::new()->create([
            'name' => 'Reporting Initially Empty Category',
            'slug' => 'reporting-initially-empty-category',
        ]);
        $this->event($admin, [
            'branch_id' => $branch->id,
            'category_id' => $activeCategory->id,
        ]);

        $report = app(ReportingService::class)->report(
            Event::query()->where('branch_id', $branch->id),
            app(EventTimezoneService::class)->malaysiaDateStartAsUtc('2027-03-01'),
            app(EventTimezoneService::class)->malaysiaDateEndExclusiveAsUtc('2027-03-31'),
            false,
        );
        $categoriesBySlug = $report['categories']->keyBy('slug');

        $this->assertCount(2, $categoriesBySlug);
        $this->assertSame(1, (int) $categoriesBySlug[$activeCategory->slug]->events_count);
        $this->assertSame(0, (int) $categoriesBySlug[$unusedCategory->slug]->events_count);

        $this->event($admin, [
            'branch_id' => $branch->id,
            'category_id' => $unusedCategory->id,
        ]);
        $updatedReport = app(ReportingService::class)->report(
            Event::query()->where('branch_id', $branch->id),
            app(EventTimezoneService::class)->malaysiaDateStartAsUtc('2027-03-01'),
            app(EventTimezoneService::class)->malaysiaDateEndExclusiveAsUtc('2027-03-31'),
            false,
        );
        $updatedCategoriesBySlug = $updatedReport['categories']->keyBy('slug');

        $this->assertSame(1, (int) $updatedCategoriesBySlug[$activeCategory->slug]->events_count);
        $this->assertSame(1, (int) $updatedCategoriesBySlug[$unusedCategory->slug]->events_count);
    }

    private function event(User $creator, array $attributes = []): Event
    {
        return EventFactory::new()->create(array_merge([
            'branch_id' => $creator->branchMemberships()->value('branch_id') ?? $this->branch()->id,
            'created_by' => $creator->id,
            'title' => 'Reporting fixture event',
            'start_datetime' => '2027-03-10 03:00:00',
            'end_datetime' => '2027-03-10 05:00:00',
            'registration_deadline' => '2027-03-09 03:00:00',
            'capacity' => 20,
            'status' => 'published',
            'approval_status' => 'approved',
            'approved_by' => $creator->id,
            'approved_at' => now('UTC'),
        ], $attributes));
    }

    private function registration(Event $event, string $status, string $email): Registration
    {
        return RegistrationFactory::new()->create([
            'event_id' => $event->id,
            'status' => $status,
            'participant_name' => 'Do Not Show This Name',
            'participant_email' => $email,
        ]);
    }

    private function ticket(Registration $registration): Ticket
    {
        return Ticket::query()->create([
            'registration_id' => $registration->id,
            'ticket_code' => 'report-'.strtolower(Str::random(10)),
            'qr_payload' => str_repeat('a', 64),
            'status' => 'valid',
            'issued_at' => now('UTC'),
        ]);
    }

    private function branchUser(string $roleSlug, bool $isLead, array $userAttributes = []): User
    {
        $user = $this->userWithRole($roleSlug, $userAttributes);
        $user->branchMemberships()->create([
            'branch_id' => $this->branch()->id,
            'position' => $isLead ? 'Ketua' : 'Staff',
            'is_lead' => $isLead,
            'joined_at' => now()->toDateString(),
        ]);

        return $user;
    }

    private function branch(array $attributes = []): IprmsaBranch
    {
        return IprmsaBranchFactory::new()->create($attributes);
    }

    private function userWithRole(string $roleSlug, array $attributes = []): User
    {
        $user = User::factory()->create($attributes);
        $user->roles()->attach($this->role($roleSlug));

        return $user;
    }

    private function role(string $slug): Role
    {
        return Role::query()->firstOrCreate(['slug' => $slug], ['name' => str($slug)->headline()]);
    }
}
