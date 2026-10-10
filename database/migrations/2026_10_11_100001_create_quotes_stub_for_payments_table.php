<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Subconjunto mínimo para imputación de cobros (M9). El presupuesto completo llega en F1-18.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('quotes', function (Blueprint $table) {
            $table->id();
            $table->foreignId('clinic_id')->constrained()->cascadeOnDelete();
            $table->foreignId('patient_id')->constrained()->cascadeOnDelete();
            $table->string('number', 14);
            $table->unsignedSmallInteger('version')->default(1);
            $table->string('status', 12);
            $table->decimal('total', 12, 2);
            $table->decimal('discount_total', 12, 2)->default(0);
            $table->decimal('paid_total', 12, 2)->default(0);
            $table->timestamp('accepted_at')->nullable();
            $table->timestamps();

            $table->unique(['clinic_id', 'number', 'version']);
            $table->index(['patient_id', 'status']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('quotes');
    }
};
