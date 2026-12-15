<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('registrations', function (Blueprint $table) {
            $table->id();
            $table->foreignId('event_id')->constrained('events')->cascadeOnDelete();
            // Nullable user_id supports public participants without UEC accounts
            $table->foreignId('user_id')->nullable()->constrained('users')->nullOnDelete();

            $table->string('participant_name', 150);
            $table->string('participant_email', 150);
            $table->string('participant_phone', 25);
            $table->enum('participant_type', ['uitm_student', 'uitm_staff', 'public'])->default('public');
            $table->string('uitm_id', 30)->nullable();
            $table->string('organization_faculty', 150)->nullable();

            $table->enum('status', ['confirmed', 'waitlisted', 'cancelled'])->default('confirmed')->index();
            $table->timestamp('registered_at')->useCurrent();
            $table->timestamps();

            // Prevent duplicate registrations per event for logged-in accounts and public emails
            $table->unique(['event_id', 'user_id'], 'registrations_event_user_unique');
            $table->unique(['event_id', 'participant_email'], 'registrations_event_email_unique');
        });

        Schema::create('tickets', function (Blueprint $table) {
            $table->id();
            // 1-to-1: One registration generates one unique ticket
            $table->foreignId('registration_id')->unique()->constrained('registrations')->cascadeOnDelete();
            $table->string('ticket_code', 40)->unique();
            $table->string('qr_payload')->unique();
            $table->enum('status', ['valid', 'used', 'revoked'])->default('valid')->index();
            $table->timestamp('issued_at')->useCurrent();
            $table->timestamps();
        });

        Schema::create('attendance', function (Blueprint $table) {
            $table->id();
            // 1-to-1: One ticket may have one attendance record
            $table->foreignId('ticket_id')->unique()->constrained('tickets')->cascadeOnDelete();
            $table->foreignId('checked_in_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamp('checked_in_at')->useCurrent();
            $table->enum('check_in_method', ['qr_scan', 'manual'])->default('qr_scan');
            $table->string('notes')->nullable();
            $table->timestamps();
        });

        Schema::create('feedback', function (Blueprint $table) {
            $table->id();
            $table->foreignId('event_id')->constrained('events')->cascadeOnDelete();
            $table->foreignId('registration_id')->unique()->constrained('registrations')->cascadeOnDelete();
            $table->unsignedTinyInteger('rating');
            $table->text('comments')->nullable();
            $table->boolean('is_anonymous')->default(false);
            $table->timestamps();

            $table->index('event_id');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('feedback');
        Schema::dropIfExists('attendance');
        Schema::dropIfExists('tickets');
        Schema::dropIfExists('registrations');
    }
};