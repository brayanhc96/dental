<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Protección de datos personales (Ley 29733, derechos ARCO). Réplica funcional de DentalPin `gdpr`, 2026-12-04.
 * - arco_requests: solicitudes del titular (tipo, estado, recibida, plazo, resuelta). Nunca se borran.
 * - privacy_consents: consentimientos append-only (cada otorgamiento o retiro es una fila nueva).
 * - retention_policies: reglas de conservación por categoría que habilitan o bloquean la supresión.
 * - arco_erasure_logs: bitácora inmutable de cada supresión parcial (qué campos, nunca sus valores).
 * - data_breaches: registro de incidentes de seguridad sobre datos personales.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('arco_requests', function (Blueprint $table) {
            $table->id();
            $table->foreignId('clinic_id')->constrained()->restrictOnDelete();
            $table->foreignId('patient_id')->nullable()->constrained()->restrictOnDelete();
            $table->string('requester_name', 200);
            $table->string('requester_email', 255);
            $table->string('request_type', 20);
            $table->string('status', 20)->default('received');
            $table->dateTime('received_at');
            $table->dateTime('deadline_at');
            $table->dateTime('resolved_at')->nullable();
            $table->text('notes')->nullable();
            $table->foreignId('created_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamps();

            $table->index(['clinic_id', 'status']);
            $table->index(['clinic_id', 'received_at']);
        });

        Schema::create('privacy_consents', function (Blueprint $table) {
            $table->id();
            $table->foreignId('clinic_id')->constrained()->restrictOnDelete();
            $table->foreignId('patient_id')->constrained()->restrictOnDelete();
            $table->string('purpose', 100);
            $table->boolean('granted')->default(false);
            $table->text('provided_text')->nullable();
            $table->foreignId('document_template_id')->nullable()->constrained('document_templates')->nullOnDelete();
            $table->unsignedInteger('document_template_version')->nullable();
            $table->dateTime('granted_at')->nullable();
            $table->dateTime('withdrawn_at')->nullable();
            $table->foreignId('recorded_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamps();

            $table->index(['clinic_id', 'patient_id', 'purpose']);
        });

        Schema::create('retention_policies', function (Blueprint $table) {
            $table->id();
            $table->foreignId('clinic_id')->constrained()->restrictOnDelete();
            $table->string('data_category', 100);
            $table->unsignedSmallInteger('retention_years');
            $table->date('legal_hold_until')->nullable();
            $table->boolean('is_active')->default(true);
            $table->timestamps();

            $table->index(['clinic_id', 'is_active']);
        });

        Schema::create('arco_erasure_logs', function (Blueprint $table) {
            $table->id();
            $table->foreignId('clinic_id')->constrained()->restrictOnDelete();
            $table->foreignId('patient_id')->nullable()->constrained()->restrictOnDelete();
            // Instantánea, sin FK: una supresión puede correr sin solicitud registrada.
            $table->unsignedBigInteger('request_id')->nullable();
            $table->json('erased_categories');
            $table->json('retained_categories');
            $table->json('fields_blanked')->nullable();
            $table->text('rationale')->nullable();
            $table->dateTime('executed_at');
            $table->foreignId('executed_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamps();

            $table->index(['clinic_id', 'executed_at']);
        });

        Schema::create('data_breaches', function (Blueprint $table) {
            $table->id();
            $table->foreignId('clinic_id')->constrained()->restrictOnDelete();
            $table->dateTime('occurred_at');
            $table->text('description');
            $table->json('data_involved');
            $table->unsignedInteger('affected_people')->nullable();
            $table->string('status', 20)->default('under_review');
            $table->dateTime('notified_authority_at')->nullable();
            $table->boolean('reported')->default(false);
            $table->foreignId('created_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamps();

            $table->index(['clinic_id', 'status']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('data_breaches');
        Schema::dropIfExists('arco_erasure_logs');
        Schema::dropIfExists('retention_policies');
        Schema::dropIfExists('privacy_consents');
        Schema::dropIfExists('arco_requests');
    }
};
