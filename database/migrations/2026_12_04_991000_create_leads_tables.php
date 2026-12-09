<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Captación de prospectos (réplica DentalPin `leads`): consultas del formulario web de la clínica.
 * Tablas nuevas; `online_booking_requests` (reserva en línea) queda intacta.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('leads', function (Blueprint $table) {
            $table->id();
            $table->foreignId('clinic_id')->constrained()->cascadeOnDelete();
            $table->string('full_name', 200);
            $table->string('phone', 32);
            $table->string('email', 255)->nullable();
            $table->string('motive', 200);
            $table->text('description')->nullable();
            $table->json('availability_days')->nullable();
            $table->string('availability_slot', 20)->nullable();
            $table->string('status', 20)->default('new');
            $table->foreignId('patient_id')->nullable()->constrained()->nullOnDelete();
            $table->timestamp('converted_at')->nullable();
            $table->timestamps();

            $table->index(['clinic_id', 'status', 'created_at'], 'ix_leads_clinic_status_created');
        });

        Schema::create('leads_intake_keys', function (Blueprint $table) {
            $table->id();
            $table->foreignId('clinic_id')->unique()->constrained()->cascadeOnDelete();
            $table->string('key_hash', 64)->unique();
            $table->string('key_prefix', 12);
            $table->boolean('is_active')->default(true);
            $table->timestamp('last_used_at')->nullable();
            $table->timestamps();
        });

        Schema::create('leads_settings', function (Blueprint $table) {
            $table->foreignId('clinic_id')->primary()->constrained()->cascadeOnDelete();
            $table->unsignedInteger('daily_cap')->default(200);
            $table->unsignedInteger('day_count')->default(0);
            $table->date('day_count_date')->nullable();
            $table->timestamp('updated_at')->useCurrent();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('leads_settings');
        Schema::dropIfExists('leads_intake_keys');
        Schema::dropIfExists('leads');
    }
};
