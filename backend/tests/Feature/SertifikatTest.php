<?php

namespace Tests\Feature;

use App\Models\KomponenPenilaian;
use App\Models\Pengguna;
use App\Models\Penilaian;
use App\Models\Periode;
use App\Models\Sertifikat;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Tests\TestCase;
use ZipArchive;

/** UC09 / US12 Menerbitkan dan mengunduh sertifikat kosongan (tanpa nomor surat, TTD, dan stempel). */
class SertifikatTest extends TestCase
{
    use RefreshDatabase;

    private function laboran(bool $isiPenandatangan = true): void
    {
        Storage::fake(config('filesystems.upload_disk'));
        if ($isiPenandatangan) {
            Periode::berjalan()->update([
                'nama_penandatangan' => 'DR. MOHAMMAD YANUAR HARIYAWAN, S.T., M.T.',
                'nip_penandatangan' => '25760006',
            ]);
        }
        $this->masukSebagai(Pengguna::factory()->admin()->create());
    }

    /** @return array{0: \App\Models\KelasPraktikum, 1: Pengguna, 2: Penilaian} */
    private function penilaian(string $status = Penilaian::TERKIRIM, string $nama = 'Salsabila Putri'): array
    {
        $kelas = $this->buatKelas();
        $asisten = Pengguna::factory()->asisten()->create(['nama' => $nama]);
        $this->tugaskan($asisten, $kelas);
        $p = Penilaian::create(['id_kelas' => $kelas->id_kelas, 'id_asisten' => $asisten->id_pengguna, 'status' => $status]);
        $p->komponen()->sync(KomponenPenilaian::pluck('id_komponen')->mapWithKeys(fn ($id) => [$id => ['nilai' => 85]])->all());

        return [$kelas, $asisten, $p];
    }

    public function test_daftar_penerbitan_menampilkan_syarat_dan_status_tiap_asisten(): void
    {
        $this->laboran();
        [, , $terkirim] = $this->penilaian();
        $this->tugaskan(Pengguna::factory()->asisten()->create(['nama' => 'Zulkifli']), $this->buatKelas(kodeMk: 'SI3107'));

        $r = $this->getJson('/api/sertifikat/penerbitan')->assertOk()
            ->assertJsonPath('syarat', ['penandatangan' => true, 'penilaian_terkirim' => true, 'lengkap' => true])
            ->assertJsonCount(2, 'baris')
            ->assertJsonPath('baris.0.penilaian', 'terkirim')
            ->assertJsonPath('baris.0.id_sertifikat', null)
            ->assertJsonPath('baris.1.penilaian', 'belum');
        $this->assertSame($terkirim->id_kelas, $r->json('baris.0.id_kelas'));
        $this->getJson('/api/sertifikat/penerbitan?q=zulkifli')->assertJsonCount(1, 'baris');
    }

    public function test_daftar_penerbitan_dapat_diurutkan(): void
    {
        $this->laboran();
        $this->penilaian();
        $this->tugaskan(Pengguna::factory()->asisten()->create(['nama' => 'Aaron']), $this->buatKelas(kodeMk: 'SI3107'));

        $this->getJson('/api/sertifikat/penerbitan?urut=nama&arah=desc')->assertJsonPath('baris.0.nama', 'Salsabila Putri');
        $this->getJson('/api/sertifikat/penerbitan?urut=penilaian&arah=desc')->assertJsonPath('baris.0.penilaian', 'terkirim');
        $this->getJson('/api/sertifikat/penerbitan?urut=penilaian&arah=asc')->assertJsonPath('baris.0.penilaian', 'belum');
    }

    public function test_terbitkan_kosongan_ditolak_karena_sertifikat_harus_final(): void
    {
        $this->laboran();
        [$kelas, $asisten] = $this->penilaian();

        $this->postJson("/api/sertifikat/terbitkan/{$kelas->id_kelas}/{$asisten->id_pengguna}")
            ->assertUnprocessable();
        $this->assertSame(0, Sertifikat::count());
    }

    public function test_hanya_penilaian_terkirim_yang_dapat_diunggah_final(): void
    {
        $this->laboran();
        [$kelas, $asisten] = $this->penilaian(Penilaian::DRAFT);
        $tanpaNilai = Pengguna::factory()->asisten()->create();
        $this->tugaskan($tanpaNilai, $kelas);
        $pdf = UploadedFile::fake()->createWithContent('final.pdf', '%PDF-1.4');

        $this->post("/api/sertifikat/final/{$kelas->id_kelas}/{$asisten->id_pengguna}", ['berkas' => $pdf], ['Accept' => 'application/json'])->assertUnprocessable();
        $this->post("/api/sertifikat/final/{$kelas->id_kelas}/{$tanpaNilai->id_pengguna}", ['berkas' => $pdf], ['Accept' => 'application/json'])->assertUnprocessable();
        $this->assertSame(0, Sertifikat::count());
    }

