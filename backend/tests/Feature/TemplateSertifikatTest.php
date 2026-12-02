<?php

namespace Tests\Feature;

use App\Models\Pengguna;
use App\Models\Periode;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Tests\TestCase;

class TemplateSertifikatTest extends TestCase
{
    use RefreshDatabase;

    private function laboran(): void
    {
        Storage::fake(config('filesystems.upload_disk'));
        $this->masukSebagai(Pengguna::factory()->admin()->create());
    }

    public function test_penandatangan_disimpan_dan_divalidasi(): void
    {
        $this->laboran();

        $this->getJson('/api/sertifikat/penandatangan')
            ->assertOk()
            ->assertJsonPath('periode', Periode::berjalan()->nama_periode)
            ->assertJsonPath('nama_penandatangan', null);

        $this->postJson('/api/sertifikat/penandatangan', ['nama_penandatangan' => '', 'nip_penandatangan' => ''])
            ->assertStatus(422)
            ->assertJsonPath('errors.nama_penandatangan.0', 'Nama penandatangan wajib diisi.')
            ->assertJsonPath('errors.nip_penandatangan.0', 'NIP penandatangan wajib diisi.');

        $this->postJson('/api/sertifikat/penandatangan', [
            'nama_penandatangan' => ' DR. MOHAMMAD YANUAR HARIYAWAN, S.T., M.T. ',
            'nip_penandatangan' => ' 25760006 ',
        ])->assertOk()
            ->assertJsonPath('nama_penandatangan', 'DR. MOHAMMAD YANUAR HARIYAWAN, S.T., M.T.')
            ->assertJsonPath('nip_penandatangan', '25760006');
    }

    public function test_kanvas_template_dapat_disimpan_unggah_latar_dan_direset(): void
    {
        $this->laboran();

        $awal = $this->getJson('/api/sertifikat/template')->assertOk();
        $this->assertFalse($awal->json('latar_kustom'));
        $elemen = $awal->json('elemen');
        $this->assertNotEmpty($elemen);

        // Ubah posisi judul dan unggah latar baru
        $elemen[1]['x'] = 150.0;
        $elemen[1]['y'] = 100.0;

        $this->post('/api/sertifikat/template', [
            'elemen' => json_encode($elemen),
            'latar' => UploadedFile::fake()->image('latar-baru.png', 1000, 700),
            'logo' => UploadedFile::fake()->image('logo-baru.png', 400, 120),
        ], ['Accept' => 'application/json'])
            ->assertOk()
            ->assertJsonPath('latar_kustom', true)
            ->assertJsonPath('logo_kustom', true)
            ->assertJsonPath('elemen.1.x', 150)
            ->assertJsonPath('elemen.1.y', 100);

        $this->assertNotNull(Periode::berjalan()->path_latar_sertifikat);
        $this->assertNotNull(Periode::berjalan()->path_logo_sertifikat);

        $this->postJson('/api/sertifikat/template/reset', ['reset_latar' => true, 'reset_logo' => true])
            ->assertOk()
            ->assertJsonPath('latar_kustom', false)
            ->assertJsonPath('logo_kustom', false);

        $this->postJson('/api/sertifikat/template/reset')
            ->assertOk()
            ->assertJsonPath('elemen.1.x', 120);
    }

    public function test_selain_laboran_ditolak(): void
    {
        $this->masukSebagai(Pengguna::factory()->dosen()->create());

        $this->getJson('/api/sertifikat/penandatangan')->assertForbidden();
        $this->getJson('/api/sertifikat/template')->assertForbidden();
    }
}
