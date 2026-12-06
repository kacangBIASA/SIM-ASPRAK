<?php

namespace App\Services;

use App\Models\KelasPraktikum;
use App\Models\Pengguna;
use App\Models\Penilaian;
use App\Models\Periode;
use App\Models\Sertifikat;
use Barryvdh\DomPDF\Facade\Pdf;
use Illuminate\Support\Facades\Storage;
use ZipArchive;

/** Menyusun sertifikat kosongan (tanpa nomor surat, TTD, dan stempel) dalam berbagai format editable sesuai template periode. */
class SertifikatGenerator
{
    public const HALAMAN_W = 841.89;
    public const HALAMAN_H = 595.28;
    public const FORMAT_DIDUKUNG = ['pdf', 'png', 'jpg', 'jpeg', 'pptx', 'docx'];

    /** Tata letak bawaan sesuai contoh sertifikat D0386LABTUS0232025.pdf (A4 mendatar, rata tengah). */
    public static function defaultTemplate(): array
    {
        return [
            ['id' => 'logo', 'label' => 'Logo Telkom & Yayasan', 'type' => 'image', 'x' => 68.0, 'y' => 58.0, 'w' => 168.0, 'h' => 54.0, 'visible' => true],
            ['id' => 'judul', 'label' => 'Judul (SERTIFIKAT)', 'type' => 'text', 'text' => 'SERTIFIKAT', 'x' => 120.0, 'y' => 118.0, 'w' => 601.89, 'h' => 42.0, 'fontSize' => 33.0, 'fontFamily' => 'Archivo Black', 'color' => '#c8102e', 'align' => 'center', 'bold' => false, 'visible' => true],
            ['id' => 'nomor_surat', 'label' => 'Nomor Surat', 'type' => 'text', 'text' => 'NO: {nomor_surat}', 'x' => 120.0, 'y' => 165.0, 'w' => 601.89, 'h' => 22.0, 'fontSize' => 14.0, 'fontFamily' => 'Open Sans', 'color' => '#1f2430', 'align' => 'center', 'bold' => false, 'visible' => true],
            ['id' => 'diberikan_kepada', 'label' => 'Label Diberikan Kepada', 'type' => 'text', 'text' => 'Diberikan Kepada:', 'x' => 120.0, 'y' => 190.0, 'w' => 601.89, 'h' => 18.0, 'fontSize' => 12.0, 'fontFamily' => 'Open Sans', 'color' => '#1f2430', 'align' => 'center', 'bold' => false, 'visible' => true],
            ['id' => 'nama', 'label' => 'Nama Asisten', 'type' => 'text', 'text' => '{nama}', 'x' => 120.0, 'y' => 210.0, 'w' => 601.89, 'h' => 44.0, 'fontSize' => 34.0, 'fontFamily' => 'Great Vibes', 'color' => '#1f2430', 'align' => 'center', 'bold' => false, 'visible' => true],
            ['id' => 'garis_nama', 'label' => 'Garis Bawah Nama', 'type' => 'line', 'x' => 230.0, 'y' => 260.0, 'w' => 382.0, 'h' => 1.5, 'color' => '#8b0000', 'visible' => true],
            ['id' => 'peran', 'label' => 'Sebagai Asisten Praktikum', 'type' => 'text', 'text' => 'Sebagai Asisten Praktikum', 'x' => 120.0, 'y' => 272.0, 'w' => 601.89, 'h' => 18.0, 'fontSize' => 13.0, 'fontFamily' => 'Open Sans', 'color' => '#1f2430', 'align' => 'center', 'bold' => false, 'visible' => true],
            ['id' => 'praktikum', 'label' => 'Nama Praktikum', 'type' => 'text', 'text' => '{praktikum}', 'x' => 120.0, 'y' => 292.0, 'w' => 601.89, 'h' => 20.0, 'fontSize' => 13.5, 'fontFamily' => 'Open Sans', 'color' => '#1f2430', 'align' => 'center', 'bold' => false, 'visible' => true],
            ['id' => 'prodi', 'label' => 'Program Studi', 'type' => 'text', 'text' => 'Pada Program Studi {prodi}', 'x' => 120.0, 'y' => 312.0, 'w' => 601.89, 'h' => 18.0, 'fontSize' => 13.0, 'fontFamily' => 'Open Sans', 'color' => '#1f2430', 'align' => 'center', 'bold' => false, 'visible' => true],
            ['id' => 'kampus', 'label' => 'Kampus', 'type' => 'text', 'text' => 'Universitas Telkom Kampus {kota}', 'x' => 120.0, 'y' => 332.0, 'w' => 601.89, 'h' => 18.0, 'fontSize' => 13.0, 'fontFamily' => 'Open Sans', 'color' => '#1f2430', 'align' => 'center', 'bold' => false, 'visible' => true],
            ['id' => 'periode', 'label' => 'Periode Semester', 'type' => 'text', 'text' => 'Periode Semester {periode}', 'x' => 120.0, 'y' => 352.0, 'w' => 601.89, 'h' => 18.0, 'fontSize' => 13.0, 'fontFamily' => 'Open Sans', 'color' => '#1f2430', 'align' => 'center', 'bold' => false, 'visible' => true],
            ['id' => 'nilai_predikat', 'label' => 'Nilai dan Predikat', 'type' => 'text', 'text' => 'Nilai {nilai} Dengan Predikat {predikat}', 'x' => 120.0, 'y' => 372.0, 'w' => 601.89, 'h' => 18.0, 'fontSize' => 13.0, 'fontFamily' => 'Open Sans', 'color' => '#1f2430', 'align' => 'center', 'bold' => false, 'visible' => true],
            ['id' => 'kota_tanggal', 'label' => 'Kota dan Tanggal', 'type' => 'text', 'text' => '{kota}, {tanggal}', 'x' => 120.0, 'y' => 402.0, 'w' => 601.89, 'h' => 18.0, 'fontSize' => 12.5, 'fontFamily' => 'Open Sans', 'color' => '#1f2430', 'align' => 'center', 'bold' => false, 'visible' => true],
            ['id' => 'jabatan', 'label' => 'Jabatan Penandatangan', 'type' => 'text', 'text' => "Direktur Universitas\nTelkom Kampus {kota}", 'x' => 120.0, 'y' => 428.0, 'w' => 601.89, 'h' => 34.0, 'fontSize' => 12.5, 'fontFamily' => 'Open Sans', 'color' => '#1f2430', 'align' => 'center', 'bold' => false, 'visible' => true],
            ['id' => 'nama_penandatangan', 'label' => 'Nama Penandatangan', 'type' => 'text', 'text' => '{nama_penandatangan}', 'x' => 120.0, 'y' => 514.0, 'w' => 601.89, 'h' => 18.0, 'fontSize' => 12.0, 'fontFamily' => 'Open Sans', 'color' => '#1f2430', 'align' => 'center', 'bold' => true, 'visible' => true],
            ['id' => 'nip_penandatangan', 'label' => 'NIP Penandatangan', 'type' => 'text', 'text' => 'NIP : {nip_penandatangan}', 'x' => 120.0, 'y' => 534.0, 'w' => 601.89, 'h' => 18.0, 'fontSize' => 12.0, 'fontFamily' => 'Open Sans', 'color' => '#1f2430', 'align' => 'center', 'bold' => true, 'visible' => true],
            ['id' => 'kode', 'label' => 'Kode Sertifikat', 'type' => 'text', 'text' => '{kode}', 'x' => 22.0, 'y' => 552.0, 'w' => 200.0, 'h' => 16.0, 'fontSize' => 10.5, 'fontFamily' => 'Open Sans', 'color' => '#ffffff', 'align' => 'left', 'bold' => true, 'visible' => true],
        ];
    }

