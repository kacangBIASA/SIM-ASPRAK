<?php

namespace App\Http\Controllers;

use App\Models\KelasPraktikum;
use App\Models\Pengguna;
use App\Models\Penilaian;
use App\Models\Periode;
use App\Models\Sertifikat;
use App\Services\SertifikatGenerator;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Response;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Facades\URL;
use Illuminate\Support\Str;
use setasign\Fpdi\Fpdi;
use Smalot\PdfParser\Config as PdfParserConfig;
use Smalot\PdfParser\Parser;
use Symfony\Component\HttpFoundation\StreamedResponse;
use ZipArchive;

/** US12 / UC09 Penerbitan, unduh sertifikat kosongan, serta unggah & distribusi sertifikat final dari Sekpim. */
class SertifikatController extends Controller
{
    private const MIME = [
        'pdf' => 'application/pdf',
        'png' => 'image/png',
        'jpg' => 'image/jpeg',
        'jpeg' => 'image/jpeg',
        'pptx' => 'application/vnd.openxmlformats-officedocument.presentationml.presentation',
        'docx' => 'application/vnd.openxmlformats-officedocument.wordprocessingml.document',
        'zip' => 'application/zip',
    ];

    public function index(): JsonResponse
    {
        $periode = Periode::berjalan();
        $halaman = DB::table('penugasan_asisten as pa')
            ->join('pengguna as a', 'a.id_pengguna', '=', 'pa.id_asisten')
            ->join('kelas_praktikum as k', 'k.id_kelas', '=', 'pa.id_kelas')
            ->join('praktikum as p', 'p.id_praktikum', '=', 'k.id_praktikum')
            ->leftJoin('penilaian as n', fn ($j) => $j->on('n.id_kelas', '=', 'pa.id_kelas')->on('n.id_asisten', '=', 'pa.id_asisten'))
            ->leftJoin('sertifikat as s', 's.id_penilaian', '=', 'n.id_penilaian')
            ->where('p.id_periode', $periode->id_periode)
            ->when(request('prodi'), fn ($q, $prodi) => $q->where('k.prodi', $prodi))
            ->when(request('id_praktikum'), fn ($q, $idPrak) => $q->where('p.id_praktikum', (int) $idPrak))
            ->when(request('penilaian'), fn ($q, $st) => $st === 'belum' ? $q->whereNull('n.status') : $q->where('n.status', $st))
            ->when(request('sertifikat'), function ($q, $st) {
                return match ($st) {
                    'final' => $q->whereNotNull('s.berkas_final'),
                    'terbit' => $q->whereNotNull('s.id_sertifikat'),
                    default => $q->whereNull('s.id_sertifikat'),
                };
            })
            ->when($this->pola(), fn ($q, $pola) => $q->where(fn ($w) => $w->where('a.nomor_induk', 'like', $pola)->orWhereRaw('LOWER(a.nama) LIKE ?', [$pola])))
            ->when($this->urut([
                'nim' => 'a.nomor_induk', 'nama' => 'a.nama', 'praktikum' => 'p.nama_praktikum', 'prodi' => 'k.prodi',
                'penilaian' => "CASE n.status WHEN 'terkirim' THEN 2 WHEN 'draft' THEN 1 ELSE 0 END",
                'sertifikat' => 'CASE WHEN s.berkas_final IS NOT NULL THEN 2 WHEN s.id_sertifikat IS NOT NULL THEN 1 ELSE 0 END',
            ]), fn ($q, $o) => $q->orderByRaw($o))
            ->orderBy('a.nama')->orderBy('p.kode_praktikum')->orderBy('pa.id_asisten')
            ->select('pa.id_asisten', 'pa.id_kelas', 'a.nama', 'a.nomor_induk', 'p.nama_praktikum', 'k.prodi', 'n.status as status_penilaian', 's.id_sertifikat', 's.berkas_final')
            ->paginate($this->perHalaman());

        $prodiOpsi = DB::table('kelas_praktikum as k')
            ->join('praktikum as p', 'p.id_praktikum', '=', 'k.id_praktikum')
            ->where('p.id_periode', $periode->id_periode)
            ->distinct()->orderBy('k.prodi')
            ->pluck('k.prodi')->all();

        $praktikumOpsi = DB::table('praktikum')
            ->where('id_periode', $periode->id_periode)
            ->orderBy('nama_praktikum')
            ->get(['id_praktikum', 'nama_praktikum'])
            ->map(fn ($p) => ['id' => $p->id_praktikum, 'nama' => $p->nama_praktikum])
            ->all();

        return response()->json([
            'periode' => $periode->nama_periode,
            'syarat' => $this->syarat($periode),
            'prodi_opsi' => $prodiOpsi,
            'praktikum_opsi' => $praktikumOpsi,
            'baris' => $halaman->getCollection()->map(fn ($r) => [
                'id_asisten' => $r->id_asisten,
                'id_kelas' => $r->id_kelas,
                'nim' => $r->nomor_induk,
                'nama' => $r->nama,
                'praktikum' => $r->nama_praktikum,
                'prodi' => $r->prodi,
                'penilaian' => $r->status_penilaian ?? 'belum',
                'id_sertifikat' => $r->id_sertifikat,
                'final' => (bool) $r->berkas_final,
                'format_final' => $r->berkas_final ? strtoupper(pathinfo($r->berkas_final, PATHINFO_EXTENSION)) : null,
            ])->all(),
            'halaman' => $this->halaman($halaman),
        ]);
    }

