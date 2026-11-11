<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('patient_files', function (Blueprint $table) {
            $table->string('category', 40)->change();
            $table->string('thumbnail_path', 255)->nullable()->after('path');
        });

        DB::table('patient_files')->where('category', 'photo')->update(['category' => 'photo_intraoral']);
        DB::table('patient_files')->where('category', 'radiograph')->update(['category' => 'radiograph_periapical']);
    }

    public function down(): void
    {
        DB::table('patient_files')->where('category', 'photo_intraoral')->update(['category' => 'photo']);
        DB::table('patient_files')->where('category', 'radiograph_periapical')->update(['category' => 'radiograph']);

        Schema::table('patient_files', function (Blueprint $table) {
            $table->dropColumn('thumbnail_path');
            $table->string('category', 20)->change();
        });
    }
};
