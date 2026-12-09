<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Personal (réplica DentalPin `staff_tasks` + `staff_attendance`):
 * tablero de tareas internas del equipo y marcaciones de entrada/salida (append-only).
 * Tablas nuevas; solo apuntan a `clinics` y `users`.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('staff_tasks', function (Blueprint $table) {
            $table->id();
            $table->foreignId('clinic_id')->constrained()->cascadeOnDelete();
            $table->string('title', 200);
            $table->text('details')->nullable();
            $table->string('status', 20)->default('open')->index();
            $table->string('priority', 10)->default('normal');
            $table->foreignId('assignee_id')->nullable()->constrained('users')->nullOnDelete();
            $table->foreignId('created_by')->nullable()->constrained('users')->nullOnDelete();
            $table->date('due_date')->nullable();
            $table->timestamp('completed_at')->nullable();
            $table->timestamps();

            $table->index(['clinic_id', 'status'], 'ix_staff_tasks_clinic_status');
        });

        Schema::create('attendance_events', function (Blueprint $table) {
            $table->id();
            $table->foreignId('clinic_id')->constrained()->cascadeOnDelete();
            // restrict: un registro append-only no debe desaparecer en cascada (los usuarios se archivan con soft delete).
            $table->foreignId('user_id')->constrained('users')->restrictOnDelete();
            $table->string('kind', 8);
            $table->dateTime('at'); // UTC
            $table->string('note', 255)->nullable();
            // Quien registró la marcación (sale de la sesión, nunca del formulario).
            $table->foreignId('created_by')->constrained('users')->restrictOnDelete();
            $table->timestamps();

            $table->index(['clinic_id', 'user_id', 'at'], 'ix_attendance_clinic_user_at');
            $table->index(['clinic_id', 'at'], 'ix_attendance_clinic_at');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('attendance_events');
        Schema::dropIfExists('staff_tasks');
    }
};
