<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * API pública de reserva (M12, Oleada 6A). Tablas nuevas; no edita migraciones existentes.
 * - idempotency_keys: respuesta guardada 24 h por (scope, key).
 * - online_booking_requests: solicitud web ligada a una cita; guarda solo el hash del token de gestión.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('idempotency_keys', function (Blueprint $table) {
            $table->id();
            $table->string('scope', 40);
            $table->string('key', 64);
            $table->char('request_hash', 64);
            $table->unsignedSmallInteger('response_status');
            $table->json('response_body');
            $table->dateTime('expires_at');
            $table->timestamps();

            $table->unique(['scope', 'key']);
            $table->index('expires_at');
        });

        Schema::create('online_booking_requests', function (Blueprint $table) {
            $table->id();
            $table->foreignId('clinic_id')->constrained('clinics')->restrictOnDelete();
            $table->foreignId('appointment_id')->constrained('appointments')->cascadeOnDelete();
            $table->foreignId('patient_id')->constrained('patients')->restrictOnDelete();
            $table->string('code', 8)->unique();
            $table->char('manage_token_hash', 64);
            $table->string('channel', 10)->default('web');
            $table->string('status', 12)->default('received');
            $table->string('ip', 45)->nullable();
            $table->string('user_agent', 255)->nullable();
            $table->string('decision_reason', 255)->nullable();
            $table->dateTime('decided_at')->nullable();
            $table->timestamps();

            $table->index(['clinic_id', 'status']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('online_booking_requests');
        Schema::dropIfExists('idempotency_keys');
    }
};
