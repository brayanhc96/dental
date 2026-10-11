<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/** Desafíos de acceso al portal de pacientes (M12B): código de 6 dígitos guardado como hash y, solo para entrega asistida, cifrado. */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('patient_login_challenges', function (Blueprint $table) {
            $table->id();
            $table->foreignId('clinic_id')->constrained('clinics')->restrictOnDelete();
            $table->foreignId('patient_id')->constrained('patients')->restrictOnDelete();
            $table->string('channel', 20);
            $table->string('destination_masked', 60);
            $table->char('code_hash', 64);
            $table->text('code_cipher')->nullable();
            $table->unsignedTinyInteger('attempts')->default(0);
            $table->string('status', 20)->default('pending');
            $table->string('delivery_status', 20)->default('assisted_pending');
            $table->dateTime('expires_at');
            $table->dateTime('verified_at')->nullable();
            $table->timestamps();

            $table->index(['clinic_id', 'patient_id', 'status'], 'portal_challenges_patient_status_idx');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('patient_login_challenges');
    }
};
