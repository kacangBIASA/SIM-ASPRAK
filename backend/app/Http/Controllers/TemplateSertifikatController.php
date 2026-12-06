<?php

namespace App\Http\Controllers;

use App\Models\Periode;
use App\Services\SertifikatGenerator;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Illuminate\Validation\Rule;

/** Pengaturan penandatangan dan kanvas desain template sertifikat kosongan per periode. */
class TemplateSertifikatController extends Controller
{
    public const MAKS_LATAR_KB = 4096;

    public function penandatangan(): JsonResponse
    {
        return response()->json($this->isiPenandatangan(Periode::pilih(request('periode'), false)));
    }

    public function simpanPenandatangan(Request $request): JsonResponse
    {
        $periode = Periode::pilih(request('periode'), false);

        $data = $request->validate([
            'nama_penandatangan' => ['required', 'string', 'max:100'],
            'nip_penandatangan' => ['required', 'string', 'max:30'],
            'nomor_surat' => ['nullable', 'string', 'max:100', Rule::unique('periode', 'nomor_surat')->ignore($periode->id_periode, 'id_periode')],
        ], [
            'nama_penandatangan.required' => 'Nama penandatangan wajib diisi.',
            'nama_penandatangan.max' => 'Nama penandatangan maksimal 100 karakter.',
            'nip_penandatangan.required' => 'NIP penandatangan wajib diisi.',
            'nip_penandatangan.max' => 'NIP penandatangan maksimal 30 karakter.',
            'nomor_surat.max' => 'Nomor surat maksimal 100 karakter.',
            'nomor_surat.unique' => 'Nomor surat sudah digunakan pada periode lain.',
        ]);

        $periode->update([
            'nama_penandatangan' => trim($data['nama_penandatangan']),
            'nip_penandatangan' => trim($data['nip_penandatangan']),
            'nomor_surat' => filled($data['nomor_surat'] ?? null) ? trim($data['nomor_surat']) : null,
        ]);

        $t = now();
        $pesan = "Data penandatangan tersimpan pada {$t->day} ".Periode::BULAN[$t->month - 1]." {$t->year}.";

        return response()->json(['message' => $pesan] + $this->isiPenandatangan($periode));
    }

    public function show(SertifikatGenerator $gen): JsonResponse
    {
        return response()->json($this->isiTemplate(Periode::pilih(request('periode'), false), $gen));
    }

    public function simpan(Request $request, SertifikatGenerator $gen): JsonResponse
    {
        $periode = Periode::pilih($request->input('periode'), false);

        $request->validate([
            'latar' => ['nullable', 'file', 'mimes:jpg,jpeg,png', 'max:'.self::MAKS_LATAR_KB],
            'logo' => ['nullable', 'file', 'mimes:jpg,jpeg,png', 'max:2048'],
            'elemen' => ['nullable', 'string'],
        ], [
            'latar.mimes' => 'Format gambar latar harus PNG atau JPG.',
            'latar.max' => 'Ukuran gambar latar maksimal 4 MB.',
            'logo.mimes' => 'Format gambar logo harus PNG atau JPG.',
            'logo.max' => 'Ukuran gambar logo maksimal 2 MB.',
        ]);

        $disk = Storage::disk(config('filesystems.upload_disk'));
        if ($request->hasFile('latar')) {
            $lama = $periode->path_latar_sertifikat;
            $berkas = $request->file('latar');
            $ext = strtolower($berkas->getClientOriginalExtension() ?: 'jpg');
            $ext = $ext === 'png' ? 'png' : 'jpg';
            $path = "sertifikat-latar/{$periode->id_periode}/".Str::random(32).".{$ext}";
            $disk->put($path, file_get_contents($berkas->getRealPath()));
            $periode->path_latar_sertifikat = $path;
            if ($lama) {
                $disk->delete($lama);
            }
        }

        if ($request->hasFile('logo')) {
            $lamaLogo = $periode->path_logo_sertifikat;
            $berkasLogo = $request->file('logo');
            $extLogo = strtolower($berkasLogo->getClientOriginalExtension() ?: 'png');
            $extLogo = $extLogo === 'png' ? 'png' : 'jpg';
            $pathLogo = "sertifikat-logo/{$periode->id_periode}/".Str::random(32).".{$extLogo}";
            $disk->put($pathLogo, file_get_contents($berkasLogo->getRealPath()));
            $periode->path_logo_sertifikat = $pathLogo;
            if ($lamaLogo) {
                $disk->delete($lamaLogo);
            }
        }

        if ($request->filled('elemen')) {
            $elemen = json_decode($request->input('elemen'), true);
            abort_unless(is_array($elemen), 422, 'Format elemen template tidak valid.');
            $periode->template_sertifikat = $elemen;
        }

        $periode->save();

        return response()->json(['message' => 'Template sertifikat berhasil disimpan.'] + $this->isiTemplate($periode, $gen));
    }

