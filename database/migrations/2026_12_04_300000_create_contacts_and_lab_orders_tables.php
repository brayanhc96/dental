<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Directorio mínimo de contactos externos (laboratorios, proveedores) + órdenes de laboratorio por paciente.
 * Réplica funcional de DentalPin `contacts` + `lab_orders`. `cost` es un añadido pedido por el dueño.
 * Ni contactos ni órdenes se borran: el contacto se desactiva y la orden se cancela con su estado.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('contacts', function (Blueprint $table) {
            $table->id();
            $table->foreignId('clinic_id')->constrained()->restrictOnDelete();
            $table->string('name', 200);
            $table->string('contact_type', 20);
            $table->string('phone', 20)->nullable();
            $table->string('email', 255)->nullable();
            $table->text('address')->nullable();
            $table->text('notes')->nullable();
            $table->boolean('is_active')->default(true);
            $table->timestamps();

            $table->index(['clinic_id', 'contact_type', 'is_active']);
            $table->index(['clinic_id', 'name']);
        });

        Schema::create('lab_orders', function (Blueprint $table) {
            $table->id();
            $table->foreignId('clinic_id')->constrained()->restrictOnDelete();
            $table->foreignId('patient_id')->constrained()->restrictOnDelete();
            $table->foreignId('lab_contact_id')->constrained('contacts')->restrictOnDelete();
            $table->string('work_type', 20);
            $table->string('tooth_reference', 50)->nullable();
            $table->string('impression_type', 20)->nullable();
            $table->string('antagonist_info', 500)->nullable();
            $table->string('shade', 10)->nullable();
            $table->string('status', 20)->default('sent');
            $table->date('sent_date');
            $table->date('expected_date')->nullable();
            $table->date('received_date')->nullable();
            $table->decimal('cost', 12, 2)->nullable();
            $table->text('notes')->nullable();
            $table->foreignId('created_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamps();

            $table->index(['clinic_id', 'status']);
            $table->index(['clinic_id', 'sent_date']);
            $table->index(['clinic_id', 'work_type']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('lab_orders');
        Schema::dropIfExists('contacts');
    }
};