    /** Sertifikat tidak boleh diterbitkan dalam keadaan kosongan; penerbitan dilakukan saat mengunggah berkas final dari Sekpim. */
    public function terbitkan(Request $request, KelasPraktikum $kelas, Pengguna $asisten): JsonResponse
    {
        abort(422, 'Sertifikat tidak dapat diterbitkan dalam keadaan kosongan. Unggah berkas sertifikat final dari Sekpim untuk menerbitkan.');
    }

    /** Mengunggah sertifikat final (sudah bernomor surat, TTD, dan stempel dari Sekpim) untuk satu asisten; otomatis menerbitkan jika belum terbit. */
    public function unggahFinal(Request $request, KelasPraktikum $kelas, Pengguna $asisten): JsonResponse
    {
        $periode = Periode::berjalan();
        abort_unless($kelas->praktikum->id_periode === $periode->id_periode, 422, 'Sertifikat hanya dapat diunggah untuk periode berjalan.');
        $penilaian = Penilaian::with('sertifikat')->where(['id_kelas' => $kelas->id_kelas, 'id_asisten' => $asisten->id_pengguna])->first();
        abort_unless($penilaian?->status === Penilaian::TERKIRIM, 422, 'Penilaian asisten belum terkirim.');

        $request->validate([
            'berkas' => ['required', 'file', 'mimes:pdf,png,jpg,jpeg,pptx,docx', 'max:10240'],
        ], [
            'berkas.required' => 'Pilih berkas sertifikat final.',
            'berkas.mimes' => 'Format berkas harus PDF, PNG, JPG, JPEG, PPTX, atau DOCX.',
            'berkas.max' => 'Ukuran berkas maksimal 10 MB.',
        ]);

        $file = $request->file('berkas');
        $ext = strtolower($file->getClientOriginalExtension() ?: 'pdf');
        $sertifikat = $this->simpanBerkasFinal($penilaian, $periode, $request->user()->id_pengguna, file_get_contents($file->getRealPath()), $ext);

        return response()->json([
            'message' => "Sertifikat final {$asisten->nama} berhasil diunggah dan didistribusikan.",
            'id_sertifikat' => $sertifikat->id_sertifikat,
            'format_final' => strtoupper($ext),
        ]);
    }

