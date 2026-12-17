<?php

namespace Database\Seeders;

use App\Models\Announcement;
use App\Models\Attendance;
use App\Models\Bookmark;
use App\Models\BranchMember;
use App\Models\CalendarEventSync;
use App\Models\Campus;
use App\Models\Event;
use App\Models\EventApproval;
use App\Models\EventCategory;
use App\Models\EventImage;
use App\Models\Feedback;
use App\Models\GoogleCalendarConnection;
use App\Models\IprmsaBranch;
use App\Models\Notification;
use App\Models\Registration;
use App\Models\Role;
use App\Models\Ticket;
use App\Models\User;
use App\Models\UserRole;
use Illuminate\Database\Seeder;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;

class DevelopmentSampleDataSeeder extends Seeder
{
    public function run(): void
    {
        if (! app()->environment(['local', 'development', 'testing'])) {
            $this->command?->warn('Skipping DevelopmentSampleDataSeeder outside local/development/testing environments.');
            return;
        }

        // Fictional local-development accounts only (RFC 2606 .test domain). Never use in production.
        $devPassword = Hash::make('DevOnly!2026');

        $admin = User::updateOrCreate(
            ['email' => 'dev.admin@uec.test'],
            [
                'name' => 'Dev System Admin',
                'email_verified_at' => now(),
                'password' => $devPassword,
                'user_type' => 'staff',
                'uitm_id' => 'DEV-ADM-001',
                'phone_number' => '010-0000001',
                'is_active' => true,
            ]
        );

        $ketuaSgr = User::updateOrCreate(
            ['email' => 'dev.ketua.sgr@uec.test'],
            [
                'name' => 'Dev Ketua Selangor',
                'email_verified_at' => now(),
                'password' => $devPassword,
                'user_type' => 'staff',
                'uitm_id' => 'DEV-STF-SGR01',
                'phone_number' => '010-0000002',
                'is_active' => true,
            ]
        );

        $staffSgr = User::updateOrCreate(
            ['email' => 'dev.staff.sgr@uec.test'],
            [
                'name' => 'Dev Staff Selangor',
                'email_verified_at' => now(),
                'password' => $devPassword,
                'user_type' => 'staff',
                'uitm_id' => 'DEV-STF-SGR02',
                'phone_number' => '010-0000003',
                'is_active' => true,
            ]
        );

        $ketuaNsn = User::updateOrCreate(
            ['email' => 'dev.ketua.nsn@uec.test'],
            [
                'name' => 'Dev Ketua NSN',
                'email_verified_at' => now(),
                'password' => $devPassword,
                'user_type' => 'staff',
                'uitm_id' => 'DEV-STF-NSN01',
                'phone_number' => '010-0000004',
                'is_active' => true,
            ]
        );

        $staffJhr = User::updateOrCreate(
            ['email' => 'dev.staff.jhr@uec.test'],
            [
                'name' => 'Dev Staff Johor',
                'email_verified_at' => now(),
                'password' => $devPassword,
                'user_type' => 'staff',
                'uitm_id' => 'DEV-STF-JHR01',
                'phone_number' => '010-0000005',
                'is_active' => true,
            ]
        );

        $uitmStaff = User::updateOrCreate(
            ['email' => 'dev.uitmstaff@uec.test'],
            [
                'name' => 'Dev UiTM Staff',
                'email_verified_at' => now(),
                'password' => $devPassword,
                'user_type' => 'staff',
                'uitm_id' => 'DEV-STF-90001',
                'phone_number' => '010-0000006',
                'is_active' => true,
            ]
        );

        $student1 = User::updateOrCreate(
            ['email' => 'dev.student1@uec.test'],
            [
                'name' => 'Dev Student Satu',
                'email_verified_at' => now(),
                'password' => $devPassword,
                'user_type' => 'student',
                'uitm_id' => 'DEV-STU-202601',
                'phone_number' => '010-0000007',
                'is_active' => true,
            ]
        );

        $student2 = User::updateOrCreate(
            ['email' => 'dev.student2@uec.test'],
            [
                'name' => 'Dev Student Dua',
                'email_verified_at' => now(),
                'password' => $devPassword,
                'user_type' => 'student',
                'uitm_id' => 'DEV-STU-202602',
                'phone_number' => '010-0000008',
                'is_active' => true,
            ]
        );

        // Assign Roles
        $roles = Role::pluck('id', 'slug');
        $roleAssignments = [
            [$admin->id,     $roles['system_admin']],
            [$ketuaSgr->id,  $roles['iprmsa_ketua_staff']],
            [$staffSgr->id,  $roles['iprmsa_branch_staff']],
            [$ketuaNsn->id,  $roles['iprmsa_ketua_staff']],
            [$staffJhr->id,  $roles['iprmsa_branch_staff']],
            [$uitmStaff->id, $roles['uitm_staff']],
            [$student1->id,  $roles['uitm_student']],
            [$student2->id,  $roles['uitm_student']],
        ];

        foreach ($roleAssignments as [$userId, $roleId]) {
            UserRole::updateOrCreate(
                ['user_id' => $userId, 'role_id' => $roleId],
                ['assigned_by' => $admin->id]
            );
        }

        // Branches & Campuses
        $branchSgr = IprmsaBranch::where('code', 'IPRMSA-SGR')->firstOrFail();
        $branchNsn = IprmsaBranch::where('code', 'IPRMSA-NSN')->firstOrFail();
        $branchJhr = IprmsaBranch::where('code', 'IPRMSA-JHR')->firstOrFail();

        $campusSgr = Campus::where('code', 'SGR-SA')->firstOrFail();
        $campusNsn = Campus::where('code', 'NSN-S3')->firstOrFail();
        $campusJhr = Campus::where('code', 'JHR-SG')->firstOrFail();

        // Branch Memberships
        BranchMember::updateOrCreate(
            ['branch_id' => $branchSgr->id, 'user_id' => $ketuaSgr->id],
            ['position' => 'Ketua Staff', 'is_lead' => true, 'joined_at' => now()->subYear()->toDateString()]
        );
        BranchMember::updateOrCreate(
            ['branch_id' => $branchSgr->id, 'user_id' => $staffSgr->id],
            ['position' => 'Event Coordinator', 'is_lead' => false, 'joined_at' => now()->subMonths(6)->toDateString()]
        );
        BranchMember::updateOrCreate(
            ['branch_id' => $branchNsn->id, 'user_id' => $ketuaNsn->id],
            ['position' => 'Ketua Staff', 'is_lead' => true, 'joined_at' => now()->subMonths(10)->toDateString()]
        );
        BranchMember::updateOrCreate(
            ['branch_id' => $branchJhr->id, 'user_id' => $staffJhr->id],
            ['position' => 'Program Executive', 'is_lead' => true, 'joined_at' => now()->subMonths(4)->toDateString()]
        );

        // Categories
        $catSeminar = EventCategory::where('slug', 'seminar')->firstOrFail();
        $catWorkshop = EventCategory::where('slug', 'workshop')->firstOrFail();
        $catLeadership = EventCategory::where('slug', 'leadership')->firstOrFail();

        // Events (separate lifecycle `status` & workflow `approval_status`)
        $publishedEvent = Event::updateOrCreate(
            ['slug' => 'dev-uitm-digital-innovation-seminar-sgr'],
            [
                'branch_id' => $branchSgr->id,
                'campus_id' => $campusSgr->id,
                'category_id' => $catSeminar->id,
                'created_by' => $staffSgr->id,
                'title' => '[DEV] UiTM Digital Innovation Seminar',
                'description' => 'Sample approved and published seminar for development and calendar display verification.',
                'venue' => 'Dewan Seminar Utama (Sample Venue)',
                'start_datetime' => now()->addDays(14)->setTime(9, 0),
                'end_datetime' => now()->addDays(14)->setTime(13, 0),
                'registration_deadline' => now()->addDays(12)->setTime(23, 59),
                'capacity' => 100,
                'visibility' => 'public',
                'status' => 'published',
                'approval_status' => 'approved',
                'approved_by' => $ketuaSgr->id,
                'approved_at' => now()->subDay(),
            ]
        );

        $pendingEvent = Event::updateOrCreate(
            ['slug' => 'dev-iprmsa-leadership-workshop-nsn'],
            [
                'branch_id' => $branchNsn->id,
                'campus_id' => $campusNsn->id,
                'category_id' => $catWorkshop->id,
                'created_by' => $ketuaNsn->id,
                'title' => '[DEV] IPRMSA Leadership Workshop',
                'description' => 'Sample event pending approval workflow verification.',
                'venue' => 'Bilik Latihan Seremban (Sample Venue)',
                'start_datetime' => now()->addDays(21)->setTime(8, 30),
                'end_datetime' => now()->addDays(21)->setTime(16, 30),
                'registration_deadline' => now()->addDays(19)->setTime(23, 59),
                'capacity' => 50,
                'visibility' => 'uitm_only',
                'status' => 'draft',
                'approval_status' => 'pending',
                'approved_by' => null,
                'approved_at' => null,
            ]
        );

        Event::updateOrCreate(
            ['slug' => 'dev-johor-student-leadership-forum'],
            [
                'branch_id' => $branchJhr->id,
                'campus_id' => $campusJhr->id,
                'category_id' => $catLeadership->id,
                'created_by' => $staffJhr->id,
                'title' => '[DEV] Johor Student Leadership Forum',
                'description' => 'Sample branch-only draft event for visibility filtering tests.',
                'venue' => 'Auditorium Segamat (Sample Venue)',
                'start_datetime' => now()->addDays(30)->setTime(9, 0),
                'end_datetime' => now()->addDays(30)->setTime(12, 0),
                'registration_deadline' => now()->addDays(28)->setTime(23, 59),
                'capacity' => 60,
                'visibility' => 'branch_only',
                'status' => 'draft',
                'approval_status' => 'pending',
                'approved_by' => null,
                'approved_at' => null,
            ]
        );

        // Event Image
        EventImage::updateOrCreate(
            ['event_id' => $publishedEvent->id, 'image_path' => 'events/dev-sample-banner.jpg'],
            [
                'caption' => 'Sample Event Banner (Placeholder)',
                'is_banner' => true,
                'sort_order' => 0,
            ]
        );

        // Event Approval Trail
        EventApproval::updateOrCreate(
            ['event_id' => $publishedEvent->id, 'reviewed_by' => $staffSgr->id, 'action' => 'submitted'],
            ['remarks' => 'Submitted for branch head verification.']
        );
        EventApproval::updateOrCreate(
            ['event_id' => $publishedEvent->id, 'reviewed_by' => $ketuaSgr->id, 'action' => 'approved'],
            ['remarks' => 'Approved for public calendar display.']
        );
        EventApproval::updateOrCreate(
            ['event_id' => $pendingEvent->id, 'reviewed_by' => $ketuaNsn->id, 'action' => 'submitted'],
            ['remarks' => 'Awaiting final confirmation.']
        );

        // Registrations (UiTM Students + Public Guest with user_id = null)
        $regStudent = Registration::updateOrCreate(
            ['event_id' => $publishedEvent->id, 'participant_email' => $student1->email],
            [
                'user_id' => $student1->id,
                'participant_name' => $student1->name,
                'participant_phone' => $student1->phone_number,
                'participant_type' => 'uitm_student',
                'uitm_id' => $student1->uitm_id,
                'organization_faculty' => 'Sample Faculty (CDIM)',
                'status' => 'confirmed',
                'registered_at' => now()->subHours(10),
            ]
        );

        $regPublic = Registration::updateOrCreate(
            ['event_id' => $publishedEvent->id, 'participant_email' => 'dev.public.guest@example.test'],
            [
                'user_id' => null,
                'participant_name' => 'Dev Public Guest',
                'participant_phone' => '010-0000099',
                'participant_type' => 'public',
                'uitm_id' => null,
                'organization_faculty' => 'External Sample Organization',
                'status' => 'confirmed',
                'registered_at' => now()->subHours(8),
            ]
        );

        // Tickets (1-to-1 with registrations)
        $ticketStudent = Ticket::updateOrCreate(
            ['registration_id' => $regStudent->id],
            [
                'ticket_code' => 'UEC-2026-DEV001',
                'qr_payload' => hash('sha256', 'UEC-2026-DEV001-SAMPLE'),
                'status' => 'used',
                'issued_at' => now()->subHours(10),
            ]
        );

        Ticket::updateOrCreate(
            ['registration_id' => $regPublic->id],
            [
                'ticket_code' => 'UEC-2026-DEV002',
                'qr_payload' => hash('sha256', 'UEC-2026-DEV002-SAMPLE'),
                'status' => 'valid',
                'issued_at' => now()->subHours(8),
            ]
        );

        // Attendance (1-to-1 with ticket)
        Attendance::updateOrCreate(
            ['ticket_id' => $ticketStudent->id],
            [
                'checked_in_by' => $staffSgr->id,
                'checked_in_at' => now()->subHours(2),
                'check_in_method' => 'qr_scan',
                'notes' => 'Sample check-in verification record.',
            ]
        );

        // Feedback (1-to-1 with registration)
        Feedback::updateOrCreate(
            ['registration_id' => $regStudent->id],
            [
                'event_id' => $publishedEvent->id,
                'rating' => 5,
                'comments' => 'Sample feedback entry for development testing.',
                'is_anonymous' => false,
            ]
        );

        // Google Calendar Connection & Sync (dummy non-functional dev tokens)
        GoogleCalendarConnection::updateOrCreate(
            ['user_id' => $student1->id],
            [
                'google_email' => 'dev.student1.calendar@uec.test',
                'calendar_id' => 'primary',
                'access_token' => 'DUMMY_DEV_ACCESS_TOKEN_NOT_VALID',
                'refresh_token' => 'DUMMY_DEV_REFRESH_TOKEN_NOT_VALID',
                'token_expires_at' => now()->addHour(),
                'is_sync_enabled' => true,
            ]
        );

        CalendarEventSync::updateOrCreate(
            ['user_id' => $student1->id, 'event_id' => $publishedEvent->id],
            [
                'google_event_id' => 'dev-gcal-evt-0001',
                'sync_status' => 'synced',
                'last_synced_at' => now()->subHours(3),
            ]
        );

        // Bookmark
        Bookmark::updateOrCreate(
            ['user_id' => $student2->id, 'event_id' => $publishedEvent->id],
            []
        );

        // Notification
        Notification::updateOrCreate(
            ['user_id' => $student1->id, 'title' => 'Registration Confirmed', 'type' => 'registration'],
            [
                'message' => 'Your sample registration for [DEV] UiTM Digital Innovation Seminar is confirmed.',
                'action_url' => '/events/' . $publishedEvent->slug,
                'read_at' => null,
            ]
        );

        // Announcements (system-wide + branch-specific)
        Announcement::updateOrCreate(
            ['title' => '[DEV] Welcome to UEC Staging Environment', 'branch_id' => null],
            [
                'created_by' => $admin->id,
                'content' => 'System-wide sample announcement across all 13 UiTM state branches.',
                'is_pinned' => true,
                'published_at' => now()->subDay(),
                'expires_at' => now()->addDays(60),
            ]
        );

        Announcement::updateOrCreate(
            ['title' => '[DEV] Selangor Branch Registration Notice', 'branch_id' => $branchSgr->id],
            [
                'created_by' => $ketuaSgr->id,
                'content' => 'Branch-specific sample announcement for IPRMSA UiTM Cawangan Selangor.',
                'is_pinned' => false,
                'published_at' => now()->subHours(12),
                'expires_at' => now()->addDays(14),
            ]
        );

        // Audit Log (insertOrIgnore via DB avoids double-encoding JSON regardless of model cast)
        $exists = DB::table('audit_logs')
            ->where('action', 'event.approved')
            ->where('auditable_type', Event::class)
            ->where('auditable_id', $publishedEvent->id)
            ->exists();

        if (! $exists) {
            DB::table('audit_logs')->insert([
                'user_id' => $ketuaSgr->id,
                'action' => 'event.approved',
                'auditable_type' => Event::class,
                'auditable_id' => $publishedEvent->id,
                'old_values' => json_encode(['approval_status' => 'pending', 'status' => 'draft']),
                'new_values' => json_encode(['approval_status' => 'approved', 'status' => 'published']),
                'ip_address' => '127.0.0.1',
                'user_agent' => 'UEC-Seeder/1.0',
                'created_at' => now(),
                'updated_at' => now(),
            ]);
        }
    }
}