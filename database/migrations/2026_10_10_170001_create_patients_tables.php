<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('patients', function (Blueprint $table) {
            $table->id();
            $table->foreignId('clinic_id')->constrained('clinics')->restrictOnDelete();
            $table->string('clinical_record_number', 12);
            $table->string('document_type', 10);
            $table->string('document_number', 15)->nullable();
            $table->string('first_names', 80);
            $table->string('paternal_surname', 60);
            $table->string('maternal_surname', 60)->nullable();
            $table->string('preferred_name', 40)->nullable();
            $table->string('sex', 10)->nullable();
            $table->date('birth_date')->nullable();
            $table->string('phone_e164', 20)->nullable();
            $table->string('email', 150)->nullable();
            $table->string('address', 255)->nullable();
            $table->string('district', 80)->nullable();
            $table->char('ubigeo', 6)->nullable();
            $table->string('occupation', 80)->nullable();
            $table->string('referral_source', 40)->nullable();
            $table->foreignId('price_list_id')->nullable()->constrained('price_lists')->nullOnDelete();
            $table->foreignId('primary_dentist_id')->nullable()->constrained('users')->nullOnDelete();
            $table->string('guardian_name', 150)->nullable();
            $table->string('guardian_document_type', 10)->nullable();
            $table->string('guardian_document_number', 15)->nullable();
            $table->string('guardian_phone_e164', 20)->nullable();
            $table->string('guardian_email', 150)->nullable();
            $table->string('guardian_relationship', 30)->nullable();
            $table->string('billing_document_type', 10)->nullable();
            $table->string('billing_document_number', 15)->nullable();
            $table->string('billing_name', 200)->nullable();
            $table->string('billing_address', 255)->nullable();
            $table->string('billing_email', 150)->nullable();
            $table->boolean('whatsapp_opt_in')->default(true);
            $table->boolean('do_not_contact')->default(false);
            $table->dateTime('data_consent_at')->nullable();
            $table->boolean('portal_enabled')->default(true);
            $table->dateTime('portal_last_login_at')->nullable();
            $table->dateTime('portal_locked_until')->nullable();
            $table->string('status', 10)->default('active');
            $table->dateTime('archived_at')->nullable();
            $table->date('last_visit_on')->nullable();
            $table->text('notes')->nullable();
            $table->foreignId('created_by')->nullable()->constrained('users')->nullOnDelete();
            $table->foreignId('updated_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamps();
            $table->softDeletes();

            $table->unique(['clinic_id', 'clinical_record_number']);
            $table->unique(['clinic_id', 'document_type', 'document_number'], 'patients_clinic_document_unique');
            $table->index(['clinic_id', 'paternal_surname', 'first_names']);
            $table->index(['clinic_id', 'phone_e164']);
            $table->index(['clinic_id', 'status']);
            $table->index(['clinic_id', 'primary_dentist_id']);
        });

        Schema::create('medical_histories', function (Blueprint $table) {
            $table->id();
            $table->foreignId('clinic_id')->constrained('clinics')->restrictOnDelete();
            $table->foreignId('patient_id')->constrained('patients')->cascadeOnDelete();
            $table->text('reason_for_visit')->nullable();
            $table->text('current_illnesses')->nullable();
            $table->text('current_medications')->nullable();
            $table->text('allergies')->nullable();
            $table->boolean('has_allergies')->nullable();
            $table->json('conditions')->nullable();
            $table->string('conditions_other', 255)->nullable();
            $table->boolean('is_pregnant')->nullable();
            $table->boolean('takes_anticoagulants')->nullable();
            $table->boolean('smoker')->nullable();
            $table->boolean('bruxism')->nullable();
            $table->json('ohis')->nullable();
            $table->foreignId('updated_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamps();

            $table->unique('patient_id');
        });

        Schema::create('patient_files', function (Blueprint $table) {
            $table->id();
            $table->foreignId('clinic_id')->constrained('clinics')->restrictOnDelete();
            $table->foreignId('patient_id')->constrained('patients')->restrictOnDelete();
            $table->string('category', 20);
            $table->string('disk', 20)->default('local');
            $table->string('path', 255);
            $table->string('original_name', 200);
            $table->string('mime', 80);
            $table->unsignedInteger('size_bytes');
            $table->date('taken_on')->nullable();
            $table->json('teeth')->nullable();
            $table->string('description', 255)->nullable();
            $table->foreignId('uploaded_by')->constrained('users')->restrictOnDelete();
            $table->timestamps();
            $table->softDeletes();

            $table->index(['clinic_id', 'patient_id', 'category']);
        });

        Schema::table('audit_logs', function (Blueprint $table) {
            $table->foreign('actor_patient_id')
                ->references('id')
                ->on('patients')
                ->nullOnDelete();
        });
    }

    public function down(): void
    {
        Schema::table('audit_logs', function (Blueprint $table) {
            $table->dropForeign(['actor_patient_id']);
        });

        Schema::dropIfExists('patient_files');
        Schema::dropIfExists('medical_histories');
        Schema::dropIfExists('patients');
    }
};
