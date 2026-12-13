<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('anggota_rekening_kelompoks', function (Blueprint $table) {
            $table->id();
            $table->foreignId('rekening_kelompok_id')->constrained('rekening_kelompoks')->cascadeOnDelete();
            $table->foreignId('id_profile')->constrained('profiles', 'id');
            $table->enum('peran', ['ketua', 'anggota'])->default('anggota');
            $table->decimal('target_setoran_bulanan', 15, 2)->default(0);
            $table->date('tanggal_gabung');
            $table->enum('status', ['aktif', 'keluar'])->default('aktif');
            $table->timestamps();

            $table->unique(['rekening_kelompok_id', 'id_profile'], 'anggota_kelompok_unique');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('anggota_rekening_kelompoks');
    }
};