    /**
     * Mengunggah banyak berkas sertifikat final sekaligus (multi-file atau 1 file .zip) dan mendistribusikannya otomatis ke asisten
     * berdasarkan NIM / kode praktikum pada nama berkas atau isi dokumen.
     */
    public function unggahFinalMassal(Request $request): JsonResponse
    {
        @ini_set('memory_limit', '512M');
        @set_time_limit(120);

        $periode = Periode::berjalan();
        $berkasInput = $request->file('berkas');
        $daftarUnggah = is_array($berkasInput) ? $berkasInput : ($berkasInput ? [$berkasInput] : []);
        abort_if(empty($daftarUnggah), 422, 'Pilih minimal satu berkas sertifikat atau arsip ZIP.');

        foreach ($daftarUnggah as $f) {
            $ext = strtolower($f->getClientOriginalExtension() ?: '');
            abort_unless(in_array($ext, [...SertifikatGenerator::FORMAT_DIDUKUNG, 'zip'], true), 422, "Format {$f->getClientOriginalName()} tidak didukung.");
            abort_if($f->getSize() > 50 * 1024 * 1024, 422, "Ukuran {$f->getClientOriginalName()} melebihi 50 MB.");
        }

        $kandidat = Penilaian::with(['asisten', 'kelas.praktikum', 'sertifikat'])
            ->where('status', Penilaian::TERKIRIM)
            ->whereHas('kelas.praktikum', fn ($q) => $q->where('id_periode', $periode->id_periode))
            ->get();

        $entri = $this->ekstrakBerkasMasuk($daftarUnggah);
        abort_if(empty($entri), 422, 'Tidak ada berkas sertifikat yang valid di dalam unggahan.');

        $berhasil = [];
        $gagal = [];
        $laboranId = $request->user()->id_pengguna;

        foreach ($entri as $item) {
            $cocok = $this->cocokkanPenilaian($item['nama'], $item['ext'], $item['isi'], $kandidat, $item['teks'] ?? null);
            if (! $cocok) {
                $gagal[] = ['nama_file' => $item['nama'], 'alasan' => 'Tidak ditemukan kecocokan NIM/nama asisten dengan penilaian terkirim.'];
                continue;
            }

            $s = $this->simpanBerkasFinal($cocok, $periode, $laboranId, $item['isi'], $item['ext']);
            $cocok->setRelation('sertifikat', $s);
            $berhasil[] = [
                'nama_file' => $item['nama'],
                'nama' => $cocok->asisten->nama,
                'nim' => $cocok->asisten->nomor_induk,
                'praktikum' => $cocok->kelas->praktikum->nama_praktikum,
            ];
        }

        $pesan = count($berhasil) > 0
            ? sprintf('%d sertifikat final berhasil didistribusikan ke asisten.', count($berhasil))
            : 'Tidak ada sertifikat yang berhasil dicocokkan.';

        return response()->json([
            'message' => $pesan,
            'berhasil' => $berhasil,
            'gagal' => $gagal,
        ], count($berhasil) > 0 ? 200 : 422);
    }

    /** Data base64 JSON untuk modal pratinjau agar tidak pernah dicegat sebagai unduhan oleh browser/IDM. */
    public function pratinjau(Sertifikat $sertifikat): JsonResponse
    {
        $disk = Storage::disk(config('filesystems.upload_disk'));
        abort_unless($this->punyaBerkasFinal($sertifikat), 404, 'Berkas sertifikat final belum tersedia.');

        $ext = strtolower(pathinfo($sertifikat->berkas_final, PATHINFO_EXTENSION));
        $mime = self::MIME[$ext] ?? 'application/octet-stream';
        $dataBase64 = in_array($ext, ['pdf', 'png', 'jpg', 'jpeg'], true)
            ? base64_encode($disk->get($sertifikat->berkas_final))
            : null;

        return response()->json([
            'format' => strtoupper($ext),
            'mime' => $mime,
            'nama_berkas' => $this->namaBerkas($sertifikat, $ext, true),
            'data_base64' => $dataBase64,
        ]);
    }

    /** Tautan bertanda tangan 5 menit untuk melihat/mengunduh sertifikat yang sudah terbit. */
    public function tautan(Sertifikat $sertifikat): JsonResponse
    {
        $pakaiFinal = $this->punyaBerkasFinal($sertifikat) && request('jenis') !== 'kosongan';
        $format = $pakaiFinal
            ? strtolower(pathinfo($sertifikat->berkas_final, PATHINFO_EXTENSION))
            : $this->validasiFormat(request('format', 'pdf'));

        return response()->json([
            'url' => URL::temporarySignedRoute('sertifikat.berkas', now()->addMinutes(5), [
                'sertifikat' => $sertifikat->id_sertifikat,
                'format' => $format,
                ...(request()->boolean('unduh') ? ['unduh' => 1] : []),
                ...($pakaiFinal ? ['final' => 1] : []),
            ]),
            'nama_berkas' => $this->namaBerkas($sertifikat, $format, $pakaiFinal),
        ]);
    }

