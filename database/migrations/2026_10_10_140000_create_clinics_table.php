<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Run the migrations.
     */
    public function up(): void
    {
        Schema::create('clinics', function (Blueprint $table) {
            $table->id();
            $table->string('trade_name', 150);
            $table->string('legal_name', 200)->nullable();
            $table->char('ruc', 11)->nullable();
            $table->string('fiscal_address', 255)->nullable();
            $table->char('ubigeo', 6)->nullable();
            $table->string('phone_e164', 20)->nullable();
            $table->string('whatsapp_e164', 20)->nullable();
            $table->string('email', 150)->nullable();
            $table->string('logo_path', 255)->nullable();
            $table->string('ipress_code', 8)->nullable();
            $table->string('timezone', 40)->default('America/Lima');
            $table->char('currency', 3)->default('PEN');
            $table->boolean('prices_include_igv')->default(true);
            $table->decimal('igv_rate', 5, 2)->default(18);
            $table->string('default_igv_affectation', 2)->default('10');
            $table->unsignedSmallInteger('slot_minutes')->default(15);
            $table->string('taxpayer_type', 6)->nullable();
            $table->string('tax_regime', 10)->nullable();
            $table->unsignedSmallInteger('quote_validity_days')->default(30);
            $table->unsignedTinyInteger('default_recall_months')->default(6);
            $table->boolean('online_booking_enabled')->default(false);
            $table->unsignedInteger('online_min_lead_minutes')->default(120);
            $table->unsignedInteger('online_max_days_ahead')->default(60);
            $table->unsignedInteger('online_request_ttl_hours')->default(24);
            $table->unsignedInteger('online_cancel_min_hours')->default(12);
            $table->boolean('portal_enabled')->default(false);
            $table->json('portal_channels');
            $table->unsignedTinyInteger('portal_otp_ttl_minutes')->default(10);
            $table->unsignedTinyInteger('portal_otp_max_attempts')->default(5);
            $table->unsignedTinyInteger('portal_magic_link_ttl_minutes')->default(15);
            $table->unsignedSmallInteger('portal_session_idle_minutes')->default(30);
            $table->boolean('portal_booking_auto_confirm')->default(false);
            $table->json('settings')->nullable();
            $table->timestamps();
        });

        $now = now();

        DB::table('clinics')->insert([
            'id' => 1,
            'trade_name' => 'Consultorio',
            'timezone' => 'America/Lima',
            'currency' => 'PEN',
            'prices_include_igv' => true,
            'igv_rate' => 18,
            'default_igv_affectation' => '10',
            'slot_minutes' => 15,
            'quote_validity_days' => 30,
            'default_recall_months' => 6,
            'online_booking_enabled' => false,
            'online_min_lead_minutes' => 120,
            'online_max_days_ahead' => 60,
            'online_request_ttl_hours' => 24,
            'online_cancel_min_hours' => 12,
            'portal_enabled' => false,
            'portal_channels' => json_encode(['email', 'whatsapp']),
            'portal_otp_ttl_minutes' => 10,
            'portal_otp_max_attempts' => 5,
            'portal_magic_link_ttl_minutes' => 15,
            'portal_session_idle_minutes' => 30,
            'portal_booking_auto_confirm' => false,
            'created_at' => $now,
            'updated_at' => $now,
        ]);
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::dropIfExists('clinics');
    }
};
