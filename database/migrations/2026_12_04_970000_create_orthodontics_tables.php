<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Ortodoncia (réplica funcional de DentalPin `orthodontics`, 2026-12-04).
 * - ortho_cases: caso por paciente (aparato, estado, inicio, meses estimados, ortodoncista, diagnóstico,
 *   arcos «en boca ahora», fechas de cierre/reapertura, vínculo opcional a un plan de tratamiento existente).
 * - ortho_controls: controles mensuales (arcos sup/inf, procedimientos, higiene, alineador, notas,
 *   semanas al próximo control, cita opcional). El próximo control se calcula, no se guarda.
 * - ortho_settings: catálogos de chips (arcos y procedimientos) por clínica; se siembran al primer uso.
 * - ortho_case_photos: fotos del caso = archivos de la galería del paciente (patient_files). Sin tocar
 *   esa tabla: vínculo aparte, como los adjuntos de la referencia.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('ortho_cases', function (Blueprint $table) {
            $table->id();
            $table->foreignId('clinic_id')->constrained()->restrictOnDelete();
            $table->foreignId('patient_id')->constrained()->restrictOnDelete();
            $table->foreignId('professional_id')->nullable()->constrained('users')->nullOnDelete();
            $table->string('appliance_type', 30);
            $table->string('status', 20)->default('active');
            $table->date('start_date');
            $table->unsignedSmallInteger('estimated_months')->nullable();
            $table->text('diagnosis_notes')->nullable();
            $table->string('current_upper_wire', 40)->nullable();
            $table->string('current_lower_wire', 40)->nullable();
            $table->dateTime('finished_at')->nullable();
            $table->dateTime('reopened_at')->nullable();
            $table->text('status_note')->nullable();
            $table->foreignId('treatment_plan_id')->nullable()->unique()->constrained('treatment_plans')->nullOnDelete();
            $table->foreignId('plan_item_id')->nullable()->constrained('treatment_plan_items')->nullOnDelete();
            $table->foreignId('created_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamps();

            $table->index(['clinic_id', 'patient_id']);
            $table->index(['clinic_id', 'status']);
        });

        Schema::create('ortho_controls', function (Blueprint $table) {
            $table->id();
            $table->foreignId('clinic_id')->constrained()->restrictOnDelete();
            $table->foreignId('case_id')->constrained('ortho_cases')->cascadeOnDelete();
            $table->dateTime('performed_at');
            $table->foreignId('performed_by')->nullable()->constrained('users')->nullOnDelete();
            $table->string('upper_wire', 40)->nullable();
            $table->string('lower_wire', 40)->nullable();
            $table->json('procedures');
            $table->text('procedures_other')->nullable();
            $table->unsignedInteger('aligner_number')->nullable();
            $table->string('hygiene', 10)->nullable();
            $table->text('notes')->nullable();
            $table->unsignedTinyInteger('next_control_weeks')->nullable();
            $table->foreignId('appointment_id')->nullable()->constrained('appointments')->nullOnDelete();
            $table->timestamps();

            $table->index(['case_id', 'performed_at']);
        });

        Schema::create('ortho_settings', function (Blueprint $table) {
            $table->id();
            $table->foreignId('clinic_id')->unique()->constrained()->restrictOnDelete();
            $table->json('wires');
            $table->json('procedures');
            $table->timestamps();
        });

        Schema::create('ortho_case_photos', function (Blueprint $table) {
            $table->id();
            $table->foreignId('case_id')->constrained('ortho_cases')->cascadeOnDelete();
            $table->foreignId('patient_file_id')->constrained('patient_files')->cascadeOnDelete();
            $table->foreignId('attached_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamps();

            $table->unique(['case_id', 'patient_file_id']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('ortho_case_photos');
        Schema::dropIfExists('ortho_settings');
        Schema::dropIfExists('ortho_controls');
        Schema::dropIfExists('ortho_cases');
    }
};