    public function berkas(Sertifikat $sertifikat, SertifikatGenerator $gen): Response|StreamedResponse
    {
        $disk = Storage::disk(config('filesystems.upload_disk'));
        if ($this->punyaBerkasFinal($sertifikat) && request()->boolean('final', true) && ! request()->has('format_kosongan')) {
            if (request()->boolean('final') || ! request()->has('format')) {
                $ext = strtolower(pathinfo($sertifikat->berkas_final, PATHINFO_EXTENSION));
                $disposisi = request()->boolean('unduh') || $ext !== 'pdf' ? 'attachment' : 'inline';

                return $disk->response($sertifikat->berkas_final, $this->namaBerkas($sertifikat, $ext, true), [
                    'Content-Type' => self::MIME[$ext] ?? 'application/octet-stream',
                ], $disposisi);
            }
        }

        $format = $this->validasiFormat(request('format', 'pdf'));
        $penilaian = $sertifikat->penilaian()->with('komponen', 'asisten', 'kelas.praktikum.periode')->first();
        $periode = $penilaian->kelas->praktikum->periode;
        $item = $gen->dataItem($penilaian->kelas, $penilaian->asisten, $penilaian, $periode, $sertifikat);
        $konten = $gen->buatBerkas([$item], $periode, $format);
        $disposisi = request()->boolean('unduh') || $format !== 'pdf' ? 'attachment' : 'inline';

        return response($konten, 200, [
            'Content-Type' => self::MIME[$format],
            'Content-Disposition' => "{$disposisi}; filename=\"{$this->namaBerkas($sertifikat, $format)}\"",
        ]);
    }

    /** Tautan unduh sertifikat kosongan per asisten (dapat diunduh asalkan penilaiannya sudah terkirim). */
    public function unduhTautan(KelasPraktikum $kelas, Pengguna $asisten): JsonResponse
    {
        $format = $this->validasiFormat(request('format', 'pdf'));
        $penilaian = Penilaian::where(['id_kelas' => $kelas->id_kelas, 'id_asisten' => $asisten->id_pengguna])->first();
        abort_unless($penilaian?->status === Penilaian::TERKIRIM, 422, 'Sertifikat hanya dapat diunduh untuk asisten yang penilaiannya sudah terkirim.');

        $nama = sprintf('Sertifikat_%s_%s.%s', $asisten->nomor_induk ?? $asisten->id_pengguna, $kelas->praktikum->kode_praktikum, $format);

        return response()->json([
            'url' => URL::temporarySignedRoute('sertifikat.unduh-berkas', now()->addMinutes(5), ['kelas' => $kelas->id_kelas, 'asisten' => $asisten->id_pengguna, 'format' => $format]),
            'nama_berkas' => $nama,
        ]);
    }

    public function unduhBerkas(KelasPraktikum $kelas, Pengguna $asisten, SertifikatGenerator $gen): Response
    {
        $format = $this->validasiFormat(request('format', 'pdf'));
        $penilaian = Penilaian::with('komponen', 'sertifikat')->where(['id_kelas' => $kelas->id_kelas, 'id_asisten' => $asisten->id_pengguna])->first();
        abort_unless($penilaian?->status === Penilaian::TERKIRIM, 422, 'Penilaian asisten belum terkirim.');

        $periode = $kelas->praktikum->periode;
        $item = $gen->dataItem($kelas, $asisten, $penilaian, $periode, $penilaian->sertifikat);
        $konten = $gen->buatBerkas([$item], $periode, $format);
        $nama = sprintf('Sertifikat_%s_%s.%s', $asisten->nomor_induk ?? $asisten->id_pengguna, $kelas->praktikum->kode_praktikum, $format);

        return response($konten, 200, [
            'Content-Type' => self::MIME[$format],
            'Content-Disposition' => "attachment; filename=\"{$nama}\"",
        ]);
    }

