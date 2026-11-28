<?php

use App\Support\TextFormat;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Normalisasi format nama (kombinasi huruf besar dan kecil / Title Case)
     * dan email (huruf kecil semua) pada data yang sudah ada.
     */
    public function up(): void
    {
        if (Schema::hasTable('users')) {
            DB::table('users')->select('id', 'nama', 'email')->orderBy('id')->chunkById(100, function ($rows) {
                foreach ($rows as $row) {
                    $newNama  = TextFormat::nama($row->nama);
                    $newEmail = TextFormat::email($row->email);

                    $updates = [];
                    if ($newNama !== $row->nama) {
                        $updates['nama'] = $newNama;
                    }
                    if ($newEmail !== $row->email) {
                        $updates['email'] = $newEmail;
                    }
                    if (!empty($updates)) {
                        DB::table('users')->where('id', $row->id)->update($updates);
                    }
                }
            });
        }

        if (Schema::hasTable('cabang_pelatih')) {
            DB::table('cabang_pelatih')->select('id', 'nama', 'tempat_lahir')->orderBy('id')->chunkById(100, function ($rows) {
                foreach ($rows as $row) {
                    $updates = [];
                    if (!empty($row->nama)) {
                        $newNama = TextFormat::nama($row->nama);
                        if ($newNama !== $row->nama) {
                            $updates['nama'] = $newNama;
                        }
                    }
                    if (!empty($row->tempat_lahir)) {
                        $newTpt = TextFormat::nama($row->tempat_lahir);
                        if ($newTpt !== $row->tempat_lahir) {
                            $updates['tempat_lahir'] = $newTpt;
                        }
                    }
                    if (!empty($updates)) {
                        DB::table('cabang_pelatih')->where('id', $row->id)->update($updates);
                    }
                }
            });
        }

        if (Schema::hasTable('siswa')) {
            DB::table('siswa')->select('id', 'nama', 'tempat_lahir')->orderBy('id')->chunkById(100, function ($rows) {
                foreach ($rows as $row) {
                    $updates = [];
                    if (!empty($row->nama)) {
                        $newNama = TextFormat::nama($row->nama);
                        if ($newNama !== $row->nama) {
                            $updates['nama'] = $newNama;
                        }
                    }
                    if (!empty($row->tempat_lahir)) {
                        $newTpt = TextFormat::nama($row->tempat_lahir);
                        if ($newTpt !== $row->tempat_lahir) {
                            $updates['tempat_lahir'] = $newTpt;
                        }
                    }
                    if (!empty($updates)) {
                        DB::table('siswa')->where('id', $row->id)->update($updates);
                    }
                }
            });
        }

        if (Schema::hasTable('pendaftaran_baru')) {
            DB::table('pendaftaran_baru')->select('id', 'nama_siswa', 'tempat_lahir', 'nama_orang_tua', 'email')->orderBy('id')->chunkById(100, function ($rows) {
                foreach ($rows as $row) {
                    $updates = [];
                    if (!empty($row->nama_siswa)) {
                        $newVal = TextFormat::nama($row->nama_siswa);
                        if ($newVal !== $row->nama_siswa) {
                            $updates['nama_siswa'] = $newVal;
                        }
                    }
                    if (!empty($row->tempat_lahir)) {
                        $newVal = TextFormat::nama($row->tempat_lahir);
                        if ($newVal !== $row->tempat_lahir) {
                            $updates['tempat_lahir'] = $newVal;
                        }
                    }
                    if (!empty($row->nama_orang_tua)) {
                        $newVal = TextFormat::nama($row->nama_orang_tua);
                        if ($newVal !== $row->nama_orang_tua) {
                            $updates['nama_orang_tua'] = $newVal;
                        }
                    }
                    if (!empty($row->email)) {
                        $newVal = TextFormat::email($row->email);
                        if ($newVal !== $row->email) {
                            $updates['email'] = $newVal;
                        }
                    }
                    if (!empty($updates)) {
                        DB::table('pendaftaran_baru')->where('id', $row->id)->update($updates);
                    }
                }
            });
        }
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        // Normalisasi format teks tidak perlu di-rollback.
    }
};
