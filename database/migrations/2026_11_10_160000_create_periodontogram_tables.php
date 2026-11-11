<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Periodontograma (Brief L, port DentalPin). Modelo de snapshots: cada examen es un registro
 * borrador|cerrado; el cerrado es inmutable y congela sus índices en `indices` (JSON).
 * Un solo borrador por paciente: MySQL no tiene índice único parcial, así que se usa
 * `draft_marker` (1 en borrador, NULL al cerrar) + unique(patient_id, draft_marker),
 * igual que `odontograms.active_marker`.
 * Independiente del odontograma MINSA: solo lee sus piezas ausentes/implantes al abrir.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('periodontogram_snapshots', function (Blueprint $table) {
            $table->id();
            $table->foreignId('clinic_id')->constrained()->restrictOnDelete();
            $table->foreignId('patient_id')->constrained()->restrictOnDelete();
            $table->string('status', 10)->default('draft');
            $table->unsignedTinyInteger('draft_marker')->nullable();
            $table->date('recorded_on');
            $table->foreignId('recorded_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamp('closed_at')->nullable();
            $table->foreignId('closed_by')->nullable()->constrained('users')->nullOnDelete();
            $table->text('notes')->nullable();
            $table->json('indices')->nullable();
            $table->timestamps();

            $table->unique(['patient_id', 'draft_marker']);
            $table->index(['clinic_id', 'patient_id', 'status']);
        });

        Schema::create('periodontogram_teeth', function (Blueprint $table) {
            $table->id();
            $table->foreignId('clinic_id')->constrained()->restrictOnDelete();
            $table->foreignId('snapshot_id')->constrained('periodontogram_snapshots')->cascadeOnDelete();
            $table->unsignedTinyInteger('tooth_number');
            $table->boolean('is_present')->default(true);
            $table->boolean('is_implant')->default(false);
            $table->unsignedTinyInteger('mobility')->nullable();
            $table->string('furcation_buccal', 3)->nullable();
            $table->string('furcation_lingual', 3)->nullable();
            $table->string('prognosis', 10)->nullable();
            $table->unsignedTinyInteger('keratinized_gingiva_mm')->nullable();
            $table->timestamps();

            $table->unique(['snapshot_id', 'tooth_number']);
        });

        Schema::create('periodontogram_sites', function (Blueprint $table) {
            $table->id();
            $table->foreignId('clinic_id')->constrained()->restrictOnDelete();
            $table->foreignId('snapshot_id')->constrained('periodontogram_snapshots')->cascadeOnDelete();
            $table->unsignedTinyInteger('tooth_number');
            $table->string('site_code', 2);
            $table->unsignedTinyInteger('probing_depth_mm')->nullable();
            $table->tinyInteger('gingival_margin_mm')->nullable();
            $table->boolean('bleeding')->default(false);
            $table->boolean('plaque')->default(false);
            $table->boolean('suppuration')->default(false);
            $table->timestamps();

            $table->unique(['snapshot_id', 'tooth_number', 'site_code'], 'perio_sites_snapshot_tooth_site_unique');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('periodontogram_sites');
        Schema::dropIfExists('periodontogram_teeth');
        Schema::dropIfExists('periodontogram_snapshots');
    }
};