    public function test_unduh_sertifikat_kosongan_per_asisten_semua_format(): void
    {
        $this->laboran();
        [$kelas, $asisten] = $this->penilaian();

        $signature = [
            'pdf' => ['application/pdf', '%PDF'],
            'png' => ['image/png', "\x89PNG"],
            'jpg' => ['image/jpeg', "\xFF\xD8\xFF"],
            'jpeg' => ['image/jpeg', "\xFF\xD8\xFF"],
            'pptx' => ['application/vnd.openxmlformats-officedocument.presentationml.presentation', 'PK'],
            'docx' => ['application/vnd.openxmlformats-officedocument.wordprocessingml.document', 'PK'],
        ];

        foreach ($signature as $fmt => [$mime, $magic]) {
            $t = $this->getJson("/api/sertifikat/unduh-tautan/{$kelas->id_kelas}/{$asisten->id_pengguna}?format={$fmt}")->assertOk();
            $res = $this->get($t->json('url'))->assertOk();
            $this->assertSame($mime, $res->headers->get('Content-Type'));
            $this->assertStringStartsWith($magic, $res->getContent());
        }

        // Verifikasi isi PPTX editable: NO: kosong dan nama penandatangan tampil
        $pptxUrl = $this->getJson("/api/sertifikat/unduh-tautan/{$kelas->id_kelas}/{$asisten->id_pengguna}?format=pptx")->json('url');
        $pptxBytes = $this->get($pptxUrl)->getContent();
        $tmp = tempnam(sys_get_temp_dir(), 't_pptx_');
        file_put_contents($tmp, $pptxBytes);
        $zip = new ZipArchive;
        $zip->open($tmp);
        $slideXml = $zip->getFromName('ppt/slides/slide1.xml');
        $zip->close();
        @unlink($tmp);

        $this->assertStringContainsString('NO: ', $slideXml);
        $this->assertStringContainsString('Salsabila Putri', $slideXml);
        $this->assertStringContainsString('DR. MOHAMMAD YANUAR HARIYAWAN, S.T., M.T.', $slideXml);
        $this->assertStringContainsString('NIP : 25760006', $slideXml);
    }

    public function test_unduh_semua_sertifikat_asprak_sekaligus(): void
    {
        $this->laboran();
        [$kelas] = $this->penilaian(Penilaian::TERKIRIM, 'Asisten Satu');
        $asisten2 = Pengguna::factory()->asisten()->create(['nama' => 'Asisten Dua']);
        $this->tugaskan($asisten2, $kelas);
        $p2 = Penilaian::create(['id_kelas' => $kelas->id_kelas, 'id_asisten' => $asisten2->id_pengguna, 'status' => Penilaian::TERKIRIM]);
        $p2->komponen()->sync(KomponenPenilaian::pluck('id_komponen')->mapWithKeys(fn ($id) => [$id => ['nilai' => 90]])->all());

        // Bulk PPTX: 2 slide
        $tPptx = $this->getJson('/api/sertifikat/unduh-semua-tautan?format=pptx')->assertOk();
        $pptxBytes = $this->get($tPptx->json('url'))->assertOk()->getContent();
        $tmp = tempnam(sys_get_temp_dir(), 't_bulk_pptx_');
        file_put_contents($tmp, $pptxBytes);
        $zip = new ZipArchive;
        $zip->open($tmp);
        $this->assertNotFalse($zip->getFromName('ppt/slides/slide1.xml'));
        $this->assertNotFalse($zip->getFromName('ppt/slides/slide2.xml'));
        $zip->close();
        @unlink($tmp);

        // Bulk PNG: ZIP berisi 2 gambar PNG
        $tPng = $this->getJson('/api/sertifikat/unduh-semua-tautan?format=png')->assertOk();
        $resPng = $this->get($tPng->json('url'))->assertOk();
        $this->assertSame('application/zip', $resPng->headers->get('Content-Type'));
        $tmpZip = tempnam(sys_get_temp_dir(), 't_bulk_png_');
        file_put_contents($tmpZip, $resPng->getContent());
        $zipImg = new ZipArchive;
        $zipImg->open($tmpZip);
        $this->assertSame(2, $zipImg->numFiles);
        $zipImg->close();
        @unlink($tmpZip);

        // Bulk DOCX & PDF
        $tDocx = $this->getJson('/api/sertifikat/unduh-semua-tautan?format=docx')->assertOk();
        $this->assertStringStartsWith('PK', $this->get($tDocx->json('url'))->assertOk()->getContent());

        $tPdf = $this->getJson('/api/sertifikat/unduh-semua-tautan?format=pdf')->assertOk();
        $this->assertStringStartsWith('%PDF', $this->get($tPdf->json('url'))->assertOk()->getContent());

        // Filter per prodi
        $tFilter = $this->getJson('/api/sertifikat/unduh-semua-tautan?format=pptx&prodi=Sistem%20Informasi')->assertOk();
        $this->assertStringStartsWith('PK', $this->get($tFilter->json('url'))->assertOk()->getContent());
        $this->getJson('/api/sertifikat/unduh-semua-tautan?format=pptx&prodi=Prodi%20Kosong')->assertUnprocessable();
    }

