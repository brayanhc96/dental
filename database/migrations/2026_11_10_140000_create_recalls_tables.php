<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('clinics', function (Blueprint $table) {
            $table->boolean('recall_auto_link')->default(true)->after('default_recall_months');
        });

        Schema::create('recalls', function (Blueprint $table) {
            $table->id();
            $table->foreignId('clinic_id')->constrained()->restrictOnDelete();
            $table->foreignId('patient_id')->constrained()->restrictOnDelete();
            $table->date('due_month');
            $table->date('due_date')->nullable();
            $table->string('reason', 40);
            $table->text('reason_note')->nullable();
            $table->string('priority', 10)->default('normal');
            $table->string('status', 30)->default('pending');
            $table->foreignId('recommended_by')->nullable()->constrained('users')->nullOnDelete();
            $table->foreignId('assigned_professional_id')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamp('last_contact_attempt_at')->nullable();
            $table->unsignedInteger('contact_attempt_count')->default(0);
            $table->foreignId('linked_appointment_id')->nullable()->constrained('appointments')->nullOnDelete();
            $table->unsignedBigInteger('linked_treatment_id')->nullable();
            $table->string('linked_treatment_category_key', 80)->nullable();
            $table->timestamp('completed_at')->nullable();
            $table->timestamps();

            $table->index(['clinic_id', 'status']);
            $table->index(['clinic_id', 'due_month']);
            $table->index(['clinic_id', 'patient_id']);
        });

        Schema::create('recall_contact_attempts', function (Blueprint $table) {
            $table->id();
            $table->foreignId('clinic_id')->constrained()->restrictOnDelete();
            $table->foreignId('recall_id')->constrained('recalls')->cascadeOnDelete();
            $table->foreignId('attempted_by')->nullable()->constrained('users')->nullOnDelete();
            $table->string('channel', 20);
            $table->string('outcome', 30);
            $table->text('note')->nullable();
            $table->timestamps();

            $table->index(['clinic_id', 'recall_id']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('recall_contact_attempts');
        Schema::dropIfExists('recalls');
        Schema::table('clinics', function (Blueprint $table) {
            $table->dropColumn('recall_auto_link');
        });
    }
};
