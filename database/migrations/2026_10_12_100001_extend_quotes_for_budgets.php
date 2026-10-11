<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Presupuesto (Oleada 3a). Amplía el stub de F1-12 sin borrar columnas ni datos:
 * las filas existentes siguen válidas (plan_id y fechas quedan nulas).
 * Estados: draft, sent, accepted, rejected, expired, cancelled (el stub ya usaba draft/accepted/cancelled).
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('quotes', function (Blueprint $table) {
            if (! Schema::hasColumn('quotes', 'plan_id')) {
                $table->foreignId('plan_id')->nullable()->after('patient_id')->constrained('treatment_plans')->nullOnDelete();
            }
            if (! Schema::hasColumn('quotes', 'sent_at')) {
                $table->timestamp('sent_at')->nullable()->after('accepted_at');
            }
            if (! Schema::hasColumn('quotes', 'expires_at')) {
                $table->timestamp('expires_at')->nullable()->after('sent_at');
            }
            if (! Schema::hasColumn('quotes', 'decision_reason')) {
                $table->string('decision_reason', 255)->nullable()->after('expires_at');
            }
        });

        // En main, F1-18 ya creó quote_items (odontograma); en integration sola, esta migración la crea.
        if (Schema::hasTable('quote_items')) {
            if (! Schema::hasColumn('quote_items', 'plan_item_id')) {
                Schema::table('quote_items', function (Blueprint $table) {
                    $table->foreignId('plan_item_id')->nullable()->after('quote_id')->constrained('treatment_plan_items')->nullOnDelete();
                });
            }

            return;
        }

        Schema::create('quote_items', function (Blueprint $table) {
            $table->id();
            $table->foreignId('clinic_id')->constrained('clinics')->restrictOnDelete();
            $table->foreignId('quote_id')->constrained('quotes')->cascadeOnDelete();
            $table->foreignId('plan_item_id')->nullable()->constrained('treatment_plan_items')->nullOnDelete();
            $table->string('description', 255);
            $table->decimal('quantity', 8, 2);
            $table->decimal('unit_price', 12, 2);
            $table->decimal('discount', 12, 2)->default(0);
            $table->decimal('subtotal', 12, 2);
            $table->unsignedSmallInteger('sort_order')->default(0);
            $table->timestamps();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('quote_items');

        Schema::table('quotes', function (Blueprint $table) {
            $table->dropIndex(['clinic_id', 'plan_id']);
            $table->dropConstrainedForeignId('plan_id');
            $table->dropColumn(['sent_at', 'expires_at', 'decision_reason']);
        });
    }
};