    public function test_hanya_laboran_yang_dapat_menerbitkan_dan_unduh_semua(): void
    {
        Storage::fake(config('filesystems.upload_disk'));
        [$kelas, $asisten] = $this->penilaian();
        $this->masukSebagai(Pengguna::factory()->dosen()->create());

        $this->getJson('/api/sertifikat/penerbitan')->assertForbidden();
        $this->postJson("/api/sertifikat/terbitkan/{$kelas->id_kelas}/{$asisten->id_pengguna}")->assertForbidden();
        $this->getJson('/api/sertifikat/unduh-semua-tautan?format=pptx')->assertForbidden();
    }

    public function test_asisten_melihat_dan_mengunduh_sertifikatnya_sendiri(): void
    {
        $this->laboran();
        [$kelas, $asisten, $p] = $this->penilaian();
        $lain = $this->buatKelas(kodeMk: 'SI3107');
        $this->tugaskan($asisten, $lain);
        $this->post("/api/sertifikat/final/{$kelas->id_kelas}/{$asisten->id_pengguna}", [
            'berkas' => UploadedFile::fake()->createWithContent('final.pdf', '%PDF-1.4 FINAL'),
        ], ['Accept' => 'application/json'])->assertOk();
        $s = Sertifikat::firstWhere('id_penilaian', $p->id_penilaian);

        $this->masukSebagai($asisten);
        $r = $this->getJson('/api/sertifikat-saya')->assertOk()->assertJsonCount(2, 'baris');
        $this->assertContains($s->id_sertifikat, array_column($r->json('baris'), 'id_sertifikat'));
        $this->getJson('/api/sertifikat-saya?q=SI3107')->assertJsonCount(1, 'baris')->assertJsonPath('baris.0.id_sertifikat', null);

        $t = $this->getJson("/api/sertifikat-saya/{$s->id_sertifikat}/tautan")->assertOk();
        $this->assertStringEndsWith('_Final.pdf', $t->json('nama_berkas'));
        $unduh = $this->get($t->json('url'))->assertOk();
        $this->assertStringContainsString('attachment', $unduh->headers->get('Content-Disposition'));
    }

    public function test_asisten_tidak_dapat_mengunduh_sertifikat_orang_lain_dan_peran_lain_ditolak(): void
    {
        $this->laboran();
        [$kelas, $asisten, $p] = $this->penilaian();
        $this->post("/api/sertifikat/final/{$kelas->id_kelas}/{$asisten->id_pengguna}", [
            'berkas' => UploadedFile::fake()->createWithContent('final.pdf', '%PDF-1.4 FINAL'),
        ], ['Accept' => 'application/json'])->assertOk();
        $s = Sertifikat::firstWhere('id_penilaian', $p->id_penilaian);

        $orangLain = Pengguna::factory()->asisten()->create();
        $this->tugaskan($orangLain, $this->buatKelas(kodeMk: 'SI3107'));
        $this->masukSebagai($orangLain);
        $this->getJson("/api/sertifikat-saya/{$s->id_sertifikat}/tautan")->assertForbidden();
        $this->getJson('/api/sertifikat-saya')->assertOk()->assertJsonCount(1, 'baris')->assertJsonPath('baris.0.id_sertifikat', null);

        $this->masukSebagai(Pengguna::factory()->dosen()->create());
        $this->getJson('/api/sertifikat-saya')->assertForbidden();
    }

