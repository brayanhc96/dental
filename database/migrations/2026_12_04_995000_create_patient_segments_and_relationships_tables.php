<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Etiquetas de paciente para campañas y parentescos entre pacientes (DentalPin `patient_segments` + `patient_relationships`).
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('patient_segments', function (Blueprint $table) {
            $table->id();
            $table->foreignId('clinic_id')->constrained('clinics')->restrictOnDelete();
            $table->string('name', 60);
            $table->string('color', 7)->nullable();
            $table->text('description')->nullable();
            $table->timestamps();

            $table->unique(['clinic_id', 'name'], 'patient_segments_clinic_name_unique');
            $table->index('clinic_id');
        });

        Schema::create('patient_segment_links', function (Blueprint $table) {
            $table->id();
            $table->foreignId('clinic_id')->constrained('clinics')->restrictOnDelete();
            $table->foreignId('segment_id')->constrained('patient_segments')->cascadeOnDelete();
            $table->foreignId('patient_id')->constrained('patients')->cascadeOnDelete();
            $table->timestamps();

            $table->unique(['segment_id', 'patient_id'], 'patient_segment_links_pair_unique');
            $table->index(['clinic_id', 'patient_id']);
        });

        Schema::create('patient_relationships', function (Blueprint $table) {
            $table->id();
            $table->foreignId('clinic_id')->constrained('clinics')->restrictOnDelete();
            $table->foreignId('patient_id')->constrained('patients')->cascadeOnDelete();
            $table->foreignId('related_patient_id')->constrained('patients')->cascadeOnDelete();
            $table->string('relationship_type', 20);
            $table->text('notes')->nullable();
            $table->timestamps();

            $table->unique(['patient_id', 'related_patient_id'], 'patient_relationships_pair_unique');
            $table->index(['clinic_id', 'patient_id']);
            $table->index(['clinic_id', 'related_patient_id']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('patient_relationships');
        Schema::dropIfExists('patient_segment_links');
        Schema::dropIfExists('patient_segments');
    }
};