    public static function templateUntukPeriode(Periode $periode): array
    {
        $baku = self::defaultTemplate();
        $simpanan = is_array($periode->template_sertifikat) ? collect($periode->template_sertifikat)->keyBy('id') : collect();

        return array_map(function (array $el) use ($simpanan) {
            $kustom = $simpanan->get($el['id']);
            if (! is_array($kustom)) {
                return $el;
            }
            foreach (['x', 'y', 'w', 'h', 'fontSize'] as $num) {
                if (isset($kustom[$num]) && is_numeric($kustom[$num])) {
                    $el[$num] = (float) $kustom[$num];
                }
            }
            if (isset($kustom['text']) && is_string($kustom['text'])) {
                $el['text'] = ($el['id'] === 'nomor_surat' && trim($kustom['text']) === 'NO:')
                    ? 'NO: {nomor_surat}'
                    : $kustom['text'];
            }
            if (isset($kustom['fontFamily']) && in_array($kustom['fontFamily'], ['Archivo Black', 'Great Vibes', 'Open Sans'], true)) {
                $el['fontFamily'] = $kustom['fontFamily'];
            }
            if (isset($kustom['color']) && preg_match('/^#[0-9a-fA-F]{6}$/', $kustom['color'])) {
                $el['color'] = strtolower($kustom['color']);
            }
            if (isset($kustom['align']) && in_array($kustom['align'], ['left', 'center', 'right'], true)) {
                $el['align'] = $kustom['align'];
            }
            if (isset($kustom['bold'])) {
                $el['bold'] = (bool) $kustom['bold'];
            }
            if (isset($kustom['visible'])) {
                $el['visible'] = (bool) $kustom['visible'];
            }

            return $el;
        }, $baku);
    }

    /** Data teks sertifikat dari Penilaian (dengan atau tanpa baris Sertifikat). Nomor surat & TTD/stempel selalu dikosongkan. */
    public function dataItem(KelasPraktikum $kelas, Pengguna $asisten, Penilaian $penilaian, Periode $periode, ?Sertifikat $sertifikat = null): array
    {
        $rataan = Penilaian::hitung($penilaian->nilai())['akhir'];
        $t = $sertifikat?->tanggal_terbit ?? now();
        $konfig = config('services.sertifikat');
        $praktikum = $kelas->praktikum;
        $idUrut = $sertifikat?->id_sertifikat ?? $penilaian->id_penilaian;

        return [
            'nim' => $asisten->nomor_induk ?? (string) $asisten->id_pengguna,
            'kode_praktikum' => $praktikum->kode_praktikum,
            'nama' => $asisten->nama,
            'praktikum' => preg_replace('/^Praktikum\s+/i', '', $praktikum->nama_praktikum),
            'prodi' => $kelas->prodi,
            'periode' => str_replace('/', '-', $periode->nama_periode),
            'nilai' => (string) (int) round($rataan),
            'predikat' => Penilaian::predikat($rataan),
            'kota' => $konfig['kota'],
            'tanggal' => $t->day.' '.Periode::BULAN[$t->month - 1].' '.$t->year,
            'nama_penandatangan' => $periode->nama_penandatangan ?: $konfig['nama'],
            'nip_penandatangan' => $periode->nip_penandatangan ?: $konfig['nip'],
            'nomor_surat' => $periode->nomor_surat ?? '',
            'kode' => sprintf('D%04dLABTUS%03d%d', $idUrut, $idUrut % 1000, $t->year),
        ];
    }

