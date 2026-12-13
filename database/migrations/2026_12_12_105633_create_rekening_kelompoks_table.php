<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('rekening_kelompoks', function (Blueprint $table) {
            $table->id();
            $table->string('no_rekening')->unique();
            $table->string('nama_kelompok');
            $table->foreignId('id_profile_ketua')->constrained('profiles', 'id');
            $table->foreignId('produk_tabungan')->constrained('produk_tabungans', 'id');
            $table->unsignedSmallInteger('tenor_bulan');
            $table->date('tanggal_mulai');
            $table->date('tanggal_jatuh_tempo');
            $table->enum('status', ['draft', 'aktif', 'jatuh_tempo', 'selesai'])->default('draft');
            $table->text('notes')->nullable();
            $table->timestamps();

            $table->index('status');
            $table->index('tanggal_jatuh_tempo');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('rekening_kelompoks');
    }
};
