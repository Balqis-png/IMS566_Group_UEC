<?php

namespace Database\Seeders;

use App\Models\IprmsaBranch;
use App\Models\User;
use Illuminate\Database\Seeder;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;

class BranchAccountsSeeder extends Seeder
{
    public function run(): void
    {
        $selangorBranchId = IprmsaBranch::where('code', 'IPRMSA-SGR')->value('id') ?? 5;

        $accounts = [
            ['branch_id' => 1,  'name' => 'Staff IPRMSA Perlis',          'email' => 'perlis@iprmsa.uitm.edu.my',       'password' => 'Perlis',    'role' => 'iprmsa_branch_staff', 'position' => 'Branch Staff', 'is_lead' => 0],
            ['branch_id' => 2,  'name' => 'Staff IPRMSA Kedah',           'email' => 'kedah@iprmsa.uitm.edu.my',        'password' => 'Kedah',     'role' => 'iprmsa_branch_staff', 'position' => 'Branch Staff', 'is_lead' => 0],
            ['branch_id' => 3,  'name' => 'Staff IPRMSA Pulau Pinang',    'email' => 'penang@iprmsa.uitm.edu.my',       'password' => 'Penang',    'role' => 'iprmsa_branch_staff', 'position' => 'Branch Staff', 'is_lead' => 0],
            ['branch_id' => 4,  'name' => 'Staff IPRMSA Perak',           'email' => 'perak@iprmsa.uitm.edu.my',        'password' => 'Perak',     'role' => 'iprmsa_branch_staff', 'position' => 'Branch Staff', 'is_lead' => 0],
            ['branch_id' => 5,  'name' => 'Staff IPRMSA Selangor',        'email' => 'selangor@iprmsa.uitm.edu.my',     'password' => 'Selangor',  'role' => 'iprmsa_branch_staff', 'position' => 'Branch Staff', 'is_lead' => 0],
            ['branch_id' => 6,  'name' => 'Staff IPRMSA Negeri Sembilan', 'email' => 'nsembilan@iprmsa.uitm.edu.my',    'password' => 'Nsembilan', 'role' => 'iprmsa_branch_staff', 'position' => 'Branch Staff', 'is_lead' => 0],
            ['branch_id' => 7,  'name' => 'Staff IPRMSA Melaka',          'email' => 'melaka@iprmsa.uitm.edu.my',       'password' => 'Melaka',    'role' => 'iprmsa_branch_staff', 'position' => 'Branch Staff', 'is_lead' => 0],
            ['branch_id' => 8,  'name' => 'Staff IPRMSA Johor',           'email' => 'johor@iprmsa.uitm.edu.my',        'password' => 'Johor',     'role' => 'iprmsa_branch_staff', 'position' => 'Branch Staff', 'is_lead' => 0],
            ['branch_id' => 9,  'name' => 'Staff IPRMSA Pahang',          'email' => 'pahang@iprmsa.uitm.edu.my',       'password' => 'Pahang',    'role' => 'iprmsa_branch_staff', 'position' => 'Branch Staff', 'is_lead' => 0],
            ['branch_id' => 10, 'name' => 'Staff IPRMSA Terengganu',      'email' => 'terengganu@iprmsa.uitm.edu.my',   'password' => 'Terengganu', 'role' => 'iprmsa_branch_staff', 'position' => 'Branch Staff', 'is_lead' => 0],
            ['branch_id' => 11, 'name' => 'Staff IPRMSA Kelantan',        'email' => 'kelantan@iprmsa.uitm.edu.my',     'password' => 'Kelantan',  'role' => 'iprmsa_branch_staff', 'position' => 'Branch Staff', 'is_lead' => 0],
            ['branch_id' => 12, 'name' => 'Staff IPRMSA Sabah',           'email' => 'sabah@iprmsa.uitm.edu.my',        'password' => 'Sabah',     'role' => 'iprmsa_branch_staff', 'position' => 'Branch Staff', 'is_lead' => 0],
            ['branch_id' => 13, 'name' => 'Staff IPRMSA Sarawak',         'email' => 'sarawak@iprmsa.uitm.edu.my',      'password' => 'Sarawak',   'role' => 'iprmsa_branch_staff', 'position' => 'Branch Staff', 'is_lead' => 0],
            ['branch_id' => $selangorBranchId, 'name' => 'Ketua Staff', 'email' => 'ketua@iprmsa.uitm.edu.my', 'password' => 'Ketua', 'role' => 'iprmsa_ketua_staff', 'position' => 'Ketua Staff', 'is_lead' => 1],
        ];

        foreach ($accounts as $a) {
            $user = User::updateOrCreate(
                ['email' => $a['email']],
                [
                    'name' => $a['name'],
                    'password' => Hash::make($a['password']),
                ]
            );

            $roleId = DB::table('roles')->where('slug', $a['role'])->value('id');

            if ($roleId) {
                DB::table('user_roles')->where('user_id', $user->id)->delete();
                DB::table('user_roles')->insert([
                    'user_id' => $user->id,
                    'role_id' => $roleId,
                    'created_at' => now(),
                    'updated_at' => now(),
                ]);
            }

            DB::table('branch_members')->updateOrInsert(
                ['user_id' => $user->id],
                [
                    'branch_id' => $a['branch_id'],
                    'position' => $a['position'],
                    'is_lead' => $a['is_lead'],
                    'created_at' => now(),
                    'updated_at' => now(),
                ]
            );
        }
    }
}