    public function latarInfo(Periode $periode): array
    {
        $disk = Storage::disk(config('filesystems.upload_disk'));
        if ($periode->path_latar_sertifikat && $disk->exists($periode->path_latar_sertifikat)) {
            $bytes = $disk->get($periode->path_latar_sertifikat);
            $mime = $disk->mimeType($periode->path_latar_sertifikat) ?: 'image/jpeg';
            $ext = pathinfo($periode->path_latar_sertifikat, PATHINFO_EXTENSION) ?: 'jpg';

            return ['bytes' => $bytes, 'mime' => $mime, 'ext' => strtolower($ext) === 'png' ? 'png' : 'jpg', 'kustom' => true];
        }

        $path = resource_path('images/latar-sertifikat.jpg');

        return ['bytes' => file_get_contents($path), 'mime' => 'image/jpeg', 'ext' => 'jpg', 'kustom' => false];
    }

    public function logoInfo(?Periode $periode = null): array
    {
        $disk = Storage::disk(config('filesystems.upload_disk'));
        if ($periode?->path_logo_sertifikat && $disk->exists($periode->path_logo_sertifikat)) {
            $bytes = $disk->get($periode->path_logo_sertifikat);
            $mime = $disk->mimeType($periode->path_logo_sertifikat) ?: 'image/png';
            $ext = strtolower(pathinfo($periode->path_logo_sertifikat, PATHINFO_EXTENSION) ?: 'png');

            return ['bytes' => $bytes, 'mime' => $mime, 'ext' => $ext === 'jpeg' ? 'jpg' : $ext, 'kustom' => true];
        }

        $path = resource_path('images/logo-telu-yayasan.png');

        return ['bytes' => file_get_contents($path), 'mime' => 'image/png', 'ext' => 'png', 'kustom' => false];
    }

    public function isiVariabel(string $teks, array $data): string
    {
        $ganti = [];
        foreach (['nama', 'praktikum', 'prodi', 'periode', 'nilai', 'predikat', 'kota', 'tanggal', 'nama_penandatangan', 'nip_penandatangan', 'nomor_surat', 'kode'] as $k) {
            $ganti['{'.$k.'}'] = $data[$k] ?? '';
        }

        return strtr($teks, $ganti);
    }

    public function buatBerkas(array $items, Periode $periode, string $format): string
    {
        $format = strtolower($format);
        abort_unless(in_array($format, self::FORMAT_DIDUKUNG, true), 422, 'Format berkas tidak didukung.');

        return match ($format) {
            'pdf' => $this->buatPdf($items, $periode),
            'png', 'jpg', 'jpeg' => count($items) === 1
                ? $this->buatGambar($items[0], $periode, $format)
                : $this->buatZipGambar($items, $periode, $format),
            'pptx' => $this->buatPptx($items, $periode),
            'docx' => $this->buatDocx($items, $periode),
        };
    }

    public function buatPdf(array $items, Periode $periode): string
    {
        $latar = $this->latarInfo($periode);
        $logo = $this->logoInfo($periode);
        $elemen = self::templateUntukPeriode($periode);

        $halaman = array_map(fn ($item) => array_map(function ($el) use ($item) {
            if ($el['type'] === 'text') {
                $el['rendered'] = $this->isiVariabel($el['text'], $item);
                $el['item'] = $item;
            }

            return $el;
        }, $elemen), $items);

        return Pdf::loadView('pdf.sertifikat', [
            'halaman' => $halaman,
            'latarUri' => 'data:'.$latar['mime'].';base64,'.base64_encode($latar['bytes']),
            'logoUri' => 'data:'.$logo['mime'].';base64,'.base64_encode($logo['bytes']),
        ])->setPaper('a4', 'landscape')->output();
    }