    /** Tautan unduh semua sertifikat kosongan asisten periode berjalan (dapat difilter per prodi dan/atau per praktikum). */
    public function unduhSemuaTautan(): JsonResponse
    {
        $format = $this->validasiFormat(request('format', 'pptx'));
        $periode = Periode::berjalan();
        $prodi = request('prodi');
        $idPraktikum = request('id_praktikum');

        $ada = Penilaian::where('status', Penilaian::TERKIRIM)
            ->whereHas('kelas', function ($q) use ($periode, $prodi, $idPraktikum) {
                $q->whereHas('praktikum', fn ($p) => $p->where('id_periode', $periode->id_periode));
                if ($prodi) {
                    $q->where('prodi', $prodi);
                }
                if ($idPraktikum) {
                    $q->where('id_praktikum', (int) $idPraktikum);
                }
            })
            ->exists();
        abort_unless($ada, 422, 'Belum ada asisten dengan penilaian terkirim yang sesuai filter.');

        $ekstensi = in_array($format, ['png', 'jpg', 'jpeg'], true) ? 'zip' : $format;
        $slugPeriode = str_replace(['/', ' '], '-', $periode->nama_periode);

        return response()->json([
            'url' => URL::temporarySignedRoute('sertifikat.unduh-semua-berkas', now()->addMinutes(5), array_filter([
                'format' => $format,
                'prodi' => $prodi ?: null,
                'id_praktikum' => $idPraktikum ?: null,
            ])),
            'nama_berkas' => "Sertifikat_Asprak_{$slugPeriode}.{$ekstensi}",
        ]);
    }

    public function unduhSemuaBerkas(SertifikatGenerator $gen): Response
    {
        $format = $this->validasiFormat(request('format', 'pptx'));
        $periode = Periode::berjalan();
        $prodi = request('prodi');
        $idPraktikum = request('id_praktikum');

        $penilaianList = Penilaian::with(['komponen', 'asisten', 'kelas.praktikum', 'sertifikat'])
            ->where('status', Penilaian::TERKIRIM)
            ->whereHas('kelas', function ($q) use ($periode, $prodi, $idPraktikum) {
                $q->whereHas('praktikum', fn ($p) => $p->where('id_periode', $periode->id_periode));
                if ($prodi) {
                    $q->where('prodi', $prodi);
                }
                if ($idPraktikum) {
                    $q->where('id_praktikum', (int) $idPraktikum);
                }
            })
            ->get()
            ->sortBy(fn ($p) => $p->asisten->nama)
            ->values();

        abort_if($penilaianList->isEmpty(), 422, 'Belum ada asisten dengan penilaian terkirim yang sesuai filter.');

        $items = $penilaianList->map(fn ($p) => $gen->dataItem($p->kelas, $p->asisten, $p, $periode, $p->sertifikat))->all();
        $konten = $gen->buatBerkas($items, $periode, $format);
        $isZip = count($items) > 1 && in_array($format, ['png', 'jpg', 'jpeg'], true);
        $ekstensi = $isZip ? 'zip' : $format;
        $slugPeriode = str_replace(['/', ' '], '-', $periode->nama_periode);

        return response($konten, 200, [
            'Content-Type' => self::MIME[$ekstensi],
            'Content-Disposition' => "attachment; filename=\"Sertifikat_Asprak_{$slugPeriode}.{$ekstensi}\"",
        ]);
    }