    public function test_mantan_asisten_berperan_mahasiswa_tetap_dapat_mengunduh_sertifikatnya(): void
    {
        $this->laboran();
        [$kelas, $asisten, $p] = $this->penilaian();
        $this->post("/api/sertifikat/final/{$kelas->id_kelas}/{$asisten->id_pengguna}", [
            'berkas' => UploadedFile::fake()->createWithContent('final.pdf', '%PDF-1.4 FINAL'),
        ], ['Accept' => 'application/json'])->assertOk();
        $s = Sertifikat::firstWhere('id_penilaian', $p->id_penilaian);

        $asisten->update(['peran' => Pengguna::PERAN_MAHASISWA]);
        $this->masukSebagai($asisten);
        $this->getJson('/api/sertifikat-saya')->assertOk()->assertJsonPath('baris.0.id_sertifikat', $s->id_sertifikat);
        $this->getJson("/api/sertifikat-saya/{$s->id_sertifikat}/tautan")->assertOk();
    }

    public function test_seeder_alumni_menerbitkan_sertifikat_semester_lalu_yang_dapat_diunduh_mahasiswa(): void
    {
        Storage::fake(config('filesystems.upload_disk'));
        Pengguna::factory()->admin()->create();
        $lalu = Periode::lalu();
        $kelas = $this->buatKelas($lalu);
        $alumni = Pengguna::factory()->mahasiswa()->create();
        $this->tugaskan($alumni, $kelas);

        $this->seed(\Database\Seeders\SertifikatAlumniSeeder::class);
        $this->seed(\Database\Seeders\SertifikatAlumniSeeder::class);
        $this->assertSame(1, Sertifikat::count());

        $this->masukSebagai($alumni);
        $baris = $this->getJson('/api/sertifikat-saya')->assertOk()->assertJsonCount(1, 'baris')->json('baris.0');
        $this->assertNotNull($baris['id_sertifikat']);
        $t = $this->getJson("/api/sertifikat-saya/{$baris['id_sertifikat']}/tautan")->assertOk();
        $this->assertStringStartsWith('%PDF', $this->get($t->json('url'))->assertOk()->getContent());
    }

    public function test_unggah_sertifikat_final_satuan_otomatis_terbit_dan_terdistribusi_ke_asisten(): void
    {
        $this->laboran();
        [$kelas, $asisten, $p] = $this->penilaian();
        $berkasFinal = UploadedFile::fake()->createWithContent('final_sekpim.pdf', '%PDF-1.4 FINAL-SEKPIM-RESMI');

        $this->post("/api/sertifikat/final/{$kelas->id_kelas}/{$asisten->id_pengguna}", [
            'berkas' => $berkasFinal,
        ], ['Accept' => 'application/json'])
            ->assertOk()
            ->assertJsonPath('format_final', 'PDF');

        $s = Sertifikat::firstWhere('id_penilaian', $p->id_penilaian);
        $this->assertNotNull($s);
        $this->assertNotNull($s->berkas_final);

        // Endpoint pratinjau mengembalikan JSON base64 (bukan unduhan PDF langsung)
        $this->getJson("/api/sertifikat/{$s->id_sertifikat}/pratinjau")
            ->assertOk()
            ->assertJsonPath('format', 'PDF')
            ->assertJsonPath('data_base64', base64_encode('%PDF-1.4 FINAL-SEKPIM-RESMI'));

        // Asisten mengunduh berkas final resmi (bukan kosongan)
        $this->masukSebagai($asisten);
        $this->getJson('/api/sertifikat-saya')->assertOk()
            ->assertJsonPath('baris.0.final', true)
            ->assertJsonPath('baris.0.format_final', 'PDF');

        $t = $this->getJson("/api/sertifikat-saya/{$s->id_sertifikat}/tautan")->assertOk();
        $this->assertStringContainsString('_Final.pdf', $t->json('nama_berkas'));
        $this->assertSame('%PDF-1.4 FINAL-SEKPIM-RESMI', $this->get($t->json('url'))->assertOk()->streamedContent());
    }

    public function test_unggah_sertifikat_final_satuan_menolak_format_selain_pdf(): void
    {
        $this->laboran();
        [$kelas, $asisten] = $this->penilaian();
        $png = UploadedFile::fake()->createWithContent('bukan_pdf.png', "\x89PNG\r\n\x1a\n");

        $this->post("/api/sertifikat/final/{$kelas->id_kelas}/{$asisten->id_pengguna}", [
            'berkas' => $png,
        ], ['Accept' => 'application/json'])->assertUnprocessable();

        $this->assertSame(0, Sertifikat::count());
    }