    public function buatGambar(array $item, Periode $periode, string $format): string
    {
        $skala = 2; // 1684 × 1191 px (~144 DPI A4 landscape)
        $w = (int) round(self::HALAMAN_W * $skala);
        $h = (int) round(self::HALAMAN_H * $skala);

        $kanvas = imagecreatetruecolor($w, $h);
        imagealphablending($kanvas, true);
        imagesavealpha($kanvas, true);
        imagefill($kanvas, 0, 0, imagecolorallocate($kanvas, 255, 255, 255));

        $latarBytes = $this->latarInfo($periode)['bytes'];
        $latarImg = imagecreatefromstring($latarBytes);
        imagecopyresampled($kanvas, $latarImg, 0, 0, 0, 0, $w, $h, imagesx($latarImg), imagesy($latarImg));

        $elemen = self::templateUntukPeriode($periode);
        foreach ($elemen as $el) {
            if (! ($el['visible'] ?? true)) {
                continue;
            }
            if ($el['type'] === 'image') {
                $logoImg = imagecreatefromstring($this->logoInfo($periode)['bytes']);
                $lw = imagesx($logoImg);
                $lh = imagesy($logoImg);
                $targetW = (int) round($el['w'] * $skala);
                $targetH = (int) round($targetW * ($lh / $lw));
                imagecopyresampled($kanvas, $logoImg, (int) round($el['x'] * $skala), (int) round($el['y'] * $skala), 0, 0, $targetW, $targetH, $lw, $lh);
                continue;
            }
            if ($el['type'] === 'line') {
                $warna = $this->warnaGd($kanvas, $el['color'] ?? '#8b0000');
                $x1 = (int) round($el['x'] * $skala);
                $y1 = (int) round($el['y'] * $skala);
                $x2 = (int) round(($el['x'] + $el['w']) * $skala);
                $y2 = max($y1 + 1, (int) round(($el['y'] + ($el['h'] ?? 1.5)) * $skala));
                imagefilledrectangle($kanvas, $x1, $y1, $x2, $y2, $warna);
                continue;
            }

            $teks = $this->isiVariabel($el['text'] ?? '', $item);
            $fontPt = ($el['fontSize'] ?? 13.0) * $skala * 0.75; // 1 px ≈ 0.75 pt pada 96 DPI GD
            $warna = $this->warnaGd($kanvas, $el['color'] ?? '#1f2430');
            $baris = explode("\n", $teks);
            $lhPx = ($el['fontSize'] ?? 13.0) * 1.32 * $skala;

            foreach ($baris as $idx => $b) {
                $yBaseline = (int) round(($el['y'] * $skala) + (($el['fontSize'] ?? 13.0) * $skala) + ($idx * $lhPx));
                $segmen = $this->pecahSegmenBold($el, $b, $item);
                $totalLebar = 0;
                foreach ($segmen as $s) {
                    $box = imagettfbbox($fontPt, 0, $s['font'], $s['teks']);
                    $totalLebar += abs($box[2] - $box[0]);
                }
                $boxX = $el['x'] * $skala;
                $boxW = ($el['w'] ?? 600) * $skala;
                $curX = match ($el['align'] ?? 'center') {
                    'center' => $boxX + ($boxW - $totalLebar) / 2,
                    'right' => $boxX + $boxW - $totalLebar,
                    default => $boxX,
                };
                foreach ($segmen as $s) {
                    imagettftext($kanvas, $fontPt, 0, (int) round($curX), $yBaseline, $warna, $s['font'], $s['teks']);
                    $box = imagettfbbox($fontPt, 0, $s['font'], $s['teks']);
                    $curX += abs($box[2] - $box[0]);
                }
            }
        }

        ob_start();
        if ($format === 'png') {
            imagepng($kanvas, null, 6);
        } else {
            imagejpeg($kanvas, null, 92);
        }

        return ob_get_clean();
    }

    private function buatZipGambar(array $items, Periode $periode, string $format): string
    {
        return $this->denganZipSementara(function (ZipArchive $zip) use ($items, $periode, $format) {
            foreach ($items as $i => $item) {
                $nama = sprintf('%02d_Sertifikat_%s_%s.%s', $i + 1, $item['nim'], $item['kode_praktikum'], $format);
                $zip->addFromString($nama, $this->buatGambar($item, $periode, $format));
            }
        });
    }

