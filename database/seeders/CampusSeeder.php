<?php

namespace Database\Seeders;

use App\Models\Campus;
use App\Models\State;
use Illuminate\Database\Seeder;

class CampusSeeder extends Seeder
{
    public function run(): void
    {
        $campuses = [
            ['state_code' => 'PLS', 'code' => 'PLS-AR', 'name' => 'UiTM Cawangan Perlis Kampus Arau',                  'city' => 'Arau',                         'is_main_campus' => true],
            ['state_code' => 'KDH', 'code' => 'KDH-SP', 'name' => 'UiTM Cawangan Kedah Kampus Sungai Petani',          'city' => 'Merbok',                       'is_main_campus' => true],
            ['state_code' => 'PNG', 'code' => 'PNG-PP', 'name' => 'UiTM Cawangan Pulau Pinang Kampus Permatang Pauh',  'city' => 'Permatang Pauh',               'is_main_campus' => true],
            ['state_code' => 'PNG', 'code' => 'PNG-BT', 'name' => 'UiTM Cawangan Pulau Pinang Kampus Bertam',          'city' => 'Kepala Batas',                 'is_main_campus' => false],
            ['state_code' => 'PRK', 'code' => 'PRK-SI', 'name' => 'UiTM Cawangan Perak Kampus Seri Iskandar',          'city' => 'Seri Iskandar',                'is_main_campus' => true],
            ['state_code' => 'PRK', 'code' => 'PRK-TP', 'name' => 'UiTM Cawangan Perak Kampus Tapah',                  'city' => 'Tapah',                        'is_main_campus' => false],
            ['state_code' => 'SGR', 'code' => 'SGR-SA', 'name' => 'UiTM Shah Alam',                                    'city' => 'Shah Alam',                    'is_main_campus' => true],
            ['state_code' => 'SGR', 'code' => 'SGR-PA', 'name' => 'UiTM Cawangan Selangor Kampus Puncak Alam',         'city' => 'Bandar Puncak Alam',           'is_main_campus' => false],
            ['state_code' => 'SGR', 'code' => 'SGR-PP', 'name' => 'UiTM Cawangan Selangor Kampus Puncak Perdana',      'city' => 'Shah Alam',                    'is_main_campus' => false],
            ['state_code' => 'NSN', 'code' => 'NSN-KP', 'name' => 'UiTM Cawangan Negeri Sembilan Kampus Kuala Pilah',  'city' => 'Kuala Pilah',                  'is_main_campus' => true],
            ['state_code' => 'NSN', 'code' => 'NSN-S3', 'name' => 'UiTM Cawangan Negeri Sembilan Kampus Seremban',     'city' => 'Seremban',                     'is_main_campus' => false],
            ['state_code' => 'NSN', 'code' => 'NSN-RB', 'name' => 'UiTM Cawangan Negeri Sembilan Kampus Rembau',       'city' => 'Rembau',                       'is_main_campus' => false],
            ['state_code' => 'MLK', 'code' => 'MLK-AG', 'name' => 'UiTM Cawangan Melaka Kampus Alor Gajah',            'city' => 'Alor Gajah',                   'is_main_campus' => true],
            ['state_code' => 'MLK', 'code' => 'MLK-BM', 'name' => 'UiTM Cawangan Melaka Kampus Bandaraya Melaka',      'city' => 'Melaka',                       'is_main_campus' => false],
            ['state_code' => 'MLK', 'code' => 'MLK-JS', 'name' => 'UiTM Cawangan Melaka Kampus Jasin',                 'city' => 'Merlimau',                     'is_main_campus' => false],
            ['state_code' => 'JHR', 'code' => 'JHR-SG', 'name' => 'UiTM Cawangan Johor Kampus Segamat',                'city' => 'Segamat',                      'is_main_campus' => true],
            ['state_code' => 'JHR', 'code' => 'JHR-PG', 'name' => 'UiTM Cawangan Johor Kampus Pasir Gudang',           'city' => 'Pasir Gudang',                 'is_main_campus' => false],
            ['state_code' => 'PHG', 'code' => 'PHG-JK', 'name' => 'UiTM Cawangan Pahang Kampus Jengka',                'city' => 'Bandar Tun Abdul Razak Jengka', 'is_main_campus' => true],
            ['state_code' => 'PHG', 'code' => 'PHG-RB', 'name' => 'UiTM Cawangan Pahang Kampus Raub',                  'city' => 'Raub',                         'is_main_campus' => false],
            ['state_code' => 'TRG', 'code' => 'TRG-DG', 'name' => 'UiTM Cawangan Terengganu Kampus Dungun',            'city' => 'Dungun',                       'is_main_campus' => true],
            ['state_code' => 'TRG', 'code' => 'TRG-KT', 'name' => 'UiTM Cawangan Terengganu Kampus Kuala Terengganu',  'city' => 'Kuala Terengganu',             'is_main_campus' => false],
            ['state_code' => 'TRG', 'code' => 'TRG-BB', 'name' => 'UiTM Cawangan Terengganu Kampus Bukit Besi',        'city' => 'Bukit Besi',                   'is_main_campus' => false],
            ['state_code' => 'KTN', 'code' => 'KTN-MC', 'name' => 'UiTM Cawangan Kelantan Kampus Machang',             'city' => 'Machang',                      'is_main_campus' => true],
            ['state_code' => 'KTN', 'code' => 'KTN-KB', 'name' => 'UiTM Cawangan Kelantan Kampus Kota Bharu',          'city' => 'Kota Bharu',                   'is_main_campus' => false],
            ['state_code' => 'SBH', 'code' => 'SBH-KK', 'name' => 'UiTM Cawangan Sabah Kampus Kota Kinabalu',          'city' => 'Kota Kinabalu',                'is_main_campus' => true],
            ['state_code' => 'SBH', 'code' => 'SBH-TW', 'name' => 'UiTM Cawangan Sabah Kampus Tawau',                  'city' => 'Tawau',                        'is_main_campus' => false],
            ['state_code' => 'SWK', 'code' => 'SWK-SM', 'name' => 'UiTM Cawangan Sarawak Kampus Samarahan',            'city' => 'Kota Samarahan',               'is_main_campus' => true],
            ['state_code' => 'SWK', 'code' => 'SWK-S2', 'name' => 'UiTM Cawangan Sarawak Kampus Samarahan 2',          'city' => 'Kota Samarahan',               'is_main_campus' => false],
            ['state_code' => 'SWK', 'code' => 'SWK-MK', 'name' => 'UiTM Cawangan Sarawak Kampus Mukah',                'city' => 'Mukah',                        'is_main_campus' => false],
        ];

        foreach ($campuses as $item) {
            $state = State::where('code', $item['state_code'])->firstOrFail();

            Campus::updateOrCreate(
                ['code' => $item['code']],
                [
                    'state_id' => $state->id,
                    'name' => $item['name'],
                    'address' => null,
                    'city' => $item['city'],
                    'is_main_campus' => $item['is_main_campus'],
                ]
            );
        }
    }
}