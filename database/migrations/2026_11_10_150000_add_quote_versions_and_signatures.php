<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('quotes', function (Blueprint $table) {
            if (! Schema::hasColumn('quotes', 'parent_quote_id')) {
                $table->foreignId('parent_quote_id')->nullable()->after('version')->constrained('quotes')->nullOnDelete();
            }
            if (! Schema::hasColumn('quotes', 'accepted_via')) {
                $table->string('accepted_via', 20)->nullable()->after('accepted_at');
            }
        });

        if (! Schema::hasTable('quote_signatures')) {
            Schema::create('quote_signatures', function (Blueprint $table) {
                $table->id();
                $table->foreignId('clinic_id')->constrained('clinics')->restrictOnDelete();
                $table->foreignId('quote_id')->constrained('quotes')->cascadeOnDelete();
                $table->string('kind', 20);
                $table->string('signer_name', 200);
                $table->string('relationship', 30)->default('patient');
                $table->string('method', 30)->default('click_accept');
                $table->string('document_hash', 64)->nullable();
                $table->timestamp('signed_at');
                $table->timestamps();

                $table->index(['clinic_id', 'quote_id']);
            });
        }
    }

    public function down(): void
    {
        Schema::dropIfExists('quote_signatures');

        Schema::table('quotes', function (Blueprint $table) {
            if (Schema::hasColumn('quotes', 'parent_quote_id')) {
                $table->dropConstrainedForeignId('parent_quote_id');
            }
            if (Schema::hasColumn('quotes', 'accepted_via')) {
                $table->dropColumn('accepted_via');
            }
        });
    }
};
