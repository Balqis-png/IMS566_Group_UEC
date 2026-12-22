<?php

namespace Database\Seeders;

use App\Models\Role;
use Illuminate\Database\Seeder;

class RoleSeeder extends Seeder
{
    public function run(): void
    {
        $roles = [
            [
                'name' => 'System Admin',
                'slug' => 'system_admin',
                'description' => 'Full platform governance across all 13 UiTM state branches, users, roles, and audit logs.',
            ],
            [
                'name' => 'IPRMSA Ketua Staff',
                'slug' => 'iprmsa_ketua_staff',
                'description' => 'Branch head overseeing branch staff, event approvals, branch announcements, and reporting.',
            ],
            [
                'name' => 'IPRMSA Branch Staff',
                'slug' => 'iprmsa_branch_staff',
                'description' => 'Authorized branch committee staff managing events, registrations, ticket scanning, and attendance.',
            ],
            [
                'name' => 'UiTM Student',
                'slug' => 'uitm_student',
                'description' => 'Authenticated UiTM student who can browse events, register, receive tickets, bookmark, sync calendar, and submit feedback.',
            ],
            [
                'name' => 'UiTM Staff',
                'slug' => 'uitm_staff',
                'description' => 'Authenticated UiTM staff member who can browse events, register, receive tickets, bookmark, sync calendar, and submit feedback.',
            ],
        ];

        foreach ($roles as $role) {
            Role::updateOrCreate(
                ['slug' => $role['slug']],
                [
                    'name' => $role['name'],
                    'description' => $role['description'],
                ]
            );
        }
    }
}