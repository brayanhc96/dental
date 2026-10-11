<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        foreach (['users', 'audit_logs', 'trusted_devices'] as $table) {
            DB::statement("ALTER TABLE `{$table}` MODIFY `clinic_id` BIGINT UNSIGNED NOT NULL");
        }

        Schema::table('trusted_devices', function (Blueprint $table) {
            $table->dateTime('expires_at')->nullable()->after('last_used_at');
            $table->foreignId('created_by')->nullable()->after('clinic_id')->constrained('users')->nullOnDelete();
        });
    }

    public function down(): void
    {
        Schema::table('trusted_devices', function (Blueprint $table) {
            $table->dropConstrainedForeignId('created_by');
            $table->dropColumn('expires_at');
        });

        foreach (['users', 'audit_logs', 'trusted_devices'] as $table) {
            DB::statement("ALTER TABLE `{$table}` MODIFY `clinic_id` BIGINT UNSIGNED NOT NULL DEFAULT 1");
        }
    }
};
