<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Esquema completo de presupuesto (F1-18). En main no existe `quotes`.
 * Si el merge con feat/cashier ya aplicó el stub 2026_10_11_100001, solo se agregan columnas.
 */
return new class extends Migration
{
    public function up(): void
    {
        if (! Schema::hasTable('quotes')) {
            Schema::create('quotes', function (Blueprint $table) {
                $table->id();
                $table->foreignId('clinic_id')->constrained('clinics')->restrictOnDelete();
                $table->foreignId('patient_id')->constrained('patients')->restrictOnDelete();
                $table->foreignId('odontogram_id')->nullable()->constrained('odontograms')->nullOnDelete();
                $table->string('number', 14);
                $table->unsignedSmallInteger('version')->default(1);
                $table->string('status', 12);
                $table->decimal('total', 12, 2);
                $table->decimal('discount_total', 12, 2)->default(0);
                $table->decimal('paid_total', 12, 2)->default(0);
                $table->timestamp('accepted_at')->nullable();
                $table->text('notes')->nullable();
                $table->foreignId('created_by')->nullable()->constrained('users')->nullOnDelete();
                $table->timestamps();

                $table->unique(['clinic_id', 'number', 'version']);
                $table->index(['patient_id', 'status']);
            });

            return;
        }

        Schema::table('quotes', function (Blueprint $table) {
            if (! Schema::hasColumn('quotes', 'odontogram_id')) {
                $table->foreignId('odontogram_id')->nullable()->after('patient_id')->constrained('odontograms')->nullOnDelete();
            }
            if (! Schema::hasColumn('quotes', 'notes')) {
                $table->text('notes')->nullable();
            }
            if (! Schema::hasColumn('quotes', 'created_by')) {
                $table->foreignId('created_by')->nullable()->constrained('users')->nullOnDelete();
            }
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('quotes');
    }
};
