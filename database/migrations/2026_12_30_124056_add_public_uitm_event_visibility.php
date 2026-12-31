<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Run the migrations.
     */
    public function up(): void
    {
        Schema::table('events', function (Blueprint $table): void {
            $visibility = $table->enum('visibility', ['public', 'uitm_only', 'branch_only', 'public_uitm'])
                ->default('public');

            if (DB::connection()->getDriverName() === 'mysql') {
                $visibility->charset('utf8mb4')->collation('utf8mb4_unicode_ci');
            }

            $visibility->change();
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        if (DB::table('events')->where('visibility', 'public_uitm')->exists()) {
            throw new RuntimeException('Cannot remove Public & UiTM visibility while events use it.');
        }

        Schema::table('events', function (Blueprint $table): void {
            $visibility = $table->enum('visibility', ['public', 'uitm_only', 'branch_only'])
                ->default('public');

            if (DB::connection()->getDriverName() === 'mysql') {
                $visibility->charset('utf8mb4')->collation('utf8mb4_unicode_ci');
            }

            $visibility->change();
        });
    }
};
