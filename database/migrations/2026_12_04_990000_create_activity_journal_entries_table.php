<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Diario de actividad (réplica DentalPin `activity_journal`): una fila inmutable por evento.
 * actor_id / patient_id / source_entity_id sin FK a propósito: apuntan a tablas de otros módulos.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('activity_journal_entries', function (Blueprint $table) {
            $table->id();
            $table->foreignId('clinic_id')->constrained()->cascadeOnDelete();
            $table->string('event_type', 100);
            $table->unsignedBigInteger('actor_id')->nullable();
            $table->unsignedBigInteger('patient_id')->nullable();
            $table->string('source_table', 50);
            $table->unsignedBigInteger('source_entity_id')->nullable();
            $table->json('payload');
            $table->timestamp('occurred_at')->useCurrent();

            $table->index(['clinic_id', 'occurred_at'], 'ix_activity_journal_clinic_occurred');
            $table->index(['clinic_id', 'event_type'], 'ix_activity_journal_clinic_event');
            $table->index(['clinic_id', 'patient_id']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('activity_journal_entries');
    }
};
