<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Periodontograma SEPA (réplica funcional de DentalPin `periodontogram`). Módulo aparte: sin FK al
 * odontograma MINSA (solo se lee al abrir el borrador para marcar ausentes e implantes).
 * - Sesión fechada: borrador → cerrada (inmutable). Un solo borrador por paciente: MySQL no tiene
 *   índice único parcial, así que `draft_marker` = 1 en borrador y NULL al cerrar (mismo truco que
 *   `odontograms.active_marker`).
 * - Una fila por pieza permanente (FDI 11–48) y hasta seis sitios por pieza (MV V DV ML L DL),
 *   creados solo cuando se registra un valor. Los rangos se validan en el servicio.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('periodontogram_snapshots', function (Blueprint $table) {
            $table->id();
            $table->foreignId('clinic_id')->constrained()->restrictOnDelete();
            $table->foreignId('patient_id')->constrained()->restrictOnDelete();
            $table->string('status', 10);
            $table->unsignedTinyInteger('draft_marker')->nullable();
            $table->dateTime('recorded_at');
            $table->foreignId('recorded_by')->constrained('users')->restrictOnDelete();
            $table->dateTime('closed_at')->nullable();
            $table->foreignId('closed_by')->nullable()->constrained('users')->nullOnDelete();
            $table->text('notes')->nullable();
            $table->json('indices')->nullable();
            $table->timestamps();

            $table->unique(['patient_id', 'draft_marker']);
            $table->index(['clinic_id', 'patient_id', 'status']);
        });

        Schema::create('periodontogram_teeth', function (Blueprint $table) {
            $table->id();
            $table->foreignId('snapshot_id')->constrained('periodontogram_snapshots')->cascadeOnDelete();
            $table->unsignedTinyInteger('tooth_number');
            $table->boolean('is_present')->default(true);
            $table->boolean('is_implant')->default(false);
            $table->unsignedTinyInteger('mobility')->nullable();
            $table->string('prognosis', 10)->nullable();
            $table->string('furcation_buccal', 4)->nullable();
            $table->string('furcation_lingual', 4)->nullable();
            $table->unsignedTinyInteger('keratinized_gingiva_mm')->nullable();
            $table->timestamps();

            $table->unique(['snapshot_id', 'tooth_number']);
        });

        Schema::create('periodontogram_sites', function (Blueprint $table) {
            $table->id();
            $table->foreignId('snapshot_id')->constrained('periodontogram_snapshots')->cascadeOnDelete();
            $table->foreignId('tooth_id')->constrained('periodontogram_teeth')->cascadeOnDelete();
            $table->unsignedTinyInteger('tooth_number');
            $table->string('site_code', 2);
            $table->unsignedTinyInteger('probing_depth_mm')->nullable();
            $table->tinyInteger('gingival_margin_mm')->nullable();
            $table->boolean('bleeding_on_probing')->default(false);
            $table->boolean('plaque')->default(false);
            $table->boolean('suppuration')->default(false);
            $table->timestamps();

            $table->unique(['snapshot_id', 'tooth_number', 'site_code'], 'perio_sites_snap_tooth_code_unique');
            $table->index(['snapshot_id', 'probing_depth_mm', 'bleeding_on_probing'], 'perio_sites_pd_bop_index');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('periodontogram_sites');
        Schema::dropIfExists('periodontogram_teeth');
        Schema::dropIfExists('periodontogram_snapshots');
    }
};
