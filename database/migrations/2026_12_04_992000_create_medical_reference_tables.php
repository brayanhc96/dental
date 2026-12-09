<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Referencias médicas (réplica DentalPin `medical_reference`): listas de alergias, medicamentos,
 * enfermedades y cirugías por clínica, más interacciones (medicamento × medicamento) y
 * contraindicaciones (enfermedad × medicamento). Aparte de CIE-10 y del vademécum de recetas.
 * Añade `reference_id` NULL a la anamnesis, sin FK (enlace suelto, como la referencia).
 */
return new class extends Migration
{
    /** @var array<string, string> lista => tabla */
    private const LISTS = [
        'allergy' => 'medical_reference_allergies',
        'medication' => 'medical_reference_medications',
        'disease' => 'medical_reference_diseases',
        'surgery' => 'medical_reference_surgeries',
    ];

    private const PATIENT_TABLES = ['patient_allergies', 'patient_medications', 'patient_systemic_diseases', 'patient_surgical_histories'];

    public function up(): void
    {
        foreach (self::LISTS as $table) {
            Schema::create($table, function (Blueprint $t) use ($table) {
                $t->id();
                $t->foreignId('clinic_id')->constrained()->cascadeOnDelete();
                $t->string('name', 150);
                $t->boolean('is_active')->default(true)->index();
                $t->timestamps();
                $t->unique(['clinic_id', 'name'], 'uq_'.$table.'_clinic_name');
            });
        }

        Schema::create('medical_reference_interactions', function (Blueprint $t) {
            $t->id();
            $t->foreignId('clinic_id')->constrained()->cascadeOnDelete();
            // Siempre medication_a_id < medication_b_id (orden canónico en el servicio).
            $t->foreignId('medication_a_id')->constrained('medical_reference_medications');
            $t->foreignId('medication_b_id')->constrained('medical_reference_medications');
            $t->text('risk_note');
            $t->boolean('is_active')->default(true)->index();
            $t->timestamps();
            $t->unique(['clinic_id', 'medication_a_id', 'medication_b_id'], 'uq_medical_reference_interaction_pair');
        });

        Schema::create('medical_reference_contraindications', function (Blueprint $t) {
            $t->id();
            $t->foreignId('clinic_id')->constrained()->cascadeOnDelete();
            $t->foreignId('disease_id')->constrained('medical_reference_diseases');
            $t->foreignId('medication_id')->constrained('medical_reference_medications');
            $t->text('risk_note');
            $t->boolean('is_active')->default(true)->index();
            $t->timestamps();
            $t->unique(['clinic_id', 'disease_id', 'medication_id'], 'uq_medical_reference_contraindication_pair');
        });

        foreach (self::PATIENT_TABLES as $table) {
            Schema::table($table, function (Blueprint $t) {
                $t->unsignedBigInteger('reference_id')->nullable()->index();
            });
        }
    }

    public function down(): void
    {
        foreach (self::PATIENT_TABLES as $table) {
            Schema::table($table, function (Blueprint $t) use ($table) {
                $t->dropIndex($table.'_reference_id_index');
                $t->dropColumn('reference_id');
            });
        }

        Schema::dropIfExists('medical_reference_contraindications');
        Schema::dropIfExists('medical_reference_interactions');
        foreach (array_reverse(self::LISTS) as $table) {
            Schema::dropIfExists($table);
        }
    }
};
