<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Bitácora de notificaciones automáticas (Brief H) y opt-out de correo por paciente.
 * La configuración SMTP vive en clinics.settings (contraseña cifrada), nunca en git.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('notification_logs', function (Blueprint $table) {
            $table->id();
            $table->foreignId('clinic_id')->constrained('clinics')->restrictOnDelete();
            $table->foreignId('patient_id')->nullable()->constrained('patients')->nullOnDelete();
            $table->string('event', 40);
            $table->string('channel', 20)->default('email');
            $table->string('recipient', 150)->nullable();
            $table->string('subject', 150)->nullable();
            // queued | sent | failed | skipped
            $table->string('status', 12)->default('queued');
            $table->string('error', 255)->nullable();
            $table->string('notifiable_type', 40)->nullable();
            $table->unsignedBigInteger('notifiable_id')->nullable();
            $table->dateTime('sent_at')->nullable();
            $table->timestamps();

            $table->index(['clinic_id', 'created_at']);
            $table->index(['clinic_id', 'event', 'notifiable_type', 'notifiable_id'], 'notification_logs_notifiable_idx');
        });

        Schema::table('patients', function (Blueprint $table) {
            $table->boolean('email_opt_in')->default(true)->after('whatsapp_opt_in');
        });
    }

    public function down(): void
    {
        Schema::table('patients', function (Blueprint $table) {
            $table->dropColumn('email_opt_in');
        });

        Schema::dropIfExists('notification_logs');
    }
};
