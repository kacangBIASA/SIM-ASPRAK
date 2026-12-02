<?php

namespace Database\Seeders;

use App\Models\KomponenPenilaian;
use App\Models\Penilaian;
use App\Models\Periode;
use Illuminate\Database\Seeder;
use Illuminate\Support\Facades\DB;

/**
 * Mengisi data dummy penilaian terkirim pada periode berjalan tanpa mengubah pengelompokan akun di README:
 * membagikan merata (1 penugasan per asisten aktif yang bertugas) sehingga tidak menumpuk di beberapa mahasiswa saja.
 *
 * Jalankan: php artisan db:seed --class=PenilaianSiapTerbitSeeder
 */
class PenilaianSiapTerbitSeeder extends Seeder
{
    public function run(): void
    {
        mt_srand(2028);
        $periode = Periode::berjalan();
        $komponen = KomponenPenilaian::pluck('id_komponen');

        if ($komponen->isEmpty()) {
            $this->command?->warn('Komponen penilaian kosong, seeder dilewati.');

            return;
        }

        $semua = DB::table('penugasan_asisten as pa')
            ->join('pengguna as a', 'a.id_pengguna', '=', 'pa.id_asisten')
            ->join('kelas_praktikum as k', 'k.id_kelas', '=', 'pa.id_kelas')
            ->join('praktikum as p', 'p.id_praktikum', '=', 'k.id_praktikum')
            ->leftJoin('penilaian as n', fn ($j) => $j->on('n.id_kelas', '=', 'pa.id_kelas')->on('n.id_asisten', '=', 'pa.id_asisten'))
            ->leftJoin('sertifikat as s', 's.id_penilaian', '=', 'n.id_penilaian')
            ->where('p.id_periode', $periode->id_periode)
            ->whereNull('s.id_sertifikat')
            ->orderBy('a.nomor_induk')
            ->orderBy('p.kode_praktikum')
            ->get(['pa.id_kelas', 'pa.id_asisten', 'a.nomor_induk', 'a.nama', 'p.nama_praktikum', 'k.kode_kelas']);

        // Ambil 1 penugasan berbeda per asisten yang bertugas (rotasi indeks agar tersebar antar praktikum & prodi)
        $target = $semua->groupBy('id_asisten')->values()->map(function ($daftar, $idx) {
            return $daftar[$idx % $daftar->count()];
        });

        if ($target->isEmpty()) {
            $this->command?->warn("Tidak ada penugasan asisten yang belum bersertifikat pada periode {$periode->nama_periode}.");

            return;
        }

        DB::transaction(function () use ($target, $komponen) {
            foreach ($target as $row) {
                $penilaian = Penilaian::firstOrCreate(
                    ['id_kelas' => $row->id_kelas, 'id_asisten' => $row->id_asisten],
                    ['status' => Penilaian::TERKIRIM, 'dikirim_pada' => now()],
                );

                if ($penilaian->status !== Penilaian::TERKIRIM) {
                    $penilaian->update(['status' => Penilaian::TERKIRIM, 'dikirim_pada' => now()]);
                }

                if (! $penilaian->komponen()->exists()) {
                    $nilai = $komponen->mapWithKeys(fn ($id) => [$id => ['nilai' => mt_rand(80, 96)]])->all();
                    $penilaian->komponen()->attach($nilai);
                }
            }
        });
    }
}
