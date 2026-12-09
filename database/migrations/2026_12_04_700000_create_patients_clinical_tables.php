<?php

use App\Support\PatientsClinical\LegacyMedicalHistoryImporter;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/*
 * Anamnesis normalizada (réplica DentalPin `patients_clinical`).
 * - `medical_histories` hace de "contexto médico" 1:1: solo se AÑADEN columnas nullable (no se borra ninguna).
 * - Alergias, medicación, enfermedades sistémicas, cirugías y contacto de emergencia van a tablas propias,
 *   con `status` active/archived (nunca se borran datos del paciente).
 * - Al final se COPIAN los datos existentes de `medical_histories` (alergias, medicación actual,
 *   condiciones y enfermedades actuales) a las tablas nuevas. Las columnas antiguas se conservan.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('medical_histories', function (Blueprint $table) {
            $table->unsignedTinyInteger('pregnancy_week')->nullable()->after('is_pregnant');
            $table->boolean('is_lactating')->nullable()->after('pregnancy_week');
            $table->string('anticoagulant_medication', 100)->nullable()->after('takes_anticoagulants');
            $table->decimal('inr_value', 4, 2)->nullable()->after('anticoagulant_medication');
            $table->date('last_inr_date')->nullable()->after('inr_value');
            $table->string('smoking_frequency', 100)->nullable()->after('smoker');
            $table->string('alcohol_consumption', 20)->nullable()->after('smoking_frequency');
            $table->boolean('anesthesia_reaction')->nullable()->after('bruxism');
            $table->string('anesthesia_reaction_details', 500)->nullable()->after('anesthesia_reaction');
            $table->dateTime('normalized_at')->nullable();
        });

        Schema::create('patient_allergies', function (Blueprint $table) {
            $table->id();
            $table->foreignId('clinic_id')->constrained('clinics')->restrictOnDelete();
            $table->foreignId('patient_id')->constrained('patients')->cascadeOnDelete();
            $table->string('name', 100);
            $table->string('type', 50)->nullable();
            $table->string('severity', 20)->default('medium');
            $table->string('reaction', 500)->nullable();
            $table->text('notes')->nullable();
            $table->string('status', 20)->default('active');
            $table->foreignId('created_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamps();

            $table->index(['patient_id', 'status']);
            $table->index(['clinic_id', 'severity']);
        });

        Schema::create('patient_medications', function (Blueprint $table) {
            $table->id();
            $table->foreignId('clinic_id')->constrained('clinics')->restrictOnDelete();
            $table->foreignId('patient_id')->constrained('patients')->cascadeOnDelete();
            $table->string('name', 100);
            $table->string('dosage', 100)->nullable();
            $table->string('frequency', 100)->nullable();
            $table->date('start_date')->nullable();
            $table->text('notes')->nullable();
            $table->string('status', 20)->default('active');
            $table->foreignId('created_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamps();

            $table->index(['patient_id', 'status']);
            $table->index('clinic_id');
        });

        Schema::create('patient_systemic_diseases', function (Blueprint $table) {
            $table->id();
            $table->foreignId('clinic_id')->constrained('clinics')->restrictOnDelete();
            $table->foreignId('patient_id')->constrained('patients')->cascadeOnDelete();
            $table->string('name', 100);
            $table->string('type', 50)->nullable();
            $table->date('diagnosis_date')->nullable();
            $table->boolean('is_controlled')->default(true);
            $table->boolean('is_critical')->default(false);
            $table->text('medications')->nullable();
            $table->text('notes')->nullable();
            // Código de la lista de condiciones de la anamnesis (diabetes, hypertension...). Mantiene el banner de riesgo.
            $table->string('legacy_code', 30)->nullable();
            $table->string('status', 20)->default('active');
            $table->foreignId('created_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamps();

            $table->index(['patient_id', 'status']);
            $table->index(['clinic_id', 'is_critical']);
        });

        Schema::create('patient_surgical_histories', function (Blueprint $table) {
            $table->id();
            $table->foreignId('clinic_id')->constrained('clinics')->restrictOnDelete();
            $table->foreignId('patient_id')->constrained('patients')->cascadeOnDelete();
            $table->string('procedure', 200);
            $table->date('surgery_date')->nullable();
            $table->text('complications')->nullable();
            $table->text('notes')->nullable();
            $table->string('status', 20)->default('active');
            $table->foreignId('created_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamps();

            $table->index(['patient_id', 'status']);
            $table->index('clinic_id');
        });

        Schema::create('patient_emergency_contacts', function (Blueprint $table) {
            $table->id();
            $table->foreignId('clinic_id')->constrained('clinics')->restrictOnDelete();
            $table->foreignId('patient_id')->unique()->constrained('patients')->cascadeOnDelete();
            $table->string('name', 100);
            $table->string('relationship', 50)->nullable();
            $table->string('phone', 20);
            $table->string('email', 255)->nullable();
            $table->boolean('is_legal_guardian')->default(false);
            $table->string('status', 20)->default('active');
            $table->foreignId('updated_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamps();

            $table->index('clinic_id');
        });

        // Copia (no borra) la anamnesis existente a las tablas normalizadas.
        (new LegacyMedicalHistoryImporter)->importAll();
    }

    public function down(): void
    {
        Schema::dropIfExists('patient_emergency_contacts');
        Schema::dropIfExists('patient_surgical_histories');
        Schema::dropIfExists('patient_systemic_diseases');
        Schema::dropIfExists('patient_medications');
        Schema::dropIfExists('patient_allergies');

        Schema::table('medical_histories', function (Blueprint $table) {
            $table->dropColumn([
                'pregnancy_week', 'is_lactating', 'anticoagulant_medication', 'inr_value', 'last_inr_date',
                'smoking_frequency', 'alcohol_consumption', 'anesthesia_reaction', 'anesthesia_reaction_details',
                'normalized_at',
            ]);
        });
    }
};