    public function buatPptx(array $items, Periode $periode): string
    {
        $emu = 12700; // 1 pt = 12700 EMU
        $slideW = (int) round(self::HALAMAN_W * $emu);
        $slideH = (int) round(self::HALAMAN_H * $emu);
        $latar = $this->latarInfo($periode);
        $logo = $this->logoInfo($periode);
        $elemen = self::templateUntukPeriode($periode);

        return $this->denganZipSementara(function (ZipArchive $zip) use ($items, $latar, $logo, $elemen, $emu, $slideW, $slideH) {
            $jumlah = count($items);
            $overrideSlide = '';
            $sldIdList = '';
            $presRels = '';

            for ($i = 1; $i <= $jumlah; $i++) {
                $overrideSlide .= "<Override PartName=\"/ppt/slides/slide{$i}.xml\" ContentType=\"application/vnd.openxmlformats-officedocument.presentationml.slide+xml\"/>";
                $sldIdList .= '<p:sldId id="'.(255 + $i)."\" r:id=\"rId{$i}\"/>";
                $presRels .= "<Relationship Id=\"rId{$i}\" Type=\"http://schemas.openxmlformats.org/officeDocument/2006/relationships/slide\" Target=\"slides/slide{$i}.xml\"/>";
            }

            $zip->addFromString('[Content_Types].xml', '<?xml version="1.0" encoding="UTF-8" standalone="yes"?>'
                .'<Types xmlns="http://schemas.openxmlformats.org/package/2006/content-types">'
                .'<Default Extension="rels" ContentType="application/vnd.openxmlformats-package.relationships+xml"/>'
                .'<Default Extension="xml" ContentType="application/xml"/>'
                .'<Default Extension="jpg" ContentType="image/jpeg"/>'
                .'<Default Extension="png" ContentType="image/png"/>'
                .'<Override PartName="/ppt/presentation.xml" ContentType="application/vnd.openxmlformats-officedocument.presentationml.presentation.main+xml"/>'
                .'<Override PartName="/ppt/slideLayouts/slideLayout1.xml" ContentType="application/vnd.openxmlformats-officedocument.presentationml.slideLayout+xml"/>'
                .'<Override PartName="/ppt/slideMasters/slideMaster1.xml" ContentType="application/vnd.openxmlformats-officedocument.presentationml.slideMaster+xml"/>'
                .$overrideSlide
                .'</Types>');

            $zip->addFromString('_rels/.rels', '<?xml version="1.0" encoding="UTF-8" standalone="yes"?>'
                .'<Relationships xmlns="http://schemas.openxmlformats.org/package/2006/relationships">'
                .'<Relationship Id="rId1" Type="http://schemas.openxmlformats.org/officeDocument/2006/relationships/officeDocument" Target="ppt/presentation.xml"/>'
                .'</Relationships>');

            $zip->addFromString('ppt/presentation.xml', '<?xml version="1.0" encoding="UTF-8" standalone="yes"?>'
                .'<p:presentation xmlns:a="http://schemas.openxmlformats.org/drawingml/2006/main" xmlns:r="http://schemas.openxmlformats.org/officeDocument/2006/relationships" xmlns:p="http://schemas.openxmlformats.org/presentationml/2006/main">'
                .'<p:sldMasterIdLst><p:sldMasterId id="2147483648" r:id="rIdMaster"/></p:sldMasterIdLst>'
                ."<p:sldIdLst>{$sldIdList}</p:sldIdLst>"
                ."<p:sldSz cx=\"{$slideW}\" cy=\"{$slideH}\" type=\"custom\"/>"
                ."<p:notesSz cx=\"{$slideH}\" cy=\"{$slideW}\"/>"
                .'</p:presentation>');

            $zip->addFromString('ppt/_rels/presentation.xml.rels', '<?xml version="1.0" encoding="UTF-8" standalone="yes"?>'
                .'<Relationships xmlns="http://schemas.openxmlformats.org/package/2006/relationships">'
                .'<Relationship Id="rIdMaster" Type="http://schemas.openxmlformats.org/officeDocument/2006/relationships/slideMaster" Target="slideMasters/slideMaster1.xml"/>'
                .$presRels
                .'</Relationships>');

            $zip->addFromString('ppt/slideMasters/slideMaster1.xml', '<?xml version="1.0" encoding="UTF-8" standalone="yes"?>'
                .'<p:sldMaster xmlns:a="http://schemas.openxmlformats.org/drawingml/2006/main" xmlns:r="http://schemas.openxmlformats.org/officeDocument/2006/relationships" xmlns:p="http://schemas.openxmlformats.org/presentationml/2006/main">'
                .'<p:cSld><p:spTree><p:nvGrpSpPr><p:cNvPr id="1" name=""/><p:cNvGrpSpPr/><p:nvPr/></p:nvGrpSpPr><p:grpSpPr/></p:spTree></p:cSld>'
                .'<p:clrMap bg1="lt1" tx1="dk1" bg2="lt2" tx2="dk2" accent1="accent1" accent2="accent2" accent3="accent3" accent4="accent4" accent5="accent5" accent6="accent6" hlink="hlink" folHlink="folHlink"/>'
                .'<p:sldLayoutIdLst><p:sldLayoutId id="2147483649" r:id="rId1"/></p:sldLayoutIdLst>'
                .'</p:sldMaster>');

            $zip->addFromString('ppt/slideMasters/_rels/slideMaster1.xml.rels', '<?xml version="1.0" encoding="UTF-8" standalone="yes"?>'
                .'<Relationships xmlns="http://schemas.openxmlformats.org/package/2006/relationships">'
                .'<Relationship Id="rId1" Type="http://schemas.openxmlformats.org/officeDocument/2006/relationships/slideLayout" Target="../slideLayouts/slideLayout1.xml"/>'
                .'</Relationships>');

            $zip->addFromString('ppt/slideLayouts/slideLayout1.xml', '<?xml version="1.0" encoding="UTF-8" standalone="yes"?>'
                .'<p:sldLayout xmlns:a="http://schemas.openxmlformats.org/drawingml/2006/main" xmlns:r="http://schemas.openxmlformats.org/officeDocument/2006/relationships" xmlns:p="http://schemas.openxmlformats.org/presentationml/2006/main" type="blank">'
                .'<p:cSld><p:spTree><p:nvGrpSpPr><p:cNvPr id="1" name=""/><p:cNvGrpSpPr/><p:nvPr/></p:nvGrpSpPr><p:grpSpPr/></p:spTree></p:cSld>'
                .'</p:sldLayout>');

            $zip->addFromString('ppt/slideLayouts/_rels/slideLayout1.xml.rels', '<?xml version="1.0" encoding="UTF-8" standalone="yes"?>'
                .'<Relationships xmlns="http://schemas.openxmlformats.org/package/2006/relationships">'
                .'<Relationship Id="rId1" Type="http://schemas.openxmlformats.org/officeDocument/2006/relationships/slideMaster" Target="../slideMasters/slideMaster1.xml"/>'
                .'</Relationships>');

            $latarFile = 'media1.'.$latar['ext'];
            $logoFile = 'media2.'.$logo['ext'];
            $zip->addFromString("ppt/media/{$latarFile}", $latar['bytes']);
            $zip->addFromString("ppt/media/{$logoFile}", $logo['bytes']);

            $logoImg = imagecreatefromstring($logo['bytes']);
            $logoRasio = imagesy($logoImg) / max(1, imagesx($logoImg));

            foreach ($items as $idx => $item) {
                $n = $idx + 1;
                $zip->addFromString("ppt/slides/_rels/slide{$n}.xml.rels", '<?xml version="1.0" encoding="UTF-8" standalone="yes"?>'
                    .'<Relationships xmlns="http://schemas.openxmlformats.org/package/2006/relationships">'
                    .'<Relationship Id="rId1" Type="http://schemas.openxmlformats.org/officeDocument/2006/relationships/slideLayout" Target="../slideLayouts/slideLayout1.xml"/>'
                    ."<Relationship Id=\"rId2\" Type=\"http://schemas.openxmlformats.org/officeDocument/2006/relationships/image\" Target=\"../media/{$latarFile}\"/>"
                    ."<Relationship Id=\"rId3\" Type=\"http://schemas.openxmlformats.org/officeDocument/2006/relationships/image\" Target=\"../media/{$logoFile}\"/>"
                    .'</Relationships>');

                $shapes = '<p:pic><p:nvPicPr><p:cNvPr id="2" name="Latar"/><p:cNvPicPr/><p:nvPr/></p:nvPicPr>'
                    .'<p:blipFill><a:blip r:embed="rId2"/><a:stretch><a:fillRect/></a:stretch></p:blipFill>'
                    ."<p:spPr><a:xfrm><a:off x=\"0\" y=\"0\"/><a:ext cx=\"{$slideW}\" cy=\"{$slideH}\"/></a:xfrm><a:prstGeom prst=\"rect\"><a:avLst/></a:prstGeom></p:spPr></p:pic>";

                $spId = 3;
                foreach ($elemen as $el) {
                    if (! ($el['visible'] ?? true)) {
                        continue;
                    }
                    $x = (int) round($el['x'] * $emu);
                    $y = (int) round($el['y'] * $emu);
                    $w = (int) round(($el['w'] ?? 200) * $emu);

                    if ($el['type'] === 'image') {
                        $h = (int) round($el['w'] * $logoRasio * $emu);
                        $shapes .= "<p:pic><p:nvPicPr><p:cNvPr id=\"{$spId}\" name=\"Logo\"/><p:cNvPicPr/><p:nvPr/></p:nvPicPr>"
                            .'<p:blipFill><a:blip r:embed="rId3"/><a:stretch><a:fillRect/></a:stretch></p:blipFill>'
                            ."<p:spPr><a:xfrm><a:off x=\"{$x}\" y=\"{$y}\"/><a:ext cx=\"{$w}\" cy=\"{$h}\"/></a:xfrm><a:prstGeom prst=\"rect\"><a:avLst/></a:prstGeom></p:spPr></p:pic>";
                        $spId++;
                        continue;
                    }

                    if ($el['type'] === 'line') {
                        $h = max(12700, (int) round(($el['h'] ?? 1.5) * $emu));
                        $hex = ltrim($el['color'] ?? '#8b0000', '#');
                        $shapes .= "<p:sp><p:nvSpPr><p:cNvPr id=\"{$spId}\" name=\"{$el['id']}\"/><p:cNvSpPr/><p:nvPr/></p:nvSpPr>"
                            ."<p:spPr><a:xfrm><a:off x=\"{$x}\" y=\"{$y}\"/><a:ext cx=\"{$w}\" cy=\"{$h}\"/></a:xfrm><a:prstGeom prst=\"rect\"><a:avLst/></a:prstGeom>"
                            ."<a:solidFill><a:srgbClr val=\"{$hex}\"/></a:solidFill><a:ln><a:noFill/></a:ln></p:spPr></p:sp>";
                        $spId++;
                        continue;
                    }

                    $h = (int) round(max($el['h'] ?? 20, ($el['fontSize'] ?? 13) * 1.45) * $emu);
                    $algn = match ($el['align'] ?? 'center') {
                        'center' => 'ctr',
                        'right' => 'r',
                        default => 'l',
                    };
                    $sz = (int) round(($el['fontSize'] ?? 13) * 100);
                    $hex = ltrim($el['color'] ?? '#1f2430', '#');
                    $fontName = htmlspecialchars($el['fontFamily'] ?? 'Open Sans', ENT_XML1);
                    $teks = $this->isiVariabel($el['text'] ?? '', $item);

                    $paragraf = '';
                    foreach (explode("\n", $teks) as $baris) {
                        $runs = '';
                        foreach ($this->pecahSegmenTeks($el, $baris, $item) as $seg) {
                            $b = $seg['bold'] ? ' b="1"' : '';
                            $t = htmlspecialchars($seg['teks'], ENT_XML1);
                            $runs .= "<a:r><a:rPr lang=\"id-ID\" sz=\"{$sz}\"{$b}><a:solidFill><a:srgbClr val=\"{$hex}\"/></a:solidFill><a:latin typeface=\"{$fontName}\"/></a:rPr><a:t xml:space=\"preserve\">{$t}</a:t></a:r>";
                        }
                        $paragraf .= "<a:p><a:pPr algn=\"{$algn}\"/>{$runs}</a:p>";
                    }

                    $shapes .= "<p:sp><p:nvSpPr><p:cNvPr id=\"{$spId}\" name=\"{$el['id']}\"/><p:cNvSpPr txBox=\"1\"/><p:nvPr/></p:nvSpPr>"
                        ."<p:spPr><a:xfrm><a:off x=\"{$x}\" y=\"{$y}\"/><a:ext cx=\"{$w}\" cy=\"{$h}\"/></a:xfrm><a:prstGeom prst=\"rect\"><a:avLst/></a:prstGeom><a:noFill/></p:spPr>"
                        ."<p:txBody><a:bodyPr wrap=\"square\" lIns=\"0\" tIns=\"0\" rIns=\"0\" bIns=\"0\"/><a:lstStyle/>{$paragraf}</p:txBody></p:sp>";
                    $spId++;
                }

                $zip->addFromString("ppt/slides/slide{$n}.xml", '<?xml version="1.0" encoding="UTF-8" standalone="yes"?>'
                    .'<p:sld xmlns:a="http://schemas.openxmlformats.org/drawingml/2006/main" xmlns:r="http://schemas.openxmlformats.org/officeDocument/2006/relationships" xmlns:p="http://schemas.openxmlformats.org/presentationml/2006/main">'
                    ."<p:cSld><p:spTree><p:nvGrpSpPr><p:cNvPr id=\"1\" name=\"\"/><p:cNvGrpSpPr/><p:nvPr/></p:nvGrpSpPr><p:grpSpPr/>{$shapes}</p:spTree></p:cSld></p:sld>");
            }
        });
    }

