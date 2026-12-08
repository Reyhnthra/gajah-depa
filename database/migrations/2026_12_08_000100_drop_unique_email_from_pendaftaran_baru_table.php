<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Hapus constraint UNIQUE pada pendaftaran_baru.email agar 1 email orang tua
     * dapat mendaftarkan lebih dari 1 anak (multi-anak / switch anak).
     */
    public function up(): void
    {
        if (!Schema::hasTable('pendaftaran_baru')) {
            return;
        }

        $uniqueIndexes = DB::select("SHOW INDEX FROM pendaftaran_baru WHERE Column_name = 'email' AND Non_unique = 0");
        foreach ($uniqueIndexes as $idx) {
            $keyName = $idx->Key_name ?? null;
            if ($keyName && $keyName !== 'PRIMARY') {
                DB::statement("ALTER TABLE pendaftaran_baru DROP INDEX `{$keyName}`");
            }
        }

        $normalIndex = DB::select("SHOW INDEX FROM pendaftaran_baru WHERE Key_name = 'pendaftaran_baru_email_index'");
        if (empty($normalIndex)) {
            Schema::table('pendaftaran_baru', function (Blueprint $table) {
                $table->index('email', 'pendaftaran_baru_email_index');
            });
        }
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        // Tidak mengembalikan unique constraint secara otomatis agar tidak gagal jika sudah ada email ganda
    }
};
