<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class TransaksiRekeningKelompok extends Model
{
    public const JENIS_SETORAN = 'debit';

    public const JENIS_PENARIKAN = 'kredit';

    protected $table = 'transaksi_rekening_kelompoks';

    protected $fillable = [
        'rekening_kelompok_id',
        'id_profile',
        'jenis_transaksi',
        'jumlah',
        'tanggal_transaksi',
        'keterangan',
        'kode_transaksi',
        'kode_teller',
    ];

    protected $casts = [
        'jumlah' => 'decimal:2',
        'tanggal_transaksi' => 'datetime',
    ];

    public function rekeningKelompok(): BelongsTo
    {
        return $this->belongsTo(RekeningKelompok::class, 'rekening_kelompok_id');
    }

    public function profile(): BelongsTo
    {
        return $this->belongsTo(Profile::class, 'id_profile', 'id');
    }
}
