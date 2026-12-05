<?php

use App\Http\Controllers\BapController;
use App\Http\Controllers\BerandaController;
use App\Http\Controllers\ChatbotController;
use App\Http\Controllers\KelasPraktikumController;
use App\Http\Controllers\LoginController;
use App\Http\Controllers\PenilaianController;
use App\Http\Controllers\PresensiController;
use App\Http\Controllers\RekapitulasiController;
use App\Http\Controllers\SertifikatController;
use App\Http\Controllers\TemplateSertifikatController;
use Illuminate\Support\Facades\Route;

// US01 / UC01 Login
Route::post('/login', [LoginController::class, 'login'])->middleware('throttle:30,1');

Route::get('/bap/{bap}/berkas', [BapController::class, 'berkas'])->name('bap.berkas')->middleware('signed');
Route::get('/sertifikat/unduh-semua/berkas', [SertifikatController::class, 'unduhSemuaBerkas'])->name('sertifikat.unduh-semua-berkas')->middleware('signed');
Route::get('/sertifikat/unduh/{kelas}/{asisten}/berkas', [SertifikatController::class, 'unduhBerkas'])->name('sertifikat.unduh-berkas')->middleware('signed');
Route::get('/sertifikat/{sertifikat}/berkas', [SertifikatController::class, 'berkas'])->name('sertifikat.berkas')->middleware('signed');

Route::middleware('auth:sanctum')->group(function () {
    Route::get('/me', [LoginController::class, 'me']);
    Route::post('/logout', [LoginController::class, 'logout']);
    Route::get('/beranda', BerandaController::class); // isi beranda sesuai peran (wireframe 2–4)

    // US15 / US16 Bertanya kepada chatbot (semua peran)
    Route::post('/chatbot/tanya', [ChatbotController::class, 'tanya'])->middleware('throttle:chatbot');

    Route::middleware('peran:asisten')->group(function () {
        // US02 / UC02 Mencatat presensi kegiatan
        Route::get('/presensi/form', [PresensiController::class, 'form']);
        Route::post('/presensi', [PresensiController::class, 'store']);
        Route::get('/presensi/riwayat', [PresensiController::class, 'riwayat']);
        Route::get('/presensi/{presensi}/foto', [PresensiController::class, 'foto']);

        // US03 / UC03 Mengunduh BAP
        Route::get('/bap/pilihan', [BapController::class, 'pilihan']);
        Route::post('/bap', [BapController::class, 'susun']);
        Route::get('/bap/{bap}/tautan', [BapController::class, 'tautan']);
    });

    // US13 / UC11 Mengunduh sertifikat — mahasiswa (mantan asisten) tetap berhak atas sertifikat miliknya.
    Route::middleware('peran:asisten,mahasiswa')->group(function () {
        Route::get('/sertifikat-saya', [SertifikatController::class, 'saya']);
        Route::get('/sertifikat-saya/{sertifikat}/tautan', [SertifikatController::class, 'tautanSaya']);
    });

    Route::middleware('peran:dosen')->group(function () {
        // US05 / UC05 Mendaftarkan kelas praktikum
        Route::get('/kelas-praktikum', [KelasPraktikumController::class, 'index']);
        Route::post('/kelas-praktikum', [KelasPraktikumController::class, 'store']);

        // US06 / UC06 Menetapkan asisten praktikum
        Route::get('/kelas-praktikum/{kelas}', [KelasPraktikumController::class, 'show']);
        Route::post('/kelas-praktikum/{kelas}/asisten', [KelasPraktikumController::class, 'tetapkanAsisten']);
        Route::delete('/kelas-praktikum/{kelas}/asisten/{asisten}', [KelasPraktikumController::class, 'hapusAsisten'])->whereNumber('asisten');
        Route::get('/asisten', [KelasPraktikumController::class, 'cariAsisten']);

        // US07 Memilih praktikum yang diampu dan melihat daftar asistennya
        Route::get('/penilaian', [PenilaianController::class, 'index']);

        // US08 / UC05 Mengisi nilai · US09 / UC06 Simpan draft · UC07 Kirim penilaian
        Route::get('/penilaian/presensi/{presensi}/foto', [PenilaianController::class, 'foto']);
        Route::get('/penilaian/{kelas}/{asisten}', [PenilaianController::class, 'show']);
        Route::get('/penilaian/{kelas}/{asisten}/presensi', [PenilaianController::class, 'presensi']);
        Route::post('/penilaian/{kelas}/{asisten}/draft', [PenilaianController::class, 'draft']);
        Route::post('/penilaian/{kelas}/{asisten}/kirim', [PenilaianController::class, 'kirim']);
    });

    Route::middleware('peran:admin')->group(function () {
        // US04 / UC04 Melihat rekapitulasi kehadiran dalam BAP
        Route::get('/rekapitulasi', [RekapitulasiController::class, 'index']);

        // Penandatangan & Kanvas Desain Template Sertifikat
        Route::get('/sertifikat/penandatangan', [TemplateSertifikatController::class, 'penandatangan']);
        Route::post('/sertifikat/penandatangan', [TemplateSertifikatController::class, 'simpanPenandatangan']);
        Route::get('/sertifikat/template', [TemplateSertifikatController::class, 'show']);
        Route::post('/sertifikat/template', [TemplateSertifikatController::class, 'simpan']);
        Route::post('/sertifikat/template/reset', [TemplateSertifikatController::class, 'reset']);

        // US12 Menerbitkan, mengunduh kosongan, & mengunggah sertifikat final (distribusi ke asisten)
        Route::get('/sertifikat/penerbitan', [SertifikatController::class, 'index']);
        // Route::post('/sertifikat/terbitkan/{kelas}/{asisten}', [SertifikatController::class, 'terbitkan']);
        Route::post('/sertifikat/final/{kelas}/{asisten}', [SertifikatController::class, 'unggahFinal']);
        Route::post('/sertifikat/final-massal', [SertifikatController::class, 'unggahFinalMassal']);
        Route::get('/sertifikat/unduh-semua-tautan', [SertifikatController::class, 'unduhSemuaTautan']);
        Route::get('/sertifikat/unduh-tautan/{kelas}/{asisten}', [SertifikatController::class, 'unduhTautan']);
        Route::get('/sertifikat/{sertifikat}/pratinjau', [SertifikatController::class, 'pratinjau']);
        Route::get('/sertifikat/{sertifikat}/tautan', [SertifikatController::class, 'tautan']);

        // US14 Mengelola dokumen sumber chatbot
        Route::get('/chatbot/dokumen', [ChatbotController::class, 'index']);
        Route::post('/chatbot/dokumen', [ChatbotController::class, 'store'])->middleware('throttle:10,1');
        Route::delete('/chatbot/dokumen/{dokumen}', [ChatbotController::class, 'destroy']);
    });
});
