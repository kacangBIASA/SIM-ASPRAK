<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('periode', function (Blueprint $table) {
            $table->string('nomor_surat', 100)->nullable()->change();
        });

        Schema::table('sertifikat', function (Blueprint $table) {
            $table->string('nomor_surat', 100)->nullable()->change();
        });
    }

    public function down(): void
    {
        Schema::table('periode', function (Blueprint $table) {
            $table->string('nomor_surat', 50)->nullable()->change();
        });

        Schema::table('sertifikat', function (Blueprint $table) {
            $table->string('nomor_surat', 50)->nullable()->change();
        });
    }
};