    /** US13 (KF-21): daftar sertifikat milik asisten yang login pada semua periode (terbit/final maupun belum). */
    public function saya(Request $request): JsonResponse
    {
        $id = $request->user()->id_pengguna;
        $halaman = DB::table('penugasan_asisten as pa')
            ->join('kelas_praktikum as k', 'k.id_kelas', '=', 'pa.id_kelas')
            ->join('praktikum as p', 'p.id_praktikum', '=', 'k.id_praktikum')
            ->join('periode as r', 'r.id_periode', '=', 'p.id_periode')
            ->leftJoin('penilaian as n', fn ($j) => $j->on('n.id_kelas', '=', 'pa.id_kelas')->on('n.id_asisten', '=', 'pa.id_asisten'))
            ->leftJoin('sertifikat as s', 's.id_penilaian', '=', 'n.id_penilaian')
            ->where('pa.id_asisten', $id)
            ->when(request('sertifikat'), fn ($q, $st) => $st === 'terbit' ? $q->whereNotNull('s.id_sertifikat') : $q->whereNull('s.id_sertifikat'))
            ->when($this->pola(), fn ($q, $pola) => $q->where(fn ($w) => $w->whereRaw('LOWER(p.nama_praktikum) LIKE ?', [$pola])->orWhereRaw('LOWER(r.nama_periode) LIKE ?', [$pola])))
            ->when($this->urut([
                'periode' => 'r.tanggal_mulai', 'praktikum' => 'p.nama_praktikum', 'prodi' => 'k.prodi',
                'status' => 'CASE WHEN s.berkas_final IS NOT NULL THEN 2 WHEN s.id_sertifikat IS NOT NULL THEN 1 ELSE 0 END',
            ]), fn ($q, $o) => $q->orderByRaw($o))
            ->orderByDesc('r.tanggal_mulai')->orderBy('p.nama_praktikum')
            ->select('r.nama_periode', 'p.nama_praktikum', 'k.prodi', 's.id_sertifikat', 's.berkas_final')
            ->paginate($this->perHalaman());

        return response()->json([
            'baris' => $halaman->getCollection()->map(fn ($r) => [
                'id_sertifikat' => $r->id_sertifikat,
                'periode' => $r->nama_periode,
                'praktikum' => $r->nama_praktikum,
                'prodi' => $r->prodi,
                'final' => (bool) $r->berkas_final,
                'format_final' => $r->berkas_final ? strtoupper(pathinfo($r->berkas_final, PATHINFO_EXTENSION)) : null,
            ])->all(),
            'halaman' => $this->halaman($halaman),
        ]);
    }

    /** Tautan unduhan bertanda tangan 5 menit; bila berkas final sudah diunggah Laboran, otomatis mengunduh berkas final tersebut. */
    public function tautanSaya(Request $request, Sertifikat $sertifikat): JsonResponse
    {
        abort_unless((int) $sertifikat->penilaian->id_asisten === (int) $request->user()->id_pengguna, 403, 'Anda tidak memiliki akses ke sertifikat ini.');

        $pakaiFinal = $this->punyaBerkasFinal($sertifikat);
        $format = $pakaiFinal
            ? strtolower(pathinfo($sertifikat->berkas_final, PATHINFO_EXTENSION))
            : $this->validasiFormat(request('format', 'pdf'));

        return response()->json([
            'url' => URL::temporarySignedRoute('sertifikat.berkas', now()->addMinutes(5), [
                'sertifikat' => $sertifikat->id_sertifikat,
                'unduh' => 1,
                'format' => $format,
                ...($pakaiFinal ? ['final' => 1] : []),
            ]),
            'nama_berkas' => $this->namaBerkas($sertifikat, $format, $pakaiFinal),
        ]);
    }

    private function simpanBerkasFinal(Penilaian $penilaian, Periode $periode, int $laboranId, string $konten, string $ext): Sertifikat
    {
        $disk = Storage::disk(config('filesystems.upload_disk'));

        return DB::transaction(function () use ($penilaian, $periode, $laboranId, $konten, $ext, $disk) {
            $s = $penilaian->sertifikat ?? Sertifikat::create([
                'id_penilaian' => $penilaian->id_penilaian,
                'id_laboran' => $laboranId,
                'nomor_surat' => null,
                'tanggal_terbit' => now()->toDateString(),
            ]);
            $lama = $s->berkas_final;
            $path = "sertifikat-final/{$periode->id_periode}/{$s->id_sertifikat}_".Str::random(12).".{$ext}";
            $disk->put($path, $konten);
            $s->update(['berkas_final' => $path]);
            if ($lama && $disk->exists($lama)) {
                $disk->delete($lama);
            }

            return $s;
        });
    }

    /** @return array<int, array{nama: string, ext: string, isi: string, teks?: string}> */
    private function ekstrakBerkasMasuk(array $daftarUnggah): array
    {
        $hasil = [];
        foreach ($daftarUnggah as $file) {
            $ext = strtolower($file->getClientOriginalExtension() ?: '');
            if ($ext === 'zip') {
                $zip = new ZipArchive;
                if ($zip->open($file->getRealPath()) !== true) {
                    continue;
                }
                for ($i = 0; $i < $zip->numFiles; $i++) {
                    $entryName = $zip->getNameIndex($i);
                    if (str_ends_with($entryName, '/') || str_contains($entryName, '__MACOSX') || str_starts_with(basename($entryName), '.')) {
                        continue;
                    }
                    $entryExt = strtolower(pathinfo($entryName, PATHINFO_EXTENSION));
                    if (! in_array($entryExt, SertifikatGenerator::FORMAT_DIDUKUNG, true)) {
                        continue;
                    }
                    $isi = $zip->getFromIndex($i);
                    if ($isi !== false) {
                        $hasil = [...$hasil, ...$this->pecahPdfJikaMultiHalaman(basename($entryName), $entryExt, $isi)];
                    }
                }
                $zip->close();
                continue;
            }

            $hasil = [...$hasil, ...$this->pecahPdfJikaMultiHalaman($file->getClientOriginalName(), $ext, file_get_contents($file->getRealPath()))];
        }

        return $hasil;
    }

