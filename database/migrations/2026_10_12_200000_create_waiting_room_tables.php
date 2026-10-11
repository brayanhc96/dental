<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('rooms', function (Blueprint $table) {
            $table->string('short_code', 10)->nullable()->after('name');
        });

        $rooms = DB::table('rooms')->orderBy('id')->get();
        foreach ($rooms as $room) {
            DB::table('rooms')->where('id', $room->id)->update([
                'short_code' => 'C-'.$room->id,
            ]);
        }

        DB::statement('ALTER TABLE rooms MODIFY short_code VARCHAR(10) NOT NULL');

        Schema::table('rooms', function (Blueprint $table) {
            $table->unique(['clinic_id', 'short_code']);
        });

        Schema::create('display_screens', function (Blueprint $table) {
            $table->id();
            $table->foreignId('clinic_id')->constrained('clinics')->restrictOnDelete();
            $table->string('code', 40);
            $table->string('name', 80);
            $table->char('access_token_hash', 64);
            $table->string('footer_text', 255)->nullable();
            $table->unsignedTinyInteger('poll_interval_seconds')->default(4);
            $table->boolean('voice_enabled')->default(true);
            $table->boolean('is_active')->default(true);
            $table->timestamps();

            $table->unique(['clinic_id', 'code']);
        });

        Schema::create('display_screen_rooms', function (Blueprint $table) {
            $table->foreignId('display_screen_id')->constrained('display_screens')->cascadeOnDelete();
            $table->foreignId('room_id')->constrained('rooms')->cascadeOnDelete();

            $table->primary(['display_screen_id', 'room_id']);
        });

        Schema::create('queue_calls', function (Blueprint $table) {
            $table->id();
            $table->foreignId('clinic_id')->constrained('clinics')->restrictOnDelete();
            $table->foreignId('appointment_id')->constrained('appointments')->restrictOnDelete();
            $table->foreignId('room_id')->constrained('rooms')->restrictOnDelete();
            $table->foreignId('patient_id')->constrained('patients')->restrictOnDelete();
            $table->foreignId('dentist_id')->constrained('users')->restrictOnDelete();
            $table->foreignId('display_screen_id')->nullable()->constrained('display_screens')->nullOnDelete();
            $table->dateTime('called_at');
            $table->boolean('is_recall')->default(false);
            $table->foreignId('created_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamps();

            $table->index(['clinic_id', 'called_at']);
        });

        Schema::create('display_media_items', function (Blueprint $table) {
            $table->id();
            $table->foreignId('clinic_id')->constrained('clinics')->restrictOnDelete();
            $table->foreignId('display_screen_id')->nullable()->constrained('display_screens')->cascadeOnDelete();
            $table->string('kind', 10);
            $table->string('title', 120)->nullable();
            $table->string('path', 255)->nullable();
            $table->string('external_url', 500)->nullable();
            $table->unsignedSmallInteger('sort_order')->default(0);
            $table->unsignedSmallInteger('duration_seconds')->nullable();
            $table->boolean('is_active')->default(true);
            $table->timestamps();

            $table->index(['clinic_id', 'display_screen_id', 'sort_order'], 'display_media_sort_idx');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('display_media_items');
        Schema::dropIfExists('queue_calls');
        Schema::dropIfExists('display_screen_rooms');
        Schema::dropIfExists('display_screens');

        Schema::table('rooms', function (Blueprint $table) {
            $table->dropUnique(['clinic_id', 'short_code']);
            $table->dropColumn('short_code');
        });
    }
};
