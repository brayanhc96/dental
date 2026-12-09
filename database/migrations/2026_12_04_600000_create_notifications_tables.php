<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Notificaciones por correo (réplica de DentalPin `notifications` + `recall_reminders`, 2026-12-04).
 * - notification_preferences: avisos que acepta cada paciente (correo sí/no y por tipo).
 * - clinic_notification_settings: qué tipos envía la clínica y con cuánta anticipación.
 * - communication_messages: cola de salida y registro de envíos (en cola, enviado, fallido, omitido).
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('notification_preferences', function (Blueprint $table) {
            $table->id();
            $table->foreignId('clinic_id')->constrained('clinics')->restrictOnDelete();
            $table->foreignId('patient_id')->constrained('patients')->cascadeOnDelete();
            $table->boolean('email_enabled')->default(true);
            $table->json('preferences')->nullable();
            $table->timestamps();

            $table->unique(['clinic_id', 'patient_id']);
        });

        Schema::create('clinic_notification_settings', function (Blueprint $table) {
            $table->id();
            $table->foreignId('clinic_id')->unique()->constrained('clinics')->restrictOnDelete();
            $table->json('settings')->nullable();
            $table->timestamps();
        });

        Schema::create('communication_messages', function (Blueprint $table) {
            $table->id();
            $table->foreignId('clinic_id')->constrained('clinics')->restrictOnDelete();
            $table->string('channel', 20)->default('email');
            $table->string('to_address', 255)->default('');
            $table->foreignId('patient_id')->nullable()->constrained('patients')->nullOnDelete();
            $table->string('template_key', 100);
            $table->string('subject', 255)->nullable();
            $table->text('body_text')->nullable();
            $table->string('status', 20)->default('queued');
            $table->unsignedSmallInteger('attempts')->default(0);
            $table->unsignedSmallInteger('max_attempts')->default(5);
            $table->dateTime('next_attempt_at')->nullable();
            $table->string('provider', 50)->nullable();
            $table->text('error_message')->nullable();
            $table->string('dedup_key', 200)->nullable();
            $table->dateTime('sent_at')->nullable();
            $table->string('triggered_by_event', 100)->nullable();
            $table->foreignId('triggered_by_user_id')->nullable()->constrained('users')->nullOnDelete();
            $table->json('context_data')->nullable();
            $table->timestamps();

            $table->index(['clinic_id', 'created_at']);
            $table->index(['clinic_id', 'patient_id']);
            $table->index(['clinic_id', 'template_key']);
            $table->index(['status', 'next_attempt_at']);
            // MySQL no choca con NULL: solo deduplica cuando hay clave.
            $table->unique(['clinic_id', 'dedup_key']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('communication_messages');
        Schema::dropIfExists('clinic_notification_settings');
        Schema::dropIfExists('notification_preferences');
    }
};
