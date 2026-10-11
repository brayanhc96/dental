<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Cierra la FK pendiente de appointment_plan_items.treatment_plan_item_id (F1-07 la dejó sin FK).
 * Si hubiera filas huérfanas la migración fallaría: en esta BD la tabla está vacía.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('appointment_plan_items', function (Blueprint $table) {
            $table->foreign('treatment_plan_item_id')
                ->references('id')
                ->on('treatment_plan_items')
                ->cascadeOnDelete();
        });
    }

    public function down(): void
    {
        Schema::table('appointment_plan_items', function (Blueprint $table) {
            $table->dropForeign(['treatment_plan_item_id']);
        });
    }
};
