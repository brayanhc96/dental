<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * Inventario + insumos por tratamiento (réplica funcional DentalPin `inventory` + `treatment_consumables`).
 * Sin lotes ni vencimiento: la referencia no los tiene.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('inventory_items', function (Blueprint $table) {
            $table->id();
            $table->foreignId('clinic_id')->constrained()->restrictOnDelete();
            $table->string('name', 200);
            $table->string('category', 30)->default('other');
            $table->string('unit', 20)->default('unidades');
            $table->decimal('stock_quantity', 12, 2)->default(0);
            $table->decimal('min_quantity', 12, 2)->default(0);
            $table->decimal('unit_cost', 12, 2)->nullable();
            $table->boolean('is_active')->default(true);
            $table->text('notes')->nullable();
            $table->foreignId('created_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamps();

            $table->index(['clinic_id', 'category']);
            $table->index(['clinic_id', 'is_active', 'name']);
        });

        if (in_array(DB::getDriverName(), ['mysql', 'mariadb', 'pgsql'], true)) {
            DB::statement('ALTER TABLE inventory_items ADD CONSTRAINT ck_inventory_items_stock_non_negative CHECK (stock_quantity >= 0)');
        }

        // Libro de movimientos: solo se añade, nunca se edita.
        Schema::create('stock_movements', function (Blueprint $table) {
            $table->id();
            $table->foreignId('clinic_id')->constrained()->restrictOnDelete();
            $table->foreignId('inventory_item_id')->constrained('inventory_items')->restrictOnDelete();
            $table->decimal('delta', 12, 2);
            $table->string('reason', 20);
            $table->string('note', 200)->nullable();
            $table->string('reference_type', 30)->nullable();
            $table->unsignedBigInteger('reference_id')->nullable();
            $table->foreignId('created_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamp('created_at')->nullable();

            $table->index(['clinic_id', 'created_at']);
            $table->index(['inventory_item_id', 'created_at']);
            $table->index(['reference_type', 'reference_id', 'inventory_item_id', 'reason'], 'stock_movements_reference_idx');
        });

        Schema::create('treatment_consumables', function (Blueprint $table) {
            $table->id();
            $table->foreignId('clinic_id')->constrained()->restrictOnDelete();
            $table->foreignId('service_id')->constrained('services')->cascadeOnDelete();
            $table->foreignId('inventory_item_id')->constrained('inventory_items')->cascadeOnDelete();
            $table->decimal('quantity', 10, 2)->default(1);
            $table->string('note', 200)->nullable();
            $table->timestamps();

            $table->unique(['clinic_id', 'service_id', 'inventory_item_id'], 'treatment_consumables_link_unique');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('treatment_consumables');
        Schema::dropIfExists('stock_movements');
        Schema::dropIfExists('inventory_items');
    }
};
