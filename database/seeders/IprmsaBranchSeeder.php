<?php

namespace Database\Seeders;

use App\Models\BranchEmailAddress;
use App\Models\IprmsaBranch;
use App\Models\State;
use Illuminate\Database\Seeder;

class IprmsaBranchSeeder extends Seeder
{
    public function run(): void
    {
        $branches = [
            ['state_code' => 'PLS', 'code' => 'IPRMSA-PLS', 'name' => 'IPRMSA UiTM Cawangan Perlis',          'email' => 'iprmsa.perlis@uec.test'],
            ['state_code' => 'KDH', 'code' => 'IPRMSA-KDH', 'name' => 'IPRMSA UiTM Cawangan Kedah',           'email' => 'iprmsa.kedah@uec.test'],
            ['state_code' => 'PNG', 'code' => 'IPRMSA-PNG', 'name' => 'IPRMSA UiTM Cawangan Pulau Pinang',    'email' => 'iprmsa.penang@uec.test'],
            ['state_code' => 'PRK', 'code' => 'IPRMSA-PRK', 'name' => 'IPRMSA UiTM Cawangan Perak',           'email' => 'iprmsa.perak@uec.test'],
            ['state_code' => 'SGR', 'code' => 'IPRMSA-SGR', 'name' => 'IPRMSA UiTM Cawangan Selangor',        'email' => 'iprmsa.selangor@uec.test'],
            ['state_code' => 'NSN', 'code' => 'IPRMSA-NSN', 'name' => 'IPRMSA UiTM Cawangan Negeri Sembilan', 'email' => 'iprmsa.ns@uec.test'],
            ['state_code' => 'MLK', 'code' => 'IPRMSA-MLK', 'name' => 'IPRMSA UiTM Cawangan Melaka',          'email' => 'iprmsa.melaka@uec.test'],
            ['state_code' => 'JHR', 'code' => 'IPRMSA-JHR', 'name' => 'IPRMSA UiTM Cawangan Johor',           'email' => 'iprmsa.johor@uec.test'],
            ['state_code' => 'PHG', 'code' => 'IPRMSA-PHG', 'name' => 'IPRMSA UiTM Cawangan Pahang',          'email' => 'iprmsa.pahang@uec.test'],
            ['state_code' => 'TRG', 'code' => 'IPRMSA-TRG', 'name' => 'IPRMSA UiTM Cawangan Terengganu',      'email' => 'iprmsa.terengganu@uec.test'],
            ['state_code' => 'KTN', 'code' => 'IPRMSA-KTN', 'name' => 'IPRMSA UiTM Cawangan Kelantan',        'email' => 'iprmsa.kelantan@uec.test'],
            ['state_code' => 'SBH', 'code' => 'IPRMSA-SBH', 'name' => 'IPRMSA UiTM Cawangan Sabah',           'email' => 'iprmsa.sabah@uec.test'],
            ['state_code' => 'SWK', 'code' => 'IPRMSA-SWK', 'name' => 'IPRMSA UiTM Cawangan Sarawak',         'email' => 'iprmsa.sarawak@uec.test'],
        ];

        foreach ($branches as $item) {
            $state = State::where('code', $item['state_code'])->firstOrFail();

            $branch = IprmsaBranch::updateOrCreate(
                ['state_id' => $state->id],
                [
                    'name' => $item['name'],
                    'code' => $item['code'],
                    'description' => "Official IPRMSA branch representing UiTM {$state->name}.",
                    'logo_path' => null,
                    'is_active' => true,
                ]
            );

            // Placeholder .test email; replace with approved official addresses only when authorized.
            BranchEmailAddress::updateOrCreate(
                ['email' => $item['email']],
                [
                    'branch_id' => $branch->id,
                    'label' => 'Official',
                    'is_primary' => true,
                ]
            );
        }
    }
}