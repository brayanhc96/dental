<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('external_contacts', function (Blueprint $table) {
            $table->id();
            $table->foreignId('clinic_id')->constrained()->restrictOnDelete();
            $table->string('name', 200);
            $table->string('contact_type', 20)->default('lab');
            $table->string('phone', 30)->nullable();
            $table->string('email', 255)->nullable();
            $table->text('address')->nullable();
            $table->text('notes')->nullable();
            $table->boolean('is_active')->default(true);
            $table->timestamps();

            $table->index(['clinic_id', 'contact_type', 'is_active']);
        });

        Schema::create('lab_orders', function (Blueprint $table) {
            $table->id();
            $table->foreignId('clinic_id')->constrained()->restrictOnDelete();
            $table->foreignId('patient_id')->constrained()->restrictOnDelete();
            $table->foreignId('external_contact_id')->constrained('external_contacts')->restrictOnDelete();
            $table->foreignId('treatment_plan_id')->nullable()->constrained('treatment_plans')->nullOnDelete();
            $table->foreignId('treatment_plan_item_id')->nullable()->constrained('treatment_plan_items')->nullOnDelete();
            $table->foreignId('created_by')->nullable()->constrained('users')->nullOnDelete();
            $table->string('work_type', 30);
            $table->string('tooth_reference', 80)->nullable();
            $table->string('material', 120)->nullable();
            $table->string('shade', 20)->nullable();
            $table->string('impression_type', 30)->nullable();
            $table->string('antagonist_info', 500)->nullable();
            $table->string('status', 30)->default('draft');
            $table->date('sent_date')->nullable();
            $table->date('promised_date')->nullable();
            $table->date('received_date')->nullable();
            $table->date('installed_date')->nullable();
            $table->decimal('cost', 12, 2)->nullable();
            $table->text('notes')->nullable();
            $table->timestamps();

            $table->index(['clinic_id', 'status']);
            $table->index(['clinic_id', 'patient_id']);
            $table->index(['clinic_id', 'promised_date']);
            $table->index(['clinic_id', 'external_contact_id']);
        });

        Schema::create('lab_order_attachments', function (Blueprint $table) {
            $table->id();
            $table->foreignId('clinic_id')->constrained()->restrictOnDelete();
            $table->foreignId('lab_order_id')->constrained('lab_orders')->cascadeOnDelete();
            $table->foreignId('uploaded_by')->nullable()->constrained('users')->nullOnDelete();
            $table->string('disk', 20)->default('local');
            $table->string('path');
            $table->string('original_name', 255);
            $table->unsignedBigInteger('size_bytes')->default(0);
            $table->string('mime', 120)->nullable();
            $table->timestamps();

            $table->index(['clinic_id', 'lab_order_id']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('lab_order_attachments');
        Schema::dropIfExists('lab_orders');
        Schema::dropIfExists('external_contacts');
    }
};
