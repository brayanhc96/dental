<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/** Bitácora de contactos de seguimiento (clic en WhatsApp). Sin tabla recalls: la secuencia se deriva de patients.last_visit_on. */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('contact_logs', function (Blueprint $table) {
            $table->id();
            $table->foreignId('clinic_id')->constrained('clinics')->restrictOnDelete();
            $table->foreignId('patient_id')->constrained('patients')->restrictOnDelete();
            $table->foreignId('user_id')->nullable()->constrained('users')->nullOnDelete();
            $table->string('channel', 20)->default('whatsapp');
            $table->string('template_key', 40);
            $table->dateTime('contacted_at');
            $table->timestamps();

            $table->index(['clinic_id', 'patient_id', 'template_key'], 'contact_logs_patient_template_idx');
            $table->index(['clinic_id', 'contacted_at']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('contact_logs');
    }
};
