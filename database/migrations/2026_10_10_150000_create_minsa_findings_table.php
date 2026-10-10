<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Run the migrations.
     */
    public function up(): void
    {
        Schema::create('minsa_findings', function (Blueprint $table) {
            $table->string('code', 40)->primary();
            $table->string('numeral', 10)->nullable();
            $table->string('name', 120);
            $table->json('abbreviations');
            $table->string('marking_type', 30);
            $table->string('color_rule', 25);
            $table->string('location', 255);
            $table->string('drawing', 500);
            $table->string('notes', 500)->nullable();
            $table->unsignedTinyInteger('page')->nullable();
            $table->string('requires_variant', 20)->nullable();
            $table->boolean('is_custom')->default(false);
            $table->boolean('is_active')->default(true);
            $table->unsignedSmallInteger('sort_order');
            $table->timestamps();
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::dropIfExists('minsa_findings');
    }
};