    /** Jika file PDF memiliki lebih dari 1 halaman, pecah tiap halaman menjadi PDF tersendiri agar dapat didistribusikan per asisten. */
    private function pecahPdfJikaMultiHalaman(string $nama, string $ext, string $isi): array
    {
        if ($ext !== 'pdf') {
            return [['nama' => $nama, 'ext' => $ext, 'isi' => $isi]];
        }

        $tmp = tempnam(sys_get_temp_dir(), 'split_pdf_');
        file_put_contents($tmp, $isi);

        try {
            $fpdiCek = new Fpdi;
            $jumlahHalaman = $fpdiCek->setSourceFile($tmp);
            if ($jumlahHalaman <= 1) {
                @unlink($tmp);

                return [['nama' => $nama, 'ext' => 'pdf', 'isi' => $isi]];
            }

            $teksHalaman = [];
            try {
                $cfg = new PdfParserConfig;
                $cfg->setRetainImageContent(false);
                $pdfParsed = (new Parser([], $cfg))->parseFile($tmp);
                foreach ($pdfParsed->getPages() as $idx => $pg) {
                    $teksHalaman[$idx] = $pg->getText();
                }
                unset($pdfParsed);
                gc_collect_cycles();
            } catch (\Throwable) {
                $teksHalaman = [];
            }

            $dasar = pathinfo($nama, PATHINFO_FILENAME);
            $keluaran = [];
            for ($hal = 1; $hal <= $jumlahHalaman; $hal++) {
                $pdf = new Fpdi;
                $pdf->setSourceFile($tmp);
                $tpl = $pdf->importPage($hal);
                $ukuran = $pdf->getTemplateSize($tpl);
                $pdf->AddPage($ukuran['orientation'], [$ukuran['width'], $ukuran['height']]);
                $pdf->useTemplate($tpl);

                $keluaran[] = [
                    'nama' => "{$dasar}_halaman_{$hal}.pdf",
                    'ext' => 'pdf',
                    'isi' => $pdf->Output('S'),
                    'teks' => $teksHalaman[$hal - 1] ?? '',
                ];
            }
            @unlink($tmp);

            return $keluaran;
        } catch (\Throwable) {
            @unlink($tmp);

            return [['nama' => $nama, 'ext' => 'pdf', 'isi' => $isi]];
        }
    }

