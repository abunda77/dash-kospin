<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('transaksi_rekening_kelompoks', function (Blueprint $table) {
            $table->id();
            $table->foreignId('rekening_kelompok_id')->constrained('rekening_kelompoks')->cascadeOnDelete();
            // null = baris milik kelompok (bunga tanpa porsi anggota)
            $table->foreignId('id_profile')->nullable()->constrained('profiles', 'id');
            $table->enum('jenis_transaksi', ['debit', 'kredit']);
            $table->decimal('jumlah', 15, 2);
            $table->dateTime('tanggal_transaksi');
            $table->string('keterangan')->nullable();
            $table->string('kode_transaksi')->nullable();
            $table->string('kode_teller')->nullable();
            $table->timestamps();

            $table->index(['rekening_kelompok_id', 'tanggal_transaksi'], 'trx_kelompok_tanggal_index');
            $table->index(['rekening_kelompok_id', 'kode_transaksi'], 'trx_kelompok_kode_index');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('transaksi_rekening_kelompoks');
    }
};
