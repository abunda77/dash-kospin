<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class AnggotaRekeningKelompok extends Model
{
    protected $table = 'anggota_rekening_kelompoks';

    protected $fillable = [
        'rekening_kelompok_id',
        'id_profile',
        'peran',
        'target_setoran_bulanan',
        'tanggal_gabung',
        'status',
    ];

    protected $casts = [
        'target_setoran_bulanan' => 'decimal:2',
        'tanggal_gabung' => 'date',
    ];

    public function rekeningKelompok(): BelongsTo
    {
        return $this->belongsTo(RekeningKelompok::class, 'rekening_kelompok_id');
    }

    public function profile(): BelongsTo
    {
        return $this->belongsTo(Profile::class, 'id_profile', 'id');
    }

    public function getNamaLengkapAttribute(): string
    {
        return trim(($this->profile?->first_name ?? '').' '.($this->profile?->last_name ?? ''));
    }
}
