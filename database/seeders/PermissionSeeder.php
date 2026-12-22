<?php

namespace Database\Seeders;

use App\Models\Permission;
use App\Models\Role;
use Illuminate\Database\Seeder;
use Illuminate\Support\Facades\DB;

class PermissionSeeder extends Seeder
{
    public function run(): void
    {
        $permissions = [
            // Users & RBAC
            ['name' => 'View Users',                 'slug' => 'users.view',                 'module' => 'users'],
            ['name' => 'Manage Users',               'slug' => 'users.manage',               'module' => 'users'],
            ['name' => 'Assign Roles',               'slug' => 'roles.assign',               'module' => 'roles'],
            ['name' => 'Manage Roles & Permissions', 'slug' => 'roles.manage',               'module' => 'roles'],

            // Branches & Campuses
            ['name' => 'View Branches',              'slug' => 'branches.view',              'module' => 'branches'],
            ['name' => 'Manage Branches',            'slug' => 'branches.manage',            'module' => 'branches'],
            ['name' => 'Manage Branch Members',      'slug' => 'branches.members.manage',    'module' => 'branches'],
            ['name' => 'Manage Campuses',            'slug' => 'campuses.manage',            'module' => 'campuses'],

            // Events
            ['name' => 'View Published Events',      'slug' => 'events.view',                'module' => 'events'],
            ['name' => 'Create Events',              'slug' => 'events.create',              'module' => 'events'],
            ['name' => 'Update Events',              'slug' => 'events.update',              'module' => 'events'],
            ['name' => 'Delete Events',              'slug' => 'events.delete',              'module' => 'events'],
            ['name' => 'Submit Events for Approval', 'slug' => 'events.submit',              'module' => 'events'],
            ['name' => 'Approve or Reject Events',   'slug' => 'events.approve',             'module' => 'events'],
            ['name' => 'Manage Event Categories',    'slug' => 'event_categories.manage',    'module' => 'events'],

            // Registrations, Tickets, Attendance & Feedback
            ['name' => 'Register for Events',        'slug' => 'registrations.create',       'module' => 'registrations'],
            ['name' => 'View Own Registrations',     'slug' => 'registrations.view_own',     'module' => 'registrations'],
            ['name' => 'View Branch Registrations',  'slug' => 'registrations.view_branch',  'module' => 'registrations'],
            ['name' => 'Manage Registrations',       'slug' => 'registrations.manage',       'module' => 'registrations'],
            ['name' => 'Scan Tickets',               'slug' => 'tickets.scan',               'module' => 'tickets'],
            ['name' => 'Revoke Tickets',             'slug' => 'tickets.revoke',             'module' => 'tickets'],
            ['name' => 'Record Attendance',          'slug' => 'attendance.record',          'module' => 'attendance'],
            ['name' => 'View Attendance',            'slug' => 'attendance.view',            'module' => 'attendance'],
            ['name' => 'Submit Feedback',            'slug' => 'feedback.create',            'module' => 'feedback'],
            ['name' => 'View Feedback',              'slug' => 'feedback.view',              'module' => 'feedback'],

            // Engagement, Announcements, Calendar & Audit
            ['name' => 'Manage Bookmarks',           'slug' => 'bookmarks.manage',           'module' => 'bookmarks'],
            ['name' => 'Sync Google Calendar',       'slug' => 'calendar.sync',              'module' => 'calendar'],
            ['name' => 'View Notifications',         'slug' => 'notifications.view',         'module' => 'notifications'],
            ['name' => 'View Announcements',         'slug' => 'announcements.view',         'module' => 'announcements'],
            ['name' => 'Manage Branch Announcements','slug' => 'announcements.manage_branch','module' => 'announcements'],
            ['name' => 'Manage System Announcements','slug' => 'announcements.manage_all',   'module' => 'announcements'],
            ['name' => 'View Audit Logs',            'slug' => 'audit_logs.view',            'module' => 'audit_logs'],
        ];

        foreach ($permissions as $permission) {
            Permission::updateOrCreate(
                ['slug' => $permission['slug']],
                [
                    'name' => $permission['name'],
                    'module' => $permission['module'],
                ]
            );
        }

        $allSlugs = array_column($permissions, 'slug');

        $rolePermissionsMap = [
            'system_admin' => $allSlugs,
            'iprmsa_ketua_staff' => [
                'users.view',
                'branches.view', 'branches.members.manage',
                'events.view', 'events.create', 'events.update', 'events.delete', 'events.submit', 'events.approve',
                'registrations.create', 'registrations.view_own', 'registrations.view_branch', 'registrations.manage',
                'tickets.scan', 'tickets.revoke',
                'attendance.record', 'attendance.view',
                'feedback.create', 'feedback.view',
                'bookmarks.manage', 'calendar.sync', 'notifications.view',
                'announcements.view', 'announcements.manage_branch',
                'audit_logs.view',
            ],
            'iprmsa_branch_staff' => [
                'branches.view',
                'events.view', 'events.create', 'events.update', 'events.submit',
                'registrations.create', 'registrations.view_own', 'registrations.view_branch',
                'tickets.scan',
                'attendance.record', 'attendance.view',
                'feedback.create', 'feedback.view',
                'bookmarks.manage', 'calendar.sync', 'notifications.view',
                'announcements.view', 'announcements.manage_branch',
            ],
            'uitm_staff' => [
                'branches.view',
                'events.view',
                'registrations.create', 'registrations.view_own',
                'feedback.create',
                'bookmarks.manage', 'calendar.sync', 'notifications.view',
                'announcements.view',
            ],
            'uitm_student' => [
                'branches.view',
                'events.view',
                'registrations.create', 'registrations.view_own',
                'feedback.create',
                'bookmarks.manage', 'calendar.sync', 'notifications.view',
                'announcements.view',
            ],
        ];

        $permissionsBySlug = Permission::pluck('id', 'slug');

        foreach ($rolePermissionsMap as $roleSlug => $slugs) {
            $role = Role::where('slug', $roleSlug)->first();
            if (! $role) {
                continue;
            }

            foreach ($slugs as $slug) {
                $permissionId = $permissionsBySlug[$slug] ?? null;
                if (! $permissionId) {
                    continue;
                }

                // Uses query builder insertOrIgnore so it works cleanly regardless of pivot timestamps.
                DB::table('role_permissions')->insertOrIgnore([
                    'role_id' => $role->id,
                    'permission_id' => $permissionId,
                ]);
            }
        }
    }
}