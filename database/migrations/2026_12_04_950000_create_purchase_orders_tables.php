<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * Órdenes de compra a proveedor (réplica funcional DentalPin `purchase_orders`): cabecera, líneas por
 * artículo, recepciones (entregas parciales) y sus líneas con calidad buena/rechazada.
 * Solo las unidades buenas suman stock (vía `stock_movements`, motivo `purchase_receipt`).
 * `inventory_reorder` no tiene tablas propias: calcula sobre estas y el inventario.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('purchase_orders', function (Blueprint $table) {
            $table->id();
            $table->foreignId('clinic_id')->constrained()->restrictOnDelete();
            // Como la referencia: el proveedor es un contacto de tipo «supplier».
            $table->foreignId('supplier_id')->constrained('contacts')->restrictOnDelete();
            $table->string('status', 20)->default('draft');
            $table->date('expected_date')->nullable();
            $table->text('notes')->nullable();
            $table->foreignId('created_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamp('received_at')->nullable();
            $table->timestamps();

            $table->index(['clinic_id', 'status']);
            $table->index(['clinic_id', 'supplier_id']);
            $table->index(['clinic_id', 'created_at']);
        });

        Schema::create('purchase_order_lines', function (Blueprint $table) {
            $table->id();
            $table->foreignId('clinic_id')->constrained()->restrictOnDelete();
            $table->foreignId('purchase_order_id')->constrained('purchase_orders')->restrictOnDelete();
            $table->foreignId('inventory_item_id')->constrained('inventory_items')->restrictOnDelete();
            $table->decimal('quantity_ordered', 12, 2);
            // Solo unidades aceptadas (calidad buena); las rechazadas quedan en la recepción.
            $table->decimal('quantity_received', 12, 2)->default(0);
            $table->decimal('unit_price', 12, 2)->nullable();
            $table->timestamps();

            $table->unique(['purchase_order_id', 'inventory_item_id'], 'uq_po_line_item');
            $table->index('inventory_item_id');
        });

        Schema::create('purchase_receipts', function (Blueprint $table) {
            $table->id();
            $table->foreignId('clinic_id')->constrained()->restrictOnDelete();
            $table->foreignId('purchase_order_id')->constrained('purchase_orders')->restrictOnDelete();
            $table->timestamp('received_at')->useCurrent();
            $table->foreignId('received_by')->nullable()->constrained('users')->nullOnDelete();

            $table->index(['purchase_order_id', 'received_at']);
        });

        Schema::create('purchase_receipt_lines', function (Blueprint $table) {
            $table->id();
            $table->foreignId('clinic_id')->constrained()->restrictOnDelete();
            $table->foreignId('receipt_id')->constrained('purchase_receipts')->restrictOnDelete();
            $table->foreignId('purchase_order_line_id')->constrained('purchase_order_lines')->restrictOnDelete();
            $table->decimal('quantity_received', 12, 2);
            $table->string('quality', 20)->default('good');
        });

        if (in_array(DB::getDriverName(), ['mysql', 'mariadb', 'pgsql'], true)) {
            DB::statement('ALTER TABLE purchase_order_lines ADD CONSTRAINT ck_po_lines_qty_positive CHECK (quantity_ordered > 0 AND quantity_received >= 0 AND quantity_received <= quantity_ordered)');
            DB::statement('ALTER TABLE purchase_order_lines ADD CONSTRAINT ck_po_lines_price_non_negative CHECK (unit_price IS NULL OR unit_price >= 0)');
            DB::statement('ALTER TABLE purchase_receipt_lines ADD CONSTRAINT ck_po_receipt_lines_qty_positive CHECK (quantity_received > 0)');
        }
    }

    public function down(): void
    {
        Schema::dropIfExists('purchase_receipt_lines');
        Schema::dropIfExists('purchase_receipts');
        Schema::dropIfExists('purchase_order_lines');
        Schema::dropIfExists('purchase_orders');
    }
};