    private function cocokkanPenilaian(string $namaFile, string $ext, string $isi, $kandidat, ?string $teksPraEkstrak = null): ?Penilaian
    {
        $namaLower = strtolower($namaFile);

        // 1. Cocokkan NIM + kode praktikum pada nama file (pola unduhan sistem)
        foreach ($kandidat as $p) {
            $nim = strtolower((string) ($p->asisten->nomor_induk ?? ''));
            $kode = strtolower($p->kelas->praktikum->kode_praktikum);
            if ($nim !== '' && str_contains($namaLower, $nim) && str_contains($namaLower, $kode)) {
                return $p;
            }
        }

        // 2. Cocokkan NIM saja pada nama file
        foreach ($kandidat as $p) {
            $nim = strtolower((string) ($p->asisten->nomor_induk ?? ''));
            if ($nim !== '' && str_contains($namaLower, $nim)) {
                return $p;
            }
        }

        // 3. Cocokkan nama asisten pada nama file
        foreach ($kandidat as $p) {
            $namaAsisten = strtolower($p->asisten->nama);
            if ($namaAsisten !== '' && str_contains($namaLower, $namaAsisten)) {
                return $p;
            }
        }

        // 4. Ekstrak teks dari PDF / DOCX / PPTX (termasuk tiap halaman hasil pemecahan PDF multi-halaman)
        $teks = $teksPraEkstrak !== null && $teksPraEkstrak !== '' ? $teksPraEkstrak : $this->ekstrakTeksDokumen($ext, $isi);
        if ($teks !== '') {
            $teksLower = preg_replace('/\s+/', ' ', strtolower($teks));

            // 4a. Prioritas: NIM/nama asisten + nama/kode praktikum cocok bersamaan
            foreach ($kandidat as $p) {
                $nim = strtolower((string) ($p->asisten->nomor_induk ?? ''));
                $namaAsisten = strtolower($p->asisten->nama);
                $kodePrak = strtolower($p->kelas->praktikum->kode_praktikum);
                $namaPrak = strtolower(preg_replace('/^Praktikum\s+/i', '', $p->kelas->praktikum->nama_praktikum));

                $cocokOrang = ($nim !== '' && str_contains($teksLower, $nim)) || ($namaAsisten !== '' && str_contains($teksLower, $namaAsisten));
                $cocokPrak = ($kodePrak !== '' && str_contains($teksLower, $kodePrak)) || ($namaPrak !== '' && str_contains($teksLower, $namaPrak));
                if ($cocokOrang && $cocokPrak) {
                    return $p;
                }
            }

            // 4b. Fallback: NIM atau nama asisten saja
            foreach ($kandidat as $p) {
                $nim = strtolower((string) ($p->asisten->nomor_induk ?? ''));
                $namaAsisten = strtolower($p->asisten->nama);
                if (($nim !== '' && str_contains($teksLower, $nim)) || ($namaAsisten !== '' && str_contains($teksLower, $namaAsisten))) {
                    return $p;
                }
            }
        }

        return null;
    }

    private function ekstrakTeksDokumen(string $ext, string $isi): string
    {
        try {
            if ($ext === 'pdf') {
                $cfg = new PdfParserConfig;
                $cfg->setRetainImageContent(false);

                return (new Parser([], $cfg))->parseContent($isi)->getText();
            }
            if (in_array($ext, ['docx', 'pptx'], true)) {
                $tmp = tempnam(sys_get_temp_dir(), 'match_');
                file_put_contents($tmp, $isi);
                $zip = new ZipArchive;
                $buf = '';
                if ($zip->open($tmp) === true) {
                    $target = $ext === 'docx' ? 'word/document.xml' : 'ppt/slides/slide1.xml';
                    $xml = $zip->getFromName($target);
                    if ($xml !== false) {
                        $buf = strip_tags(str_replace('<', ' <', $xml));
                    }
                    $zip->close();
                }
                @unlink($tmp);

                return $buf;
            }
        } catch (\Throwable) {
            return '';
        }

        return '';
    }

    private function punyaBerkasFinal(Sertifikat $s): bool
    {
        return (bool) ($s->berkas_final && Storage::disk(config('filesystems.upload_disk'))->exists($s->berkas_final));
    }

    private function namaBerkas(Sertifikat $s, string $format = 'pdf', bool $final = false): string
    {
        $p = $s->penilaian()->with('asisten', 'kelas.praktikum')->first();
        $akhiran = $final ? '_Final' : '';

        return sprintf('Sertifikat_%s_%s%s.%s', $p->asisten->nomor_induk ?? $p->id_asisten, $p->kelas->praktikum->kode_praktikum, $akhiran, $format);
    }

    private function validasiFormat(string $format): string
    {
        $f = strtolower($format);
        abort_unless(in_array($f, SertifikatGenerator::FORMAT_DIDUKUNG, true), 422, 'Format tidak didukung. Pilih PDF, PNG, JPG, JPEG, PPTX, atau DOCX.');

        return $f;
    }

    /** @return array{penandatangan: bool, penilaian_terkirim: bool, lengkap: bool} */
    private function syarat(Periode $periode): array
    {
        $syarat = [
            'penandatangan' => filled($periode->nama_penandatangan) && filled($periode->nip_penandatangan),
            'penilaian_terkirim' => Penilaian::where('status', Penilaian::TERKIRIM)->whereHas('kelas.praktikum', fn ($q) => $q->where('id_periode', $periode->id_periode))->exists(),
        ];

        return $syarat + ['lengkap' => $syarat['penilaian_terkirim']];
    }
}
