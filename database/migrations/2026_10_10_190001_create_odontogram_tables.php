<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('odontograms', function (Blueprint $table) {
            $table->id();
            $table->foreignId('clinic_id')->constrained('clinics')->restrictOnDelete();
            $table->foreignId('patient_id')->constrained('patients')->restrictOnDelete();
            $table->unsignedSmallInteger('version');
            $table->string('type', 10);
            $table->string('status', 10);
            $table->unsignedTinyInteger('active_marker')->nullable();
            $table->string('dentition', 10);
            // treatment_plans aún no existe; la FK llega con el plan (MODELO-DATOS 0031).
            $table->unsignedBigInteger('treatment_plan_id')->nullable();
            $table->text('specifications')->nullable();
            $table->text('observations')->nullable();
            $table->date('recorded_on');
            $table->foreignId('opened_by')->constrained('users')->restrictOnDelete();
            $table->dateTime('closed_at')->nullable();
            $table->foreignId('closed_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamps();

            $table->unique(['patient_id', 'version']);
            $table->unique(['patient_id', 'active_marker']);
            $table->index(['clinic_id', 'patient_id']);
        });

        Schema::create('odontogram_findings', function (Blueprint $table) {
            $table->id();
            $table->foreignId('clinic_id')->constrained('clinics')->restrictOnDelete();
            $table->foreignId('odontogram_id')->constrained('odontograms')->restrictOnDelete();
            $table->string('finding_code', 40);
            $table->foreign('finding_code')->references('code')->on('minsa_findings')->restrictOnDelete();
            $table->unsignedTinyInteger('tooth')->nullable();
            $table->unsignedTinyInteger('tooth_to')->nullable();
            $table->json('teeth')->nullable();
            $table->string('arch', 5)->nullable();
            $table->json('surfaces')->nullable();
            $table->string('condition', 4);
            $table->string('abbreviation', 6)->nullable();
            $table->json('variant')->nullable();
            $table->json('stroke')->nullable();
            $table->string('origin', 10);
            $table->string('auto_rule', 40)->nullable();
            $table->string('notes', 500)->nullable();
            $table->foreignId('recorded_by')->constrained('users')->restrictOnDelete();
            $table->dateTime('recorded_at');
            $table->dateTime('resolved_at')->nullable();
            // performed_procedures aún no existe.
            $table->unsignedBigInteger('resolved_by_procedure_id')->nullable();
            $table->dateTime('voided_at')->nullable();
            $table->foreignId('voided_by')->nullable()->constrained('users')->nullOnDelete();
            $table->string('void_reason', 255)->nullable();
            $table->foreignId('replaces_finding_id')->nullable()->constrained('odontogram_findings')->nullOnDelete();
            $table->timestamp('created_at')->useCurrent();

            $table->index(['odontogram_id', 'tooth']);
            $table->index('finding_code');
            $table->index(['odontogram_id', 'voided_at']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('odontogram_findings');
        Schema::dropIfExists('odontograms');
    }
};
