<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Recetas como entidad + catálogo de medicamentos (réplica funcional de DentalPin `prescriptions`
 * y `medication_catalog`).
 *
 * - Una receta emitida no se edita ni se borra: se anula (estado «cancelled») y se emite otra.
 * - El prescriptor (nombre y COP) se congela al emitir.
 * - `catalog_ref` es un enlace blando (sin FK): borrar un medicamento del catálogo no toca recetas.
 * - Nombre del medicamento único por clínica; la colación `_ci` lo hace sin distinguir mayúsculas.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('medication_catalog_items', function (Blueprint $table) {
            $table->id();
            $table->foreignId('clinic_id')->constrained()->restrictOnDelete();
            $table->string('name', 150);
            $table->string('dose', 50)->nullable();
            $table->string('unit', 20)->nullable();
            $table->string('form', 20)->default('tablet');
            $table->boolean('requires_prescription')->default(true);
            $table->boolean('is_active')->default(true);
            $table->timestamps();

            $table->unique(['clinic_id', 'name']);
            $table->index(['clinic_id', 'form', 'is_active']);
        });

        Schema::create('prescriptions', function (Blueprint $table) {
            $table->id();
            $table->foreignId('clinic_id')->constrained()->restrictOnDelete();
            $table->foreignId('patient_id')->constrained()->restrictOnDelete();
            $table->foreignId('prescriber_id')->constrained('users')->restrictOnDelete();
            $table->string('status', 20)->default('draft');
            $table->timestamp('issued_at')->nullable();
            $table->text('notes')->nullable();
            $table->string('prescriber_name', 200)->nullable();
            $table->string('license_number', 100)->nullable();
            $table->timestamps();

            $table->index(['clinic_id', 'patient_id', 'status']);
        });

        Schema::create('prescription_items', function (Blueprint $table) {
            $table->id();
            $table->foreignId('clinic_id')->constrained()->restrictOnDelete();
            $table->foreignId('prescription_id')->constrained()->cascadeOnDelete();
            $table->unsignedBigInteger('catalog_ref')->nullable();
            $table->string('medication_name', 150);
            $table->string('dosage', 50)->nullable();
            $table->string('unit', 20)->nullable();
            $table->string('route', 50)->nullable();
            $table->string('frequency', 100)->nullable();
            $table->string('duration', 100)->nullable();
            $table->text('instructions')->nullable();
            $table->unsignedInteger('sort_order')->default(0);
            $table->timestamps();

            $table->index(['prescription_id', 'sort_order']);
        });

        Schema::create('prescription_templates', function (Blueprint $table) {
            $table->id();
            $table->foreignId('clinic_id')->constrained()->restrictOnDelete();
            $table->string('name', 100);
            $table->json('items');
            $table->timestamps();

            $table->unique(['clinic_id', 'name']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('prescription_templates');
        Schema::dropIfExists('prescription_items');
        Schema::dropIfExists('prescriptions');
        Schema::dropIfExists('medication_catalog_items');
    }
};
