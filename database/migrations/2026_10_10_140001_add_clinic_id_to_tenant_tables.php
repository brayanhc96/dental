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
        foreach (['users', 'audit_logs', 'trusted_devices'] as $table) {
            Schema::table($table, function (Blueprint $blueprint) {
                $blueprint->foreignId('clinic_id')->default(1)->constrained('clinics')->restrictOnDelete();
            });
        }
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        foreach (['trusted_devices', 'audit_logs', 'users'] as $table) {
            Schema::table($table, function (Blueprint $blueprint) {
                $blueprint->dropConstrainedForeignId('clinic_id');
            });
        }
    }
};
