<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * Proveedores (réplica funcional DentalPin `suppliers`: extensión 1:1 de `contacts`) y precios por
 * insumo (`supplier_items`: vínculo proveedor ↔ artículo de inventario con código y precio).
 * Nada se borra: el proveedor se desactiva en su contacto y el vínculo con `is_active`.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('suppliers', function (Blueprint $table) {
            // La PK es también la FK al contacto: un proveedor = un contacto de tipo «supplier».
            $table->unsignedBigInteger('id')->primary();
            $table->foreign('id')->references('id')->on('contacts')->restrictOnDelete();
            $table->foreignId('clinic_id')->constrained()->restrictOnDelete();
            $table->string('website', 2048)->nullable();
            $table->string('payment_terms', 255)->nullable();
            $table->unsignedInteger('lead_time_days')->nullable();
            $table->boolean('is_preferred')->default(false);
            $table->timestamps();

            $table->index(['clinic_id', 'is_preferred']);
        });

        Schema::create('supplier_items', function (Blueprint $table) {
            $table->id();
            $table->foreignId('clinic_id')->constrained()->restrictOnDelete();
            $table->unsignedBigInteger('supplier_id');
            $table->foreign('supplier_id')->references('id')->on('suppliers')->restrictOnDelete();
            $table->foreignId('inventory_item_id')->constrained('inventory_items')->restrictOnDelete();
            $table->string('supplier_sku', 100)->nullable();
            $table->decimal('price', 12, 2)->nullable();
            $table->boolean('is_active')->default(true);
            $table->timestamps();

            $table->unique(['supplier_id', 'inventory_item_id'], 'uq_supplier_items_supplier_item');
            $table->index(['clinic_id', 'is_active']);
            $table->index('inventory_item_id');
        });

        if (in_array(DB::getDriverName(), ['mysql', 'mariadb', 'pgsql'], true)) {
            DB::statement('ALTER TABLE supplier_items ADD CONSTRAINT ck_supplier_items_price_non_negative CHECK (price IS NULL OR price >= 0)');
        }
    }

    public function down(): void
    {
        Schema::dropIfExists('supplier_items');
        Schema::dropIfExists('suppliers');
    }
};
