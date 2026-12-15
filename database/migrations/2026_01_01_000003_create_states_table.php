<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('states', function (Blueprint $table) {
            $table->id();
            $table->string('name', 100)->unique();
            $table->string('code', 10)->unique();
            $table->string('hex_color', 7);
            $table->timestamps();
        });

        // Required reference lookup data for all 13 UiTM state branches
        $now = now();
        DB::table('states')->insert([
            ['name' => 'Perlis', 'code' => 'PLS', 'hex_color' => '#FACC15', 'created_at' => $now, 'updated_at' => $now],
            ['name' => 'Kedah', 'code' => 'KDH', 'hex_color' => '#16834B', 'created_at' => $now, 'updated_at' => $now],
            ['name' => 'Pulau Pinang', 'code' => 'PNG', 'hex_color' => '#60BFF0', 'created_at' => $now, 'updated_at' => $now],
            ['name' => 'Perak', 'code' => 'PRK', 'hex_color' => '#E5C9A0', 'created_at' => $now, 'updated_at' => $now],
            ['name' => 'Selangor', 'code' => 'SGR', 'hex_color' => '#EF3038', 'created_at' => $now, 'updated_at' => $now],
            ['name' => 'Negeri Sembilan', 'code' => 'NSN', 'hex_color' => '#EA761B', 'created_at' => $now, 'updated_at' => $now],
            ['name' => 'Melaka', 'code' => 'MLK', 'hex_color' => '#2855D9', 'created_at' => $now, 'updated_at' => $now],
            ['name' => 'Johor', 'code' => 'JHR', 'hex_color' => '#14264C', 'created_at' => $now, 'updated_at' => $now],
            ['name' => 'Pahang', 'code' => 'PHG', 'hex_color' => '#202124', 'created_at' => $now, 'updated_at' => $now],
            ['name' => 'Terengganu', 'code' => 'TRG', 'hex_color' => '#F5F5F0', 'created_at' => $now, 'updated_at' => $now],
            ['name' => 'Kelantan', 'code' => 'KTN', 'hex_color' => '#981B42', 'created_at' => $now, 'updated_at' => $now],
            ['name' => 'Sabah', 'code' => 'SBH', 'hex_color' => '#159FA8', 'created_at' => $now, 'updated_at' => $now],
            ['name' => 'Sarawak', 'code' => 'SWK', 'hex_color' => '#B58A16', 'created_at' => $now, 'updated_at' => $now],
        ]);
    }

    public function down(): void
    {
        Schema::dropIfExists('states');
    }
};