<?php

namespace App\Services;

use Carbon\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

class AbsensiSyncService
{
    /**
     * Sinkronisasi otomatis status "tidak_hadir" untuk sesi latihan yang sudah lewat hari (WIB).
     *
     * Aturan:
     * - Hanya berlaku untuk tanggal latihan < hari ini (WIB).
     * - Hanya berlaku untuk kombinasi (tanggal_kehadiran, id_kelas) yang sudah memiliki minimal 1 data absensi.
     * - Hanya berlaku untuk siswa aktif di kelas tersebut yang bergabung pada atau sebelum tanggal sesi
     *   (COALESCE(tanggal_masuk, DATE(created_at)) <= tanggal_kehadiran).
     * - Siswa yang belum memiliki record absensi sama sekali pada sesi tersebut otomatis dicatat sebagai
     *   'tidak_hadir' dengan id_pelatih = null.
     */
    public static function syncExpiredSessions(?int $idCabang = null): void
    {
        if (!Schema::hasTable('absensi_siswa') || !Schema::hasTable('siswa')) {
            return;
        }

        // Rapikan keterangan lama dari sinkronisasi sebelumnya menjadi "Tidak Hadir" saja
        DB::table('absensi_siswa')
            ->where('keterangan', 'Tidak diabsen oleh coach (Otomatis Tidak Hadir)')
            ->update(['keterangan' => 'Tidak Hadir']);

        $todayWib = Carbon::now('Asia/Jakarta')->toDateString();

        // Cari seluruh sesi (tanggal_kehadiran, id_kelas) yang sudah lewat hari dan sudah dibuka absensinya
        $sessionsQuery = DB::table('absensi_siswa')
            ->join('siswa', 'absensi_siswa.id_siswa', '=', 'siswa.id')
            ->whereDate('absensi_siswa.tanggal_kehadiran', '<', $todayWib)
            ->whereNotNull('siswa.id_kelas')
            ->select('absensi_siswa.tanggal_kehadiran', 'siswa.id_kelas')
            ->distinct();

        if ($idCabang !== null) {
            $sessionsQuery->where('siswa.id_cabang', $idCabang);
        }

        $sessions = $sessionsQuery->get();
        if ($sessions->isEmpty()) {
            return;
        }

        $hasIdPelatih = Schema::hasColumn('absensi_siswa', 'id_pelatih');
        $now = now();

        foreach ($sessions as $session) {
            $tanggal = Carbon::parse($session->tanggal_kehadiran)->toDateString();
            $idKelas = (int) $session->id_kelas;

            $alreadyRecordedIds = DB::table('absensi_siswa')
                ->whereDate('tanggal_kehadiran', $tanggal)
                ->pluck('id_siswa')
                ->all();

            $missingStudentsQuery = DB::table('siswa')
                ->where('id_kelas', $idKelas)
                ->where(function ($q) use ($tanggal) {
                    $q->where(function ($q2) use ($tanggal) {
                        $q2->whereNotNull('tanggal_masuk')
                           ->whereDate('tanggal_masuk', '<=', $tanggal);
                    })->orWhere(function ($q2) use ($tanggal) {
                        $q2->whereNull('tanggal_masuk')
                           ->where(function ($q3) use ($tanggal) {
                               $q3->whereNull('created_at')
                                  ->orWhereDate('created_at', '<=', $tanggal);
                           });
                    });
                });

            if ($idCabang !== null) {
                $missingStudentsQuery->where('id_cabang', $idCabang);
            }

            if (!empty($alreadyRecordedIds)) {
                $missingStudentsQuery->whereNotIn('id', $alreadyRecordedIds);
            }

            $missingIds = $missingStudentsQuery->pluck('id');
            if ($missingIds->isEmpty()) {
                continue;
            }

            $rowsToInsert = [];
            foreach ($missingIds as $siswaId) {
                $row = [
                    'tanggal_kehadiran' => $tanggal,
                    'status_kehadiran'  => 'tidak_hadir',
                    'keterangan'        => 'Tidak Hadir',
                    'id_siswa'          => $siswaId,
                    'created_at'        => $now,
                    'updated_at'        => $now,
                ];
                if ($hasIdPelatih) {
                    $row['id_pelatih'] = null;
                }
                $rowsToInsert[] = $row;
            }

            DB::table('absensi_siswa')->insert($rowsToInsert);
        }
    }
}
