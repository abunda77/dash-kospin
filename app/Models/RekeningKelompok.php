<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

class RekeningKelompok extends Model
{
    public const KODE_BUNGA = '6';

    protected $table = 'rekening_kelompoks';

    protected $fillable = [
        'no_rekening',
        'nama_kelompok',
        'id_profile_ketua',
        'produk_tabungan',
        'tenor_bulan',
        'tanggal_mulai',
        'tanggal_jatuh_tempo',
        'status',
        'notes',
    ];

    protected $casts = [
        'tanggal_mulai' => 'date',
        'tanggal_jatuh_tempo' => 'date',
    ];

    protected static function booted(): void
    {
        static::creating(function (self $rekening) {
            if (! $rekening->tanggal_jatuh_tempo && $rekening->tanggal_mulai) {
                $rekening->tanggal_jatuh_tempo = $rekening->tanggal_mulai
                    ->copy()
                    ->addMonths((int) $rekening->tenor_bulan);
            }
        });
    }

    public function ketua(): BelongsTo
    {
        return $this->belongsTo(Profile::class, 'id_profile_ketua', 'id');
    }

    public function produkTabungan(): BelongsTo
    {
        return $this->belongsTo(ProdukTabungan::class, 'produk_tabungan', 'id');
    }

    public function anggota(): HasMany
    {
        return $this->hasMany(AnggotaRekeningKelompok::class, 'rekening_kelompok_id');
    }

    public function transaksi(): HasMany
    {
        return $this->hasMany(TransaksiRekeningKelompok::class, 'rekening_kelompok_id');
    }

    public function getTotalSetoranAttribute(): float
    {
        return (float) $this->transaksi()
            ->where('jenis_transaksi', 'debit')
            ->sum('jumlah');
    }

    public function getSaldoAttribute(): float
    {
        return (float) $this->transaksi()
            ->selectRaw('SUM(CASE WHEN jenis_transaksi = ? THEN jumlah ELSE -jumlah END) as saldo', ['debit'])
            ->value('saldo') ?? 0.0;
    }

    public function getPersentaseBungaAttribute(): float
    {
        return (float) ($this->produkTabungan?->beayaTabungan?->persentase_bunga ?? 0);
    }
}