    public function test_unggah_massal_zip_dan_multi_file_terdistribusi_otomatis_berdasarkan_nim(): void
    {
        $this->laboran();
        [$kelas, $a1] = $this->penilaian(Penilaian::TERKIRIM, 'Asisten Pertama');
        $a2 = Pengguna::factory()->asisten()->create(['nama' => 'Asisten Kedua']);
        $this->tugaskan($a2, $kelas);
        $p2 = Penilaian::create(['id_kelas' => $kelas->id_kelas, 'id_asisten' => $a2->id_pengguna, 'status' => Penilaian::TERKIRIM]);
        $p2->komponen()->sync(KomponenPenilaian::pluck('id_komponen')->mapWithKeys(fn ($id) => [$id => ['nilai' => 88]])->all());

        // Buat ZIP berisi 2 sertifikat PDF final sesuai NIM + 1 file non-PDF (diabaikan) + 1 PDF asing tidak cocok
        $tmpZip = tempnam(sys_get_temp_dir(), 'final_zip_').'.zip';
        $zip = new ZipArchive;
        $zip->open($tmpZip, ZipArchive::CREATE | ZipArchive::OVERWRITE);
        $zip->addFromString("Sertifikat_{$a1->nomor_induk}_{$kelas->praktikum->kode_praktikum}.pdf", '%PDF-FINAL-A1');
        $zip->addFromString("{$a2->nomor_induk}.pdf", '%PDF-FINAL-A2');
        $zip->addFromString("{$a2->nomor_induk}.png", "\x89PNG-IGNORED");
        $zip->addFromString('dokumen_tidak_dikenal.pdf', '%PDF-UNKNOWN');
        $zip->close();

        $uploadZip = new UploadedFile($tmpZip, 'sekpim_final.zip', 'application/zip', null, true);

        $this->post('/api/sertifikat/final-massal', [
            'berkas' => [$uploadZip],
        ], ['Accept' => 'application/json'])
            ->assertOk()
            ->assertJsonCount(2, 'berhasil')
            ->assertJsonCount(1, 'gagal');
        @unlink($tmpZip);

        $this->assertSame(2, Sertifikat::whereNotNull('berkas_final')->count());

        // Verifikasi asisten ke-2 menerima file PDF finalnya
        $s2 = Sertifikat::firstWhere('id_penilaian', $p2->id_penilaian);
        $this->masukSebagai($a2);
        $t2 = $this->getJson("/api/sertifikat-saya/{$s2->id_sertifikat}/tautan")->assertOk();
        $this->assertStringContainsString('_Final.pdf', $t2->json('nama_berkas'));
        $this->assertSame('%PDF-FINAL-A2', $this->get($t2->json('url'))->assertOk()->streamedContent());
    }

    public function test_unggah_massal_satu_pdf_multi_halaman_otomatis_dipecah_dan_didistribusikan(): void
    {
        $this->laboran();
        [$k1, $a1, $p1] = $this->penilaian(Penilaian::TERKIRIM, 'Cahyo Simbolon');
        $k2 = $this->buatKelas(kodeMk: 'SI4999');
        $k2->praktikum->update(['nama_praktikum' => 'Praktikum Arsitektur Komputer']);
        $this->tugaskan($a1, $k2); // Asisten sama, praktikum berbeda
        $p2 = Penilaian::create(['id_kelas' => $k2->id_kelas, 'id_asisten' => $a1->id_pengguna, 'status' => Penilaian::TERKIRIM]);
        $p2->komponen()->sync(KomponenPenilaian::pluck('id_komponen')->mapWithKeys(fn ($id) => [$id => ['nilai' => 92]])->all());

        // Buat 1 PDF berisi 2 halaman dari generator sistem
        $tSemua = $this->getJson('/api/sertifikat/unduh-semua-tautan?format=pdf')->assertOk();
        $pdfMulti = $this->get($tSemua->json('url'))->assertOk()->getContent();
        $uploadPdf = UploadedFile::fake()->createWithContent('sertifikat_sekpim_16_halaman.pdf', $pdfMulti);

        $this->post('/api/sertifikat/final-massal', [
            'berkas' => [$uploadPdf],
        ], ['Accept' => 'application/json'])
            ->assertOk()
            ->assertJsonCount(2, 'berhasil')
            ->assertJsonCount(0, 'gagal');

        $s1 = Sertifikat::firstWhere('id_penilaian', $p1->id_penilaian);
        $s2 = Sertifikat::firstWhere('id_penilaian', $p2->id_penilaian);
        $this->assertNotNull($s1?->berkas_final);
        $this->assertNotNull($s2?->berkas_final);
        $this->assertNotSame($s1->berkas_final, $s2->berkas_final);
    }
}
