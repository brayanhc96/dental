<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * Módulo media (réplica DentalPin, 2026-12-04): clasificación de fotos/radiografías,
 * título, tipo administrativo de documento, pareja antes/después, etiquetas y miniaturas.
 * Solo añade columnas nullable a `patient_files`; los adjuntos actuales siguen igual.
 * `category` (FileCategory) hace de «kind» de DentalPin y `taken_on` de fecha de captura.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('patient_files', function (Blueprint $table) {
            $table->string('title', 255)->nullable()->after('original_name');
            $table->string('media_category', 20)->nullable()->after('category');
            $table->string('media_subtype', 40)->nullable()->after('media_category');
            $table->string('document_type', 30)->nullable()->after('media_subtype');
            $table->foreignId('paired_file_id')->nullable()->after('description')
                ->constrained('patient_files')->nullOnDelete();
            $table->json('tags')->nullable()->after('paired_file_id');
            $table->string('thumb_path', 255)->nullable()->after('path');
            $table->string('medium_path', 255)->nullable()->after('thumb_path');

            $table->index(['clinic_id', 'patient_id', 'media_category'], 'patient_files_media_category_idx');
        });

        // Archivos ya subidos: las radiografías quedan en la categoría «Radiografía» y las fotos
        // sin clasificar en «Otra», para que aparezcan en los filtros de la galería.
        DB::table('patient_files')->where('category', 'radiograph')->whereNull('media_category')
            ->update(['media_category' => 'xray']);
        DB::table('patient_files')->where('category', 'photo')->whereNull('media_category')
            ->update(['media_category' => 'other']);
    }

    public function down(): void
    {
        Schema::table('patient_files', function (Blueprint $table) {
            $table->dropIndex('patient_files_media_category_idx');
            $table->dropConstrainedForeignId('paired_file_id');
            $table->dropColumn(['title', 'media_category', 'media_subtype', 'document_type', 'tags', 'thumb_path', 'medium_path']);
        });
    }
};