    public function reset(Request $request, SertifikatGenerator $gen): JsonResponse
    {
        $periode = Periode::pilih($request->input('periode'), false);
        $disk = Storage::disk(config('filesystems.upload_disk'));

        if ($request->boolean('reset_latar') && $periode->path_latar_sertifikat) {
            $disk->delete($periode->path_latar_sertifikat);
            $periode->path_latar_sertifikat = null;
        }

        if ($request->boolean('reset_logo') && $periode->path_logo_sertifikat) {
            $disk->delete($periode->path_logo_sertifikat);
            $periode->path_logo_sertifikat = null;
        }

        if (! $request->boolean('reset_latar') && ! $request->boolean('reset_logo')) {
            $periode->template_sertifikat = null;
        }
        $periode->save();

        return response()->json(['message' => 'Desain template dikembalikan ke bawaan.'] + $this->isiTemplate($periode, $gen));
    }

    private function isiPenandatangan(Periode $periode): array
    {
        return [
            'id_periode' => $periode->id_periode,
            'periode' => $periode->nama_periode,
            'periode_opsi' => Periode::opsi(false),
            'nama_penandatangan' => $periode->nama_penandatangan,
            'nip_penandatangan' => $periode->nip_penandatangan,
            'nomor_surat' => $periode->nomor_surat,
        ];
    }

    private function isiTemplate(Periode $periode, SertifikatGenerator $gen): array
    {
        $latar = $gen->latarInfo($periode);
        $logo = $gen->logoInfo($periode);
        $konfig = config('services.sertifikat');

        return [
            'id_periode' => $periode->id_periode,
            'periode' => $periode->nama_periode,
            'halaman' => ['w' => SertifikatGenerator::HALAMAN_W, 'h' => SertifikatGenerator::HALAMAN_H],
            'elemen' => SertifikatGenerator::templateUntukPeriode($periode),
            'latar' => 'data:'.$latar['mime'].';base64,'.base64_encode($latar['bytes']),
            'latar_kustom' => $latar['kustom'],
            'logo' => 'data:'.$logo['mime'].';base64,'.base64_encode($logo['bytes']),
            'logo_kustom' => $logo['kustom'],
            'contoh' => [
                'nama' => 'Nama Asisten Praktikum',
                'praktikum' => 'Nama Praktikum',
                'prodi' => 'Nama Program Studi',
                'periode' => str_replace('/', '-', $periode->nama_periode),
                'nilai' => '85',
                'predikat' => 'Baik Sekali',
                'kota' => $konfig['kota'],
                'tanggal' => now()->day.' '.Periode::BULAN[now()->month - 1].' '.now()->year,
                'nama_penandatangan' => $periode->nama_penandatangan ?: 'Nama Penandatangan',
                'nip_penandatangan' => $periode->nip_penandatangan ?: '12345678',
                'nomor_surat' => $periode->nomor_surat ?? '',
                'kode' => 'D0001LABTUS0012026',
            ],
        ];
    }
}
