<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('medication_catalog', function (Blueprint $table) {
            $table->id();
            $table->foreignId('clinic_id')->constrained()->restrictOnDelete();
            $table->string('generic_name', 150);
            $table->string('form', 40);
            $table->string('concentration', 100)->nullable();
            $table->string('suggested_dose', 100)->nullable();
            $table->string('route', 50)->nullable();
            $table->string('suggested_frequency', 100)->nullable();
            $table->string('suggested_duration', 60)->nullable();
            $table->boolean('is_active')->default(true);
            $table->timestamps();

            $table->unique(['clinic_id', 'generic_name']);
            $table->index(['clinic_id', 'is_active']);
        });

        Schema::create('prescription_templates', function (Blueprint $table) {
            $table->id();
            $table->foreignId('clinic_id')->constrained()->restrictOnDelete();
            $table->string('name', 100);
            $table->json('items');
            $table->timestamps();

            $table->unique(['clinic_id', 'name']);
        });

        Schema::create('prescriptions', function (Blueprint $table) {
            $table->id();
            $table->foreignId('clinic_id')->constrained()->restrictOnDelete();
            $table->string('number', 14);
            $table->foreignId('patient_id')->constrained()->restrictOnDelete();
            $table->foreignId('dentist_id')->constrained('users')->restrictOnDelete();
            $table->foreignId('appointment_id')->nullable()->constrained()->nullOnDelete();
            $table->foreignId('clinical_note_id')->nullable()->constrained()->nullOnDelete();
            $table->string('status', 20)->default('draft');
            $table->date('issued_on')->nullable();
            $table->json('prescriber_snapshot')->nullable();
            $table->text('notes')->nullable();
            $table->string('pdf_path', 255)->nullable();
            $table->timestamp('voided_at')->nullable();
            $table->foreignId('voided_by')->nullable()->constrained('users')->nullOnDelete();
            $table->text('void_reason')->nullable();
            $table->timestamps();

            $table->unique(['clinic_id', 'number']);
            $table->index(['clinic_id', 'patient_id']);
            $table->index(['clinic_id', 'status']);
        });

        Schema::create('prescription_items', function (Blueprint $table) {
            $table->id();
            $table->foreignId('clinic_id')->constrained()->restrictOnDelete();
            $table->foreignId('prescription_id')->constrained()->cascadeOnDelete();
            $table->foreignId('medication_catalog_id')->nullable()->constrained('medication_catalog')->nullOnDelete();
            $table->string('drug_name', 150);
            $table->string('presentation', 100)->nullable();
            $table->string('dose', 100);
            $table->string('frequency', 100);
            $table->string('duration', 60)->nullable();
            $table->string('quantity', 30)->nullable();
            $table->text('instructions')->nullable();
            $table->unsignedSmallInteger('sort_order')->default(0);
            $table->timestamps();

            $table->index(['clinic_id', 'prescription_id']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('prescription_items');
        Schema::dropIfExists('prescriptions');
        Schema::dropIfExists('prescription_templates');
        Schema::dropIfExists('medication_catalog');
    }
};
