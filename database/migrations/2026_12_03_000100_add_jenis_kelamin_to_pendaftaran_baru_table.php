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
        if (Schema::hasTable('pendaftaran_baru') && !Schema::hasColumn('pendaftaran_baru', 'jenis_kelamin')) {
            Schema::table('pendaftaran_baru', function (Blueprint $table) {
                $table->enum('jenis_kelamin', ['laki-laki', 'perempuan'])->default('laki-laki')->after('tanggal_lahir');
            });
        }
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        if (Schema::hasTable('pendaftaran_baru') && Schema::hasColumn('pendaftaran_baru', 'jenis_kelamin')) {
            Schema::table('pendaftaran_baru', function (Blueprint $table) {
                $table->dropColumn('jenis_kelamin');
            });
        }
    }
};
