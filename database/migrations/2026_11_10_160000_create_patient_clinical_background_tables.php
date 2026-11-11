<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /** Etiquetas del catálogo de condiciones heredado de medical_histories.conditions. */
    private const CONDITION_LABELS = [
        'hypertension' => 'Hipertensión',
        'diabetes' => 'Diabetes',
        'cardiovascular' => 'Cardiovascular',
        'respiratory' => 'Respiratorio',
        'hepatitis' => 'Hepatitis',
        'hiv' => 'VIH',
        'anemia' => 'Anemia',
        'coagulation' => 'Coagulación',
        'epilepsy' => 'Epilepsia',
        'kidney' => 'Renal',
        'thyroid' => 'Tiroides',
    ];

    public function up(): void
    {
        Schema::create('patient_allergies', function (Blueprint $table) {
            $table->id();
            $table->foreignId('clinic_id')->constrained('clinics')->restrictOnDelete();
            $table->foreignId('patient_id')->constrained('patients')->cascadeOnDelete();
            $table->string('agent', 120);
            $table->string('severity', 12)->default('unspecified');
            $table->string('reaction', 255)->nullable();
            $table->foreignId('created_by')->nullable()->constrained('users')->nullOnDelete();
            $table->foreignId('updated_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamps();
            $table->softDeletes();

            $table->index(['clinic_id', 'patient_id']);
        });

        Schema::create('patient_medications', function (Blueprint $table) {
            $table->id();
            $table->foreignId('clinic_id')->constrained('clinics')->restrictOnDelete();
            $table->foreignId('patient_id')->constrained('patients')->cascadeOnDelete();
            $table->string('name', 255);
            $table->string('dose', 80)->nullable();
            $table->string('frequency', 80)->nullable();
            $table->string('reason', 255)->nullable();
            $table->foreignId('created_by')->nullable()->constrained('users')->nullOnDelete();
            $table->foreignId('updated_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamps();
            $table->softDeletes();

            $table->index(['clinic_id', 'patient_id']);
        });

        Schema::create('patient_conditions', function (Blueprint $table) {
            $table->id();
            $table->foreignId('clinic_id')->constrained('clinics')->restrictOnDelete();
            $table->foreignId('patient_id')->constrained('patients')->cascadeOnDelete();
            $table->string('catalog_key', 20)->nullable();
            $table->string('name', 150);
            $table->string('notes', 255)->nullable();
            $table->foreignId('created_by')->nullable()->constrained('users')->nullOnDelete();
            $table->foreignId('updated_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamps();
            $table->softDeletes();

            $table->index(['clinic_id', 'patient_id']);
        });

        Schema::create('patient_emergency_contacts', function (Blueprint $table) {
            $table->id();
            $table->foreignId('clinic_id')->constrained('clinics')->restrictOnDelete();
            $table->foreignId('patient_id')->constrained('patients')->cascadeOnDelete();
            $table->string('name', 150);
            $table->string('relationship', 40)->nullable();
            $table->string('phone', 20);
            $table->boolean('is_primary')->default(false);
            $table->foreignId('created_by')->nullable()->constrained('users')->nullOnDelete();
            $table->foreignId('updated_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamps();
            $table->softDeletes();

            $table->index(['clinic_id', 'patient_id']);
        });

        $this->migrateLegacyData();
    }

    public function down(): void
    {
        // Las columnas heredadas de medical_histories no se tocaron en up(): solo se descartan las tablas nuevas.
        Schema::dropIfExists('patient_emergency_contacts');
        Schema::dropIfExists('patient_conditions');
        Schema::dropIfExists('patient_medications');
        Schema::dropIfExists('patient_allergies');
    }

    /**
     * Copia (no mueve) los antecedentes de texto/JSON a filas normalizadas, una sola vez.
     * Las columnas heredadas se conservan; el modelo prefiere las filas nuevas si existen.
     */
    private function migrateLegacyData(): void
    {
        $now = now();

        DB::table('medical_histories')->orderBy('id')->each(function (object $history) use ($now): void {
            $base = [
                'clinic_id' => $history->clinic_id,
                'patient_id' => $history->patient_id,
                'created_at' => $now,
                'updated_at' => $now,
            ];

            if ((bool) $history->has_allergies && filled($history->allergies)) {
                DB::table('patient_allergies')->insert($base + [
                    'agent' => mb_substr(trim((string) $history->allergies), 0, 120),
                    'severity' => 'unspecified',
                    'reaction' => mb_strlen(trim((string) $history->allergies)) > 120
                        ? mb_substr(trim((string) $history->allergies), 0, 255)
                        : null,
                ]);
            }

            if (filled($history->current_medications)) {
                DB::table('patient_medications')->insert($base + [
                    'name' => mb_substr(trim((string) $history->current_medications), 0, 255),
                ]);
            }

            $conditions = is_string($history->conditions) ? json_decode($history->conditions, true) : null;

            foreach (is_array($conditions) ? $conditions : [] as $key) {
                if (! is_string($key)) {
                    continue;
                }

                if ($key === 'other') {
                    if (filled($history->conditions_other)) {
                        DB::table('patient_conditions')->insert($base + [
                            'catalog_key' => null,
                            'name' => mb_substr(trim((string) $history->conditions_other), 0, 150),
                        ]);
                    }

                    continue;
                }

                DB::table('patient_conditions')->insert($base + [
                    'catalog_key' => mb_substr($key, 0, 20),
                    'name' => self::CONDITION_LABELS[$key] ?? mb_substr($key, 0, 150),
                ]);
            }
        });
    }
};
