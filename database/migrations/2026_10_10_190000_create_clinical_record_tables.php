<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('icd10_codes', function (Blueprint $table) {
            $table->string('code', 7)->primary();
            $table->string('description', 255);
            $table->string('chapter', 10)->nullable();
            $table->boolean('is_active')->default(true);
        });

        Schema::create('clinical_notes', function (Blueprint $table) {
            $table->id();
            $table->foreignId('clinic_id')->constrained('clinics')->restrictOnDelete();
            $table->foreignId('patient_id')->constrained('patients')->restrictOnDelete();
            $table->foreignId('appointment_id')->nullable()->constrained('appointments')->nullOnDelete();
            // treatment_plans aún no existe (F1 posterior).
            $table->unsignedBigInteger('treatment_plan_id')->nullable();
            $table->foreignId('author_id')->constrained('users')->restrictOnDelete();
            $table->string('kind', 15);
            $table->text('body');
            $table->json('teeth')->nullable();
            $table->dateTime('signed_at')->nullable();
            $table->foreignId('addendum_of_id')->nullable()->constrained('clinical_notes')->restrictOnDelete();
            $table->timestamps();
            $table->softDeletes();

            $table->index(['patient_id', 'created_at']);
            $table->index(['clinic_id', 'patient_id']);
        });

        Schema::create('clinical_note_diagnoses', function (Blueprint $table) {
            $table->id();
            $table->foreignId('clinic_id')->constrained('clinics')->restrictOnDelete();
            $table->foreignId('clinical_note_id')->constrained('clinical_notes')->restrictOnDelete();
            $table->foreignId('patient_id')->constrained('patients')->restrictOnDelete();
            $table->string('icd10_code', 7);
            $table->foreign('icd10_code')->references('code')->on('icd10_codes')->restrictOnDelete();
            $table->string('type', 12);
            $table->json('teeth')->nullable();
            $table->foreignId('created_by')->constrained('users')->restrictOnDelete();
            $table->timestamps();

            $table->index(['clinical_note_id', 'icd10_code']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('clinical_note_diagnoses');
        Schema::dropIfExists('clinical_notes');
        Schema::dropIfExists('icd10_codes');
    }
};
