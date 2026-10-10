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
        Schema::table('users', function (Blueprint $table) {
            $table->string('phone_e164', 20)->nullable()->after('password');
            $table->string('title_prefix', 5)->nullable()->after('phone_e164');
            $table->string('cop_number', 10)->nullable()->after('title_prefix');
            $table->string('rne_number', 10)->nullable()->after('cop_number');
            $table->string('specialty', 100)->nullable()->after('rne_number');
            $table->char('agenda_color', 7)->nullable()->after('specialty');
            $table->boolean('is_active')->default(true)->after('agenda_color');
            $table->boolean('is_bookable_online')->default(false)->after('is_active');
            $table->string('locale', 5)->default('es_PE')->after('is_bookable_online');
            $table->boolean('must_change_password')->default(false)->after('locale');
            $table->json('preferences')->nullable()->after('must_change_password');
            $table->string('pin_hash')->nullable()->after('preferences');
            $table->dateTime('pin_set_at')->nullable()->after('pin_hash');
            $table->dateTime('last_login_at')->nullable()->after('pin_set_at');
            $table->softDeletes();
            $table->index('is_active');
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::table('users', function (Blueprint $table) {
            $table->dropIndex(['is_active']);
            $table->dropSoftDeletes();
            $table->dropColumn([
                'phone_e164',
                'title_prefix',
                'cop_number',
                'rne_number',
                'specialty',
                'agenda_color',
                'is_active',
                'is_bookable_online',
                'locale',
                'must_change_password',
                'preferences',
                'pin_hash',
                'pin_set_at',
                'last_login_at',
            ]);
        });
    }
};