    public function buatDocx(array $items, Periode $periode): string
    {
        $latar = $this->latarInfo($periode);
        $logo = $this->logoInfo($periode);
        $elemen = self::templateUntukPeriode($periode);
        $latarFile = 'image1.'.$latar['ext'];
        $logoFile = 'image2.'.$logo['ext'];
        $logoImg = imagecreatefromstring($logo['bytes']);
        $logoRasio = imagesy($logoImg) / max(1, imagesx($logoImg));

        return $this->denganZipSementara(function (ZipArchive $zip) use ($items, $latar, $logo, $elemen, $latarFile, $logoFile, $logoRasio) {
            $zip->addFromString('[Content_Types].xml', '<?xml version="1.0" encoding="UTF-8" standalone="yes"?>'
                .'<Types xmlns="http://schemas.openxmlformats.org/package/2006/content-types">'
                .'<Default Extension="rels" ContentType="application/vnd.openxmlformats-package.relationships+xml"/>'
                .'<Default Extension="xml" ContentType="application/xml"/>'
                .'<Default Extension="jpg" ContentType="image/jpeg"/>'
                .'<Default Extension="png" ContentType="image/png"/>'
                .'<Override PartName="/word/document.xml" ContentType="application/vnd.openxmlformats-officedocument.wordprocessingml.document.main+xml"/>'
                .'</Types>');

            $zip->addFromString('_rels/.rels', '<?xml version="1.0" encoding="UTF-8" standalone="yes"?>'
                .'<Relationships xmlns="http://schemas.openxmlformats.org/package/2006/relationships">'
                .'<Relationship Id="rId1" Type="http://schemas.openxmlformats.org/officeDocument/2006/relationships/officeDocument" Target="word/document.xml"/>'
                .'</Relationships>');

            $zip->addFromString('word/_rels/document.xml.rels', '<?xml version="1.0" encoding="UTF-8" standalone="yes"?>'
                .'<Relationships xmlns="http://schemas.openxmlformats.org/package/2006/relationships">'
                ."<Relationship Id=\"rIdLatar\" Type=\"http://schemas.openxmlformats.org/officeDocument/2006/relationships/image\" Target=\"media/{$latarFile}\"/>"
                ."<Relationship Id=\"rIdLogo\" Type=\"http://schemas.openxmlformats.org/officeDocument/2006/relationships/image\" Target=\"media/{$logoFile}\"/>"
                .'</Relationships>');

            $zip->addFromString("word/media/{$latarFile}", $latar['bytes']);
            $zip->addFromString("word/media/{$logoFile}", $logo['bytes']);

            $body = '';
            $total = count($items);
            foreach ($items as $idx => $item) {
                $vml = '';
                // Latar belakang sebagai VML image full page (z-index: -2)
                $vml .= '<w:pict><v:shape style="position:absolute;left:0;top:0;width:'.self::HALAMAN_W.'pt;height:'.self::HALAMAN_H.'pt;z-index:-2" stroked="f">'
                    .'<v:imagedata r:id="rIdLatar" o:title="Latar"/></v:shape></w:pict>';

                foreach ($elemen as $el) {
                    if (! ($el['visible'] ?? true)) {
                        continue;
                    }
                    $x = round($el['x'], 2);
                    $y = round($el['y'], 2);
                    $w = round($el['w'] ?? 200, 2);

                    if ($el['type'] === 'image') {
                        $h = round($w * $logoRasio, 2);
                        $vml .= "<w:pict><v:shape style=\"position:absolute;left:{$x}pt;top:{$y}pt;width:{$w}pt;height:{$h}pt;z-index:1\" stroked=\"f\">"
                            .'<v:imagedata r:id="rIdLogo" o:title="Logo"/></v:shape></w:pict>';
                        continue;
                    }

                    if ($el['type'] === 'line') {
                        $h = max(1, round($el['h'] ?? 1.5, 2));
                        $warna = $el['color'] ?? '#8b0000';
                        $vml .= "<w:pict><v:rect style=\"position:absolute;left:{$x}pt;top:{$y}pt;width:{$w}pt;height:{$h}pt;z-index:2\" fillcolor=\"{$warna}\" stroked=\"f\"/></w:pict>";
                        continue;
                    }

                    $h = round(max($el['h'] ?? 22, ($el['fontSize'] ?? 13) * 1.6), 2);
                    $jc = $el['align'] ?? 'center';
                    $sz = (int) round(($el['fontSize'] ?? 13) * 2); // half-points
                    $hex = ltrim($el['color'] ?? '#1f2430', '#');
                    $fontName = htmlspecialchars($el['fontFamily'] ?? 'Open Sans', ENT_XML1);
                    $teks = $this->isiVariabel($el['text'] ?? '', $item);

                    $ps = '';
                    foreach (explode("\n", $teks) as $baris) {
                        $runs = '';
                        foreach ($this->pecahSegmenTeks($el, $baris, $item) as $seg) {
                            $bTag = $seg['bold'] ? '<w:b/>' : '';
                            $t = htmlspecialchars($seg['teks'], ENT_XML1);
                            $runs .= "<w:r><w:rPr><w:rFonts w:ascii=\"{$fontName}\" w:hAnsi=\"{$fontName}\"/>{$bTag}<w:color w:val=\"{$hex}\"/><w:sz w:val=\"{$sz}\"/></w:rPr><w:t xml:space=\"preserve\">{$t}</w:t></w:r>";
                        }
                        $ps .= "<w:p><w:pPr><w:jc w:val=\"{$jc}\"/><w:spacing w:before=\"0\" w:after=\"0\"/></w:pPr>{$runs}</w:p>";
                    }

                    $vml .= "<w:pict><v:rect style=\"position:absolute;left:{$x}pt;top:{$y}pt;width:{$w}pt;height:{$h}pt;z-index:3\" filled=\"f\" stroked=\"f\">"
                        ."<v:textbox inset=\"0,0,0,0\"><w:txbxContent>{$ps}</w:txbxContent></v:textbox></v:rect></w:pict>";
                }

                $break = $idx < $total - 1 ? '<w:r><w:br w:type="page"/></w:r>' : '';
                $body .= "<w:p>{$vml}{$break}</w:p>";
            }

            $zip->addFromString('word/document.xml', '<?xml version="1.0" encoding="UTF-8" standalone="yes"?>'
                .'<w:document xmlns:w="http://schemas.openxmlformats.org/wordprocessingml/2006/main" '
                .'xmlns:r="http://schemas.openxmlformats.org/officeDocument/2006/relationships" '
                .'xmlns:v="urn:schemas-microsoft-com:vml" '
                .'xmlns:o="urn:schemas-microsoft-com:office:office">'
                ."<w:body>{$body}"
                .'<w:sectPr><w:pgSz w:w="16838" w:h="11906" w:orient="landscape"/><w:pgMar w:top="0" w:right="0" w:bottom="0" w:left="0" w:header="0" w:footer="0" w:gutter="0"/></w:sectPr>'
                .'</w:body></w:document>');
        });
    }

