<?php

namespace Database\Seeders;

use App\Models\State;
use Illuminate\Database\Seeder;

class StateSeeder extends Seeder
{
    public function run(): void
    {
        $states = [
            ['name' => 'Perlis',          'code' => 'PLS', 'hex_color' => '#FACC15'],
            ['name' => 'Kedah',           'code' => 'KDH', 'hex_color' => '#16834B'],
            ['name' => 'Pulau Pinang',    'code' => 'PNG', 'hex_color' => '#60BFF0'],
            ['name' => 'Perak',           'code' => 'PRK', 'hex_color' => '#E5C9A0'],
            ['name' => 'Selangor',        'code' => 'SGR', 'hex_color' => '#EF3038'],
            ['name' => 'Negeri Sembilan', 'code' => 'NSN', 'hex_color' => '#EA761B'],
            ['name' => 'Melaka',          'code' => 'MLK', 'hex_color' => '#2855D9'],
            ['name' => 'Johor',           'code' => 'JHR', 'hex_color' => '#14264C'],
            ['name' => 'Pahang',          'code' => 'PHG', 'hex_color' => '#202124'],
            ['name' => 'Terengganu',      'code' => 'TRG', 'hex_color' => '#F5F5F0'],
            ['name' => 'Kelantan',        'code' => 'KTN', 'hex_color' => '#981B42'],
            ['name' => 'Sabah',           'code' => 'SBH', 'hex_color' => '#159FA8'],
            ['name' => 'Sarawak',         'code' => 'SWK', 'hex_color' => '#B58A16'],
        ];

        foreach ($states as $state) {
            State::updateOrCreate(
                ['code' => $state['code']],
                [
                    'name' => $state['name'],
                    'hex_color' => $state['hex_color'],
                ]
            );
        }
    }
}