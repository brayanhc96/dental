<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Tesorería: cuentas de caja/banco y libro de movimientos (solo se añade, nunca se edita).
 * El saldo no se guarda: saldo inicial + movimientos con signo.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('treasury_accounts', function (Blueprint $table) {
            $table->id();
            $table->foreignId('clinic_id')->constrained()->restrictOnDelete();
            $table->string('name', 60);
            $table->string('kind', 8)->default('cash');
            $table->decimal('opening_balance', 12, 2)->default(0);
            $table->boolean('is_active')->default(true);
            $table->timestamps();

            $table->unique(['clinic_id', 'name'], 'treasury_accounts_clinic_name_unique');
        });

        Schema::create('treasury_entries', function (Blueprint $table) {
            $table->id();
            $table->foreignId('clinic_id')->constrained()->restrictOnDelete();
            $table->foreignId('account_id')->constrained('treasury_accounts')->cascadeOnDelete();
            $table->uuid('group_id')->index();
            $table->string('kind', 16);
            $table->decimal('amount', 12, 2);
            $table->timestamp('at');
            $table->text('memo')->nullable();
            $table->foreignId('created_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamps();

            $table->index(['clinic_id', 'account_id', 'at']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('treasury_entries');
        Schema::dropIfExists('treasury_accounts');
    }
};
