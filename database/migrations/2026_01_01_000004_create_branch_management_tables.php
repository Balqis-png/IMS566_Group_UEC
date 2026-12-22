<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('iprmsa_branches', function (Blueprint $table) {
            $table->id();
            $table->foreignId('state_id')->unique()->constrained('states')->restrictOnDelete();
            $table->string('name', 150);
            $table->string('code', 20)->unique();
            $table->text('description')->nullable();
            $table->string('logo_path')->nullable();
            $table->boolean('is_active')->default(true);
            $table->timestamps();
        });

        Schema::create('campuses', function (Blueprint $table) {
            $table->id();
            $table->foreignId('state_id')->constrained('states')->restrictOnDelete();
            $table->string('name', 150);
            $table->string('code', 20)->unique();
            $table->text('address')->nullable();
            $table->string('city', 100)->nullable();
            $table->boolean('is_main_campus')->default(false);
            $table->timestamps();

            $table->index('state_id');
        });

        Schema::create('branch_members', function (Blueprint $table) {
            $table->id();
            $table->foreignId('branch_id')->constrained('iprmsa_branches')->cascadeOnDelete();
            $table->foreignId('user_id')->constrained('users')->cascadeOnDelete();
            $table->string('position', 100);
            $table->boolean('is_lead')->default(false);
            $table->date('joined_at')->nullable();
            $table->timestamps();

            $table->unique(['branch_id', 'user_id']);
        });

        Schema::create('branch_email_addresses', function (Blueprint $table) {
            $table->id();
            $table->foreignId('branch_id')->constrained('iprmsa_branches')->cascadeOnDelete();
            $table->string('email', 150)->unique();
            $table->string('label', 80)->default('General Inquiry');
            $table->boolean('is_primary')->default(false);
            $table->timestamps();

            $table->index('branch_id');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('branch_email_addresses');
        Schema::dropIfExists('branch_members');
        Schema::dropIfExists('campuses');
        Schema::dropIfExists('iprmsa_branches');
    }
};