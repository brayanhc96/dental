<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('appointments', function (Blueprint $table) {
            $table->id();
            $table->foreignId('clinic_id')->constrained('clinics')->restrictOnDelete();
            $table->char('public_code', 8)->unique();
            $table->foreignId('patient_id')->constrained('patients')->restrictOnDelete();
            $table->foreignId('dentist_id')->constrained('users')->restrictOnDelete();
            $table->foreignId('room_id')->nullable()->constrained('rooms')->nullOnDelete();
            $table->foreignId('service_id')->nullable()->constrained('services')->nullOnDelete();
            $table->dateTime('starts_at');
            $table->dateTime('ends_at');
            $table->string('status', 15);
            $table->string('source', 10);
            $table->string('reason', 255)->nullable();
            $table->text('notes')->nullable();
            $table->dateTime('confirmed_at')->nullable();
            $table->dateTime('checked_in_at')->nullable();
            $table->dateTime('started_at')->nullable();
            $table->dateTime('completed_at')->nullable();
            $table->dateTime('cancelled_at')->nullable();
            $table->string('cancel_reason', 255)->nullable();
            $table->foreignId('cancelled_by')->nullable()->constrained('users')->nullOnDelete();
            $table->dateTime('reminder_sent_at')->nullable();
            $table->foreignId('rescheduled_from_id')->nullable()->constrained('appointments')->nullOnDelete();
            $table->foreignId('created_by')->nullable()->constrained('users')->nullOnDelete();
            $table->foreignId('updated_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamps();

            $table->index(['clinic_id', 'dentist_id', 'starts_at', 'ends_at'], 'appointments_dentist_span_idx');
            $table->index(['clinic_id', 'room_id', 'starts_at', 'ends_at'], 'appointments_room_span_idx');
            $table->index(['clinic_id', 'patient_id', 'starts_at'], 'appointments_patient_start_idx');
            $table->index(['clinic_id', 'status', 'starts_at'], 'appointments_status_start_idx');
        });

        Schema::create('appointment_plan_items', function (Blueprint $table) {
            $table->foreignId('clinic_id')->constrained('clinics')->restrictOnDelete();
            $table->foreignId('appointment_id')->constrained('appointments')->cascadeOnDelete();
            $table->unsignedBigInteger('treatment_plan_item_id');

            $table->primary(['appointment_id', 'treatment_plan_item_id']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('appointment_plan_items');
        Schema::dropIfExists('appointments');
    }
};