    private function pecahSegmenTeks(array $el, string $baris, array $item): array
    {
        if (($el['id'] ?? '') === 'nilai_predikat' && $baris === "Nilai {$item['nilai']} Dengan Predikat {$item['predikat']}") {
            return [
                ['teks' => 'Nilai ', 'bold' => false],
                ['teks' => $item['nilai'], 'bold' => true],
                ['teks' => ' Dengan Predikat ', 'bold' => false],
                ['teks' => $item['predikat'], 'bold' => true],
            ];
        }

        return [['teks' => $baris, 'bold' => (bool) ($el['bold'] ?? false)]];
    }

    private function pecahSegmenBold(array $el, string $baris, array $item): array
    {
        $keluarga = $el['fontFamily'] ?? 'Open Sans';

        return array_map(fn ($s) => [
            'teks' => $s['teks'],
            'font' => $this->jalurFont($keluarga, $s['bold']),
        ], $this->pecahSegmenTeks($el, $baris, $item));
    }

    private function jalurFont(string $keluarga, bool $bold): string
    {
        return match ($keluarga) {
            'Archivo Black' => resource_path('fonts/ArchivoBlack-Regular.ttf'),
            'Great Vibes' => resource_path('fonts/GreatVibes-Regular.ttf'),
            default => resource_path($bold ? 'fonts/OpenSans-Bold.ttf' : 'fonts/OpenSans-Regular.ttf'),
        };
    }

    private function warnaGd(\GdImage $kanvas, string $hex): int
    {
        $hex = ltrim($hex, '#');

        return imagecolorallocate($kanvas, hexdec(substr($hex, 0, 2)), hexdec(substr($hex, 2, 2)), hexdec(substr($hex, 4, 2)));
    }

    private function denganZipSementara(callable $isi): string
    {
        $tmp = tempnam(sys_get_temp_dir(), 'sert_');
        $zip = new ZipArchive;
        $zip->open($tmp, ZipArchive::CREATE | ZipArchive::OVERWRITE);
        $isi($zip);
        $zip->close();
        $konten = file_get_contents($tmp);
        @unlink($tmp);

        return $konten;
    }
}
